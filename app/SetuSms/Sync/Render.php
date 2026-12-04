<?php

namespace App\SetuSms\Sync;

use App\Models\Lead;
use App\SetuSms\SetuSms;
use App\SetuSms\SetuSmsTemplate;

/**
 * `render`: a text filled in for a lead and the number being texted, by SetuCRM's own renderer (SetuSms::data + SetuSms::fill, the single one:
 * Setu-SMS no longer fills ##placeholders## itself, it asks). The text is either a saved template (`template_id`) or free text with ##placeholders## (`message`,
 * e.g. a hand-written campaign message); both are filled in with exactly the same rules. When both are given the saved template wins.
 * `empty` lists the placeholders of the text that came out empty, so the screen can say "not filled in (no data for this customer): …" as it always did.
 *
 * `lead_id` supplies the customer's data. Without one, `phone` and `name` (the chat's name) fill ##contact_phone## and ##contact_name##
 * and every other placeholder comes out empty (and is listed in `empty`).
 */
class Render
{
    /** @return array{0: int, 1: array} HTTP status and answer */
    public static function make(int $adminId, ?int $templateId, ?string $message, ?int $leadId, ?string $phone, ?string $name): array
    {
        if ($templateId) {
            $template = SetuSmsTemplate::where('admin_id', $adminId)->whereKey($templateId)->first();   // only Setu-SMS templates: an MSG91 template id is "no_template" here
            if (! $template) {
                return [404, ['message' => 'That template does not exist in this company.', 'code' => 'no_template']];
            }
            $message = (string) $template->message;
        } elseif (trim((string) $message) === '') {
            return [422, ['message' => 'Give a template_id or a message.', 'code' => 'invalid']];
        }

        if ($leadId) {
            $lead = Lead::withoutGlobalScopes()->where('admin_id', $adminId)->whereNull('deleted_at')->find($leadId);
            if (! $lead) {
                return [404, ['message' => 'That lead does not exist in this company.', 'code' => 'no_lead']];
            }
            $data = SetuSms::data($lead, $phone);
        } else {
            $data = array_filter(['contact_phone' => $phone, 'contact_name' => $name], fn ($v) => $v !== null && trim((string) $v) !== '');
        }

        return [200, ['text' => SetuSms::fill((string) $message, $data), 'empty' => array_values(array_filter(self::tokensIn((string) $message), fn ($k) => ((string) ($data[$k] ?? '')) === ''))]];
    }

    /** Every placeholder used in a text, once each, in order of appearance. */
    public static function tokensIn(string $message): array
    {
        preg_match_all('/##([\w.]+)##/', $message, $m);

        return array_values(array_unique($m[1] ?? []));
    }
}
