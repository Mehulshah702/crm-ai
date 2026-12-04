<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;

class Contact extends Model
{
    use HasFactory, SoftDeletes;

    protected $table = 'contacts';

    protected $fillable = [
        'name',
        'pan_no',
        'adhaar_no',
        'source_id',
        'contact_type_id',
        'address',
        'city',
        'taluka',
        'district',
        'state',
        'country',
        'zip_code',
        'transport_id',
        'destination',
        'meta_detail',
        'datasource_stage_id',
        'datasource_received_at',
        'admin_id',
        'import_batch_id',
        'created_by',
    ];

    protected $casts = [
        'meta_detail' => 'array',
        'datasource_received_at' => 'datetime',
    ];

    protected static function booted(): void
    {
        // Every new contact starts with its Data Source arrival time; a repeat
        // webhook / sheet submission bumps it (DataSourceIntake).
        static::creating(function (Contact $contact) {
            if (empty($contact->datasource_received_at)) {
                $contact->datasource_received_at = $contact->created_at ?? now();
            }
        });
    }

    public function datasourceStage()
    {
        return $this->belongsTo(DataSourceStage::class, 'datasource_stage_id');
    }

    public function creator()
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function importBatch()
    {
        return $this->belongsTo(ContactImportBatch::class, 'import_batch_id');
    }

    public function source()
    {
        return $this->belongsTo(Source::class);
    }

    public function contactType()
    {
        return $this->belongsTo(ContactType::class);
    }

    public function transport()
    {
        return $this->belongsTo(Transport::class);
    }

    public function brandings()
    {
        return $this->belongsToMany(Branding::class, 'contact_branding');
    }

    public function emails()
    {
        return $this->hasMany(ContactCompanyEmail::class)->whereNull('company_id');
    }

    public function phones()
    {
        return $this->hasMany(ContactCompanyPhone::class)->whereNull('company_id');
    }

    public function allEmails()
    {
        return $this->hasMany(ContactCompanyEmail::class);
    }

    public function allPhones()
    {
        return $this->hasMany(ContactCompanyPhone::class);
    }

    public function companies()
    {
        return $this->hasMany(ContactCompany::class);
    }

    public function leads()
    {
        return $this->hasMany(Lead::class);
    }

    public function tags()
    {
        return $this->morphToMany(Tag::class, 'taggable');
    }
}
