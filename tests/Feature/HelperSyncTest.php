<?php

namespace Tests\Feature;

use App\Http\Controllers\Admin\HelperLinkController;
use App\Models\Role;
use App\Models\User;
use App\Services\Helper\HelperSync;
use App\SetuPro\Services\Settings;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

/**
 * New companies and employees go to SetuCRM Helper (POST /api/webhooks/companies), and the super admin can send all
 * of them. Builds only the tables it needs, so it runs on sqlite.
 */
class HelperSyncTest extends TestCase
{
    private const URL = 'https://helper.test/api/webhooks/companies';

    protected function setUp(): void
    {
        parent::setUp();

        // Settings and HelperSync keep per-process state; each test has a fresh database.
        foreach ([[Settings::class, 'cache'], [HelperSync::class, 'pending'], [HelperSync::class, 'passwords']] as [$class, $prop]) {
            (new \ReflectionProperty($class, $prop))->setValue(null, []);
        }

        Schema::create('users', function (Blueprint $t) {
            $t->id();
            $t->boolean('is_super_admin')->default(false);
            $t->unsignedBigInteger('admin_id')->nullable();
            $t->unsignedBigInteger('created_by')->nullable();
            $t->string('name');
            $t->string('email')->unique();
            $t->string('phone')->nullable();
            $t->string('helper_token')->nullable();
            $t->string('domain')->nullable();
            $t->text('note')->nullable();
            $t->string('password');
            $t->string('profile_pic')->nullable();
            $t->rememberToken();
            $t->timestamp('email_verified_at')->nullable();
            $t->timestamps();
        });
        Schema::create('roles', function (Blueprint $t) {
            $t->id();
            $t->unsignedBigInteger('admin_id')->nullable();
            $t->string('name');
            $t->string('guard_name');
            $t->timestamps();
        });
        Schema::create('permissions', function (Blueprint $t) {
            $t->id();
            $t->string('name');
            $t->string('guard_name');
            $t->timestamps();
        });
        Schema::create('model_has_roles', function (Blueprint $t) {
            $t->unsignedBigInteger('role_id');
            $t->string('model_type');
            $t->unsignedBigInteger('model_id');
        });
        Schema::create('model_has_permissions', function (Blueprint $t) {
            $t->unsignedBigInteger('permission_id');
            $t->string('model_type');
            $t->unsignedBigInteger('model_id');
        });
        Schema::create('role_has_permissions', function (Blueprint $t) {
            $t->unsignedBigInteger('permission_id');
            $t->unsignedBigInteger('role_id');
        });
        Schema::create('setu_settings', function (Blueprint $t) {
            $t->id();
            $t->unsignedBigInteger('admin_id');
            $t->string('key', 80);
            $t->text('value')->nullable();
            $t->unsignedBigInteger('updated_by')->nullable();
            $t->timestamps();
            $t->unique(['admin_id', 'key']);
        });

        Role::create(['name' => 'Admin', 'guard_name' => 'web']);
        config(['services.helper.url' => 'https://helper.test', 'services.helper.token' => 'sk_admin_test']);
        Http::preventStrayRequests();
    }

    private function fakeHelper(): void
    {
        Http::fake([self::URL => fn (Request $r) => Http::response([
            'created' => true,
            'company' => [
                'id' => 77, 'name' => $r['company']['name'], 'email' => $r['company']['email'],
                'login_link' => 'https://helper.test/?helper_token=tok_'.$r['company']['email'].'&company_name=x',
            ],
            'employees' => [],
        ], 201)]);
    }

    private function company(string $email = 'owner@acme.com', array $extra = []): User
    {
        $c = User::create(['name' => 'Acme Agro', 'email' => $email, 'password' => 'secret123'] + $extra);
        $c->assignRole('Admin');

        return $c;
    }

    private function employee(User $company, string $email, array $extra = []): User
    {
        $role = Role::where('name', 'Sales Executive')->first() ?? Role::create(['name' => 'Sales Executive', 'guard_name' => 'web', 'admin_id' => $company->id]);
        $u = User::create(['name' => 'Ravi Kumar', 'email' => $email, 'password' => 'x', 'admin_id' => $company->id, 'created_by' => $company->id] + $extra);
        $u->syncRoles([$role]);

        return $u;
    }

    public function test_new_company_and_employee_are_sent_after_the_response(): void
    {
        $this->fakeHelper();

        HelperSync::rememberPassword('Owner@Acme.com', 'company-pass-1');
        $company = $this->company();
        $this->employee($company, 'Ravi@Acme.com', ['phone' => '+91 98765 43210 ext', 'note' => 'Handles Gujarat']);

        Http::assertNothingSent();   // nothing during the save itself
        HelperSync::flush();

        Http::assertSentCount(1);
        Http::assertSent(function (Request $r) {
            return $r->url() === self::URL
                && $r->hasHeader('Authorization', 'Bearer sk_admin_test')
                && $r['company'] === ['name' => 'Acme Agro', 'email' => 'owner@acme.com', 'password' => 'company-pass-1']
                && count($r['employees']) === 1
                && $r['employees'][0]['email'] === 'ravi@acme.com'
                && $r['employees'][0]['phone'] === '+91 98765 43210'
                && $r['employees'][0]['designation'] === 'Sales Executive'
                && $r['employees'][0]['notes'] === 'Handles Gujarat'
                && $r['employees'][0]['joined_on'] === now()->toDateString();
        });

        // The Helper login token is saved on the company, and the result is recorded.
        $this->assertSame('tok_owner@acme.com', $company->fresh()->helper_token);
        $this->assertSame('77', Settings::get($company->id, 'helper.company_id'));
        $this->assertNull(Settings::get($company->id, 'helper.sync_error'));
    }

    public function test_an_existing_helper_token_is_not_overwritten(): void
    {
        $this->fakeHelper();
        $company = $this->company('a@b.com', ['helper_token' => 'set-by-hand']);
        HelperSync::flush();

        Http::assertSentCount(1);
        $this->assertSame('set-by-hand', $company->fresh()->helper_token);
    }

    public function test_new_employee_of_an_existing_company_sends_only_that_employee(): void
    {
        $this->fakeHelper();
        $company = $this->company();
        $this->employee($company, 'one@acme.com');
        HelperSync::flush();

        $this->employee($company, 'two@acme.com');
        HelperSync::flush();

        $last = Http::recorded()->last()[0];
        $this->assertSame(['two@acme.com'], array_column($last['employees'], 'email'));
        $this->assertArrayNotHasKey('password', $last['company']);
    }

    public function test_nothing_is_sent_without_a_token_or_with_automatic_sending_off(): void
    {
        Http::fake();
        config(['services.helper.token' => null]);
        $this->company('x@y.com');
        HelperSync::flush();

        config(['services.helper.token' => 'sk_admin_test']);
        Settings::put(HelperSync::GLOBAL_ID, ['helper.auto' => '0']);
        $this->company('p@q.com');
        HelperSync::flush();

        Http::assertNothingSent();
    }

    public function test_sync_all_sends_every_company_with_all_its_employees(): void
    {
        $a = $this->company('a@acme.com');
        $this->employee($a, 'e1@acme.com');
        $this->employee($a, 'e2@acme.com');
        $b = $this->company('b@acme.com');
        // A super admin is neither a company nor an employee.
        User::create(['name' => 'Root', 'email' => 'root@setu.com', 'password' => 'x', 'is_super_admin' => true, 'admin_id' => $a->id]);
        HelperSync::flush();   // drop what the creations queued; test syncAll alone

        Http::fake([self::URL => Http::sequence()
            ->push(['created' => false, 'company' => ['id' => 1]], 200)
            ->push(['message' => 'The given data was invalid.', 'errors' => ['company.email' => ['bad']]], 422)]);

        $p = HelperSync::syncAll();

        $this->assertSame(['total' => 2, 'done' => 2, 'ok' => 1, 'failed' => 1, 'employees' => 2],
            array_intersect_key($p, array_flip(['total', 'done', 'ok', 'failed', 'employees'])));
        $this->assertFalse($p['running']);
        $this->assertStringContainsString('Helper answered 422: bad', $p['errors'][0]);

        $sent = Http::recorded();
        $this->assertSame(['e1@acme.com', 'e2@acme.com'], array_column($sent[0][0]['employees'], 'email'));
        $this->assertSame([], $sent[1][0]['employees']);
        $this->assertSame('Helper answered 422: bad', Settings::get($b->id, 'helper.sync_error'));
    }

    public function test_a_helper_that_cannot_be_reached_does_not_break_the_save(): void
    {
        Http::fake(fn () => throw new ConnectionException('timed out'));
        $company = $this->company();
        HelperSync::flush();

        $this->assertNotNull($company->fresh());
        $this->assertStringContainsString('Could not reach the Helper', Settings::get($company->id, 'helper.sync_error'));
    }

    public function test_super_admin_form_creates_the_helper_company_with_the_same_password(): void
    {
        $this->fakeHelper();
        $super = User::create(['name' => 'Root', 'email' => 'root@setu.com', 'password' => 'x', 'is_super_admin' => true]);

        $this->actingAs($super)->post('/superadmin/company', [
            'name' => 'Acme Agro', 'email' => 'owner@acme.com', 'password' => 'company-pass-1',
            'password_confirmation' => 'company-pass-1', 'created_by' => $super->id,
        ])->assertRedirect(route('superadmin.company.index'));
        $this->app->terminate();   // what happens after the response is sent

        Http::assertSent(fn (Request $r) => $r['company'] === ['name' => 'Acme Agro', 'email' => 'owner@acme.com', 'password' => 'company-pass-1']);
        $this->assertSame('tok_owner@acme.com', User::where('email', 'owner@acme.com')->value('helper_token'));
    }

    public function test_helper_sync_page_settings_and_buttons(): void
    {
        $this->fakeHelper();
        $super = User::create(['name' => 'Root', 'email' => 'root@setu.com', 'password' => 'x', 'is_super_admin' => true]);
        $company = $this->company();
        HelperSync::flush();

        $this->actingAs($super)->get('/superadmin/helper-sync')->assertOk()
            ->assertSee('Sync all companies &amp; employees', false)->assertSee('Acme Agro')->assertSee('Sent');

        $this->post('/superadmin/helper-sync/settings', ['url' => 'https://helper.test/', 'token' => 'sk_admin_saved', 'auto' => '1'])->assertRedirect();
        $this->assertSame('sk_admin_saved', HelperSync::token());
        $this->assertNotSame('sk_admin_saved', \DB::table('setu_settings')->where('key', 'helper.admin.key')->value('value'));   // encrypted

        $this->post("/superadmin/helper-sync/company/{$company->id}")->assertSessionHas('success');
        $this->post('/superadmin/helper-sync/all')->assertSessionHas('success');
        $this->app->terminate();
        $this->assertSame(1, HelperSync::progress()['ok']);

        $this->actingAs($company)->get('/superadmin/helper-sync')->assertForbidden();
    }

    public function test_employee_password_is_sent_on_create_and_on_change_and_sync_all_sends_the_hash(): void
    {
        $this->fakeHelper();
        $company = $this->company();
        HelperSync::flush();

        // New employee with a typed password: sent with it.
        HelperSync::rememberPassword('akshay@acme.com', 'akshay-pass');
        $akshay = $this->employee($company, 'Akshay@Acme.com');
        HelperSync::flush();
        $row = Http::recorded()->last()[0]['employees'][0];
        $this->assertSame(['akshay@acme.com', 'akshay-pass'], [$row['email'], $row['password']]);
        $this->assertFalse(HelperSync::hasPassword('akshay@acme.com'));   // forgotten once sent

        // Other changes do not push; a new password pushes only that employee, with the new password.
        $akshay->update(['phone' => '123']);
        HelperSync::rememberPassword('akshay@acme.com', 'new-pass-2');
        $akshay->update(['password' => 'hashed-elsewhere']);
        HelperSync::flush();
        Http::assertSentCount(3);
        $last = Http::recorded()->last()[0];
        $this->assertSame([['akshay@acme.com', 'new-pass-2']], array_map(fn ($r) => [$r['email'], $r['password']], $last['employees']));
        $this->assertArrayNotHasKey('password', $last['company']);

        $this->assertArrayNotHasKey('password_hash', $last['employees'][0]);   // the typed password wins

        // "Sync all" has no plain passwords: it sends the stored bcrypt hash, so the same password works in the Helper.
        HelperSync::syncAll();
        $row = Http::recorded()->last()[0]['employees'][0];
        $this->assertArrayNotHasKey('password', $row);
        $this->assertSame($akshay->fresh()->getRawOriginal('password'), $row['password_hash']);
        $this->assertTrue(password_verify('hashed-elsewhere', $row['password_hash']));
    }

    public function test_short_password_or_no_email_is_left_out(): void
    {
        $this->fakeHelper();
        $company = $this->company();
        HelperSync::rememberPassword('tiny@acme.com', '12345');   // Helper needs 6+
        $this->employee($company, 'tiny@acme.com');
        HelperSync::rememberPassword('not-an-email', 'long-enough');
        $this->employee($company, 'not-an-email');
        HelperSync::flush();

        foreach (Http::recorded()->last()[0]['employees'] as $row) {
            $this->assertArrayNotHasKey('password', $row);
            if (! isset($row['email'])) {
                $this->assertArrayNotHasKey('password_hash', $row);   // no login without an email
            }
        }
    }

    public function test_typed_employee_password_is_sent_after_the_response(): void
    {
        $this->fakeHelper();
        $company = $this->company();
        HelperSync::flush();

        HelperSync::rememberPassword('ravi@acme.com', 'ravi-pass-1');   // what the Users screen and MCP create_user do
        $this->employee($company, 'ravi@acme.com');
        $this->app->terminate();

        Http::assertSent(fn (Request $r) => ($r['employees'][0]['password'] ?? null) === 'ravi-pass-1');
    }

    public function test_employee_helper_button_opens_a_signed_link_without_the_company_token(): void
    {
        Http::fake();
        $company = $this->company('owner@acme.com', ['helper_token' => 'tok_company_123456']);
        $employee = $this->employee($company, 'Ravi@Acme.com');
        HelperSync::flush();

        $now = 1_800_000_000;
        $link = HelperLinkController::employeeLink($employee, $now);
        parse_str((string) parse_url($link, PHP_URL_QUERY), $q);

        $this->assertStringStartsWith('https://helper.test/?', $link);
        $this->assertStringNotContainsString('tok_company_123456', $link);
        $this->assertSame(['helper_employee', 'company_name', 'expires', 'signature'], array_keys($q));
        $this->assertSame('ravi@acme.com', $q['helper_employee']);
        $this->assertSame('Acme Agro', $q['company_name']);
        $this->assertSame((string) ($now + 300), $q['expires']);
        // Same text and key the Helper checks (Employee::signedLinkPayload / findBySignedLink).
        $this->assertSame(hash_hmac('sha256', 'employee|acme agro|ravi@acme.com|'.($now + 300), 'tok_company_123456'), $q['signature']);

        // The company login itself, and an employee of a company without a Helper token, get no employee link.
        $this->assertNull(HelperLinkController::employeeLink($company));
        $company->forceFill(['helper_token' => null])->saveQuietly();
        $this->assertNull(HelperLinkController::employeeLink($employee->fresh()));

        $this->actingAs($employee->fresh())->get('/helper/open')->assertNotFound();
        $company->forceFill(['helper_token' => 'tok_company_123456'])->saveQuietly();
        $this->actingAs($employee->fresh())->get('/helper/open')
            ->assertRedirectContains('https://helper.test/?helper_employee=ravi%40acme.com')
            ->assertHeader('Referrer-Policy', 'no-referrer');
    }
}
