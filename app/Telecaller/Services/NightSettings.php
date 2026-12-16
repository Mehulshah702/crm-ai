<?php

namespace App\Telecaller\Services;

use App\CallFollowups\Telecaller\Client;
use App\Models\User;
use App\Telecaller\Models\TelecallerSetting;

/**
 * Night AI settings of one workspace: stored on its telecaller_settings row, pushed to Telecaller (which hands them to
 * the phones that answer), and read back from Telecaller for the list of phones and how ready each one is.
 *
 *   PUT {TELECALLER_API_URL}/api/v1/crm/night-settings   (signed like every Telecaller CRM write)
 *       {company: {setucrm_admin_email}, night_ai: bool, settings: {window_start, window_end, ring_seconds, listen_seconds,
 *        hard_stop_seconds, followup_time, max_answers_per_number_per_night, blocked_numbers[], greeting_en?, greeting_hi?, thanks_en?, thanks_hi?}}
 *   GET  {TELECALLER_API_URL}/api/v1/crm/night-settings?company=<the workspace admin's email>
 *       → {night_ai, night_ai_ready, settings, devices: [{id, name, agent, model, night_enabled, ready, problems[], checked_at}]}   (docs/setucrm-integration.md in Telecaller)
 *
 * A greeting or thanks text left empty is not sent: Telecaller then uses its own default wording with the company's name.
 * The text-to-caller switch and wording stay in SetuCRM (it sends that text itself); they are never pushed.
 */
class NightSettings
{
    public const PATH = '/api/v1/crm/night-settings';

    public const DEFAULTS = [
        'window_start' => '19:00',
        'window_end' => '09:00',
        'ring_seconds' => 18,
        'listen_seconds' => 40,
        'hard_stop_seconds' => 90,
        'followup_time' => '09:00',
        'max_answers_per_number_per_night' => 2,   // spam / repeat-caller limit, 0 = no limit
        'blocked_numbers' => [],                   // never answered (last 10 digits)
        'greeting_en' => null,
        'greeting_hi' => null,
        'thanks_en' => null,
        'thanks_hi' => null,
        'text_caller' => false,
        // The first paragraph is also the SMS (English is one SMS part; Hindi would be several). True for a caller who left a message and for one who did not.
        'text_template' => "Thank you for calling {company}. We will call you first thing tomorrow morning. If you would like to add anything (your name, what you need), please reply here.\n\nधन्यवाद। हम कल सुबह सबसे पहले आपको कॉल करेंगे। कुछ जोड़ना हो (आपका नाम, आपको क्या चाहिए) तो यहीं जवाब दें।",
    ];

    /** The keys Telecaller gets. */
    public const PUSHED = ['window_start', 'window_end', 'ring_seconds', 'listen_seconds', 'hard_stop_seconds', 'followup_time', 'max_answers_per_number_per_night', 'blocked_numbers', 'greeting_en', 'greeting_hi', 'thanks_en', 'thanks_hi'];

    /** Validation rules, used by the settings page and the MCP tool alike. */
    public static function rules(): array
    {
        $time = ['nullable', 'regex:/^([01]\d|2[0-3]):[0-5]\d$/'];

        return [
            'night_ai' => ['nullable', 'boolean'],
            'window_start' => $time,
            'window_end' => $time,
            'ring_seconds' => ['nullable', 'integer', 'between:6,40'],
            'listen_seconds' => ['nullable', 'integer', 'between:10,80'],
            'hard_stop_seconds' => ['nullable', 'integer', 'between:30,180'],
            'followup_time' => $time,
            'max_answers_per_number_per_night' => ['nullable', 'integer', 'between:0,20'],
            'blocked_numbers' => ['nullable', 'array', 'max:200'],
            'blocked_numbers.*' => ['nullable', 'string', 'max:40'],
            'greeting_en' => ['nullable', 'string', 'max:600'],
            'greeting_hi' => ['nullable', 'string', 'max:600'],
            'thanks_en' => ['nullable', 'string', 'max:300'],
            'thanks_hi' => ['nullable', 'string', 'max:300'],
            'text_caller' => ['nullable', 'boolean'],
            'text_template' => ['nullable', 'string', 'max:700'],
        ];
    }

    /** Rules that need two values at once. @return string|null what is wrong, or null */
    public static function check(array $s): ?string
    {
        if (($s['window_start'] ?? null) === ($s['window_end'] ?? null)) {
            return 'The start and the end of the night window must be different times.';
        }
        if ((int) $s['hard_stop_seconds'] < (int) $s['listen_seconds'] + 20) {
            return 'The hard stop must be at least 20 seconds longer than the time the caller has to speak (the greeting plays first).';
        }

        return null;
    }

    /** The workspace's settings with defaults filled in. */
    public static function for(TelecallerSetting $setting): array
    {
        $stored = array_filter((array) $setting->night_settings, fn ($v) => $v !== null && $v !== '');
        $s = array_merge(self::DEFAULTS, $stored);
        // Whatever is stored is kept inside what the phones can do (a bad value never reaches them).
        $s['ring_seconds'] = max(6, min(40, (int) $s['ring_seconds']));
        $s['listen_seconds'] = max(10, min(80, (int) $s['listen_seconds']));
        $s['hard_stop_seconds'] = max(30, min(180, (int) $s['hard_stop_seconds']));
        $s['max_answers_per_number_per_night'] = max(0, min(20, (int) $s['max_answers_per_number_per_night']));
        $s['blocked_numbers'] = self::numbers($s['blocked_numbers']);
        $s['text_caller'] = (bool) $s['text_caller'];

        return ['night_ai' => (bool) $setting->night_ai] + $s;
    }

    /** Only keys we know, trimmed, empty text = null (use Telecaller's default wording). */
    public static function clean(array $data): array
    {
        $out = [];
        foreach (array_keys(self::DEFAULTS) as $key) {
            if (! array_key_exists($key, $data)) {
                continue;
            }
            $v = $data[$key];
            if ($key === 'blocked_numbers') {
                $out[$key] = self::numbers($v);
            } elseif (in_array($key, ['ring_seconds', 'listen_seconds', 'hard_stop_seconds', 'max_answers_per_number_per_night'], true)) {
                $out[$key] = $v === null || $v === '' ? self::DEFAULTS[$key] : (int) $v;
            } elseif ($key === 'text_caller') {
                $out[$key] = (bool) $v;
            } elseif (in_array($key, ['window_start', 'window_end', 'followup_time'], true)) {
                $out[$key] = $v === null || $v === '' ? self::DEFAULTS[$key] : (string) $v;
            } else {
                $v = is_string($v) ? trim($v) : null;
                $out[$key] = $v === '' ? null : $v;
            }
        }

        return $out;
    }

    /** Phone numbers as their last 10 digits, no blanks or repeats, from a list or text with one number per line. @return list<string> */
    public static function numbers(mixed $value): array
    {
        $items = is_array($value) ? $value : preg_split('/[\r\n,;]+/', (string) $value);
        $out = [];
        foreach ((array) $items as $n) {
            $digits = preg_replace('/\D+/', '', (string) $n);
            if (strlen($digits) >= 6) {
                $out[] = substr($digits, -10);
            }
        }

        return array_slice(array_values(array_unique($out)), 0, 200);
    }

    /** Saves the switch and the settings; keys not given keep their value. Does not push. */
    public static function save(TelecallerSetting $setting, ?bool $on, array $data): TelecallerSetting
    {
        $merged = array_merge(array_diff_key(self::for($setting), ['night_ai' => 1]), self::clean($data));
        $setting->forceFill([
            'night_ai' => $on ?? $setting->night_ai,
            'night_settings' => $merged,
        ])->save();

        return $setting;
    }

    /** What Telecaller is sent. */
    public static function payload(TelecallerSetting $setting): array
    {
        $s = self::for($setting);
        $settings = array_filter(array_intersect_key($s, array_flip(self::PUSHED)), fn ($v) => $v !== null && $v !== '');

        return [
            'company' => ['setucrm_admin_email' => User::whereKey($setting->admin_id)->value('email')],
            'night_ai' => $s['night_ai'],
            'settings' => $settings,
        ];
    }

    /**
     * Sends the settings to Telecaller and records whether it worked. The saved values stay either way, and the next save
     * (or the "Send again" button) tries again.
     *
     * @return array{ok: bool, error: string}
     */
    public static function push(TelecallerSetting $setting, ?Client $client = null): array
    {
        if (! Client::configured()) {
            $error = 'Telecaller is not connected: set TELECALLER_API_URL and TELECALLER_API_TOKEN in SetuCRM\'s .env.';
        } else {
            $r = ($client ?? new Client())->put(self::PATH, json_encode(self::payload($setting), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES), 15);
            $error = $r['ok'] ? '' : $r['error'];
        }
        $setting->forceFill($error === ''
            ? ['night_pushed_at' => now(), 'night_push_error' => null]
            : ['night_push_error' => mb_substr($error, 0, 300)])->save();

        return ['ok' => $error === '', 'error' => $error];
    }

    /**
     * What Telecaller itself holds for this workspace: the phones with their readiness, and its own copy of the settings.
     *
     * @return array{ok: bool, error: string, night_ai: ?bool, night_ai_ready: ?bool, settings: array, devices: list<array>}
     */
    public static function remote(int $adminId, ?Client $client = null): array
    {
        $none = ['ok' => false, 'error' => '', 'night_ai' => null, 'night_ai_ready' => null, 'settings' => [], 'devices' => []];
        if (! Client::configured()) {
            return ['error' => 'Telecaller is not connected: set TELECALLER_API_URL and TELECALLER_API_TOKEN in SetuCRM\'s .env.'] + $none;
        }
        $r = ($client ?? new Client())->get(self::PATH, ['company' => (string) User::whereKey($adminId)->value('email')], 15);
        if (! $r['ok']) {
            return ['error' => $r['error']] + $none;
        }
        $json = (array) $r['json'];

        return [
            'ok' => true, 'error' => '',
            'night_ai' => array_key_exists('night_ai', $json) ? (bool) $json['night_ai'] : null,
            'night_ai_ready' => array_key_exists('night_ai_ready', $json) ? (bool) $json['night_ai_ready'] : null,
            'settings' => (array) ($json['settings'] ?? []),
            'devices' => array_values(array_map(fn ($d) => [
                'id' => $d['id'] ?? null,
                'name' => (string) ($d['name'] ?? ''),
                'agent' => (string) ($d['agent'] ?? ''),
                'model' => (string) ($d['model'] ?? ''),
                'night_enabled' => (bool) ($d['night_enabled'] ?? false),
                'ready' => (bool) ($d['ready'] ?? false),
                'problems' => array_values(array_map('strval', (array) ($d['problems'] ?? []))),
                'checked_at' => $d['checked_at'] ?? null,
            ], array_filter((array) ($json['devices'] ?? []), 'is_array'))),
        ];
    }

    /** The keys where Telecaller's copy differs from ours (someone edited the company form there). @return list<string> */
    public static function differences(TelecallerSetting $setting, array $remote): array
    {
        if (! $remote['ok']) {
            return [];
        }
        $mine = self::payload($setting);
        $diff = [];
        if ($remote['night_ai'] !== null && $remote['night_ai'] !== $mine['night_ai']) {
            $diff[] = 'night_ai';
        }
        foreach ($mine['settings'] as $key => $value) {
            if (array_key_exists($key, $remote['settings']) && self::flat($remote['settings'][$key]) !== self::flat($value)) {
                $diff[] = $key;
            }
        }

        return $diff;
    }

    /** A value as a comparable string (lists sorted, so the order of blocked numbers does not matter). */
    private static function flat(mixed $v): string
    {
        if (is_array($v)) {
            $v = array_map('strval', $v);
            sort($v);

            return implode(',', $v);
        }

        return (string) $v;
    }

    /** The text for a caller, with the company's name (and the caller's, when known) filled in. */
    public static function textFor(array $settings, string $company, ?string $callerName = null): string
    {
        $template = trim((string) ($settings['text_template'] ?? '')) ?: self::DEFAULTS['text_template'];

        return trim(strtr($template, ['{company}' => $company, '{name}' => trim((string) $callerName)]));
    }
}
