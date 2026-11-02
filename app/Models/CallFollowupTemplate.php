<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class CallFollowupTemplate extends Model
{
    use HasFactory;

    protected $table = 'call_followup_templates';

    protected $fillable = [
        'name',
        'is_default',
        'created_by',
        'admin_id'
    ];

    public function items()
    {
        return $this->hasMany(CallFollowupTemplateItem::class);
    }
}
