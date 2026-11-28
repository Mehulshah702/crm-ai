<?php

namespace App\TransactionLog;

use Illuminate\Database\Eloquent\Model;

/**
 * Notes which records a transaction created, changed or deleted, so the detail page can say
 * "created lead #5521" without every handler reporting it. Only field names are kept, not values
 * (the values are in the request body, and in the change log when that is on).
 * Costs nothing when the log is off or no transaction is open.
 */
class AffectedObserver
{
    private const NAMES = ['Lead' => 'lead', 'Contact' => 'contact', 'Notes' => 'note', 'Followup' => 'followup'];

    private const NOISE = ['updated_at', 'created_at', 'last_activity_at', 'ai_changed_at'];

    public function created(Model $model): void
    {
        $this->note($model, 'created');
    }

    public function updated(Model $model): void
    {
        if (! TxLog::enabled() || ! TraceContext::active()) {
            return;
        }
        $fields = array_values(array_diff(array_keys($model->getChanges()), self::NOISE));
        if ($fields !== []) {
            $this->note($model, 'updated', $fields);
        }
    }

    public function deleted(Model $model): void
    {
        $this->note($model, 'deleted');
    }

    private function note(Model $model, string $action, array $fields = []): void
    {
        if (! TxLog::enabled() || ! TraceContext::active()) {
            return;
        }
        try {
            TxLog::affected(self::NAMES[class_basename($model)] ?? strtolower(class_basename($model)), (int) $model->getKey(), $action, $fields);
        } catch (\Throwable) {
        }
    }
}
