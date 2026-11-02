<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class ContactCompany extends Model
{
    use HasFactory;

    protected $fillable = [
        'name',
        'contact_id',
        'address',
        'city',
        'state',
        'country',
        'zip_code',
        'gst_no',
        'website',
        'position',
    ];

    public function contact()
    {
        return $this->belongsTo(Contact::class);
    }

    public function emails()
    {
        return $this->hasMany(ContactCompanyEmail::class, 'company_id');
    }

    public function phones()
    {
        return $this->hasMany(ContactCompanyPhone::class, 'company_id');
    }
}
