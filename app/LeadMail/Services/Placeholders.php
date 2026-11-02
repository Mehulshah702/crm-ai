<?php

namespace App\LeadMail\Services;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/** {placeholder} values for one lead, used by the composer preview and at send time. */
class Placeholders
{
    public const KEYS = [
        'contact_name' => 'Contact name',
        'lead_title' => 'Lead name',
        'company_name' => 'Company',
        'owner_name' => 'Lead owner',
        'my_name' => 'My name',
        'my_email' => 'My email',
        'my_phone' => 'My phone',
        'today' => "Today's date",
    ];

    public static function forLead(object $lead, $user): array
    {
        $contact = $lead->contact_id ? DB::table('contacts')->where('id', $lead->contact_id)->first() : null;
        $company = null;
        if ($contact && ! empty($contact->company_id) && Schema::hasTable('contact_companies')) {
            $company = DB::table('contact_companies')->where('id', $contact->company_id)->value('name');
        }
        if (! $company && $lead->contact_id && Schema::hasTable('contact_companies') && Schema::hasColumn('contact_companies', 'contact_id')) {
            $company = DB::table('contact_companies')->where('contact_id', $lead->contact_id)->value('name');
        }
        $owner = $lead->assigned_to ? DB::table('users')->where('id', $lead->assigned_to)->value('name') : null;

        return [
            'contact_name' => (string) ($contact->name ?? ''),
            'lead_title' => (string) ($lead->title ?? ''),
            'company_name' => (string) ($company ?? ''),
            'owner_name' => (string) ($owner ?? ''),
            'my_name' => (string) ($user->name ?? ''),
            'my_email' => (string) ($user->email ?? ''),
            'my_phone' => (string) ($user->phone ?? ''),
            'today' => now()->format('d M Y'),
        ];
    }

    /** Replace {key} tokens. HTML-escapes values when $html is true. */
    public static function apply(?string $text, array $values, bool $html = false): string
    {
        return preg_replace_callback('/\{(\w+)\}/', function ($m) use ($values, $html) {
            if (! array_key_exists($m[1], $values)) {
                return $m[0];
            }

            return $html ? e($values[$m[1]]) : $values[$m[1]];
        }, (string) $text);
    }
}
