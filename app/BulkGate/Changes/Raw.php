<?php

namespace App\BulkGate\Changes;

use App\Models\Contact;
use App\Models\Followup;
use App\Models\Lead;
use App\Models\Notes;
use Closure;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;

/**
 * Change log for the places that write leads, contacts, notes or follow-ups with the
 * query builder or a mass update, so no model event fires.
 *
 *   Raw::update(Lead::class, [$id], fn () => DB::table('leads')->where('id', $id)->update([...]));
 *   Raw::created(Lead::class, $leadId);   // right after an insertGetId
 *
 * update() reads the rows before and after the write and hands each changed row to the
 * same observer the model would have used, so a raw stage move gives exactly the events
 * an Eloquent one does. While the change log is switched off it only runs $write.
 */
class Raw
{
    private const OBSERVERS = [
        Lead::class => LeadChanges::class,
        Contact::class => ContactChanges::class,
        Notes::class => NoteChanges::class,
        Followup::class => FollowupChanges::class,
    ];

    /**
     * Run a raw / mass write to rows $ids of $model and log what it changed.
     *
     * @param  class-string<Model>  $model
     * @param  iterable<int>  $ids  every row the write may touch
     * @return mixed whatever $write returns
     */
    public static function update(string $model, iterable $ids, Closure $write)
    {
        // Setu-SMS's own change log (docs/setu-sms-sync.md) needs these writes too, whether or not BulkGate's change log is on; it does nothing while the link is off
        $ids = array_values(array_unique(array_map('intval', is_array($ids) ? $ids : iterator_to_array($ids))));
        $mark = \App\SetuSms\Sync\ChangeLog::rawBegin($model, $ids);
        try {
            return self::logged($model, $ids, $write);
        } finally {
            \App\SetuSms\Sync\ChangeLog::rawEnd($mark);
        }
    }

    /** BulkGate's own change log for the write (what update() did before Setu-SMS's log was added next to it). */
    private static function logged(string $model, iterable $ids, Closure $write)
    {
        $observer = self::observer($model);
        $ids = array_values(array_unique(array_map('intval', is_array($ids) ? $ids : iterator_to_array($ids))));
        if (Observers::off() || $ids === []) {
            return $write();
        }

        $table = (new $model)->getTable();
        $before = [];
        foreach (array_chunk($ids, 1000) as $chunk) {
            foreach (DB::table($table)->whereIn('id', $chunk)->get() as $row) {
                $before[(int) $row->id] = (array) $row;
            }
        }

        $result = $write();

        $after = [];
        foreach (array_chunk(array_keys($before), 1000) as $chunk) {
            foreach (DB::table($table)->whereIn('id', $chunk)->get() as $row) {
                $after[(int) $row->id] = (array) $row;
            }
        }

        foreach ($before as $id => $old) {
            /** @var Model $m */
            $m = (new $model)->newFromBuilder($old);       // original = before the write
            $new = $after[$id] ?? null;

            if ($new === null) {                           // gone for good
                if (method_exists($observer, 'deleted')) {
                    self::markForceDeleting($m);
                    $observer->deleted($m);
                }

                continue;
            }

            $m->setRawAttributes($new);                     // current = after the write
            $m->syncChanges();
            if ($m->getChanges() === []) {
                continue;
            }

            $softDeleted = array_key_exists('deleted_at', $old) && $old['deleted_at'] === null && $new['deleted_at'] !== null;
            if ($softDeleted) {
                if (method_exists($observer, 'deleted')) {
                    $observer->deleted($m);
                }

                continue;
            }
            if (method_exists($observer, 'updated')) {
                $observer->updated($m);
            }
        }

        return $result;
    }

    /** Log a row just inserted with the query builder, as if it had been created as a model. */
    public static function created(string $model, ?int $id): void
    {
        \App\SetuSms\Sync\ChangeLog::rawCreated($model, $id);   // Setu-SMS's change log (a contact's phones and emails with it)
        $observer = self::observer($model);
        if (Observers::off() || ! $id || ! method_exists($observer, 'created')) {
            return;
        }
        $m = $model::query()->withoutGlobalScopes()->find($id);
        if ($m) {
            $observer->created($m);
        }
    }

    private static function observer(string $model): object
    {
        if (! isset(self::OBSERVERS[$model])) {
            throw new InvalidArgumentException("No change-log observer for [{$model}].");
        }

        return app(self::OBSERVERS[$model]);
    }

    /** So the deleted() observer reports "permanent": true for a row that no longer exists. */
    private static function markForceDeleting(Model $m): void
    {
        if (property_exists($m, 'forceDeleting')) {
            (fn () => $this->forceDeleting = true)->call($m);
        }
    }
}
