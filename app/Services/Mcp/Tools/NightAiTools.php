<?php

namespace App\Services\Mcp\Tools;

use App\Exceptions\McpToolException;
use App\Models\User;
use App\Services\Mcp\ToolModule;
use App\Services\Mcp\Tools\Concerns\ActsAsAdmin;
use App\Telecaller\Models\TelecallerSetting;
use App\Telecaller\Services\NightCalls;
use App\Telecaller\Services\NightSettings;
use Carbon\Carbon;
use Illuminate\Support\Facades\Validator;

/**
 * Night AI from MCP: the workspace's settings (the same ones as Night AI settings in the sidebar, saved here and pushed to
 * Telecaller) and the list of calls a Telecaller phone answered by itself. Validation is the page's own (NightSettings::rules).
 */
class NightAiTools implements ToolModule
{
    use ActsAsAdmin;

    public function tools(): array
    {
        $str = fn (string $d) => ['type' => 'string', 'description' => $d];
        $int = fn (string $d) => ['type' => 'integer', 'description' => $d];
        $flag = fn (string $d) => ['type' => 'boolean', 'description' => $d];

        return [
            'get_night_ai_settings' => [
                'description' => "Night AI: when nobody picks up a company phone in the night window (default 19:00 to 09:00 India time), the Telecaller app on that phone answers the call itself with a recorded greeting, the caller leaves a message, and it becomes a lead (tag \"Night AI\") with a first-priority call follow-up for the morning. Returns the switch, the window, ring / speak / hard-stop seconds, the morning follow-up time, the answers-per-caller limit and blocked numbers, the greeting and thank-you texts (null = the standard wording), the text-to-caller switch and wording (off by default), whether the last push to Telecaller worked, and the phones Telecaller reports with their readiness.",
                'schema' => ['type' => 'object', 'properties' => [], 'additionalProperties' => false],
                'handler' => fn (User $admin, array $args) => $this->show($this->adminIdOf($admin)),
            ],
            'update_night_ai_settings' => [
                'description' => 'Change the Night AI settings. Send only what should change. The settings are saved and pushed to Telecaller at once (the answer says whether Telecaller took them; the saved values stay either way and update_night_ai_settings with no changes, or the Night AI settings page, sends them again). Ranges: ring_seconds 6-40, listen_seconds 10-80, hard_stop_seconds 30-180 and at least 20 longer than listen_seconds, times as HH:MM India time. An empty greeting or thank-you text means the standard wording. text_caller sends each night caller one short WhatsApp (SMS if WhatsApp is not possible): it messages real customers, so switch it on only when a person asked for that.',
                'schema' => [
                    'type' => 'object',
                    'properties' => [
                        'night_ai' => $flag('Master switch: phones that are switched on answer night calls.'),
                        'window_start' => $str('HH:MM, when night answering begins (default 19:00).'),
                        'window_end' => $str('HH:MM, when it ends (default 09:00).'),
                        'ring_seconds' => $int('How long the phone rings before the app answers (6-40, default 18).'),
                        'listen_seconds' => $int('How long the caller has to speak after the beep (10-80, default 40).'),
                        'hard_stop_seconds' => $int('The call ends after this many seconds whatever happens (30-180, default 90).'),
                        'followup_time' => $str('HH:MM, when the morning call-back follow-up is due and the bell alert comes (default 09:00).'),
                        'max_answers_per_number_per_night' => $int('How many times one caller is answered in a night, 0-20, 0 = no limit (default 2). Stops a caller who keeps ringing.'),
                        'blocked_numbers' => ['type' => 'array', 'items' => ['type' => 'string'], 'description' => 'Numbers that are never answered (up to 200; kept as their last 10 digits). The list you send replaces the old one; an empty list clears it.'],
                        'greeting_en' => $str('English greeting, up to 600 characters. Empty = standard wording naming the company.'),
                        'greeting_hi' => $str('Hindi greeting, up to 600 characters. Empty = standard wording.'),
                        'thanks_en' => $str('English thank-you at the end, up to 300 characters. Empty = standard.'),
                        'thanks_hi' => $str('Hindi thank-you at the end, up to 300 characters. Empty = standard.'),
                        'text_caller' => $flag('Text each night caller after the call (WhatsApp Lite first, Setu-SMS as fallback). Off by default.'),
                        'text_template' => $str('Wording of that text, up to 700 characters; {company} becomes the company name. The first paragraph is the SMS.'),
                    ],
                    'additionalProperties' => false,
                ],
                'handler' => fn (User $admin, array $args) => $this->update($this->adminIdOf($admin), $args),
            ],
            'list_night_calls' => [
                'description' => 'Calls a Telecaller phone answered by itself at night, newest first: time, number, caller name, lead, what the caller said (summary, town, need, best time, urgent), the recording link and how the call ended. A call whose recording has not been read yet says so.',
                'schema' => [
                    'type' => 'object',
                    'properties' => [
                        'from' => $str('First day, YYYY-MM-DD. Default: 6 days before "to".'),
                        'to' => $str('Last day, YYYY-MM-DD. Default: today.'),
                        'limit' => $int('How many calls, default 20, max 100.'),
                    ],
                    'additionalProperties' => false,
                ],
                'handler' => fn (User $admin, array $args) => $this->calls($this->adminIdOf($admin), $args),
            ],
        ];
    }

    private function show(int $adminId): array
    {
        $setting = TelecallerSetting::forAdmin($adminId);
        $remote = NightSettings::remote($adminId);

        return [
            'settings' => NightSettings::for($setting),
            'standard_wording' => 'A greeting, thank-you or text left empty (null) uses the standard wording that names the company.',
            'last_pushed_to_telecaller_at' => optional($setting->night_pushed_at)->toIso8601String(),
            'last_push_error' => $setting->night_push_error,
            'telecaller' => $remote['ok']
                ? ['reachable' => true, 'differs_on' => NightSettings::differences($setting, $remote), 'phones' => $remote['devices']]
                : ['reachable' => false, 'error' => $remote['error'], 'phones' => []],
        ];
    }

    private function update(int $adminId, array $args): array
    {
        $setting = TelecallerSetting::forAdmin($adminId);
        $validator = Validator::make($args, NightSettings::rules());
        if ($validator->fails()) {
            throw new McpToolException($validator->errors()->first());
        }
        $data = $validator->validated();
        $on = array_key_exists('night_ai', $data) && $data['night_ai'] !== null ? (bool) $data['night_ai'] : null;
        unset($data['night_ai']);
        // Only what was sent changes (an absent key keeps its value; a sent empty text clears it).
        $data = array_intersect_key($data, $args);

        if ($problem = NightSettings::check(array_merge(NightSettings::for($setting), NightSettings::clean($data)))) {
            throw new McpToolException($problem);
        }
        NightSettings::save($setting, $on, $data);
        $push = NightSettings::push($setting->fresh());

        return ['saved' => true, 'pushed_to_telecaller' => $push['ok'], 'push_error' => $push['ok'] ? null : $push['error']] + $this->show($adminId);
    }

    private function calls(int $adminId, array $args): array
    {
        try {
            $to = ! empty($args['to']) ? Carbon::parse((string) $args['to']) : now();
            $from = ! empty($args['from']) ? Carbon::parse((string) $args['from']) : $to->copy()->subDays(6);
        } catch (\Throwable) {
            throw new McpToolException('from and to must be dates like 2026-12-11.');
        }
        if ($from->gt($to)) {
            [$from, $to] = [$to, $from];
        }
        $limit = max(1, min(100, (int) ($args['limit'] ?? 20)));
        $rows = NightCalls::query($adminId, $from, $to)->limit($limit)->get();
        $leads = NightCalls::leadsFor($rows);

        return [
            'from' => $from->toDateString(), 'to' => $to->toDateString(),
            'count' => $rows->count(),
            'calls' => $rows->map(fn ($r) => NightCalls::present($r, $leads[$r->lead_id] ?? null))->values()->all(),
        ];
    }
}
