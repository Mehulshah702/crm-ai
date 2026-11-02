<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class BulkEmailBatch extends Model
{
    use HasFactory;

    protected $fillable = [
        'admin_id',
        'created_by',
        'name',
        'source_type',
        'email_marketing_template_id',
        'status',
        'total_count',
        'sent_count',
        'failed_count',
        'stages',
        'filters',
        'started_at',
        'completed_at',
    ];

    protected $casts = [
        'stages'       => 'array',
        'filters'      => 'array',
        'started_at'   => 'datetime',
        'completed_at' => 'datetime',
    ];

    public function recipients()
    {
        return $this->hasMany(BulkEmailRecipient::class);
    }

    public function template()
    {
        return $this->belongsTo(EmailMarketingTemplate::class, 'email_marketing_template_id');
    }

    public function admin()
    {
        return $this->belongsTo(User::class, 'admin_id');
    }

    /**
     * Recompute sent/failed totals from the recipient rows and update the
     * batch status. Called after each recipient job finishes.
     */
    public function refreshCounts(): void
    {
        $counts = $this->recipients()
            ->selectRaw('status, COUNT(*) as c')
            ->groupBy('status')
            ->pluck('c', 'status');

        $sent    = (int) ($counts['sent'] ?? 0);
        $failed  = (int) ($counts['failed'] ?? 0);
        $pending = (int) ($counts['pending'] ?? 0);
        $sending = (int) ($counts['sending'] ?? 0);

        $this->sent_count   = $sent;
        $this->failed_count = $failed;

        if ($pending === 0 && $sending === 0) {
            $this->status       = 'completed';
            $this->completed_at = $this->completed_at ?? now();
        } else {
            $this->status = 'processing';
        }

        $this->save();
    }
}
