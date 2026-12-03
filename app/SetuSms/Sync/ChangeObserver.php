<?php

namespace App\SetuSms\Sync;

use App\SetuSms\SetuSms;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;

/**
 * Feeds the change log (ChangeLog) from the model events of leads, contacts, and contact phones and emails. One instance per table.
 * Only a change to a column Setu-SMS copies is logged (Tables::WATCH): a lead whose last_activity_at was touched is not news.
 * A soft delete is an upsert (the row stays, with deleted_at); a real delete is a delete. Everything returns at once while the Setu-SMS link is off.
 */
class ChangeObserver
{
    public function __construct(private string $table)
    {
    }

    public function created(Model $m): void
    {
        $this->log($m, 'upsert');
    }

    public function updated(Model $m): void
    {
        if (SetuSms::enabled() && $m->wasChanged(Tables::WATCH[$this->table])) {
            $this->log($m, 'upsert');
        }
    }

    public function deleted(Model $m): void
    {
        $soft = method_exists($m, 'isForceDeleting') && ! $m->isForceDeleting();
        $this->log($m, $soft ? 'upsert' : 'delete');
    }

    public function restored(Model $m): void
    {
        $this->log($m, 'upsert');
    }

    private function log(Model $m, string $op): void
    {
        if (! SetuSms::enabled()) {
            return;
        }
        $admin = match ($this->table) {
            'leads', 'contacts' => (int) $m->admin_id,
            default => (int) DB::table('contacts')->where('id', $m->contact_id)->value('admin_id'),
        };
        ChangeLog::record($this->table, (int) $m->getKey(), $op, $admin ?: null);
    }
}
