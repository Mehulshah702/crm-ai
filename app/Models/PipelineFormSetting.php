<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class PipelineFormSetting extends Model
{
    protected $fillable = [
        'pipeline_id',
        'field_key',
        'is_hidden',
    ];

    protected $casts = [
        'is_hidden' => 'boolean',
    ];

    public static $fields = [
        'search_contact'   => 'Search Contact',
        'responsible_user' => 'Responsible User',
        'pipeline_stage'   => 'Pipeline Stage',
        'full_name'        => 'Full Name',
        'pan_no'           => 'Pan No',
        'adhaar_no'        => 'Adhaar No',
        'source'           => 'Source',
        'contact_type'     => 'Contact Type',
        'address'          => 'Address',
        'more_details'     => 'More Details Section',
        'phone'            => 'Phone',
        'email'            => 'Email',
        'add_company'      => 'Add Company Section',
        'company_name'     => 'Company Name',
        'company_position' => 'Position',
        'company_website'  => 'Website',
        'company_address'  => 'Company Address',
        'company_city'     => 'Company City',
        'company_state'    => 'Company State',
        'company_country'  => 'Company Country',
        'company_zip'      => 'Company Zip Code',
        'company_gst'      => 'GST No',
        'company_phone'    => 'Company Phone',
        'company_email'    => 'Company Email',
    ];

    public function pipeline()
    {
        return $this->belongsTo(Pipeline::class);
    }

    public static function hiddenFieldsForPipeline(int $pipelineId): array
    {
        return static::where('pipeline_id', $pipelineId)
            ->where('is_hidden', true)
            ->pluck('field_key')
            ->toArray();
    }

    public static function hiddenFieldsForAdmin(int $adminId): array
    {
        $master = Pipeline::where('admin_id', $adminId)->where('is_master', true)->first();
        if (!$master) {
            return [];
        }
        return static::hiddenFieldsForPipeline($master->id);
    }

    public static function masterPipelineForAdmin(int $adminId): ?Pipeline
    {
        return Pipeline::where('admin_id', $adminId)->where('is_master', true)->first();
    }
}
