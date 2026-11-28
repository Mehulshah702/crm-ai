<?php

namespace App\Telecaller\Http;

use App\Http\Controllers\Controller;
use App\Telecaller\Models\TelecallerEvent;
use App\Telecaller\Services\Receiver;
use App\Telecaller\Services\Refusal;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * POST /api/v1/telecaller/webhook: one URL for every Telecaller company. Checks the HMAC signature
 * (X-Telecaller-Signature = "sha256=" + HMAC-SHA256("{timestamp}.{raw body}", secret)), files the
 * event once per event_id and answers with the SetuCRM lead it went to.
 *
 * 2xx: filed (or already filed). 401 bad signature, 409 sync paused, 422 unusable: not retried by
 * Telecaller. 5xx: retried.
 */
class WebhookController extends Controller
{
    public function receive(Request $request): JsonResponse
    {
        $secret = (string) config('telecaller.webhook_secret');
        if ($secret === '') {
            return $this->answer(503, false, 'TELECALLER_WEBHOOK_SECRET is not set in SetuCRM\'s .env.');
        }

        $raw = $request->getContent();
        $ts = (int) $request->header('X-Telecaller-Timestamp');
        $expected = 'sha256='.hash_hmac('sha256', $ts.'.'.$raw, $secret);
        $signatureOk = hash_equals($expected, (string) $request->header('X-Telecaller-Signature'));
        \App\TransactionLog\TxLog::signature($signatureOk);   // shown on the Transaction logs page
        if (! $signatureOk) {
            return $this->answer(401, false, 'Bad signature: SETUCRM_WEBHOOK_SECRET in Telecaller must equal TELECALLER_WEBHOOK_SECRET in SetuCRM.');
        }
        if (abs(time() - $ts) > (int) config('telecaller.max_clock_skew', 300)) {
            return $this->answer(401, false, 'The signature is too old (more than 5 minutes). Check both servers\' clocks.');
        }

        $envelope = json_decode($raw, true);
        if (! is_array($envelope) || empty($envelope['event']) || empty($envelope['event_id'])) {
            return $this->answer(422, false, 'The body is not a Telecaller event.');
        }

        $eventId = mb_substr((string) $envelope['event_id'], 0, 100);
        $isPing = $envelope['event'] === 'ping';
        $log = $isPing ? null : TelecallerEvent::firstOrNew(['event_id' => $eventId]);
        if ($log?->exists && $log->status !== TelecallerEvent::FAILED) {
            return $this->answer(200, true, 'Already received.', $log->lead_id);
        }
        $log?->fill([
            'event' => mb_substr((string) $envelope['event'], 0, 40),
            'company_code' => mb_substr((string) ($envelope['company']['code'] ?? ''), 0, 100) ?: null,
            'company_name' => mb_substr((string) ($envelope['company']['name'] ?? ''), 0, 190) ?: null,
            'attempt' => (int) ($envelope['attempt'] ?? 1),
            'changes' => (array) ($envelope['changes'] ?? []),
            'received_at' => now(),
        ]);

        try {
            $result = (new Receiver($envelope))->handle();
        } catch (Refusal $e) {
            $log?->fill(['status' => TelecallerEvent::FAILED, 'message' => mb_substr($e->getMessage(), 0, 500)])->save();

            return $this->answer($e->status, false, $e->getMessage());
        } catch (Throwable $e) {
            Log::error('Telecaller webhook failed', ['event' => $envelope['event'], 'event_id' => $eventId, 'error' => $e->getMessage(), 'at' => $e->getFile().':'.$e->getLine()]);
            $log?->fill(['status' => TelecallerEvent::FAILED, 'message' => mb_substr('Error: '.$e->getMessage(), 0, 500)])->save();

            return $this->answer(500, false, 'SetuCRM could not file this event: '.$e->getMessage());
        }

        $log?->fill([
            'status' => $result['status'], 'message' => mb_substr($result['message'], 0, 500) ?: null,
            'admin_id' => $result['admin_id'], 'lead_id' => $result['lead_id'],
        ])->save();

        \App\TransactionLog\TxLog::company($result['admin_id'] ?? null);
        \App\TransactionLog\TxLog::ref('telecaller_events', $log?->id);
        \App\TransactionLog\TxLog::summary('Telecaller '.$envelope['event'].' → '.$result['status'].($result['lead_id'] ? ' (lead #'.$result['lead_id'].')' : ''));

        return $this->answer(200, true, $result['message'], $result['lead_id'], $result['status']);
    }

    private function answer(int $code, bool $ok, string $message, ?int $leadId = null, ?string $status = null): JsonResponse
    {
        return response()->json(array_filter([
            'success' => $ok,
            'status' => $status,
            'message' => $message,
            'setucrm_lead_id' => $leadId,
        ], fn ($v) => $v !== null), $code);
    }
}
