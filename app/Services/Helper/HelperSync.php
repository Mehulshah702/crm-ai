<?php

namespace App\Services\Helper;

use App\Models\User;
use App\SetuPro\Services\Settings;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

/**
 * Pushes SetuCRM companies and their employees to SetuCRM Helper (helper.setucrm.com) through its incoming webhook
 * POST {url}/api/webhooks/companies (see setu-helper docs/INCOMING_WEBHOOKS.md).
 *
 * The Helper matches a company by email and an employee by company + email, so every push is safe to repeat:
 * "Sync all" sends everything again and only adds what is missing or updates what changed. An existing Helper
 * company's name and password are never changed by it.
 *
 * - New company / employee: HelperSyncObserver queues it and it is sent after the response (see flush()), so a save
 *   in SetuCRM never waits for the Helper and never fails because of it.
 * - The Helper answers with the company's login link; its helper_token is saved on the SetuCRM company when that
 *   company has none yet, so the Helper button in the header opens the right company.
 *
 * Settings (Super admin → Helper sync, stored in setu_settings with admin_id 0) override .env HELPER_URL /
 * HELPER_ADMIN_TOKEN. Each company's last result is kept in setu_settings under its own id.
 */
class HelperSync
{
    public const GLOBAL_ID = 0;

    /** Helper allows 60 requests a minute per token; "Sync all" waits this long between calls. */
    private const PAUSE_MS = 1100;

    private const CHUNK = 500;

    private const PROGRESS_KEY = 'helper_sync.progress';

    /** company id => ['full' => bool, 'employees' => [id => true]] waiting for flush(). */
    private static array $pending = [];

    private static bool $flushRegistered = false;

    /** Plain password of a company being created (lower-cased email => password), sent once on create. */
    private static array $passwords = [];

    // ---------------------------------------------------------------- settings

    public static function url(): string
    {
        $url = Settings::get(self::GLOBAL_ID, 'helper.url') ?: config('services.helper.url') ?: 'https://helper.setucrm.com';

        return rtrim(trim($url), '/');
    }

    public static function token(): ?string
    {
        $token = Settings::get(self::GLOBAL_ID, 'helper.admin.key') ?: config('services.helper.token');

        return $token ? trim($token) : null;
    }

    /** True unless the super admin switched automatic pushing off. */
    public static function autoPush(): bool
    {
        return Settings::get(self::GLOBAL_ID, 'helper.auto', '1') !== '0';
    }

    public static function configured(): bool
    {
        return self::token() !== null;
    }

    /** The Helper's shortest password for an employee (a company needs 8). */
    private const EMPLOYEE_PASSWORD_MIN = 6;

    /**
     * Remembers a password typed in SetuCRM (new company, new employee, changed password) so the Helper gets the
     * same one with the next push for that email. Kept in memory for this request only, then forgotten once sent.
     * Otherwise the stored bcrypt hash is sent (employeeRow), so "Sync all" also gives every employee their login.
     */
    public static function rememberPassword(?string $email, ?string $password): void
    {
        if ($email && is_string($password) && strlen($password) >= self::EMPLOYEE_PASSWORD_MIN) {
            self::$passwords[strtolower(trim($email))] = $password;
        }
    }

    public static function hasPassword(?string $email): bool
    {
        return $email !== null && isset(self::$passwords[strtolower(trim($email))]);
    }

    // ---------------------------------------------------------------- automatic push (observer)

    /** A company was created: send it (with any employees it already has) after the response. */
    public static function queueCompany(int $companyId): void
    {
        self::$pending[$companyId] = ['full' => true, 'employees' => self::$pending[$companyId]['employees'] ?? []];
        self::registerFlush();
    }

    /** An employee was created: send it (with its company, which the Helper creates if missing). */
    public static function queueEmployee(int $companyId, int $employeeId): void
    {
        self::$pending[$companyId] ??= ['full' => false, 'employees' => []];
        self::$pending[$companyId]['employees'][$employeeId] = true;
        self::registerFlush();
    }

    private static function registerFlush(): void
    {
        if (self::$flushRegistered) {
            return;
        }
        self::$flushRegistered = true;
        // Runs once the response is sent (roles are assigned by then, so designation and the Admin check are right).
        app()->terminating(fn () => self::flush());
    }

    public static function flush(): void
    {
        $pending = self::$pending;
        self::$pending = [];
        self::$flushRegistered = false;

        if (! $pending || ! self::configured() || ! self::autoPush()) {
            return;
        }

        foreach ($pending as $companyId => $what) {
            try {
                $company = self::company($companyId);
                if (! $company) {
                    continue;
                }
                $ids = $what['full'] ? null : array_keys($what['employees']);
                self::syncCompany($company, $ids);
            } catch (\Throwable $e) {
                Log::warning('Helper sync failed', ['company_id' => $companyId, 'error' => $e->getMessage()]);
            }
        }
    }

    // ---------------------------------------------------------------- sending

    /** A SetuCRM company (a user with the Admin role), or null. */
    public static function company(int $id): ?User
    {
        $user = User::find($id);

        return $user && ! $user->is_super_admin && $user->hasRole('Admin') ? $user : null;
    }

    /** All companies, oldest first. */
    public static function companies()
    {
        return User::role('Admin')->where('is_super_admin', false)->orderBy('id')->get();
    }

    /** The company's employees: its users, without the company login itself and without super admins. */
    public static function employeesQuery(User $company)
    {
        return User::with('roles')
            ->where('admin_id', $company->id)
            ->where('is_super_admin', false)
            ->whereDoesntHave('roles', fn ($q) => $q->where('name', 'Admin'))
            ->orderBy('id');
    }

    /**
     * Sends the company and its employees (all of them, or only $employeeIds). Returns
     * ['ok' => bool, 'employees' => int, 'created' => ?bool, 'error' => ?string] and records it on the company.
     */
    public static function syncCompany(User $company, ?array $employeeIds = null, bool $pace = false): array
    {
        if (! self::configured()) {
            return ['ok' => false, 'employees' => 0, 'created' => null, 'error' => 'No Helper admin token set.'];
        }

        $query = self::employeesQuery($company);
        if ($employeeIds !== null) {
            $query->whereIn('id', $employeeIds ?: [0]);
        }
        $employees = $query->get()->map(fn (User $u) => self::employeeRow($u))->values()->all();

        // One call per 500 employees; the company is matched by email, so repeating it is harmless.
        $chunks = $employees ? array_chunk($employees, self::CHUNK) : [[]];
        $created = null;
        $sent = 0;
        $error = null;

        foreach ($chunks as $i => $chunk) {
            if ($i > 0 && $pace) {
                usleep(self::PAUSE_MS * 1000);
            }
            $result = self::post(self::companyPayload($company, $chunk));
            if (! $result['ok']) {
                $error = $result['error'];
                break;
            }
            $created ??= $result['json']['created'] ?? null;
            $sent += count($chunk);
            // Sent once, then forgotten.
            unset(self::$passwords[strtolower(trim((string) $company->email))]);
            foreach ($chunk as $row) {
                if (isset($row['password'])) {
                    unset(self::$passwords[$row['email']]);
                }
            }
            self::saveLoginToken($company, $result['json']['company']['login_link'] ?? null);
            Settings::put($company->id, ['helper.company_id' => (string) ($result['json']['company']['id'] ?? '')]);
        }

        Settings::put($company->id, [
            'helper.synced_at' => now()->toIso8601String(),
            'helper.sync_error' => $error ? mb_substr($error, 0, 500) : null,
        ]);

        return ['ok' => $error === null, 'employees' => $sent, 'created' => $created, 'error' => $error];
    }

    public static function companyPayload(User $company, array $employees): array
    {
        $data = ['name' => mb_substr((string) $company->name, 0, 255), 'email' => strtolower(trim((string) $company->email))];

        $password = self::$passwords[$data['email']] ?? null;
        if ($password !== null && strlen($password) >= 8) {
            $data['password'] = $password;   // only used by the Helper when it creates the company
        }

        return ['company' => $data, 'employees' => $employees];
    }

    /** One SetuCRM user as a Helper employee (fields the Helper accepts, invalid values left out). */
    public static function employeeRow(User $user): array
    {
        $email = strtolower(trim((string) $user->email));
        $phone = trim(preg_replace('/[^0-9+\-\s().]/', '', (string) $user->phone));
        $roles = $user->relationLoaded('roles') ? $user->roles->pluck('name')->implode(', ') : '';

        $validEmail = filter_var($email, FILTER_VALIDATE_EMAIL) && strlen($email) <= 255;

        return array_filter([
            'name' => mb_substr(trim((string) $user->name) ?: $email ?: 'Employee '.$user->id, 0, 255),
            'email' => $validEmail ? $email : null,
            // Lets the employee log in to the Helper with the same password as in SetuCRM: the password just typed,
            // or else the bcrypt hash SetuCRM stores (the Helper keeps it as it is), so "Sync all" sends it too.
            'password' => $validEmail && strlen(self::$passwords[$email] ?? '') <= 200 ? (self::$passwords[$email] ?? null) : null,
            'password_hash' => $validEmail && ! isset(self::$passwords[$email]) ? self::bcryptHash($user) : null,
            'phone' => $phone !== '' ? mb_substr($phone, 0, 30) : null,
            'designation' => $roles !== '' ? mb_substr($roles, 0, 255) : null,
            'joined_on' => $user->created_at?->toDateString(),
            'is_active' => true,
            'notes' => $user->note ? mb_substr((string) $user->note, 0, 5000) : null,
        ], fn ($v) => $v !== null);
    }

    /** The user's stored password when it is a bcrypt hash the Helper accepts, else null. */
    private static function bcryptHash(User $user): ?string
    {
        $hash = (string) $user->getRawOriginal('password');

        return preg_match('/^\$2[aby]\$\d{2}\$[.\/A-Za-z0-9]{53}$/', $hash) ? $hash : null;
    }

    /** POST to the Helper, waiting out one 429. */
    private static function post(array $payload): array
    {
        $url = self::url().'/api/webhooks/companies';

        for ($attempt = 1; $attempt <= 2; $attempt++) {
            try {
                $response = Http::withToken(self::token())->acceptJson()->timeout(20)->connectTimeout(5)->post($url, $payload);
            } catch (\Throwable $e) {
                return ['ok' => false, 'json' => null, 'error' => 'Could not reach the Helper: '.$e->getMessage()];
            }

            if ($response->status() === 429 && $attempt === 1) {
                sleep(min(65, max(1, (int) ($response->header('Retry-After') ?: 30))));

                continue;
            }

            if ($response->successful()) {
                return ['ok' => true, 'json' => $response->json() ?? [], 'error' => null];
            }

            $json = $response->json();
            $detail = $json['message'] ?? null;
            if (! empty($json['errors']) && is_array($json['errors'])) {
                $detail = collect($json['errors'])->flatten()->take(3)->implode(' ');
            }

            return ['ok' => false, 'json' => $json, 'error' => 'Helper answered '.$response->status().($detail ? ': '.$detail : '')];
        }

        return ['ok' => false, 'json' => null, 'error' => 'Helper answered 429: too many requests'];
    }

    /** Saves the Helper login token on the company when it has none yet (never overwrites one set by hand). */
    private static function saveLoginToken(User $company, ?string $loginLink): void
    {
        if (! $loginLink || trim((string) $company->helper_token) !== '') {
            return;
        }
        parse_str((string) parse_url($loginLink, PHP_URL_QUERY), $query);
        $token = trim((string) ($query['helper_token'] ?? ''));
        if ($token !== '' && strlen($token) <= 255) {
            $company->forceFill(['helper_token' => $token])->saveQuietly();
        }
    }

    // ---------------------------------------------------------------- sync all

    public static function progress(): ?array
    {
        return Cache::get(self::PROGRESS_KEY);
    }

    public static function running(): bool
    {
        $p = self::progress();

        // A run that stopped updating for 10 minutes (process killed) is not running any more.
        return $p && ($p['running'] ?? false) && now()->timestamp - ($p['updated_at'] ?? 0) < 600;
    }

    /**
     * Sends every company with all its employees, one call a little over a second apart (Helper allows 60 a
     * minute). Progress is kept in the cache for the Helper sync page. $tick is called after each company.
     */
    public static function syncAll(?callable $tick = null): array
    {
        $companies = self::companies();
        $p = [
            'running' => true, 'total' => $companies->count(), 'done' => 0, 'ok' => 0, 'failed' => 0,
            'employees' => 0, 'errors' => [], 'started_at' => now()->toIso8601String(), 'finished_at' => null,
            'updated_at' => now()->timestamp,
        ];
        Cache::put(self::PROGRESS_KEY, $p, now()->addDay());

        foreach ($companies as $i => $company) {
            if ($i > 0) {
                usleep(self::PAUSE_MS * 1000);
            }
            try {
                $r = self::syncCompany($company, null, true);
            } catch (\Throwable $e) {
                $r = ['ok' => false, 'employees' => 0, 'error' => $e->getMessage()];
            }

            $p['done']++;
            $p['employees'] += $r['employees'];
            $r['ok'] ? $p['ok']++ : $p['failed']++;
            if (! $r['ok'] && count($p['errors']) < 20) {
                $p['errors'][] = $company->name.' ('.$company->email.'): '.$r['error'];
            }
            $p['updated_at'] = now()->timestamp;
            Cache::put(self::PROGRESS_KEY, $p, now()->addDay());
            if ($tick) {
                $tick($company, $r);
            }
        }

        $p['running'] = false;
        $p['finished_at'] = now()->toIso8601String();
        Cache::put(self::PROGRESS_KEY, $p, now()->addDays(30));

        return $p;
    }
}
