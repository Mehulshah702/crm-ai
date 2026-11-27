<?php

namespace App\BulkGate\Changes;

use App\BulkGate\Flags;
use App\Models\Contact;
use App\Models\Followup;
use App\Models\Lead;
use App\Models\LeadHistory;
use App\Models\Notes;
use App\WaLite\Models\WaLiteMessage;

/**
 * Feeds the change log from the models. These observers sit next to the legacy
 * *WebhookObserver classes and do not touch them: v1 webhooks are unchanged.
 *
 * They run in the model's "created / updated / deleted" events (not after commit),
 * while the model still remembers its old values; ChangeLog writes in the same
 * transaction. When the change log is off they return before doing any work.
 */
class Observers
{
    /** Columns whose change alone is not a change worth reporting. */
    public const NOISE = ['updated_at', 'created_at', 'last_activity_at', 'ai_changed_at'];

    public static function register(): void
    {
        Lead::observe(LeadChanges::class);
        Contact::observe(ContactChanges::class);
        Notes::observe(NoteChanges::class);
        Followup::observe(FollowupChanges::class);
        LeadHistory::observe(CallChanges::class);
        WaLiteMessage::observe(WaLiteChanges::class);
    }

    /** Company of a lead, including deleted and Data Source leads. */
    public static function leadCompany(?int $leadId): int
    {
        return $leadId ? (int) Lead::withoutGlobalScopes()->whereKey($leadId)->value('admin_id') : 0;
    }

    public static function contactCompany(?int $contactId): int
    {
        return $contactId ? (int) Contact::withoutGlobalScopes()->whereKey($contactId)->value('admin_id') : 0;
    }

    /** Cheapest possible "is anything on at all" check, before any query. */
    public static function off(): bool
    {
        return ! Flags::global('change_log');
    }

    /** Changed columns, without the noise ones. */
    public static function changedFields($model): array
    {
        return array_values(array_diff(array_keys($model->getChanges()), self::NOISE));
    }
}
