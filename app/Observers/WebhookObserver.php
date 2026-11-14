<?php

namespace App\Observers;

use App\Services\Webhooks\WebhookDispatcher;
use Illuminate\Database\Eloquent\Model;

/**
 * Shared helpers for the *WebhookObserver classes.
 *
 * Observers are used (not the existing LeadStageChanged etc. events)
 * because leads and contacts are created and changed from many places:
 * the lead screens, bulk actions, imports, Google Sheet sync, the website
 * integration, the inbound webhook and the MCP tools. A model observer sees
 * every one of them without touching that code.
 *
 * They deliberately do NOT use $afterCommit: "updated" must run while the
 * model still remembers its old values (stage before the move, etc.).
 * WebhookDispatcher itself waits for the transaction to commit.
 */
abstract class WebhookObserver
{
    /** Columns whose change alone is not worth an *.updated event. */
    protected const IGNORED_COLUMNS = ['updated_at', 'created_at', 'deleted_at'];

    public function __construct(protected WebhookDispatcher $webhooks) {}

    /** ['field' => ['from' => old, 'to' => new]] for the columns just saved. */
    protected function changes(Model $model): array
    {
        $changes = [];

        foreach ($model->getChanges() as $column => $new) {
            if (in_array($column, static::IGNORED_COLUMNS, true)) {
                continue;
            }

            $changes[$column] = ['from' => $model->getOriginal($column), 'to' => $new];
        }

        return $changes;
    }

    /** A force-delete of a row that was already soft-deleted fires "deleted" twice. */
    protected function isSecondDelete(Model $model): bool
    {
        return method_exists($model, 'isForceDeleting')
            && $model->isForceDeleting()
            && $model->getOriginal('deleted_at') !== null;
    }
}
