<?php

namespace Tests\Unit;

use App\Models\Contact;
use App\Models\ContactCompanyEmail;
use App\Models\ContactCompanyPhone;
use App\Models\Lead;
use App\Models\Role;
use App\SetuSms\Sync\ChangeLog;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\RateLimiter;

/**
 * The calls Setu-SMS makes to keep its own database in step (POST /api/setusms/v1/...): the signature, then every endpoint of docs/setu-sms-sync.md.
 * DB_CONNECTION=mysql DB_DATABASE=setucrm_test php vendor/phpunit/phpunit/phpunit tests/Unit/SetuSmsSyncApiTest.php
 */
class SetuSmsSyncApiTest extends SyncTestCase
{
    private function company(array $more = []): array
    {
        return ['admin_id' => $this->owner->id] + $more;
    }

    // ---------------------------------------------------------------- the signature

    public function test_every_call_is_refused_unless_signed_with_the_shared_secret(): void
    {
        foreach (['companies', 'auth/check', 'directory', 'rows', 'changes', 'fingerprint', 'render', 'timeline'] as $path) {
            $this->sync($path, $this->company(), 'wrong-secret')->assertStatus(401)->assertJsonPath('code', 'bad_signature');
            $this->sync($path, $this->company(), 's3cret', 'deadbeef')->assertStatus(401);
            $this->sync($path, $this->company(), 's3cret', null, now()->subMinutes(10)->timestamp)->assertStatus(401);   // an old, replayed call
            $this->call('POST', '/api/setusms/v1/'.$path, [], [], [], ['CONTENT_TYPE' => 'application/json', 'HTTP_ACCEPT' => 'application/json'], '{}')->assertStatus(401);   // no headers at all
        }
        // a signature made the OTHER way round (SetuCRM -> Setu-SMS, without the "setusms-event." prefix) is no good here either
        $json = json_encode($this->company());
        $ts = (string) now()->timestamp;
        $this->call('POST', '/api/setusms/v1/directory', [], [], [], ['CONTENT_TYPE' => 'application/json', 'HTTP_ACCEPT' => 'application/json', 'HTTP_X_SETUSMS_TIMESTAMP' => $ts,
            'HTTP_X_SETUSMS_SIGNATURE' => \App\SetuSms\SetuSms::sign($ts, $json, 's3cret')], $json)->assertStatus(401);
    }

    public function test_with_the_link_off_the_door_is_shut_for_everyone(): void
    {
        config(['services.setu_sms.secret' => '']);
        $this->sync('directory', $this->company(), '')->assertStatus(503)->assertJsonPath('code', 'disabled');
        $this->sync('companies', [], 'anything')->assertStatus(503);
    }

    public function test_a_company_that_is_not_one_is_refused_and_a_switched_off_company_is_left_out(): void
    {
        $this->sync('directory', ['admin_id' => $this->ravi->id])->assertStatus(404)->assertJsonPath('code', 'no_company');   // an employee is not a company
        $this->sync('directory', ['admin_id' => 999999])->assertStatus(404);
        $this->sync('directory', [])->assertStatus(422)->assertJsonPath('code', 'invalid');

        DB::table('setu_settings')->insert(['admin_id' => $this->owner->id, 'key' => 'setusms.sync', 'value' => '0', 'created_at' => now(), 'updated_at' => now()]);
        $this->sync('directory', $this->company())->assertStatus(403)->assertJsonPath('code', 'company_off');
        $this->assertSame([$this->otherOwner->id], array_column($this->sync('companies')->assertOk()->json('companies'), 'id'));
    }

    // ---------------------------------------------------------------- companies

    public function test_companies_are_the_owner_accounts_only(): void
    {
        $super = \App\Models\User::factory()->create(['name' => 'Super', 'is_super_admin' => true]);
        $r = $this->sync('companies')->assertOk();
        $ids = array_column($r->json('companies'), 'id');
        $this->assertContains($this->owner->id, $ids);
        $this->assertContains($this->otherOwner->id, $ids);
        $this->assertNotContains($this->ravi->id, $ids);
        $this->assertNotContains($super->id, $ids);
        $this->assertSame('Owner', collect($r->json('companies'))->firstWhere('id', $this->owner->id)['name']);
    }

    public function test_an_owner_stored_with_its_own_id_as_admin_id_is_a_company_too(): void
    {
        // older accounts are stored this way; SetuCRM everywhere else reads the owner as `admin_id ?? id`
        $legacy = \App\Models\User::factory()->create(['name' => 'Legacy owner']);
        $legacy->forceFill(['admin_id' => $legacy->id])->save();

        $this->assertContains($legacy->id, array_column($this->sync('companies')->assertOk()->json('companies'), 'id'));
        $this->sync('directory', ['admin_id' => $legacy->id])->assertOk();   // not refused as no_company
        $this->assertNotContains($this->ravi->id, array_column($this->sync('companies')->json('companies'), 'id'), 'an employee is still not a company');
    }

    // ---------------------------------------------------------------- auth/check

    public function test_a_password_is_checked_by_email_or_by_phone_in_any_format_and_no_secret_leaves(): void
    {
        $this->ravi->update(['phone' => '+91 90000-00001']);
        $this->owner->update(['email' => 'owner@acme.test']);

        foreach (['ravi' => [$this->ravi->email, 'password'], 'phone' => ['9000000001', 'password'], 'zero' => ['09000000001', 'password'], 'plus' => ['+91 90000 00001', 'password']] as $case => [$login, $pass]) {
            $r = $this->sync('auth/check', ['login' => $login, 'password' => $pass])->assertOk()->assertJsonPath('ok', true);
            $this->assertSame($this->ravi->id, $r->json('user.id'), $case);
            $this->assertSame($this->owner->id, $r->json('user.company_id'));
            $this->assertSame($this->owner->id, $r->json('user.admin_id'));
        }
        $o = $this->sync('auth/check', ['login' => 'owner@acme.test', 'password' => 'password'])->assertOk();
        $this->assertNull($o->json('user.admin_id'));
        $this->assertSame($this->owner->id, $o->json('user.company_id'));
        $this->assertFalse($o->json('user.is_super_admin'));

        $body = $o->getContent();
        foreach (['password', 'remember_token', 'helper_token', '$2y$'] as $secret) {
            $this->assertStringNotContainsString($secret, $body);
        }
        $this->assertEqualsCanonicalizing(['id', 'name', 'email', 'phone', 'is_super_admin', 'admin_id', 'company_id'], array_keys($o->json('user')));
    }

    public function test_a_wrong_password_an_unknown_login_and_an_empty_one_are_all_just_bad_credentials(): void
    {
        $this->sync('auth/check', ['login' => $this->ravi->email, 'password' => 'nope'])->assertStatus(401)->assertExactJson(['ok' => false, 'code' => 'bad_credentials']);
        $this->sync('auth/check', ['login' => 'nobody@nowhere.test', 'password' => 'password'])->assertStatus(401)->assertJsonPath('code', 'bad_credentials');
        $this->sync('auth/check', ['login' => '12', 'password' => 'password'])->assertStatus(401);   // too short to be a number
        $this->sync('auth/check', ['login' => $this->ravi->email])->assertStatus(422);
    }

    public function test_the_password_check_is_throttled_per_login_and_a_right_password_clears_the_count(): void
    {
        $login = $this->ravi->email;
        RateLimiter::clear('setusms-auth:'.sha1(mb_strtolower($login)));
        for ($i = 0; $i < 5; $i++) {
            $this->sync('auth/check', ['login' => $login, 'password' => 'wrong'])->assertStatus(401);
        }
        $this->sync('auth/check', ['login' => $login, 'password' => 'password'])->assertOk();   // clears
        for ($i = 0; $i < 10; $i++) {
            $this->sync('auth/check', ['login' => $login, 'password' => 'wrong'])->assertStatus(401);
        }
        $r = $this->sync('auth/check', ['login' => $login, 'password' => 'password'])->assertStatus(429);
        $this->assertSame('throttled', $r->json('code'));
        $this->assertFalse($r->json('ok'));
        // another login is not affected
        $this->sync('auth/check', ['login' => $this->owner->email, 'password' => 'password'])->assertOk();
    }

    // ---------------------------------------------------------------- directory

    public function test_a_global_role_without_a_company_is_sent_with_its_permissions_and_the_people_who_hold_it(): void
    {
        // roles made before roles became company-scoped (and the demo / seeded ones) have admin_id NULL: people hold them, so the website needs them to judge who may sign in
        $global = Role::create(['name' => 'Employee', 'guard_name' => 'web']);
        $global->givePermissionTo('sms_chat.view');
        $theirs = Role::create(['name' => 'Employee', 'guard_name' => 'web', 'admin_id' => $this->otherOwner->id]);
        $this->ravi->assignRole($global);
        $this->otherOwner->assignRole($theirs);

        $t = $this->sync('directory', $this->company())->assertOk()->json('tables');
        $this->assertContains($global->id, array_column($t['roles'], 'id'));
        $this->assertNotContains($theirs->id, array_column($t['roles'], 'id'), 'another company\'s own role still stays out');
        $this->assertContains([$global->id, $this->ravi->id], array_map(fn ($m) => [$m['role_id'], $m['model_id']], $t['model_has_roles']));
        $perm = DB::table('permissions')->where('name', 'sms_chat.view')->value('id');
        $this->assertContains([$global->id, (int) $perm], array_map(fn ($m) => [$m['role_id'], $m['permission_id']], $t['role_has_permissions']));
    }

    public function test_the_directory_carries_the_people_roles_pipelines_templates_and_only_this_companys(): void
    {
        $role = Role::create(['name' => 'Employee', 'guard_name' => 'web', 'admin_id' => $this->owner->id]);
        $theirRole = Role::create(['name' => 'Employee', 'guard_name' => 'web', 'admin_id' => $this->otherOwner->id]);
        $this->ravi->assignRole($role);
        $this->otherOwner->assignRole($theirRole);
        $mine = $this->template('Price', 'Rs ##lead_value##');
        $this->template('Theirs', 'secret', null, $this->otherOwner->id);
        $this->msg91Template('Gateway', 'Rs ##lead_value## due');   // MSG91's table: never in the directory
        DB::table('setu_settings')->insert([['admin_id' => $this->owner->id, 'key' => 'shares.enabled', 'value' => '1', 'created_at' => now(), 'updated_at' => now()],
            ['admin_id' => $this->owner->id, 'key' => 'ai.openai.key', 'value' => 'SECRET-KEY', 'created_at' => now(), 'updated_at' => now()]]);
        DB::table('setu_lead_shares')->insert(['admin_id' => $this->owner->id, 'lead_id' => $this->lead->id, 'user_id' => $this->asha->id, 'created_at' => now(), 'updated_at' => now()]);
        DB::table('pipeline_responsibles')->insert(['pipeline_id' => $this->pipeline->id, 'responsible_id' => $this->ravi->id, 'assigned_by' => $this->owner->id, 'created_at' => now(), 'updated_at' => now()]);

        $r = $this->sync('directory', $this->company())->assertOk()->assertJsonPath('unchanged', false);
        $t = $r->json('tables');
        $this->assertSame(array_merge(\App\SetuSms\Sync\Tables::DIRECTORY, \App\SetuSms\Sync\Tables::LEGACY), array_keys($t));

        $this->assertEqualsCanonicalizing([$this->owner->id, $this->ravi->id, $this->asha->id], array_column($t['users'], 'id'));
        $this->assertEqualsCanonicalizing(['id', 'name', 'email', 'phone', 'is_super_admin', 'admin_id', 'created_by', 'created_at', 'updated_at'], array_keys($t['users'][0]));
        $this->assertContains($role->id, array_column($t['roles'], 'id'));
        $this->assertNotContains($theirRole->id, array_column($t['roles'], 'id'), 'the other company\'s role of the same name stays out');
        $this->assertSame([$this->owner->id], array_values(array_unique(array_column($t['roles'], 'admin_id'))));
        $this->assertContains('sms_chat.view', array_column($t['permissions'], 'name'), 'permissions are global');
        $this->assertContains([$role->id, $this->ravi->id], array_map(fn ($m) => [$m['role_id'], $m['model_id']], $t['model_has_roles']));
        $this->assertNotContains($this->otherOwner->id, array_column($t['model_has_roles'], 'model_id'));
        $this->assertSame(\App\Models\User::class, $t['model_has_roles'][0]['model_type']);
        $this->assertSame([$this->pipeline->id], array_column($t['pipelines'], 'id'));
        $this->assertSame([$this->stage->id], array_column($t['pipleline_stages'], 'id'));
        $this->assertSame([$this->ravi->id], array_column($t['pipeline_responsibles'], 'responsible_id'));
        $this->assertSame([$this->asha->id], array_column($t['setu_lead_shares'], 'user_id'));
        $this->assertSame([$mine->id], array_column($t['setusms_templates'], 'id'), 'only this company\'s Setu-SMS templates');
        $this->assertEqualsCanonicalizing(['id', 'admin_id', 'name', 'message', 'created_at', 'updated_at'], array_keys($t['setusms_templates'][0]), 'no AI hint, no provider, no Template ID');
        // hand-over key for the old website: the same Setu-SMS templates under the old name, never an MSG91 one
        $this->assertSame([$mine->id], array_column($t['sms_templates'], 'id'));
        $this->assertStringNotContainsString('Gateway', json_encode($t));
        $this->assertSame(['shares.enabled'], array_column($t['setu_settings'], 'key'), 'only the setting Setu-SMS may read');
        $this->assertStringNotContainsString('SECRET-KEY', $r->getContent());
        $this->assertStringNotContainsString('$2y$', $r->getContent());
        $this->assertStringNotContainsString('helper_token', $r->getContent());
        $this->assertIsBool($t['pipelines'][0]['is_master']);
        $this->assertIsBool($t['users'][0]['is_super_admin']);
    }

    public function test_the_directory_hash_names_the_snapshot_and_a_known_hash_gets_unchanged(): void
    {
        $a = $this->sync('directory', $this->company())->assertOk();
        $hash = $a->json('hash');
        // the documented rule: sha1 of the JSON of `tables` as answered
        $this->assertSame(sha1(json_encode($a->json('tables'), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_PRESERVE_ZERO_FRACTION)), $hash);

        $this->sync('directory', $this->company(['hash' => $hash]))->assertOk()->assertExactJson(['hash' => $hash, 'unchanged' => true]);
        $this->assertSame($hash, $this->sync('directory', $this->company())->json('hash'), 'asking again changes nothing');

        $this->asha->update(['name' => 'Asha Renamed']);
        $b = $this->sync('directory', $this->company(['hash' => $hash]))->assertOk();
        $this->assertFalse($b->json('unchanged'));
        $this->assertNotSame($hash, $b->json('hash'));
        $this->assertContains('Asha Renamed', array_column($b->json('tables.users'), 'name'));
        // the other company's directory is a different snapshot
        $this->assertNotSame($hash, $this->sync('directory', ['admin_id' => $this->otherOwner->id])->json('hash'));
    }

    // ---------------------------------------------------------------- rows

    public function test_rows_come_in_pages_by_id_with_soft_deleted_ones_and_only_this_companys(): void
    {
        [$l2] = $this->newLead('Second', '+919811100002');
        [$l3] = $this->newLead('Third', '+919811100003');
        $l3->delete();   // soft
        $ids = [$this->lead->id, $l2->id, $l3->id];

        $p1 = $this->sync('rows', $this->company(['table' => 'leads', 'after_id' => 0, 'limit' => 2]))->assertOk();
        $this->assertSame('leads', $p1->json('table'));
        $this->assertSame([$ids[0], $ids[1]], array_column($p1->json('rows'), 'id'));
        $this->assertSame($ids[1], $p1->json('next_after_id'));
        $p2 = $this->sync('rows', $this->company(['table' => 'leads', 'after_id' => $p1->json('next_after_id'), 'limit' => 2]))->assertOk();
        $this->assertSame([$ids[2]], array_column($p2->json('rows'), 'id'));
        $this->assertNull($p2->json('next_after_id'));
        $this->assertNotNull($p2->json('rows.0.deleted_at'), 'a soft-deleted lead is sent, marked deleted');
        $this->assertNotContains($this->otherLead->id, array_merge(array_column($p1->json('rows'), 'id'), array_column($p2->json('rows'), 'id')));

        $row = $p1->json('rows.0');
        $this->assertEqualsCanonicalizing(array_keys(\App\SetuSms\Sync\Tables::COLUMNS['leads']), array_keys($row));
        $this->assertArrayNotHasKey('last_activity_at', $row);
        $this->assertSame($this->lead->title, $row['title']);
        $this->assertIsInt($row['pipeline_id']);
        $this->assertNull($row['deleted_at']);
    }

    public function test_phones_and_emails_belong_to_a_company_through_their_contact(): void
    {
        $phone2 = ContactCompanyPhone::create(['contact_id' => $this->contact->id, 'phone' => '+919876500000', 'type' => 'Work']);
        $email = ContactCompanyEmail::create(['contact_id' => $this->contact->id, 'email' => 'asha@acme.test', 'type' => 'Work']);

        $phones = $this->sync('rows', $this->company(['table' => 'contact_company_phones']))->assertOk()->json('rows');
        $this->assertContains($phone2->id, array_column($phones, 'id'));
        $this->assertNotContains('+919800000099', array_column($phones, 'phone'), 'the other company\'s number never appears');
        $this->assertSame(['id', 'phone', 'contact_id', 'company_id', 'type', 'created_at', 'updated_at'], array_keys($phones[0]));
        $this->assertSame([$email->id], array_column($this->sync('rows', $this->company(['table' => 'contact_company_emails']))->json('rows'), 'id'));
        $contacts = $this->sync('rows', $this->company(['table' => 'contacts']))->json('rows');
        $this->assertSame([$this->contact->id], array_column($contacts, 'id'));
        $this->assertArrayNotHasKey('pan_no', $contacts[0]);
    }

    public function test_rows_refuse_a_table_that_is_not_theirs_and_a_silly_limit(): void
    {
        $this->sync('rows', $this->company(['table' => 'users']))->assertStatus(422);
        $this->sync('rows', $this->company(['table' => 'leads', 'limit' => 5000]))->assertStatus(422);
        $this->sync('rows', $this->company(['table' => 'leads', 'after_id' => -1]))->assertStatus(422);
        $this->sync('rows', $this->company())->assertStatus(422);
    }

    // ---------------------------------------------------------------- changes

    public function test_no_cursor_means_from_now_and_never_replays_history(): void
    {
        $this->clearLog();
        $this->newLead('Before', '+919811100010');   // logged
        $a = $this->sync('changes', $this->company())->assertOk();                   // cursor absent
        $this->assertSame([], $a->json('changes'));
        $this->assertFalse($a->json('has_more'));
        $this->assertFalse($a->json('reset'));
        $end = $a->json('next_cursor');
        $this->assertGreaterThan(0, $end);
        $this->assertSame($end, (int) DB::table('setusms_changes')->where('admin_id', $this->owner->id)->max('id'), 'this company\'s current end');

        // a null cursor is the same as none, and asking again changes nothing
        $this->assertSame($end, $this->sync('changes', $this->company(['cursor' => null]))->json('next_cursor'));
        $this->assertSame([], $this->sync('changes', $this->company(['cursor' => null]))->json('changes'));
        $this->assertSame($end, $this->sync('changes', $this->company())->json('next_cursor'));

        // what happens next is found from there
        [$lead] = $this->newLead('After', '+919811100011');
        $b = $this->sync('changes', $this->company(['cursor' => $end]))->assertOk();
        $this->assertContains($lead->id, array_column($b->json('rows.leads'), 'id'));
        $this->assertNotContains('Before', array_column($b->json('rows.leads'), 'title'));
    }

    public function test_from_now_is_this_companys_end_not_another_companys(): void
    {
        $this->clearLog();
        $this->newLead('Mine', '+919811100017');
        $mine = $this->sync('changes', $this->company())->json('next_cursor');
        $this->otherLead->update(['title' => 'Their change after mine']);   // the other company writes later: a higher sequence
        $this->assertGreaterThan($mine, (int) DB::table('setusms_changes')->max('id'));
        $this->assertSame($mine, $this->sync('changes', $this->company())->json('next_cursor'), 'the other company\'s entries do not move this company\'s "now"');
        $theirs = $this->sync('changes', ['admin_id' => $this->otherOwner->id])->json('next_cursor');
        $this->assertSame((int) DB::table('setusms_changes')->max('id'), $theirs);
    }

    public function test_a_number_is_after_that_sequence_and_zero_is_the_very_beginning_of_the_log(): void
    {
        $this->clearLog();
        // a fresh log starts at 1: three entries of this company, one of another
        $phoneId = (int) ContactCompanyPhone::where('contact_id', $this->contact->id)->value('id');
        foreach ([[1, $this->owner->id, 'leads', $this->lead->id], [2, $this->otherOwner->id, 'leads', $this->otherLead->id], [3, $this->owner->id, 'contacts', $this->contact->id],
            [4, $this->owner->id, 'contact_company_phones', $phoneId]] as [$id, $admin, $table, $row]) {
            DB::table('setusms_changes')->insert(['id' => $id, 'admin_id' => $admin, 'tbl' => $table, 'row_id' => $row, 'op' => 'upsert', 'created_at' => now()]);
        }

        $all = $this->sync('changes', $this->company(['cursor' => 0]))->assertOk();
        $this->assertFalse($all->json('reset'));
        $this->assertSame([1, 3, 4], array_column($all->json('changes'), 'seq'), '0 = from the very beginning: nothing is skipped, the other company\'s entry is not seen');
        $this->assertSame(4, $all->json('next_cursor'));
        $this->assertSame([3, 4], array_column($this->sync('changes', $this->company(['cursor' => 1]))->json('changes'), 'seq'), 'after 1');
        $this->assertSame([], $this->sync('changes', $this->company(['cursor' => 4]))->json('changes'));
    }

    public function test_an_empty_log_gives_cursor_zero_and_the_first_change_ever_is_not_skipped(): void
    {
        $this->clearLog();
        $start = $this->sync('changes', $this->company())->assertOk();
        $this->assertSame(0, $start->json('next_cursor'), 'nothing in the log: from now is 0');
        $this->assertSame([], $start->json('changes'));
        $this->assertFalse($start->json('reset'));
        $this->assertSame(0, $this->sync('changes', $this->company(['cursor' => 0]))->json('next_cursor'), 'asking after 0 of an empty log is fine and stays at 0');
        $this->assertFalse($this->sync('changes', $this->company(['cursor' => 0]))->json('reset'));

        // the first change ever recorded (a fresh log: sequence 1)
        DB::table('setusms_changes')->insert(['id' => 1, 'admin_id' => $this->owner->id, 'tbl' => 'leads', 'row_id' => $this->lead->id, 'op' => 'upsert', 'created_at' => now()]);
        $r = $this->sync('changes', $this->company(['cursor' => 0]))->assertOk();
        $this->assertSame([1], array_column($r->json('changes'), 'seq'), 'it was not skipped');
        $this->assertContains($this->lead->id, array_column($r->json('rows.leads'), 'id'));
    }

    public function test_from_now_never_hands_out_a_cursor_the_next_call_would_reset(): void
    {
        // a log whose early rows were pruned, and a company with no entries left in it: "from now" is clamped to just before the oldest retained row
        $this->clearLog();
        foreach ([10, 11, 12] as $id) {
            DB::table('setusms_changes')->insert(['id' => $id, 'admin_id' => $this->otherOwner->id, 'tbl' => 'leads', 'row_id' => $this->otherLead->id, 'op' => 'upsert', 'created_at' => now()]);
        }
        $anchor = $this->sync('changes', $this->company())->json('next_cursor');
        $this->assertSame(9, $anchor);
        $this->assertFalse($this->sync('changes', $this->company(['cursor' => $anchor]))->json('reset'));
        // and an idle company's cursor moves to the log's end when it has nothing more to read
        $this->assertSame(12, $this->sync('changes', $this->company(['cursor' => $anchor]))->json('next_cursor'));
        $this->assertFalse($this->sync('changes', $this->company(['cursor' => 12]))->json('reset'));
    }

    public function test_a_change_comes_with_its_current_row_and_several_changes_to_one_row_are_one(): void
    {
        $end = $this->sync('changes', $this->company())->json('next_cursor');
        [$lead] = $this->newLead('Original title', '+919811100013');
        $lead->update(['title' => 'Second title']);
        $lead->update(['title' => 'Final title', 'status' => 'won']);

        $r = $this->sync('changes', $this->company(['cursor' => $end]))->assertOk();
        $forLead = array_values(array_filter($r->json('changes'), fn ($c) => $c['table'] === 'leads' && $c['id'] === $lead->id));
        $this->assertCount(1, $forLead, 'three writes, one change');
        $this->assertSame('upsert', $forLead[0]['op']);
        $this->assertSame(['seq', 'table', 'id', 'op'], array_keys($forLead[0]));
        $row = collect($r->json('rows.leads'))->firstWhere('id', $lead->id);
        $this->assertSame('Final title', $row['title'], 'the CURRENT row, not the first one');
        $this->assertSame('won', $row['status']);
        $this->assertSame($r->json('changes.'.(count($r->json('changes')) - 1).'.seq'), $r->json('next_cursor'));
        $this->assertSame(['leads', 'contacts', 'contact_company_phones', 'contact_company_emails'], array_keys($r->json('rows')));
    }

    public function test_a_soft_delete_is_an_upsert_a_real_delete_is_a_delete_and_other_companies_are_invisible(): void
    {
        [$soft] = $this->newLead('To trash', '+919811100014');
        [$hard] = $this->newLead('To remove', '+919811100015');
        $end = $this->sync('changes', $this->company())->json('next_cursor');

        $soft->delete();
        $hard->forceDelete();
        $this->otherLead->update(['title' => 'Their change']);   // another company

        $r = $this->sync('changes', $this->company(['cursor' => $end]))->assertOk();
        $by = collect($r->json('changes'))->keyBy(fn ($c) => $c['table'].':'.$c['id']);
        $this->assertSame('upsert', $by['leads:'.$soft->id]['op']);
        $this->assertNotNull(collect($r->json('rows.leads'))->firstWhere('id', $soft->id)['deleted_at']);
        $this->assertSame('delete', $by['leads:'.$hard->id]['op']);
        $this->assertNull(collect($r->json('rows.leads'))->firstWhere('id', $hard->id));
        $this->assertArrayNotHasKey('leads:'.$this->otherLead->id, $by->all());
        $this->assertNotContains($this->otherLead->id, array_column($r->json('rows.leads'), 'id'));

        $soft->restore();
        $again = $this->sync('changes', $this->company(['cursor' => $r->json('next_cursor')]))->assertOk();
        $this->assertNull(collect($again->json('rows.leads'))->firstWhere('id', $soft->id)['deleted_at'], 'restored');
    }

    public function test_a_logged_row_that_has_gone_since_comes_out_as_a_delete(): void
    {
        $end = $this->sync('changes', $this->company())->json('next_cursor');
        [$lead] = $this->newLead('Short lived', '+919811100016');
        DB::table('leads')->where('id', $lead->id)->delete();   // gone without a model event: the log said "upsert"

        $r = $this->sync('changes', $this->company(['cursor' => $end]))->assertOk();
        $c = collect($r->json('changes'))->first(fn ($c) => $c['table'] === 'leads' && $c['id'] === $lead->id);
        $this->assertSame('delete', $c['op']);
        $this->assertNull(collect($r->json('rows.leads'))->firstWhere('id', $lead->id));
    }

    public function test_phones_and_emails_are_in_the_feed_and_a_phone_that_was_removed_is_a_delete(): void
    {
        $end = $this->sync('changes', $this->company())->json('next_cursor');
        $phone = ContactCompanyPhone::create(['contact_id' => $this->contact->id, 'phone' => '+919876511111', 'type' => 'Work']);
        $gone = ContactCompanyPhone::create(['contact_id' => $this->contact->id, 'phone' => '+919876522222', 'type' => 'Work']);
        $email = ContactCompanyEmail::create(['contact_id' => $this->contact->id, 'email' => 'x@acme.test', 'type' => 'Work']);
        $gone->delete();

        $r = $this->sync('changes', $this->company(['cursor' => $end]))->assertOk();
        $by = collect($r->json('changes'))->keyBy(fn ($c) => $c['table'].':'.$c['id']);
        $this->assertSame('upsert', $by['contact_company_phones:'.$phone->id]['op']);
        $this->assertSame('delete', $by['contact_company_phones:'.$gone->id]['op']);
        $this->assertSame('upsert', $by['contact_company_emails:'.$email->id]['op']);
        $this->assertSame('+919876511111', collect($r->json('rows.contact_company_phones'))->firstWhere('id', $phone->id)['phone']);
    }

    public function test_a_big_log_is_read_in_pages_and_has_more_says_so(): void
    {
        $end = $this->sync('changes', $this->company())->json('next_cursor');
        $ids = [];
        for ($i = 1; $i <= 5; $i++) {
            $ids[] = $this->newLead('Page '.$i, '+91981110002'.$i)[0]->id;
        }
        $logged = array_values(array_filter($this->log($this->owner->id), fn ($e) => $e['id'] > $end));
        $total = count($logged);   // leads, contacts and phones: every entry has a sequence

        $seen = [];
        $cursor = $end;
        $pages = 0;
        do {
            $r = $this->sync('changes', $this->company(['cursor' => $cursor, 'limit' => 4]))->assertOk();
            $pages++;
            $this->assertLessThanOrEqual(4, count($r->json('changes')));
            $seen = array_merge($seen, array_map(fn ($c) => $c['table'].':'.$c['id'], $r->json('changes')));
            if ($r->json('changes')) {
                $this->assertGreaterThanOrEqual($r->json('changes.'.(count($r->json('changes')) - 1).'.seq'), $r->json('next_cursor'), 'the cursor is never behind what was just sent');
            }
            $this->assertGreaterThan($cursor, $r->json('next_cursor'));
            $cursor = $r->json('next_cursor');
        } while ($r->json('has_more') && $pages < 20);

        $this->assertGreaterThan(1, $pages);
        $this->assertFalse($r->json('has_more'));
        $this->assertCount(count(array_unique($seen)), $seen, 'a row is never sent twice across pages that do not overlap');
        foreach ($ids as $id) {
            $this->assertContains('leads:'.$id, $seen);
        }
        $this->assertGreaterThanOrEqual(5, $total);
        // an exhausted company's cursor moves to the log's end, so a quiet company never ages out of the retention
        $this->assertSame((int) DB::table('setusms_changes')->max('id'), $cursor);
    }

    public function test_a_cursor_beyond_the_log_or_older_than_what_it_still_holds_is_a_reset(): void
    {
        $this->clearLog();
        $end = ChangeLog::end();
        // beyond the end (another log, or a wiped one)
        $r = $this->sync('changes', $this->company(['cursor' => $end + 100]))->assertOk();
        $this->assertTrue($r->json('reset'));
        $this->assertSame([], $r->json('changes'));
        $this->assertFalse($r->json('has_more'));

        // older than retention: the first rows were pruned (a log of four old rows)
        $this->clearLog();
        for ($i = 0; $i < 4; $i++) {
            DB::table('setusms_changes')->insert(['admin_id' => $this->owner->id, 'tbl' => 'leads', 'row_id' => $this->lead->id, 'op' => 'upsert', 'created_at' => now()->subDays(9)]);
        }
        $first = (int) DB::table('setusms_changes')->min('id');
        $newest = (int) DB::table('setusms_changes')->max('id');
        $this->assertSame(3, ChangeLog::prune()['changes'], 'all the old ones but the newest');
        $this->assertSame([$newest], DB::table('setusms_changes')->pluck('id')->map(fn ($v) => (int) $v)->all(), 'the newest row is never pruned');

        $this->assertTrue($this->sync('changes', $this->company(['cursor' => $first]))->json('reset'), 'a cursor from before the pruned rows');
        $this->assertFalse($this->sync('changes', $this->company(['cursor' => $newest]))->json('reset'), 'a cursor at the oldest retained row is fine');
        $this->assertFalse($this->sync('changes', $this->company(['cursor' => $newest - 1]))->json('reset'), 'contiguous with the oldest retained row');
    }

    // ---------------------------------------------------------------- fingerprint

    public function test_the_fingerprint_is_the_documented_crc_sum_and_follows_every_change(): void
    {
        ContactCompanyPhone::create(['contact_id' => $this->contact->id, 'phone' => '+919876511111', 'type' => 'Work']);
        ContactCompanyEmail::create(['contact_id' => $this->contact->id, 'email' => 'asha@acme.test', 'type' => 'Work']);
        [$lead2, $c2] = $this->newLead('Second', '+919811100030');

        $fp = $this->sync('fingerprint', $this->company())->assertOk();
        $t = $fp->json('tables');
        $this->assertSame(['leads', 'contacts', 'contact_company_phones', 'contact_company_emails'], array_keys($t));

        // computed independently in PHP: the same CRC-32 as MySQL's CRC32(), over the same columns joined with |
        $sum = function (string $table, array $cols) {
            $rows = \App\SetuSms\Sync\Rows::query($table, $this->owner->id)->get(array_map(fn ($c) => "$table.$c", $cols));

            return [$rows->count(), (string) $rows->sum(fn ($r) => crc32(implode('|', array_map(fn ($c) => (string) ($r->$c ?? ''), $cols))))];
        };
        foreach (\App\SetuSms\Sync\Tables::FINGERPRINT as $table => $cols) {
            [$n, $h] = $sum($table, $cols);
            $this->assertSame($n, $t[$table]['count'], $table);
            $this->assertSame($h, $t[$table]['hash'], $table.' hash');
            $this->assertIsString($t[$table]['hash']);
        }
        $this->assertSame(2, $t['leads']['count']);
        $this->assertSame(3, $t['contact_company_phones']['count'], 'three phones of this company (the seeded one, one added, the new lead\'s); the other company\'s is not counted');

        // a title, a soft delete, a phone number: every one moves its table's hash
        $before = $t;
        $lead2->update(['title' => 'Renamed']);
        $this->assertNotSame($before['leads']['hash'], $this->sync('fingerprint', $this->company())->json('tables.leads.hash'));
        $lead2->delete();
        $this->assertNotSame($before['leads']['hash'], $this->sync('fingerprint', $this->company())->json('tables.leads.hash'));
        DB::table('contact_company_phones')->where('contact_id', $c2->id)->update(['phone' => '+919000000000']);
        $this->assertNotSame($before['contact_company_phones']['hash'], $this->sync('fingerprint', $this->company())->json('tables.contact_company_phones.hash'));
        // changing something Setu-SMS does not copy changes nothing
        $this->lead->update(['priority' => 'high']);
        $same = $this->sync('fingerprint', $this->company())->json('tables.contacts');
        $this->assertSame($before['contacts']['hash'], $same['hash']);
    }

    public function test_a_company_with_nothing_has_zero_everywhere(): void
    {
        $empty = \App\Models\User::factory()->create(['name' => 'Empty Co']);
        $t = $this->sync('fingerprint', ['admin_id' => $empty->id])->assertOk()->json('tables');
        foreach ($t as $table) {
            $this->assertSame(['count' => 0, 'hash' => '0'], $table);
        }
    }

    // ---------------------------------------------------------------- render

    public function test_render_fills_a_template_with_the_single_renderer_and_names_what_came_out_empty(): void
    {
        $this->contact->update(['city' => 'Pune']);
        $this->lead->update(['value' => 1500]);
        $t = $this->template('Price', 'Hi ##contact_name##, price Rs ##lead_value## to ##contact_city## and ##contact_taluka##. ##nothing_known##');

        $r = $this->sync('render', $this->company(['template_id' => $t->id, 'lead_id' => $this->lead->id, 'phone' => '+919876543210']))->assertOk();
        $this->assertSame(\App\SetuSms\SetuSms::renderTemplate($this->lead, $t, '+919876543210'), $r->json('text'), 'the one renderer');
        $this->assertSame('Hi Asha Patel, price Rs 1500 to Pune and .', $r->json('text'));
        $this->assertSame(['contact_taluka', 'nothing_known'], $r->json('empty'));

        $none = $this->template('Plain', 'No placeholders at all');
        $this->assertSame([], $this->sync('render', $this->company(['template_id' => $none->id, 'lead_id' => $this->lead->id]))->assertOk()->json('empty'));
    }

    public function test_without_a_lead_the_phone_and_the_name_are_all_that_is_known(): void
    {
        $t = $this->template('Who', 'Hi ##contact_name## on ##contact_phone##, price Rs ##lead_value## to ##contact_city##');

        // a number and a name (the chat's): those two placeholders are filled, everything else comes out empty and is listed
        $r = $this->sync('render', $this->company(['template_id' => $t->id, 'phone' => '+919123456789', 'name' => 'Ramesh']))->assertOk();
        $this->assertSame('Hi Ramesh on +919123456789, price Rs to', $r->json('text'));
        $this->assertSame(['lead_value', 'contact_city'], $r->json('empty'));

        // a number saved on a lead's contact is NOT looked up: with no lead_id the lead is unknown
        $same = $this->sync('render', $this->company(['template_id' => $t->id, 'phone' => '098765 43210']))->assertOk();
        $this->assertSame('Hi on 098765 43210, price Rs to', $same->json('text'));
        $this->assertSame(['contact_name', 'lead_value', 'contact_city'], $same->json('empty'));

        // nothing at all
        $none = $this->sync('render', $this->company(['template_id' => $t->id]))->assertOk();
        $this->assertSame(['contact_name', 'contact_phone', 'lead_value', 'contact_city'], $none->json('empty'));
        $this->assertSame('Hi on , price Rs to', $none->json('text'));
        $this->sync('render', $this->company(['template_id' => $t->id, 'phone' => '   ', 'name' => '']))->assertOk()->assertJsonPath('empty.0', 'contact_name');
    }

    public function test_a_free_text_message_is_filled_in_with_exactly_the_same_rules(): void
    {
        $this->contact->update(['city' => 'Pune']);
        $this->lead->update(['value' => 1500]);
        $text = 'Dear ##contact_name##,   your quote is Rs ##lead_value## for ##contact_city## ##contact_taluka##. ##unknown_token##';
        $tpl = $this->template('Same text', $text);

        $viaTemplate = $this->sync('render', $this->company(['template_id' => $tpl->id, 'lead_id' => $this->lead->id, 'phone' => '+919876543210']))->assertOk();
        $viaMessage = $this->sync('render', $this->company(['message' => $text, 'lead_id' => $this->lead->id, 'phone' => '+919876543210']))->assertOk();
        $this->assertSame($viaTemplate->json(), $viaMessage->json(), 'a template and the same words as a message come out identical');
        $this->assertSame('Dear Asha Patel, your quote is Rs 1500 for Pune .', $viaMessage->json('text'), 'runs of spaces become one, unknown and empty ones become nothing');
        $this->assertSame(['contact_taluka', 'unknown_token'], $viaMessage->json('empty'));
        $this->assertSame(\App\SetuSms\SetuSms::fill($text, \App\SetuSms\SetuSms::data($this->lead, '+919876543210')), $viaMessage->json('text'), 'the one renderer');

        // no lead: the phone and the name only
        $bare = $this->sync('render', $this->company(['message' => 'Hi ##contact_name## (##contact_phone##) ##lead_title##', 'phone' => '+919000000000', 'name' => 'Meena']))->assertOk();
        $this->assertSame('Hi Meena (+919000000000)', $bare->json('text'));
        $this->assertSame(['lead_title'], $bare->json('empty'));
        // a message with no placeholders is itself
        $this->assertSame(['text' => 'Offer ends Friday', 'empty' => []], $this->sync('render', $this->company(['message' => 'Offer ends Friday']))->assertOk()->json());
    }

    public function test_render_wants_a_template_or_a_message_and_the_template_wins_when_both_are_given(): void
    {
        $this->sync('render', $this->company())->assertStatus(422)->assertJsonPath('code', 'invalid');
        $this->sync('render', $this->company(['message' => '   ']))->assertStatus(422);
        $this->sync('render', $this->company(['message' => '']))->assertStatus(422);
        $this->sync('render', $this->company(['message' => str_repeat('x', 5001)]))->assertStatus(422);
        $this->sync('render', $this->company(['template_id' => 'abc']))->assertStatus(422);

        $tpl = $this->template('Wins', 'From the template');
        $this->sync('render', $this->company(['template_id' => $tpl->id, 'message' => 'From the message']))->assertOk()->assertJsonPath('text', 'From the template');
        // a template that is not found is still a 404, even with a message next to it
        $this->sync('render', $this->company(['template_id' => 999999, 'message' => 'From the message']))->assertStatus(404)->assertJsonPath('code', 'no_template');
    }

    public function test_a_message_for_a_lead_that_is_not_theirs_is_refused_like_a_template(): void
    {
        $this->sync('render', $this->company(['message' => 'Hi ##contact_name##', 'lead_id' => $this->otherLead->id]))->assertStatus(404)->assertJsonPath('code', 'no_lead');
        $this->sync('render', $this->company(['message' => 'Hi', 'lead_id' => 999999]))->assertStatus(404)->assertJsonPath('code', 'no_lead');
    }

    public function test_render_refuses_what_is_not_this_companys(): void
    {
        $t = $this->template('Mine', 'Hi ##contact_name##');
        $theirs = $this->template('Theirs', 'Hi', null, $this->otherOwner->id);
        $this->sync('render', $this->company(['template_id' => $theirs->id, 'lead_id' => $this->lead->id]))->assertStatus(404)->assertJsonPath('code', 'no_template');
        $this->sync('render', $this->company(['template_id' => 999999]))->assertStatus(404)->assertJsonPath('code', 'no_template');
        $this->sync('render', $this->company(['template_id' => $t->id, 'lead_id' => $this->otherLead->id]))->assertStatus(404)->assertJsonPath('code', 'no_lead');
        $this->lead->delete();
        $this->sync('render', $this->company(['template_id' => $t->id, 'lead_id' => $this->lead->id]))->assertStatus(404)->assertJsonPath('code', 'no_lead');
        $this->sync('render', $this->company())->assertStatus(422);
    }

    // ---------------------------------------------------------------- timeline

    public function test_a_timeline_row_is_written_once_per_key_and_raises_the_last_activity(): void
    {
        DB::table('leads')->where('id', $this->lead->id)->update(['last_activity_at' => '2026-11-01 10:00:00']);
        $body = $this->company(['key' => 'sms-out:5501', 'lead_id' => $this->lead->id, 'user_id' => $this->ravi->id, 'action' => 'SMS Sent',
            'description' => 'SMS to Asha on +919876543210: Your order is ready', 'meta' => ['source' => 'setu-sms', 'sms_id' => 5501], 'at' => '2026-12-02 13:05:00']);

        $this->sync('timeline', $body)->assertOk()->assertExactJson(['ok' => true, 'duplicate' => false]);
        $row = DB::table('lead_histories')->where('lead_id', $this->lead->id)->where('action', 'SMS Sent')->sole();
        $this->assertSame($this->ravi->id, (int) $row->user_id);
        $this->assertSame('SMS to Asha on +919876543210: Your order is ready', $row->description);
        $this->assertSame('2026-12-02 13:05:00', $row->created_at);
        $this->assertSame(['source' => 'setu-sms', 'sms_id' => 5501], json_decode($row->meta, true));
        $this->assertSame('2026-12-02 13:05:00', DB::table('leads')->where('id', $this->lead->id)->value('last_activity_at'));

        // a retry with the same key writes nothing more
        $this->sync('timeline', $body)->assertOk()->assertExactJson(['ok' => true, 'duplicate' => true]);
        $this->assertSame(1, DB::table('lead_histories')->where('lead_id', $this->lead->id)->where('action', 'SMS Sent')->count());
        // another key is another row
        $this->sync('timeline', ['key' => 'sms-in:9'] + $body)->assertOk()->assertJsonPath('duplicate', false);
        $this->assertSame(2, DB::table('lead_histories')->where('lead_id', $this->lead->id)->where('action', 'SMS Sent')->count());
    }

    public function test_the_last_activity_never_goes_back_and_a_row_may_have_no_person(): void
    {
        DB::table('leads')->where('id', $this->lead->id)->update(['last_activity_at' => '2026-12-05 10:00:00']);
        $this->sync('timeline', $this->company(['key' => 'old-one', 'lead_id' => $this->lead->id, 'action' => 'SMS Received', 'description' => 'SMS from Asha: hello', 'at' => '2026-12-01 09:00:00']))->assertOk();
        $this->assertSame('2026-12-05 10:00:00', DB::table('leads')->where('id', $this->lead->id)->value('last_activity_at'));
        $row = DB::table('lead_histories')->where('lead_id', $this->lead->id)->where('action', 'SMS Received')->sole();
        $this->assertNull($row->user_id);
        $this->assertNull($row->meta);
        $this->assertSame('2026-12-01 09:00:00', $row->created_at);

        // no time given: now
        $this->sync('timeline', $this->company(['key' => 'now-one', 'lead_id' => $this->lead->id, 'action' => 'SMS Sent', 'description' => 'x']))->assertOk();
        $this->assertEqualsWithDelta(now()->timestamp, strtotime((string) DB::table('lead_histories')->where('lead_id', $this->lead->id)->where('action', 'SMS Sent')->value('created_at')), 5);
    }

    public function test_a_timeline_row_for_a_lead_that_is_gone_or_not_theirs_is_a_final_404_and_writes_nothing(): void
    {
        $base = ['key' => 'k1', 'action' => 'SMS Sent', 'description' => 'x'];
        $this->sync('timeline', $this->company($base + ['lead_id' => $this->otherLead->id]))->assertStatus(404)->assertJsonPath('code', 'no_lead');
        $this->sync('timeline', $this->company($base + ['lead_id' => 999999]))->assertStatus(404);
        $this->lead->delete();
        $this->sync('timeline', $this->company($base + ['lead_id' => $this->lead->id]))->assertStatus(404)->assertJsonPath('code', 'no_lead');
        $this->assertSame(0, DB::table('setusms_timeline_keys')->where('admin_id', $this->owner->id)->count(), 'a refused call does not use up its key');
        $this->assertSame(0, DB::table('lead_histories')->where('action', 'SMS Sent')->count());

        $this->sync('timeline', $this->company(['key' => 'k2']))->assertStatus(422);
        $this->sync('timeline', $this->company($base + ['lead_id' => 1, 'meta' => 'not an object']))->assertStatus(422);
    }

    public function test_old_timeline_keys_are_pruned_after_90_days(): void
    {
        DB::table('setusms_timeline_keys')->insert([['admin_id' => 1, 'key' => 'old', 'created_at' => now()->subDays(100)], ['admin_id' => 1, 'key' => 'new', 'created_at' => now()->subDays(10)]]);
        $this->assertSame(1, ChangeLog::prune()['keys']);
        $this->assertSame(['new'], DB::table('setusms_timeline_keys')->pluck('key')->all());
        $this->artisan('setusms:prune')->assertSuccessful();
    }
}

