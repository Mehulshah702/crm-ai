<?php

namespace App\TransactionLog\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasOne;

/** One request in, call out, mail sent or failed job. Rows are never edited, only purged. */
class TransactionLog extends Model
{
    protected $table = 'transaction_logs';

    public $timestamps = false;

    protected $guarded = [];

    protected $casts = [
        'is_root' => 'boolean',
        'has_body' => 'boolean',
        'signature_valid' => 'boolean',
        'started_at' => 'datetime',
        'created_at' => 'datetime',
    ];

    public function getConnectionName()
    {
        return config('transactionlog.connection') ?: parent::getConnectionName();
    }

    public function body(): HasOne
    {
        return $this->hasOne(TransactionLogBody::class, 'log_id');
    }
}
