<?php

namespace App\CallFollowups\Http;

use App\CallFollowups\Telecaller\Client;
use App\Http\Controllers\Controller;
use App\Models\Followup;
use App\Models\Lead;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Str;

/**
 * The Call button on a follow-up: asks Telecaller to start the call from the signed-in person's own phone.
 * Anyone who can see the lead may use it; the phone is matched through the user's phone number in Telecaller.
 */
class DialController extends Controller
{
    public function dial(Followup $followup): JsonResponse
    {
        $user = auth()->user();
        $adminId = (int) ($user->admin_id ?? $user->id);

        $lead = Lead::withoutGlobalScope(Lead::DATASOURCE_SCOPE)->visibleTo($user)->with('contact')->find($followup->lead_id);
        if (! $lead || (int) $lead->admin_id !== $adminId) {
            return response()->json(['success' => false, 'message' => 'You cannot see this lead.'], 403);
        }
        if (! in_array($followup->status, Followup::OPEN, true)) {
            return response()->json(['success' => false, 'message' => 'This follow-up is already closed.'], 422);
        }
        if (! Client::configured()) {
            return response()->json(['success' => false, 'message' => 'Telecaller is not connected. Set TELECALLER_API_URL and TELECALLER_API_TOKEN.'], 422);
        }
        if (! trim((string) $user->phone)) {
            return response()->json(['success' => false, 'message' => 'Add your phone number to your profile first: Telecaller finds your phone by it.'], 422);
        }
        $number = $lead->contact?->phones()->value('phone');
        if (! $number) {
            return response()->json(['success' => false, 'message' => 'This lead has no phone number.'], 422);
        }

        // A call follow-up starts a call on the person's phone; a WhatsApp one opens the chat there, message filled in.
        $whatsapp = $followup->type === 'whatsapp';
        $body = json_encode([
            'event_id' => (string) Str::uuid(),
            'sent_at' => now()->toIso8601String(),
            'company' => ['setucrm_admin_email' => \App\Models\User::whereKey($adminId)->value('email')],
            'user' => ['id' => (int) $user->id, 'name' => $user->name, 'phone' => $user->phone],
            'follow_up' => ['id' => (int) $followup->id],
            'channel' => $whatsapp ? 'whatsapp' : 'call',
            'message' => $whatsapp ? $followup->whatsappMessage() : null,
            'number' => $number,
            'name' => $lead->contact?->name ?: $lead->title,
        ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);

        $r = app(Client::class)->post('/api/v1/crm/dial', $body, 15);
        if (! $r['ok']) {
            return response()->json(['success' => false, 'message' => $this->explain($r)], 422);
        }
        $target = $r['json']['target'] ?? [];
        $device = $target['device'] ?? 'your phone';
        $stale = isset($target['online']) && $target['online'] === false;

        return response()->json([
            'success' => true,
            'message' => $stale
                ? "Sent to {$device}, but it has not been online lately. Open the Telecaller app on it."
                : "Sent to {$device}. ".($whatsapp ? 'WhatsApp will open' : 'It will dial')." in a moment.",
            'request_id' => $r['json']['request_id'] ?? null,
        ]);
    }

    private function explain(array $r): string
    {
        $code = $r['json']['error'] ?? null;

        return match ($code) {
            'company_not_found' => 'Telecaller has no company with this SetuCRM admin email.',
            'user_not_found' => 'Telecaller has no representative or manager with your phone number.',
            'no_device' => 'Your Telecaller app has not signed in on a phone yet.',
            'no_number' => 'There is no number to call.',
            default => $r['error'],
        };
    }
}
