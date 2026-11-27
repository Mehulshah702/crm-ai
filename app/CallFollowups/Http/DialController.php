<?php

namespace App\CallFollowups\Http;

use App\CallFollowups\Telecaller\Client;
use App\Http\Controllers\Controller;
use App\Models\Followup;
use App\Models\Lead;
use App\Models\User;
use App\SetuPro\Services\Pro;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Collection;
use Illuminate\Support\Str;

/**
 * The Call button on a follow-up: asks Telecaller to start the call on a phone that is signed in to the Telecaller app.
 * Anyone who can see the lead may use it.
 *
 *   - An employee's call starts on their own phone.
 *   - An admin or manager's call starts on an employee's phone: the one the follow-up is for, else the lead's owner,
 *     else another employee, whichever of them has a phone connected right now (Telecaller chooses, in that order).
 *     A company with no employees rings its other managers, and one with nobody else uses the admin's own phone.
 *
 * Telecaller finds each phone by the person's phone number (see docs/call-followups.md).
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
        [$callers, $viaEmployee, $problem] = $this->callers($user, $adminId, $followup, $lead);
        if ($problem) {
            return response()->json(['success' => false, 'message' => $problem], 422);
        }
        $number = $lead->contact?->phones()->value('phone');
        if (! $number) {
            return response()->json(['success' => false, 'message' => 'This lead has no phone number.'], 422);
        }

        // A call follow-up starts a call on the phone; a WhatsApp one opens the chat there, message filled in.
        $whatsapp = $followup->type === 'whatsapp';
        $body = json_encode([
            'event_id' => (string) Str::uuid(),
            'sent_at' => now()->toIso8601String(),
            'company' => ['setucrm_admin_email' => User::whereKey($adminId)->value('email')],
            // Who asked (shown on the phone as "Requested by"); the phone that rings is the first connected one of `candidates`.
            'user' => ['id' => (int) $user->id, 'name' => $user->name, 'phone' => $user->phone],
            'candidates' => $callers->map(fn (User $c) => ['id' => (int) $c->id, 'name' => $c->name, 'phone' => $c->phone])->values()->all(),
            'follow_up' => ['id' => (int) $followup->id],
            'channel' => $whatsapp ? 'whatsapp' : 'call',
            'message' => $whatsapp ? $followup->whatsappMessage() : null,
            'number' => $number,
            'name' => $lead->contact?->name ?: $lead->title,
        ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);

        $r = app(Client::class)->post('/api/v1/crm/dial', $body, 15);
        if (! $r['ok']) {
            return response()->json(['success' => false, 'message' => $this->explain($r, $callers, $viaEmployee)], 422);
        }
        $target = $r['json']['target'] ?? [];
        $device = $target['device'] ?? 'the phone';
        // For an employee it is their own phone ("Sent to Redmi 9A"); for an admin, whose it is matters ("Sent to Nikul's Redmi 9A").
        $whose = $viaEmployee && ! empty($target['agent']) ? $target['agent']."'s " : '';
        $stale = isset($target['online']) && $target['online'] === false;

        return response()->json([
            'success' => true,
            'message' => $stale
                ? "Sent to {$whose}{$device}, but it has not been online lately. ".($viaEmployee && ! empty($target['agent']) ? "Ask {$target['agent']} to open" : 'Open').' the Telecaller app on it.'
                : "Sent to {$whose}{$device}. ".($whatsapp ? 'WhatsApp will open' : 'It will dial')." in a moment.",
            'request_id' => $r['json']['request_id'] ?? null,
            'agent' => $target['agent'] ?? null,
        ]);
    }

    /**
     * Whose phones may take this call, best first.
     *
     * @return array{0: Collection<int, User>, 1: bool, 2: ?string} the people, whether they are employees asked on
     *         an admin's behalf (not the person clicking), and why there is nobody (a sentence for the person clicking)
     */
    private function callers(User $user, int $adminId, Followup $followup, Lead $lead): array
    {
        $ownPhone = (bool) trim((string) $user->phone);
        $noPhone = 'Add your phone number to your profile first: Telecaller finds your phone by it.';

        // An employee: their own phone.
        if (! Pro::isManager($user)) {
            return $ownPhone ? [collect([$user]), false, null] : [collect(), false, $noPhone];
        }

        // An admin or manager: an employee's phone. The people of the company other than the asker (and the owner, whose
        // admin_id is empty); the employees among them, and only when there are none, the other managers (a company
        // whose callers all hold the Manager role still has a phone to ring).
        $others = User::where('admin_id', $adminId)->where('id', '!=', $user->id)
            ->where(fn ($q) => $q->whereNull('is_super_admin')->orWhere('is_super_admin', false))
            ->with('roles')->orderBy('id')->get();
        $employees = $others->reject(fn (User $u) => Pro::isManager($u))->keyBy('id');
        if ($employees->isEmpty()) {
            $employees = $others->keyBy('id');
        }
        if ($employees->isEmpty()) {
            // Nobody else to call for them: a company of one calls from its own phone.
            return $ownPhone ? [collect([$user]), false, null] : [collect(), false, $noPhone];
        }

        $first = array_filter([(int) $followup->assigned_to, (int) $lead->assigned_to]);
        $ordered = collect($first)->merge($employees->keys())->unique()->filter(fn ($id) => $employees->has($id))
            ->map(fn ($id) => $employees[$id])->values();
        $withPhone = $ordered->filter(fn (User $u) => trim((string) $u->phone) !== '')->values();
        if ($withPhone->isEmpty()) {
            return [collect(), true, 'None of your employees has a phone number on their profile, and Telecaller finds the phone by it. Add one under Users → Edit ('
                .$this->names($ordered).').'];
        }

        return [$withPhone, true, null];
    }

    /** "Nikul", "Nikul and Asha", "Nikul, Asha and 2 more". */
    private function names(Collection $people): string
    {
        $names = $people->pluck('name')->values();

        return match (true) {
            $names->count() <= 1 => (string) $names->first(),
            $names->count() === 2 => $names[0].' and '.$names[1],
            $names->count() === 3 => $names[0].', '.$names[1].' and '.$names[2],
            default => $names[0].', '.$names[1].' and '.($names->count() - 2).' more',
        };
    }

    private function explain(array $r, Collection $callers, bool $viaEmployee): string
    {
        $code = $r['json']['error'] ?? null;
        $who = $this->names($callers);

        return match ($code) {
            'company_not_found' => 'Telecaller has no company with this SetuCRM admin email.',
            'user_not_found' => $viaEmployee
                ? "Telecaller has no representative or manager with the phone number of {$who}. Add them under People in Telecaller, with the same phone number as in SetuCRM."
                : 'Telecaller has no representative or manager with your phone number.',
            'no_device' => $viaEmployee
                ? "The Telecaller app has not signed in on a phone for {$who}. They need to sign in to the app on their phone."
                : 'Your Telecaller app has not signed in on a phone yet.',
            'no_number' => 'There is no number to call.',
            'rate_limited' => 'That phone was just asked many times. Wait a minute and try again.',
            default => $r['error'],
        };
    }
}
