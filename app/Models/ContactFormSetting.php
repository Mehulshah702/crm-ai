<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class ContactFormSetting extends Model
{
    protected $fillable = ['admin_id', 'hidden_fields'];

    protected $casts = [
        'hidden_fields' => 'array',
    ];

    public static function getHiddenFields(int $adminId): array
    {
        $setting = static::where('admin_id', $adminId)->first();

        return $setting ? ($setting->hidden_fields ?? []) : [];
    }

    public static function getAllFields(): array
    {
        return [
            'pan_no' => 'Pan No',
            'adhaar_no' => 'Adhaar No',
            'source_id' => 'Source',
            'contact_type_id' => 'Contact Type',
            'address' => 'Address',
            'city' => 'City',
            'taluka' => 'Taluka',
            'district' => 'District',
            'state' => 'State',
            'country' => 'Country',
            'zip_code' => 'Zip Code',
            'transport_id' => 'Transport',
            'destination' => 'Destination',
            'branding_id' => 'Branding',
            'emails' => 'Email Addresses',
            'phones' => 'Phone Numbers',
            'companies' => 'Companies',
            'notes' => 'Notes',
            'lead_info' => 'Lead Information',
            'company_name' => 'Company Name',
            'company_address' => 'Company Address',
            'company_city' => 'Company City',
            'company_state' => 'Company State',
            'company_country' => 'Company Country',
            'company_zip' => 'Company Zip Code',
            'company_gst' => 'Company GST NO',
            'company_website' => 'Company Website',
            'company_position' => 'Company Position',
            'company_emails' => 'Company Emails',
            'company_phones' => 'Company Phones',
        ];
    }
}
