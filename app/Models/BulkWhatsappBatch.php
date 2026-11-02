<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class BulkWhatsappBatch extends Model
{
    use HasFactory;

    protected $fillable = [
        'admin_id',
        'created_by',
        'name',
        'source_type',
        'whatsapp_api_template_id',
        'variable_mappings',
        'header_media_type',
        'header_media_url',
        'header_media_name',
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
        'variable_mappings' => 'array',
        'stages'            => 'array',
        'filters'           => 'array',
        'started_at'        => 'datetime',
        'completed_at'      => 'datetime',
    ];

    public function recipients()
    {
        return $this->hasMany(BulkWhatsappRecipient::class);
    }

    public function template()
    {
        return $this->belongsTo(WhatsappApiTemplate::class, 'whatsapp_api_template_id');
    }

    public function admin()
    {
        return $this->belongsTo(User::class, 'admin_id');
    }

    /**
     * Media-header payload for the MSG91 send call (becomes header_1), or an
     * empty array when the batch's template has no media header.
     */
    public function headerMedia(): array
    {
        if (empty($this->header_media_type) || empty($this->header_media_url)) {
            return [];
        }

        return array_filter([
            'type'     => $this->header_media_type,
            'value'    => $this->header_media_url,
            // MSG91 shows this as the document's display name; ignored for image/video.
            'filename' => $this->header_media_type === 'document' ? $this->header_media_name : null,
        ]);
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
