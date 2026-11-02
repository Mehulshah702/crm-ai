<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class LeadOrder extends Model
{
    use HasFactory;

    protected $fillable = [
        'lead_id',
        'contact_id',
        'invoice_id',
        'order_value',
        'date',
    ];

    protected $casts = [
        'date' => 'date',
        'order_value' => 'decimal:2',
    ];

    public function lead()
    {
        return $this->belongsTo(Lead::class);
    }

    public function contact()
    {
        return $this->belongsTo(Contact::class);
    }
}
