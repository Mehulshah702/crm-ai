<?php

namespace App\Social\Services;

use App\Social\Models\SocialAccount;
use App\Social\Models\SocialLeadEvent;
use Illuminate\Support\Facades\Http;
use RuntimeException;

/** IndiaMART Lead Manager → CRM Integration (pull) API: buyer enquiries become leads. */
class IndiaMart
{
    public static function poll(SocialAccount $a): int
    {
        $from = ($a->last_sync_at ?: now()->subDay())->copy()->subMinutes(2);
        $to = now();
        if ($from->lt($to->copy()->subDays(6))) {
            $from = $to->copy()->subDays(6);   // the API serves at most 7 days per call
        }
        $r = Http::timeout(30)->get('https://mapi.indiamart.com/wservce/crm/crmListing/v2/', [
            'glusr_crm_key' => $a->access_token,
            'start_time' => $from->timezone('Asia/Kolkata')->format('d-M-Y H:i:s'),
            'end_time' => $to->timezone('Asia/Kolkata')->format('d-M-Y H:i:s'),
        ]);
        $j = (array) $r->json();
        if (! $r->successful() || (int) ($j['CODE'] ?? 0) >= 400) {
            $msg = $j['MESSAGE'] ?? ('HTTP '.$r->status());
            if ((int) ($j['CODE'] ?? 0) === 204) {          // "no leads in this period"
                $a->forceFill(['last_sync_at' => $to, 'status' => 'connected', 'last_error' => null])->save();

                return 0;
            }
            $a->forceFill(['last_error' => 'IndiaMART: '.$msg])->save();
            throw new RuntimeException('IndiaMART: '.$msg);
        }
        $n = 0;
        foreach ((array) ($j['RESPONSE'] ?? []) as $q) {
            $id = (string) ($q['UNIQUE_QUERY_ID'] ?? '');
            if ($id === '' || SocialLeadEvent::where('provider', 'indiamart')->where('external_id', $id)->exists()) {
                continue;
            }
            self::ingest($a, $q, false);
            $n++;
        }
        $a->forceFill(['last_sync_at' => $to, 'status' => 'connected', 'last_error' => null])->save();

        return $n;
    }

    /**
     * IndiaMART Push API: IndiaMART posts each new enquiry to our URL the moment it arrives.
     * Body: {"CODE":200,"STATUS":"SUCCESS","RESPONSE":{...one enquiry...}} (a list is accepted too).
     */
    public static function push(SocialAccount $a, array $body): int
    {
        $resp = $body['RESPONSE'] ?? $body;
        $list = isset($resp['UNIQUE_QUERY_ID']) ? [$resp] : array_values(array_filter((array) $resp, 'is_array'));
        $n = 0;
        foreach ($list as $q) {
            $id = (string) ($q['UNIQUE_QUERY_ID'] ?? '');
            if ($id === '' || SocialLeadEvent::where('provider', 'indiamart')->where('external_id', $id)->exists()) {
                continue;
            }
            self::ingest($a, $q, false);
            $n++;
        }
        $a->forceFill(['status' => 'connected', 'last_error' => null])->save();

        return $n;
    }

    public static function ingest(SocialAccount $a, array $q, bool $test): void
    {
        $answers = array_filter([
            'Product' => $q['QUERY_PRODUCT_NAME'] ?? null, 'Enquiry type' => $q['QUERY_TYPE'] ?? null,
            'Enquiry time' => $q['QUERY_TIME'] ?? null, 'Address' => $q['SENDER_ADDRESS'] ?? null,
        ]);
        $p = [
            'name' => $q['SENDER_NAME'] ?? null, 'phone' => $q['SENDER_MOBILE'] ?? null, 'email' => $q['SENDER_EMAIL'] ?? null,
            'company' => $q['SENDER_COMPANY'] ?? null, 'city' => $q['SENDER_CITY'] ?? null, 'state' => $q['SENDER_STATE'] ?? null,
            'zip' => $q['SENDER_PINCODE'] ?? null, 'country' => ($q['SENDER_COUNTRY_ISO'] ?? 'IN') === 'IN' ? 'India' : ($q['SENDER_COUNTRY_ISO'] ?? null),
            'message' => isset($q['QUERY_MESSAGE']) ? strip_tags(str_replace(['<br>', '<br/>', '<br />'], "\n", $q['QUERY_MESSAGE'])) : null,
            'title' => trim(($q['SENDER_COMPANY'] ?? $q['SENDER_NAME'] ?? 'IndiaMART buyer').' — '.($q['QUERY_PRODUCT_NAME'] ?? 'enquiry')),
            'answers' => $answers,
        ];
        $origin = 'IndiaMART enquiry'.(! empty($q['QUERY_PRODUCT_NAME']) ? ' for "'.$q['QUERY_PRODUCT_NAME'].'"' : '').($test ? ' (test)' : '').'.';
        [$leadId, $status, $note] = LeadMaker::make($a, $p, $origin, [config('social.tags.indiamart')]);
        SocialLeadEvent::create(['account_id' => $a->id, 'admin_id' => $a->admin_id, 'provider' => 'indiamart', 'external_id' => (string) ($q['UNIQUE_QUERY_ID'] ?? uniqid('test-')),
            'form_name' => $q['QUERY_PRODUCT_NAME'] ?? null, 'fields' => $q, 'lead_id' => $leadId, 'status' => $status,
            'error' => $status === 'skipped' ? $note : null, 'is_test' => $test, 'received_at' => now()]);
        $a->forceFill(['last_event_at' => now()])->save();
    }
}
