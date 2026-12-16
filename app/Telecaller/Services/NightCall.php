<?php

namespace App\Telecaller\Services;

use App\Models\Followup;
use App\Models\Lead;
use App\Models\LeadHistory;
use App\Models\Notes;
use App\Models\Tag;
use App\Models\User;
use App\Support\AiContext;
use App\Telecaller\Models\TelecallerLink;
use App\Telecaller\Models\TelecallerSetting;
use Carbon\Carbon;

/**
 * A call a Telecaller phone answered by itself at night (a recorded greeting, then the caller spoke; the call's
 * `answered_by` is "ai"). The Receiver has already put the call card on the lead; this adds what the team needs
 * in the morning: the "Night AI" tag, one note with what the caller said, and one first-priority call follow-up
 * for the morning. Everything is keyed by the Telecaller call id, so the same call sent again (the recording read
 * a minute later, the event retried) updates the same note and follow-up instead of adding new ones.
 */
class NightCall
{
    public const TAG = 'Night AI';

    private const NOTE_LINK = 'night_note';
    private const FOLLOWUP_LINK = 'night_followup';

    public function __construct(private readonly User $admin) {}

    /**
     * @param  array  $c  the call as Telecaller sent it (data.call)
     * @return list<string> what was done, for the event log
     */
    public function file(array $c, Lead $lead, ?User $agent, Carbon $startedAt): array
    {
        $night = is_array($c['night_ai'] ?? null) ? $c['night_ai'] : [];
        $message = is_array($night['message'] ?? null) ? $night['message'] : null;   // null = the recording is not read yet
        $done = [];

        $this->tag($lead);
        $this->details($lead, $message);
        $done[] = $this->note($c, $lead, $agent, $night, $message);
        $done[] = $this->followUp($c, $lead, $agent, $startedAt, $night, $message);

        return array_values(array_filter($done));
    }

    // ------------------------------------------------------------------------------------------ pieces

    private function tag(Lead $lead): void
    {
        $tag = Tag::firstOrCreate(
            ['admin_id' => $this->admin->id, 'name' => self::TAG],
            ['color' => '#4f46e5', 'created_by' => $this->admin->id],
        );
        $lead->tags()->syncWithoutDetaching([$tag->id]);
    }

    /** A lead that is only a number gets the name and town the caller said. A name somebody chose is never replaced. */
    private function details(Lead $lead, ?array $message): void
    {
        if (! $message || empty($message['message_captured'])) {
            return;
        }
        $contact = $lead->contact;
        $name = $this->clean($message['caller_name'] ?? null);
        if ($contact && $name && self::isPlaceholder($contact->name)) {
            $contact->update(['name' => mb_substr($name, 0, 250)]);
        }
        if ($name && self::isPlaceholder($lead->title)) {
            $lead->update(['title' => mb_substr($name, 0, 250)]);
        }
        if ($contact && ($town = $this->clean($message['town'] ?? null)) && self::blank($contact->city)) {
            $contact->update(['city' => mb_substr($town, 0, 120)]);
        }
    }

    private function note(array $c, Lead $lead, ?User $agent, array $night, ?array $message): ?string
    {
        $body = self::noteText($night, $message);
        $link = TelecallerLink::lookup(self::NOTE_LINK, $c['id']);
        $note = $link?->note_id ? Notes::find($link->note_id) : null;

        if ($note) {
            if ($note->note === $body) {
                return null;
            }
            $note->update(['note' => $body]);
            LeadHistory::where('lead_id', $note->lead_id)->where('action', 'note_added')->where('meta->note_id', $note->id)->update(['description' => $body]);

            return 'Night AI note updated on lead #'.$lead->id.'.';
        }

        $note = Notes::create(['lead_id' => $lead->id, 'pipeline_id' => $lead->pipeline_id, 'created_by' => $agent?->id, 'note' => $body]);
        LeadHistory::create(['lead_id' => $lead->id, 'user_id' => null, 'action' => 'note_added', 'description' => $body, 'meta' => ['note_id' => $note->id, 'source' => 'telecaller_night_ai']]);
        $this->link(self::NOTE_LINK, $c['id'], $lead, ['note_id' => $note->id]);

        return 'Night AI note added to lead #'.$lead->id.'.';
    }

    private function followUp(array $c, Lead $lead, ?User $agent, Carbon $startedAt, array $night, ?array $message): ?string
    {
        // The morning time saved on SetuCRM's Night AI settings wins; before they were ever saved, the one Telecaller sent with the call.
        $saved = TelecallerSetting::where('admin_id', $this->admin->id)->first()?->night_settings['followup_time'] ?? null;
        $due = self::dueAt($startedAt, (string) ($saved ?: ($night['followup_time'] ?? '09:00')));
        $title = self::followUpTitle($lead, $c, $message);
        $description = self::followUpText($night, $message);

        $link = TelecallerLink::lookup(self::FOLLOWUP_LINK, $c['id']);
        $followup = $link?->followup_id ? Followup::find($link->followup_id) : null;

        // The same person calling twice in one night gets one follow-up, not two.
        $followup ??= Followup::where('lead_id', $lead->id)->where('source', Followup::SOURCE_NIGHT)->whereIn('status', Followup::OPEN)
            ->whereDate('followup_date', $due->toDateString())->orderBy('id')->first();

        if ($followup) {
            // Someone already dealt with it, or cancelled it: never bring it back.
            if (! in_array($followup->status, Followup::OPEN, true)) {
                return null;
            }
            if ($followup->description === $description && $followup->title === $title) {
                $this->link(self::FOLLOWUP_LINK, $c['id'], $lead, ['followup_id' => $followup->id]);

                return null;
            }
            AiContext::run(fn () => $followup->update(['title' => $title, 'description' => $description]));
            $this->link(self::FOLLOWUP_LINK, $c['id'], $lead, ['followup_id' => $followup->id]);

            return 'Night AI follow-up #'.$followup->id.' updated.';
        }

        $followup = AiContext::run(fn () => Followup::create([
            'lead_id' => $lead->id, 'stage_id' => $lead->stage_id, 'type' => 'call', 'followup_date' => $due,
            'title' => $title, 'description' => $description, 'priority' => 'urgent_high',
            'status' => $due->isToday() ? 'in_progress' : 'pending',
            'is_manual' => false, 'source' => Followup::SOURCE_NIGHT,
            'assigned_to' => $lead->assigned_to, 'created_by' => $agent?->id ?? $this->admin->id,
        ]));
        $this->link(self::FOLLOWUP_LINK, $c['id'], $lead, ['followup_id' => $followup->id]);

        return 'Night AI follow-up #'.$followup->id.' booked for '.$due->format('d M, h:i A').'.';
    }

    // -------------------------------------------------------------------------------- wording and timing

    /** First thing in the morning after the call: 8 pm → tomorrow 09:00; 3 am → today 09:00. */
    public static function dueAt(Carbon $startedAt, string $time = '09:00'): Carbon
    {
        $time = preg_match('/^([01]\d|2[0-3]):[0-5]\d$/', $time) ? $time : '09:00';
        $due = $startedAt->copy()->setTimeFromTimeString($time)->setSecond(0);
        if ($due->lte($startedAt)) {
            $due->addDay();
        }

        return $due;
    }

    /** The lead note: what the caller said, or why there is nothing yet. */
    public static function noteText(array $night, ?array $message): string
    {
        $head = 'Night AI call. This phone answered the call itself with the recorded greeting.';

        if ($message === null) {
            return ($night['has_recording'] ?? false)
                ? $head."\nThe recording is being read; what the caller said will appear here."
                : $head."\nNo recording of the call was found, so there is no message. Call this number back first thing in the morning.";
        }
        if (empty($message['message_captured'])) {
            return $head."\nThe caller did not leave a message. Call this number back first thing in the morning.";
        }

        $lines = array_filter([
            self::field('Name', $message['caller_name'] ?? null),
            self::field('Town', $message['town'] ?? null),
            self::field('Needs', $message['need'] ?? null),
            self::field('Product', $message['product'] ?? null),
            self::field('Quantity', $message['quantity'] ?? null),
            self::field('Best time to call', $message['best_time'] ?? null),
            self::field('Number said aloud', $message['caller_phone'] ?? null),
            ($message['urgency'] ?? 'normal') === 'high' ? 'Urgent: the caller said it is urgent.' : null,
            self::field('Language', $message['language'] ?? null),
        ]);
        $summary = trim((string) ($message['summary'] ?? ''));

        return $head."\n".implode("\n", $lines).($summary !== '' ? "\n\nIn short: ".$summary : '');
    }

    public static function followUpTitle(Lead $lead, array $c, ?array $message): string
    {
        $who = trim((string) ($message['caller_name'] ?? ''));
        $who = $who !== '' ? $who : ((self::isPlaceholder($lead->title) ? null : $lead->title) ?: ($c['customer']['number'] ?? 'the caller'));

        return mb_substr('Call back '.$who.' (night call)', 0, 250);
    }

    public static function followUpText(array $night, ?array $message): string
    {
        if ($message === null || empty($message['message_captured'])) {
            return 'The caller reached the Night AI greeting at night'.($message === null ? '.' : ' but left no message.').' Call back first thing in the morning.';
        }
        $bits = array_filter([
            $message['summary'] ?? null,
            ! empty($message['best_time']) ? 'Best time to call: '.$message['best_time'].'.' : null,
            ($message['urgency'] ?? 'normal') === 'high' ? 'URGENT.' : null,
        ]);

        return trim(implode(' ', $bits)) ?: 'The caller left a message at night. Call back first thing in the morning.';
    }

    // ------------------------------------------------------------------------------------------ helpers

    private function link(string $kind, $externalId, Lead $lead, array $extra): void
    {
        TelecallerLink::updateOrCreate(['kind' => $kind, 'external_id' => (int) $externalId], ['admin_id' => $this->admin->id, 'lead_id' => $lead->id] + $extra);
    }

    private static function field(string $label, mixed $value): ?string
    {
        $value = trim((string) $value);

        return $value === '' ? null : "{$label}: {$value}";
    }

    private function clean(mixed $value): ?string
    {
        $value = trim((string) $value);

        return $value === '' ? null : $value;
    }

    private static function blank(?string $value): bool
    {
        return trim((string) $value) === '';
    }

    /** "Unknown", an empty name or just a phone number: a name nobody chose. */
    private static function isPlaceholder(?string $name): bool
    {
        $name = trim((string) $name);

        return $name === '' || strtolower($name) === 'unknown' || preg_match('/^[\d\s+()\-.]+$/', $name) === 1;
    }
}
