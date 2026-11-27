<?php

namespace App\BulkGate\Changes;

use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * One row of the change log. Rows are written by ChangeLog only and never edited,
 * except that a *.created row gets its data refreshed once the request has finished
 * saving the record's details (phones, tags…).
 *
 * @property int $id
 * @property string $event_uuid
 * @property int $company_id
 * @property string $event_type
 * @property string $subject_type
 * @property int $subject_id
 * @property int|null $lead_id
 * @property Carbon $occurred_at
 * @property string $origin
 * @property string|null $bulk_batch_id
 * @property array $payload
 */
class ChangeEvent extends Model
{
    public const UPDATED_AT = null;

    protected $table = 'change_events';

    protected $guarded = ['id'];

    protected $casts = [
        'payload' => 'array',
        'occurred_at' => 'datetime',
        'company_id' => 'integer',
        'subject_id' => 'integer',
        'lead_id' => 'integer',
    ];

    /** Company names, looked up once per process. */
    private static array $accounts = [];

    /**
     * The v2 envelope sent to webhooks and returned by sync_changes:
     * {id, event, account{id,name}, created_at, sequence, origin, bulk_batch_id, data}.
     */
    public function envelope(): array
    {
        return [
            'id' => $this->event_uuid,
            'event' => $this->event_type,
            'account' => self::account($this->company_id),
            'created_at' => $this->occurred_at->copy()->setTimezone(config('app.timezone'))->format('Y-m-d\TH:i:s.vP'),
            'sequence' => (int) $this->id,
            'origin' => $this->origin,
            'bulk_batch_id' => $this->bulk_batch_id,
            'data' => $this->payload ?? [],
        ];
    }

    public static function account(int $companyId): array
    {
        if (! array_key_exists($companyId, self::$accounts)) {
            self::$accounts[$companyId] = User::query()->whereKey($companyId)->value('name');
        }

        return ['id' => $companyId, 'name' => self::$accounts[$companyId]];
    }

    public static function forgetAccounts(): void
    {
        self::$accounts = [];
    }
}
