<?php

namespace App\Http\Controllers\Api;

use App\Events\ContactDatasourceStageChanged;
use App\Http\Controllers\Controller;
use App\Models\Contact;
use App\Models\DataSourceStage;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Validator;

class WebhookController extends Controller
{
    public function receive(Request $request, $secret)
    {
        // 1. Identify the stage by the URL secret
        $stage = DataSourceStage::where('connection_type', 'webhook')
            ->where('webhook_url', 'LIKE', '%' . $secret . '%')
            ->first();

        if (!$stage) {
            // Try identifying by secret column directly if it's stored that way
            $stage = DataSourceStage::where('connection_type', 'webhook')
                ->where('webhook_secret', $secret)
                ->first();
        }

        if (!$stage) {
            return response()->json(['success' => false, 'message' => 'Invalid webhook endpoint'], 404);
        }

        // 2. Validate X-Webhook-Secret if provided in headers (optional layer of security)
        $headerSecret = $request->header('X-Webhook-Secret');
        if ($stage->webhook_secret && $headerSecret && $headerSecret !== $stage->webhook_secret) {
            return response()->json(['success' => false, 'message' => 'Unauthorized secret'], 401);
        }

        // 3. (Optional) Basic verification of payload structure can go here
        // But since mapping is dynamic, we process what we have.

        try {
            // 4. Create Contact
            $adminId = $stage->pipeline->admin_id;
            \App\TransactionLog\TxLog::company($adminId ? (int) $adminId : null);   // shown on the Transaction logs page

            if (!$adminId) {
                Log::error('Webhook Import Error: Pipeline ' . $stage->pipeline->id . ' has no admin_id');
                return response()->json(['success' => false, 'message' => 'Pipeline configuration error'], 500);
            }

            $mapping = $stage->webhook_column_mapping;
            if (empty($mapping)) {
                $mapping = [
                    'name'        => 'full_name',
                    'email'       => 'email',
                    'phone'       => 'phone',
                    'pan_no'      => 'pan_no',
                    'adhaar_no'   => 'adhaar_no',
                    'address'     => 'address',
                    'city'        => 'city',
                    'taluka'      => 'taluka',
                    'district'    => 'district',
                    'state'       => 'state',
                    'country'     => 'country',
                    'zip_code'    => 'zip_code',
                    'destination' => 'destination',
                ];
            }

            $data = [
                'datasource_stage_id' => $stage->id,
                'admin_id'            => $adminId,
                'created_by'          => $adminId,
                'source_id'           => $stage->source_id,
            ];

            // Direct string fields from Contact model
            $directFields = [
                'pan_no', 'adhaar_no', 'address', 'city', 'taluka', 'district', 'state', 'country', 'zip_code', 'destination'
            ];

            // Map fields based on configured mapping
            $name  = isset($mapping['name'])  ? ($request->input($mapping['name'])  ?? 'Unknown') : 'Unknown';
            $email = isset($mapping['email']) ? ($request->input($mapping['email']) ?? null)      : null;
            $phone = isset($mapping['phone']) ? ($request->input($mapping['phone']) ?? null)      : null;

            // Collect other mapped data
            $mappedData = [];
            foreach ($directFields as $field) {
                if (isset($mapping[$field])) {
                    $val = $request->input($mapping[$field]);
                    if ($val !== null && $val !== '') $mappedData[$field] = $val;
                }
            }

            if ($name === 'Unknown' && empty($email) && empty($phone) && empty($mappedData)) {
                return response()->json(['success' => false, 'message' => 'Insufficient data'], 422);
            }

            if (filter_var($name, FILTER_VALIDATE_EMAIL) && empty($email)) {
                $email = $name;
                $name = explode('@', $name)[0];
            }

            // Handle meta_detail: extract a JSON field from the payload if configured
            $metaDetail = null;
            if (!empty($stage->meta_detail_key)) {
                $rawMeta = $request->input($stage->meta_detail_key);
                if ($rawMeta !== null) {
                    if (is_array($rawMeta)) {
                        $metaDetail = $rawMeta;
                    } elseif (is_string($rawMeta)) {
                        $decoded = json_decode($rawMeta, true);
                        $metaDetail = (json_last_error() === JSON_ERROR_NONE && is_array($decoded))
                            ? $decoded
                            : ['value' => $rawMeta];
                    }
                }
            }

            // Already waiting in this Data Source (same mobile number / email,
            // not a lead yet), in this stage or another one (Login Form →
            // Abandoned Cart …)? That card moves here, to the top, instead of
            // a second "… duplicate" contact being created.
            if ($waiting = \App\Services\DataSourceIntake::findWaitingInStage($stage, (int) $adminId, $email, $phone)) {
                $fromStageId = (int) $waiting->datasource_stage_id;
                \App\Services\DataSourceIntake::refresh($waiting, $mappedData, $email, $phone, $metaDetail, $stage);

                $lead = null;
                if ($fromStageId !== (int) $stage->id) {
                    try {
                        $lead = \App\Services\DataSourceLeads::sendToConnectedStage($waiting->fresh(), $stage, 'Webhook');
                    } catch (\Throwable $e) {
                        Log::error('Webhook Import: could not send contact ' . $waiting->id . ' to its connected pipeline stage: ' . $e->getMessage());
                    }
                }

                return response()->json([
                    'success'    => true,
                    'message'    => $fromStageId === (int) $stage->id
                        ? 'Contact already in this stage; moved to the top'
                        : 'Contact already in this Data Source; moved to this stage',
                    'contact_id' => $waiting->id,
                    'existing'   => true,
                    'lead_id'    => $lead?->id,
                ], 200);
            }

            // Already a lead in a sales pipeline? The submission goes on that
            // lead's timeline instead of a "… duplicate" Data Source card.
            if ($existingLead = \App\Services\DataSourceIntake::findPipelineLead((int) $adminId, $email, $phone)) {
                \App\Services\DataSourceIntake::logOnLead($existingLead, $stage, 'Webhook', $name, $email, $phone, $mappedData, $metaDetail);

                return response()->json([
                    'success'       => true,
                    'message'       => 'Already a lead; added to its timeline',
                    'lead_id'       => $existingLead->id,
                    'existing_lead' => true,
                ], 200);
            }

            // Duplicate Detection
            $isDuplicate = false;
            if ($email) {
                $exists = \App\Models\ContactCompanyEmail::where('email', $email)
                    ->whereNotNull('contact_id')
                    ->whereNull('company_id')
                    ->whereHas('contact', function($q) use ($adminId) {
                        $q->where('admin_id', $adminId);
                    })->exists();
                if ($exists) $isDuplicate = true;
            }
            if (!$isDuplicate && $phone) {
                $exists = \App\Models\ContactCompanyPhone::where('phone', $phone)
                    ->whereNotNull('contact_id')
                    ->whereNull('company_id')
                    ->whereHas('contact', function($q) use ($adminId) {
                        $q->where('admin_id', $adminId);
                    })->exists();
                if ($exists) $isDuplicate = true;
            }

            if ($isDuplicate) {
                $name .= ' duplicate';
            }

            $data['name'] = $name;
            $data = array_merge($data, $mappedData);
            if ($metaDetail !== null) {
                $data['meta_detail'] = $metaDetail;
            }

            $contact = Contact::create($data);

            if ($email) {
                $contact->emails()->create(['email' => $email, 'type' => 'Other']);
            }
            if ($phone) {
                $contact->phones()->create(['phone' => $phone, 'type' => 'Other']);
            }

            event(new ContactDatasourceStageChanged($contact));

            // Stage connected to a pipeline stage: the contact becomes a lead there.
            $lead = null;
            try {
                $lead = \App\Services\DataSourceLeads::sendToConnectedStage($contact->fresh(), $stage, 'Webhook');
            } catch (\Throwable $e) {
                Log::error('Webhook Import: could not send contact ' . $contact->id . ' to its connected pipeline stage: ' . $e->getMessage());
            }

            return response()->json([
                'success' => true,
                'message' => 'Contact created successfully via webhook',
                'lead_id' => $lead?->id,
            ], 201);

        } catch (\Exception $e) {
            Log::error('Webhook Import Error: ' . $e->getMessage());
            return response()->json([
                'success' => false,
                'message' => 'Server error during import'
            ], 500);
        }
    }
}
