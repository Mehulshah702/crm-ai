<?php

namespace App\WaLite\Automation\Models;

use Illuminate\Database\Eloquent\Model;

class Template extends Model
{
    protected $table = 'walite_templates';

    protected $fillable = ['admin_id', 'name', 'category', 'body', 'media_path', 'media_mime', 'media_name', 'used_count', 'created_by'];

    public const CATEGORIES = [
        'greeting' => 'Greeting', 'follow_up' => 'Follow-up', 'price' => 'Price / quotation', 'product' => 'Product info',
        'payment' => 'Payment', 'dispatch' => 'Dispatch / delivery', 'feedback' => 'Feedback', 'other' => 'Other',
    ];

    public function categoryLabel(): string
    {
        return self::CATEGORIES[$this->category] ?? 'Other';
    }

    public function media(): ?array
    {
        return $this->media_path ? ['path' => $this->media_path, 'mime' => $this->media_mime, 'name' => $this->media_name] : null;
    }
}
