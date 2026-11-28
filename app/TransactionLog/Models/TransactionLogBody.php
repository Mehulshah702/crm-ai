<?php

namespace App\TransactionLog\Models;

use Illuminate\Database\Eloquent\Model;

/** Headers, bodies and touched records of a log row (already masked). */
class TransactionLogBody extends Model
{
    protected $table = 'transaction_log_bodies';

    protected $primaryKey = 'log_id';

    public $incrementing = false;

    public $timestamps = false;

    protected $guarded = [];

    protected $casts = [
        'request_truncated' => 'boolean',
        'response_truncated' => 'boolean',
    ];

    public function getConnectionName()
    {
        return config('transactionlog.connection') ?: parent::getConnectionName();
    }

    /** @return array<int, array<string, mixed>> */
    public function affectedList(): array
    {
        $data = json_decode((string) $this->affected, true);

        return is_array($data) ? $data : [];
    }

    /** @return array<string, string> */
    public function headersOf(string $which): array
    {
        $data = json_decode((string) ($which === 'request' ? $this->request_headers : $this->response_headers), true);

        return is_array($data) ? $data : [];
    }
}
