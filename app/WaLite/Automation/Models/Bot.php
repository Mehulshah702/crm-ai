<?php

namespace App\WaLite\Automation\Models;

use Illuminate\Database\Eloquent\Model;

class Bot extends Model
{
    protected $table = 'walite_bots';

    protected $fillable = ['admin_id', 'name', 'is_active', 'trigger', 'trigger_config', 'account_ids', 'steps',
        'stop_on_human_reply', 'runs_count', 'created_by'];

    protected $casts = ['is_active' => 'boolean', 'stop_on_human_reply' => 'boolean', 'trigger_config' => 'array',
        'account_ids' => 'array', 'steps' => 'array'];

    public const TRIGGERS = [
        'first_message' => 'A new contact writes for the first time',
        'keyword' => 'An incoming message contains a keyword',
        'any_message' => 'Any incoming message (with a cool-down)',
        'stage' => 'A lead moves into a stage',
        'manual' => 'Started by hand from a lead',
    ];

    public function usesAccount(int $accountId): bool
    {
        return empty($this->account_ids) || in_array($accountId, array_map('intval', $this->account_ids), true);
    }
}
