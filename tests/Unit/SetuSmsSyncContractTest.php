<?php

namespace Tests\Unit;

use App\Models\ContactCompanyPhone;
use App\Models\Role;
use App\SetuSms\SetuSms;
use Illuminate\Http\Client\Factory;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;

/**
 * The shared sample answers (tests/fixtures/crm_sync/*.json, the SAME files in Setu-SMS's repo) against what this application really answers: the same keys and the
 * same kinds of values. If a field is renamed or reshaped here, this fails; Setu-SMS's tests parse the same files, so the two sides cannot drift apart unnoticed.
 * DB_CONNECTION=mysql DB_DATABASE=setucrm_test php vendor/phpunit/phpunit/phpunit tests/Unit/SetuSmsSyncContractTest.php
 */
class SetuSmsSyncContractTest extends SyncTestCase
{
    /** Fixture files this test compares or feeds back in. Adding a fixture without a test here fails fixtures_are_all_covered. */
    private const COVERED = ['companies', 'auth_check_ok', 'auth_check_bad', 'directory', 'directory_unchanged', 'rows_leads', 'changes', 'changes_reset', 'changes_start', 'fingerprint',
        'render', 'timeline', 'timeline_duplicate', 'timeline_request', 'changed_nudge_request'];

    private function fixture(string $name): array
    {
        return json_decode(file_get_contents(base_path('tests/fixtures/crm_sync/'.$name.'.json')), true, 512, JSON_THROW_ON_ERROR);
    }

    /** Same keys (objects) and same kinds of values; null on either side is a nullable column and matches anything; a list is compared by its first element. */
    private function assertShape($expected, $actual, string $path = '$'): void
    {
        if ($expected === null || $actual === null) {
            return;
        }
        if (is_array($expected)) {
            $this->assertIsArray($actual, "$path should be an array");
            if (array_is_list($expected)) {
                $this->assertTrue(array_is_list($actual), "$path should be a list");
                if ($expected !== [] && $actual !== []) {
                    $this->assertShape($expected[0], $actual[0], $path.'[0]');
                }

                return;
            }
            $a = array_keys($actual);
            $e = array_keys($expected);
            sort($a);
            sort($e);
            $this->assertSame($e, $a, "$path has other keys than the sample file");
            foreach ($expected as $k => $v) {
                $this->assertShape($v, $actual[$k], "$path.$k");
            }

            return;
        }
        $this->assertSame(gettype($expected), gettype($actual), "$path is a ".gettype($actual).", the sample file has a ".gettype($expected));
    }

    /** A company where every table the answers carry has at least one row, so every shape really gets compared. */
    private function populate(): void
    {
        $role = Role::create(['name' => 'Employee', 'guard_name' => 'web', 'admin_id' => $this->owner->id]);
        $this->ravi->assignRole($role);
        $this->ravi->givePermissionTo('datasource.view');   // a direct permission: model_has_permissions
        $role->givePermissionTo('sms_chat.view');
        $this->template('Price', 'Hi ##contact_name##, price Rs ##lead_value##.');
        DB::table('setu_settings')->insert(['admin_id' => $this->owner->id, 'key' => 'shares.enabled', 'value' => '1', 'created_at' => now(), 'updated_at' => now()]);
        DB::table('setu_lead_shares')->insert(['admin_id' => $this->owner->id, 'lead_id' => $this->lead->id, 'user_id' => $this->asha->id, 'created_at' => now(), 'updated_at' => now()]);
        DB::table('pipeline_responsibles')->insert(['pipeline_id' => $this->pipeline->id, 'responsible_id' => $this->ravi->id, 'assigned_by' => $this->owner->id, 'created_at' => now(), 'updated_at' => now()]);
        $this->contact->update(['city' => 'Pune']);
    }

    public function test_companies_and_sign_in_answers_have_the_sample_shape(): void
    {
        $this->assertShape($this->fixture('companies'), $this->sync('companies')->assertOk()->json());
        $this->assertShape($this->fixture('auth_check_ok'), $this->sync('auth/check', ['login' => $this->ravi->email, 'password' => 'password'])->assertOk()->json());
        $this->assertShape($this->fixture('auth_check_bad'), $this->sync('auth/check', ['login' => $this->ravi->email, 'password' => 'wrong'])->assertStatus(401)->json());
        $this->assertSame($this->fixture('auth_check_bad'), $this->sync('auth/check', ['login' => 'nobody@x.test', 'password' => 'wrong'])->json(), 'exactly the sample, nothing more');
    }

    public function test_the_directory_answers_have_the_sample_shape(): void
    {
        $this->populate();
        $r = $this->sync('directory', ['admin_id' => $this->owner->id])->assertOk()->json();
        $this->assertShape($this->fixture('directory'), $r);
        foreach (\App\SetuSms\Sync\Tables::DIRECTORY as $table) {
            $this->assertNotEmpty($r['tables'][$table], "the test company has no $table row: its shape was not compared");
        }
        $this->assertShape($this->fixture('directory_unchanged'), $this->sync('directory', ['admin_id' => $this->owner->id, 'hash' => $r['hash']])->assertOk()->json());
        $this->assertMatchesRegularExpression('/^[0-9a-f]{40}$/', $r['hash'], 'a sha1');
    }

    public function test_the_row_and_change_answers_have_the_sample_shape(): void
    {
        [$lead, $contact] = $this->newLead('Order for Ramesh', '+919876500001', 'Ramesh');
        \App\Models\ContactCompanyEmail::create(['contact_id' => $contact->id, 'email' => 'ramesh@acme.test', 'type' => 'Work']);
        $deleted = $this->newLead('Old lead', '+919811100071')[0];
        $deleted->delete();

        $rows = $this->sync('rows', ['admin_id' => $this->owner->id, 'table' => 'leads'])->assertOk()->json();
        $this->assertShape($this->fixture('rows_leads'), $rows);
        $this->assertNotNull(collect($rows['rows'])->firstWhere('id', $deleted->id)['deleted_at'], 'the soft-deleted one has its deleted_at set, like the sample\'s second row');

        // the same keys and kinds as the sample's rows, for the tables the sample has an example of
        $changes = $this->fixture('changes');
        foreach (['contact_company_phones', 'contacts', 'contact_company_emails'] as $table) {
            $page = $this->sync('rows', ['admin_id' => $this->owner->id, 'table' => $table])->assertOk()->json();
            $this->assertNotEmpty($page['rows'], $table);
            if ($changes['rows'][$table]) {
                $this->assertShape($changes['rows'][$table][0], $page['rows'][0], 'rows.'.$table);
            }
        }
    }

    public function test_the_change_feed_answers_have_the_sample_shape(): void
    {
        $this->assertShape($this->fixture('changes_start'), $this->sync('changes', ['admin_id' => $this->owner->id])->assertOk()->json());
        $this->assertShape($this->fixture('changes_reset'), $this->sync('changes', ['admin_id' => $this->owner->id, 'cursor' => 99999999])->assertOk()->json());

        $cursor = $this->sync('changes', ['admin_id' => $this->owner->id])->json('next_cursor');
        [$lead] = $this->newLead('Order for Ramesh', '+919876500001', 'Ramesh');   // a lead + a phone upsert
        $gone = ContactCompanyPhone::create(['contact_id' => $lead->contact_id, 'phone' => '+919876500070', 'type' => 'Work']);
        $gone->delete();                                                            // a phone delete

        $r = $this->sync('changes', ['admin_id' => $this->owner->id, 'cursor' => $cursor])->assertOk()->json();
        $this->assertShape($this->fixture('changes'), $r);
        $this->assertEqualsCanonicalizing(['upsert', 'delete'], array_values(array_unique(array_column($r['changes'], 'op'))));
        $this->assertSame($this->fixture('changes')['reset'], $r['reset']);
        $this->assertSame(array_keys($this->fixture('changes')['rows']), array_keys($r['rows']));
    }

    public function test_the_fingerprint_render_and_timeline_answers_have_the_sample_shape(): void
    {
        $this->populate();
        $this->assertShape($this->fixture('fingerprint'), $this->sync('fingerprint', ['admin_id' => $this->owner->id])->assertOk()->json());

        $t = $this->template('Who', 'Hi ##contact_name##');
        $this->assertShape($this->fixture('render'), $this->sync('render', ['admin_id' => $this->owner->id, 'template_id' => $t->id, 'lead_id' => $this->lead->id])->assertOk()->json());

        // the sample REQUEST is accepted as it stands (only the ids are this test's)
        $req = ['admin_id' => $this->owner->id, 'lead_id' => $this->lead->id, 'user_id' => $this->ravi->id] + $this->fixture('timeline_request');
        $first = $this->sync('timeline', $req)->assertOk()->json();
        $this->assertShape($this->fixture('timeline'), $first);
        $this->assertFalse($first['duplicate']);
        $again = $this->sync('timeline', $req)->assertOk()->json();
        $this->assertShape($this->fixture('timeline_duplicate'), $again);
        $this->assertTrue($again['duplicate']);
        $this->assertSame($req['description'], DB::table('lead_histories')->where('lead_id', $this->lead->id)->where('action', 'SMS Sent')->value('description'));
    }

    public function test_the_nudge_has_the_sample_request_shape(): void
    {
        Cache::flush();
        SetuSms::resetNudges();
        Http::swap(new Factory);
        Http::fake(['sms.example.com/*' => Http::response(['ok' => true], 202)]);
        $this->newLead('Nudge', '+919811100072');
        $this->asha->update(['name' => 'Asha N']);
        SetuSms::flushNudges();

        $this->assertCount(1, $this->nudges());
        $this->assertShape($this->fixture('changed_nudge_request'), $this->nudges()[0]);
        $this->assertSame($this->fixture('changed_nudge_request')['scopes'], $this->nudges()[0]['scopes'], 'directory, then big');
    }

    public function test_the_sample_files_are_all_covered_and_valid(): void
    {
        $files = array_map(fn ($f) => basename($f, '.json'), glob(base_path('tests/fixtures/crm_sync/*.json')));
        $this->assertEqualsCanonicalizing(self::COVERED, $files, 'a sample file was added or removed: cover it in this test (and in Setu-SMS\'s)');
        foreach ($files as $f) {
            $this->assertIsArray($this->fixture($f), $f);
        }
        // the contract file is in this repo too, and says the same as the one in Setu-SMS
        $this->assertFileExists(base_path('docs/setu-sms-sync.md'));
    }
}
