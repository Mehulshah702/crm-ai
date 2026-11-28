<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Contact;
use App\Models\ContactCompanyPhone;
use App\Models\Lead;
use App\Models\LeadHistory;
use App\Models\Pipeline;
use App\Models\PiplelineStages;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;

class CallyzerWebhookController extends Controller
{
    /**
     * Handle an incoming Callyzer webhook.
     *
     * Callyzer sends an array of employees, each with their call_logs:
     * [
     *   {
     *     "emp_number": "9662908860",
     *     "emp_name": "...",
     *     "emp_code": "...",
     *     "emp_country_code": "91",
     *     "emp_tags": null,
     *     "call_logs": [
     *       {
     *         "id": "...",
     *         "call_type": "Outgoing" | "Incoming" | "Missed" | "Rejected",
     *         "call_date": "2026-04-29",
     *         "call_time": "12:49:21",
     *         "duration": 12,              ← Answered if > 0
     *         "client_number": "9909223678",
     *         "client_country_code": "91",
     *         "client_name": "Unknown",
     *         "note": null,
     *         "call_recording_url": null,
     *         "crm_status": null,
     *         "synced_at": "...",
     *         "modified_at": null
     *       }
     *     ]
     *   }
     * ]
     */
    public function handle(Request $request)
    {
        // Bulk gate: one Callyzer request (many call logs) is one bulk batch, origin telecaller_sync.
        return \App\BulkGate\Origin::runBatch(\App\BulkGate\Origin::TELECALLER_SYNC, fn () => $this->receive($request));
    }

    private function receive(Request $request)
    {
        // Verify webhook secret only when one is configured
        $expectedSecret = config('services.callyzer.webhook_secret');
        if ($expectedSecret) {
            $incomingSecret = $request->header('X-Callyzer-Secret')
                ?? $request->header('X-Callyzer-Signature')
                ?? $request->query('secret')
                ?? $request->input('secret');

            if ($incomingSecret !== $expectedSecret) {
                Log::warning('Callyzer webhook: invalid secret', [
                    'ip' => $request->ip(),
                    'expected' => $expectedSecret,
                    'received' => $incomingSecret,
                    'all_headers' => $request->headers->all()
                ]);
                return response()->json(['success' => false, 'message' => 'Unauthorized'], 401);
            }
        }

        $employees = $request->json()->all();

        if (!is_array($employees) || empty($employees)) {
            return response()->json(['success' => false, 'message' => 'Empty or invalid payload'], 422);
        }

        $logged  = 0;
        $skipped = 0;
        $errors  = [];

        foreach ($employees as $employee) {
            $empNumber = $this->normalizePhone((string) ($employee['emp_number'] ?? ''));
            $empName   = $employee['emp_name'] ?? 'Unknown';
            $callLogs  = $employee['call_logs'] ?? [];

            if (!$empNumber) {
                $skipped++;
                $errors[] = "Employee with no emp_number skipped ({$empName})";
                continue;
            }

            $agentUser = $this->findEmployee($empNumber);

            // Employee not registered in the system — skip all their call logs
            if (!$agentUser) {
                $count = count($callLogs);
                $skipped += $count;
                $errors[] = "Employee {$empNumber} ({$empName}) not in user table — {$count} call(s) skipped";
                continue;
            }

            $adminId = $agentUser->admin_id ?? $agentUser->id;
            \App\TransactionLog\TxLog::company($adminId);   // shown on the Transaction logs page

            foreach ($callLogs as $log) {
                $result = $this->processCallLog($log, $empNumber, $agentUser, $adminId);
                if ($result === true) {
                    $logged++;
                } else {
                    $skipped++;
                    $errors[] = $result;
                }
            }
        }

        Log::info('Callyzer webhook processed', [
            'logged'  => $logged,
            'skipped' => $skipped,
            'errors'  => $errors,
        ]);

        return response()->json([
            'success'       => true,
            'calls_logged'  => $logged,
            'calls_skipped' => $skipped,
            'errors'        => $errors,
        ], 201);
    }

    private function processCallLog(array $log, string $agentNumber, ?User $agentUser, ?int $adminId): bool|string
    {
        $callType     = strtolower(trim($log['call_type'] ?? ''));
        $duration     = (int) ($log['duration'] ?? 0);
        $callDate     = ($log['call_date'] ?? '') . ' ' . ($log['call_time'] ?? '00:00:00');
        $clientNumber = $this->normalizePhone((string) ($log['client_number'] ?? ''));
        $clientName   = trim($log['client_name'] ?? '');
        $recordingUrl = $log['call_recording_url'] ?? null;
        $externalId   = $log['id'] ?? null;

        if (!$clientNumber) {
            return "Call log skipped: missing client_number (agent: {$agentNumber})";
        }

        // Skip duplicate entries already stored for this callyzer call id
        if ($externalId && LeadHistory::whereRaw("JSON_UNQUOTE(JSON_EXTRACT(meta, '$.callyzer_id')) = ?", [$externalId])->exists()) {
            return "Duplicate: callyzer_id {$externalId} already logged";
        }

        $isAnswered = $duration > 0;

        // Check if phone number exists in contact_company_phones table
        $phoneRecord = ContactCompanyPhone::where('phone', 'LIKE', '%' . $clientNumber)
            ->whereNull('company_id')
            ->whereHas('contact', fn($q) => $adminId ? $q->where('admin_id', $adminId) : $q)
            ->first();

        $contact = $phoneRecord?->contact;

        // Phone not found — auto-create contact with Unknown name and phone number (works for both incoming and outgoing)
        if (!$contact && $adminId) {
            $contact = $this->createUnknownContact($clientNumber, $clientName, $adminId, $agentUser, $callType);
        }

        if (!$contact) {
            return "No contact found for client_number {$clientNumber} (Skipped: No workspace context)";
        }

        // Find most recent active lead or create one in employee's pipeline
        $lead = Lead::where('contact_id', $contact->id)
            ->where('admin_id', $adminId)
            ->whereNull('deleted_at')
            ->orderByDesc('updated_at')
            ->first();

        if (!$lead) {
            $lead = $this->createLeadForContact($contact, $adminId, $agentUser);
        }

        [$action, $description] = $this->resolveActionAndDescription($callType, $isAnswered, $duration);

        $meta = [
            'call_type'       => $callType,
            'direction'       => $callType,
            'call_duration'   => $duration,
            'agent_number'    => $agentNumber,
            'customer_number' => $clientNumber,
            'timestamp'       => trim($callDate),
        ];
        if ($recordingUrl) {
            $meta['recording_url'] = $recordingUrl;
        }
        if ($externalId) {
            $meta['callyzer_id'] = $externalId;
        }

        LeadHistory::create([
            'lead_id'     => $lead->id,
            'user_id'     => $agentUser?->id,
            'action'      => $action,
            'description' => $description,
            'meta'        => $meta,
        ]);

        return true;
    }

    private function createUnknownContact(string $phone, string $clientName, int $adminId, ?User $agentUser, string $callType = ''): Contact
    {
        $name = ($clientName && strtolower($clientName) !== 'unknown') ? $clientName : 'Unknown';

        $contact = Contact::create([
            'name'       => $name,
            'admin_id'   => $adminId,
            'created_by' => $agentUser?->id ?? $adminId,
        ]);

        ContactCompanyPhone::create([
            'phone'      => $phone,
            'contact_id' => $contact->id,
            'type'       => 'Personal',
        ]);

        Log::info('Callyzer: auto-created contact for unknown number', [
            'contact_id' => $contact->id,
            'phone'      => $phone,
            'name'       => $name,
            'call_type'  => $callType ?: 'unknown',
        ]);

        return $contact;
    }

    private function createLeadForContact(Contact $contact, int $adminId, ?User $agentUser): Lead
    {
        // Use pipeline where employee is a responsible; fall back to first workspace pipeline
        $pipeline = null;
        if ($agentUser) {
            $pipeline = Pipeline::where('admin_id', $adminId)
                ->whereHas('responsibles', fn($q) => $q->where('responsible_id', $agentUser->id))
                ->orderBy('id')
                ->first();
        }
        if (!$pipeline) {
            $pipeline = Pipeline::where('admin_id', $adminId)->orderBy('id')->first();
        }

        $stage = $pipeline
            ? PiplelineStages::where('pipeline_id', $pipeline->id)->orderBy('position')->first()
            : null;
        //PiplelineStages::where('pipeline_id', $pipeline->id)->orderBy('position')->skip(1)->first()
        // The number may already be a lead (on another contact record): use that one.
        [$lead, $created] = \App\Services\LeadDuplicateGuard::createOrExisting([
            'contact_id'  => $contact->id,
            'title'       => $contact->name,
            'pipeline_id' => $pipeline?->id,
            'stage_id'    => $stage?->id,
            'assigned_to' => $agentUser?->id,
            'admin_id'    => $adminId,
            'status'      => 'open',
        ]);
        if (!$created) {
            return $lead;
        }

        Log::info('Callyzer: auto-created lead', [
            'lead_id'     => $lead->id,
            'contact_id'  => $contact->id,
            'pipeline_id' => $pipeline?->id,
            'stage_id'    => $stage?->id,
            'assigned_to' => $agentUser?->id,
        ]);

        return $lead;
    }

    private function resolveActionAndDescription(string $callType, bool $isAnswered, int $durationSeconds): array
    {
        $durationStr = $this->formatDuration($durationSeconds);

        if ($callType === 'outgoing') {
            if ($isAnswered) {
                return ['call_answered', "Outgoing call: Answered (Duration: {$durationStr})"];
            }
            return ['call_missed', 'Outgoing call: Missed/No Answer'];
        }

        if ($callType === 'incoming') {
            if ($isAnswered) {
                return ['call_answered', "Incoming call: Answered (Duration: {$durationStr})"];
            }
            return ['incoming_missed', 'Incoming call: Missed by Employee'];
        }

        if ($callType === 'missed') {
            return ['incoming_missed', 'Incoming call: Missed'];
        }

        if ($callType === 'rejected') {
            return ['incoming_missed', 'Incoming call: Rejected'];
        }

        // Fallback for any unknown type — treat as incoming
        if ($isAnswered) {
            return ['call_answered', "Call: Answered (Duration: {$durationStr})"];
        }

        return ['incoming_missed', 'Call: Not Answered'];
    }

    private function findEmployee(string $normalizedPhone): ?User
    {
        return User::where('phone', 'LIKE', '%' . $normalizedPhone)
                ->whereNotNull('admin_id')
                ->first()
            ?? User::where('phone', 'LIKE', '%' . $normalizedPhone)->first();
    }

    private function normalizePhone(string $phone): string
    {
        $digits = preg_replace('/\D/', '', $phone);
        return strlen($digits) > 10 ? substr($digits, -10) : $digits;
    }

    private function formatDuration(int $seconds): string
    {
        return sprintf('%02d:%02d', intdiv($seconds, 60), $seconds % 60);
    }
}
