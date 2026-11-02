<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class BulkWhatsappRecipient extends Model
{
    use HasFactory;

    protected $fillable = [
        'bulk_whatsapp_batch_id',
        'contact_id',
        'lead_id',
        'name',
        'phone',
        'stage_id',
        'stage_name',
        'pipeline_id',
        'pipeline_name',
        'status',
        'error',
        'attempts',
        'sent_at',
    ];

    protected $casts = [
        'sent_at' => 'datetime',
    ];

    public function batch()
    {
        return $this->belongsTo(BulkWhatsappBatch::class, 'bulk_whatsapp_batch_id');
    }

    public function contact()
    {
        return $this->belongsTo(Contact::class);
    }

    public function lead()
    {
        return $this->belongsTo(Lead::class);
    }
}
