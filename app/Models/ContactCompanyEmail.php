<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class ContactCompanyEmail extends Model
{
    use HasFactory;

    protected $fillable = [
        'email',
        'contact_id',
        'company_id',
        'type',
    ];

    public function company()
    {
        return $this->belongsTo(ContactCompany::class, 'company_id');
    }

    public function contact()
    {
        return $this->belongsTo(Contact::class);
    }
}
