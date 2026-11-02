<?php

namespace App\Services;

use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

class SmsService
{
    private const SEND_ENDPOINT = 'https://control.msg91.com/api/v5/flow/';

    private string $authKey;
    private string $senderId;

    public function __construct(?string $authKey = null, ?string $senderId = null)
    {
        // Note: a config key that exists but is null (e.g. env('MSG91_AUTHKEY')
        // when the env var is unset) bypasses the config() default, so guard
        // with an extra ?? '' to keep these typed string properties non-null.
        $this->authKey  = $authKey ?? config('services.msg91.authkey') ?? '';
        $this->senderId = $senderId ?? config('services.msg91.sms_sender') ?? '';
    }

    /**
     * Send an SMS using an MSG91 flow/template.
     *
     * @param string $to         Recipient phone in international format (e.g. 919925030650)
     * @param string $templateId MSG91 flow/template id
     * @param array  $variables  Bare-name => value pairs that match the flow's variables
     *                           e.g. ['contact_name' => 'John', 'lead_title' => 'Deal']
     */
    public function sendFlow(string $to, string $templateId, array $variables = []): array
    {
        $recipient = array_merge(['mobiles' => $to], $variables);

        $body = [
            'template_id' => $templateId,
            'recipients'  => [$recipient],
        ];

        if ($this->senderId !== '') {
            $body['sender'] = $this->senderId;
        }

        Log::debug("SmsService sending: " . json_encode($body));

        try {
            // Without a timeout a stalled MSG91 call holds up whatever sent it
            // (a queue worker, a stage rule) for Laravel's 30-second default.
            $response = Http::withHeaders([
                'authkey'      => $this->authKey,
                'accept'       => 'application/json',
                'content-type' => 'application/json',
            ])->connectTimeout(5)->timeout(15)->post(self::SEND_ENDPOINT, $body);

            Log::info("SmsService: to={$to} | template={$templateId} | status={$response->status()} | body=" . substr($response->body(), 0, 500));

            return [
                'ok'     => $response->successful(),
                'status' => $response->status(),
                'body'   => $response->body(),
            ];
        } catch (\Exception $e) {
            Log::error("SmsService: Exception for {$to}: " . $e->getMessage());
            return ['ok' => false, 'status' => 0, 'body' => $e->getMessage()];
        }
    }

    /**
     * Map a template message's ##placeholder## tokens to MSG91 positional
     * variable keys (var, var1, var2, …) in order of appearance, resolving each
     * value from the provided CRM data (keyed by the placeholder name).
     *
     * MSG91 flow variables are positional: the first variable is `var`, the
     * next ones are `var1`, `var2`, … The placeholder name (e.g. contact_name)
     * only determines which CRM value fills that position, NOT the key sent.
     */
    public function buildVariablesFromMessage(string $message, array $crmData): array
    {
        preg_match_all('/##([\w.]+)##/', $message, $matches);

        $placeholders = array_values(array_unique($matches[1] ?? []));

        $variables = [];
        foreach ($placeholders as $i => $placeholder) {
            $key = 'var' . ($i === 0 ? '' : $i);
            $variables[$key] = (string) ($crmData[$placeholder] ?? '');
        }

        return $variables;
    }

    /**
     * Normalize a phone number to international format (91XXXXXXXXXX).
     */
    public function normalizePhone(string $phone): string
    {
        $digits = preg_replace('/\D/', '', $phone);

        if (strlen($digits) === 10) {
            return '91' . $digits;
        }

        if (str_starts_with($digits, '91') && strlen($digits) === 12) {
            return $digits;
        }

        return $digits;
    }
}
