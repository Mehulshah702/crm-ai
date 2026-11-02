<?php

namespace App\Social\Services;

/** Maps form answers (any language of field keys) onto contact fields. */
class FormFields
{
    private const KEYS = [
        'name' => ['full_name', 'name', 'fullname', 'your_name', 'naam'],
        'first_name' => ['first_name', 'firstname', 'FIRST_NAME'],
        'last_name' => ['last_name', 'lastname', 'LAST_NAME'],
        'email' => ['email', 'email_address', 'work_email', 'EMAIL', 'WORK_EMAIL'],
        'phone' => ['phone_number', 'phone', 'mobile', 'mobile_number', 'whatsapp_number', 'contact_number', 'PHONE_NUMBER', 'WORK_PHONE_NUMBER'],
        'company' => ['company_name', 'company', 'business_name', 'firm_name', 'COMPANY_NAME'],
        'position' => ['job_title', 'designation', 'position', 'JOB_TITLE'],
        'city' => ['city', 'CITY', 'town', 'district'],
        'state' => ['state', 'STATE', 'province', 'region'],
        'country' => ['country', 'COUNTRY'],
        'zip' => ['zip_code', 'post_code', 'postal_code', 'pincode', 'pin_code', 'ZIP_CODE'],
    ];

    public static function map(array $answers): array
    {
        $norm = [];
        foreach ($answers as $k => $v) {
            $norm[strtolower(preg_replace('/[^a-z0-9]+/i', '_', (string) $k))] = is_array($v) ? implode(', ', $v) : (string) $v;
        }
        $out = [];
        foreach (self::KEYS as $field => $keys) {
            foreach ($keys as $k) {
                $k = strtolower($k);
                if (isset($norm[$k]) && trim($norm[$k]) !== '') {
                    $out[$field] = trim($norm[$k]);
                    break;
                }
            }
        }
        if (empty($out['name']) && (! empty($out['first_name']) || ! empty($out['last_name']))) {
            $out['name'] = trim(($out['first_name'] ?? '').' '.($out['last_name'] ?? ''));
        }

        return $out;
    }
}
