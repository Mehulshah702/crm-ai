<?php

namespace Tests\Unit;

use App\BulkGate\Changes\Raw;
use App\Models\Contact;
use App\Models\ContactCompanyEmail;
use App\Models\ContactCompanyPhone;
use App\Models\Lead;
use App\Models\Pipeline;
use App\Models\PipelineResponsible;
use App\Models\PiplelineStages;
use App\Models\Role;
use App\Models\SmsTemplate;
use App\SetuPro\Services\Settings;
use App\SetuSms\SetuSms;
use App\SetuSms\Sync\ChangeLog;
use App\SetuSms\Sync\Status;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Factory;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;

/**
 * What feeds Setu-SMS's change log (model events, the raw writes BulkGate wraps, bulk deletes of phones) and the nudge that tells Setu-SMS to sync at once.
 * DB_CONNECTION=mysql DB_DATABASE=setucrm_test php vendor/phpunit/phpunit/phpunit tests/Unit/SetuSmsSyncRecordingTest.php
 */
class SetuSmsSyncRecordingTest extends SyncTestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        SetuSms::resetNudges();
        Cache::flush();
        $this->clearLog();
        Http::swap(new Factory);
        Http::fake(['sms.example.com/*' => Http::response(['ok' => true], 202)]);
    }

    private function ops(string $table, int $id): array
    {
        return array_values(array_map(fn ($e) => $e['op'], array_filter($this->log(), fn ($e) => $e['tbl'] === $table && $e['row_id'] === $id)));
    }

    /** Run $work, send the nudges it queued (what the end of a request does) and return what Setu-SMS was told. @return list<array> */
    private function nudged(\Closure $work): array
    {
        Cache::flush();
        SetuSms::resetNudges();
        $before = count($this->nudges());
        $work();
        SetuSms::flushNudges();

        return array_slice($this->nudges(), $before);
    }

    // ---------------------------------------------------------------- the model events

    public function test_a_new_lead_contact_phone_and_email_are_logged_with_their_company(): void
    {
        [$lead, $contact] = $this->newLead('Logged', '+919811100040');
        $email = ContactCompanyEmail::create(['contact_id' => $contact->id, 'email' => 'l@acme.test', 'type' => 'Work']);
        $phone = ContactCompanyPhone::where('contact_id', $contact->id)->first();

        $this->assertSame(['upsert'], $this->ops('leads', $lead->id));
        $this->assertSame(['upsert'], $this->ops('contacts', $contact->id));
        $this->assertSame(['upsert'], $this->ops('contact_company_phones', $phone->id));
        $this->assertSame(['upsert'], $this->ops('contact_company_emails', $email->id));
        $this->assertSame([$this->owner->id], array_values(array_unique(array_column($this->log(), 'admin_id'))), 'a phone or an email belongs to its contact\'s company');
    }

    public function test_only_a_change_to_something_setu_sms_copies_is_logged(): void
    {
        [$lead, $contact] = $this->newLead('Quiet', '+919811100041');
        $this->clearLog();

        $lead->touch();                                                    // only updated_at
        Lead::whereKey($lead->id)->first()->forceFill(['last_activity_at' => now()])->save();   // last_activity_at is not copied
        $contact->forceFill(['pan_no' => 'ABCDE1234F'])->save();            // an identity number never leaves SetuCRM
        $this->assertSame([], $this->log(), 'no news, no log row');

        $lead->update(['title' => 'Now it is news']);
        $contact->update(['city' => 'Pune']);
        $this->assertSame(['upsert'], $this->ops('leads', $lead->id));
        $this->assertSame(['upsert'], $this->ops('contacts', $contact->id));
    }

    public function test_soft_delete_restore_and_real_delete_are_told_apart(): void
    {
        [$lead, $contact] = $this->newLead('Trash', '+919811100042');
        $phone = ContactCompanyPhone::where('contact_id', $contact->id)->first();
        $this->clearLog();

        $lead->delete();
        $this->assertSame(['upsert'], $this->ops('leads', $lead->id), 'a soft delete leaves the row, marked');
        $lead->restore();
        $this->assertSame(['upsert', 'upsert'], $this->ops('leads', $lead->id));
        $lead->forceDelete();
        $this->assertSame(['upsert', 'upsert', 'delete'], $this->ops('leads', $lead->id));

        $phone->delete();
        $this->assertSame(['delete'], $this->ops('contact_company_phones', $phone->id));
        $contact->delete();
        $this->assertSame(['upsert'], $this->ops('contacts', $contact->id));
    }

    public function test_with_the_link_off_nothing_is_logged_nothing_is_sent_and_saving_still_works(): void
    {
        config(['services.setu_sms.url' => '', 'services.setu_sms.secret' => '']);
        [$lead] = $this->newLead('Off', '+919811100043');
        $lead->update(['title' => 'Still saved']);
        Raw::update(Lead::class, [$lead->id], fn () => DB::table('leads')->where('id', $lead->id)->update(['status' => 'won']));
        $this->assertSame([], $this->log());
        SetuSms::flushNudges();
        Http::assertNothingSent();
        $this->assertSame('won', DB::table('leads')->where('id', $lead->id)->value('status'));
    }

    public function test_a_log_that_cannot_be_written_never_stops_a_save(): void
    {
        ChangeLog::record('leads', $this->lead->id, 'upsert', -1);   // an impossible company: the insert is refused by the database
        $this->assertSame([], $this->log());
        ChangeLog::record('leads', 999999, 'upsert');                // a row that is not there
        ChangeLog::record('users', 1, 'upsert');                     // a table that is not copied this way
        $this->assertSame([], $this->log());
    }

    // ---------------------------------------------------------------- writes that fire no model events

    public function test_a_raw_write_through_bulkgates_raw_update_is_logged_whether_or_not_bulkgates_own_log_is_on(): void
    {
        [$lead, $contact] = $this->newLead('Raw', '+919811100044');
        $stage2 = PiplelineStages::create(['pipeline_id' => $this->pipeline->id, 'name' => 'Won', 'position' => 2]);
        $this->clearLog();

        $n = Raw::update(Lead::class, [$lead->id], fn () => DB::table('leads')->where('id', $lead->id)->update(['stage_id' => $stage2->id]));
        $this->assertSame(1, $n, 'the write\'s own answer is passed on');
        $this->assertSame(['upsert'], $this->ops('leads', $lead->id));

        Raw::update(Contact::class, [$contact->id], fn () => DB::table('contacts')->where('id', $contact->id)->update(['name' => 'Renamed raw']));
        $this->assertSame(['upsert'], $this->ops('contacts', $contact->id));

        // a mass delete: the rows are gone afterwards, the log still names them (reading says delete)
        Raw::update(Lead::class, [$lead->id], fn () => Lead::whereIn('id', [$lead->id])->delete());
        $this->assertSame(['upsert', 'upsert'], $this->ops('leads', $lead->id));
        $this->assertSame([$this->owner->id], array_values(array_unique(array_column($this->log(), 'admin_id'))));
    }

    public function test_a_row_inserted_with_the_query_builder_is_logged_with_a_contacts_phones_and_emails(): void
    {
        $now = now();
        $contactId = DB::table('contacts')->insertGetId(['name' => 'Raw Contact', 'created_by' => $this->owner->id, 'admin_id' => $this->owner->id, 'created_at' => $now, 'updated_at' => $now]);
        $phoneId = DB::table('contact_company_phones')->insertGetId(['contact_id' => $contactId, 'phone' => '+919811100045', 'type' => 'Personal', 'created_at' => $now, 'updated_at' => $now]);
        $emailId = DB::table('contact_company_emails')->insertGetId(['contact_id' => $contactId, 'email' => 'raw@acme.test', 'type' => 'Personal', 'created_at' => $now, 'updated_at' => $now]);
        $leadId = DB::table('leads')->insertGetId(['title' => 'Raw Lead', 'contact_id' => $contactId, 'pipeline_id' => $this->pipeline->id, 'stage_id' => $this->stage->id, 'admin_id' => $this->owner->id,
            'status' => 'open', 'priority' => 'medium', 'created_at' => $now, 'updated_at' => $now]);
        $this->assertSame([], $this->log(), 'nothing fires a model event here');

        Raw::created(Contact::class, $contactId);
        Raw::created(Lead::class, $leadId);
        $this->assertSame(['upsert'], $this->ops('contacts', $contactId));
        $this->assertSame(['upsert'], $this->ops('leads', $leadId));
        $this->assertSame(['upsert'], $this->ops('contact_company_phones', $phoneId), 'the phone inserted next to the contact is logged with it');
        $this->assertSame(['upsert'], $this->ops('contact_company_emails', $emailId));
    }

    public function test_a_bulk_delete_of_a_contacts_phones_is_logged_before_it_happens(): void
    {
        [, $contact] = $this->newLead('Phones', '+919811100046');
        $second = ContactCompanyPhone::create(['contact_id' => $contact->id, 'phone' => '+919811100047', 'type' => 'Work']);
        $email = ContactCompanyEmail::create(['contact_id' => $contact->id, 'email' => 'gone@acme.test', 'type' => 'Work']);
        $first = ContactCompanyPhone::where('contact_id', $contact->id)->orderBy('id')->first();
        $this->clearLog();

        ChangeLog::beforeBulkDelete($contact->phones());
        $contact->phones()->delete();                 // no model events fire for this
        ChangeLog::beforeBulkDelete($contact->emails());
        $contact->emails()->delete();
        ChangeLog::beforeBulkDelete($contact->leads());   // not phones or emails: ignored

        $this->assertSame(['delete'], $this->ops('contact_company_phones', $first->id));
        $this->assertSame(['delete'], $this->ops('contact_company_phones', $second->id));
        $this->assertSame(['delete'], $this->ops('contact_company_emails', $email->id));
        $this->assertCount(3, $this->log());
    }

    public function test_the_contact_edit_form_replacing_every_phone_leaves_the_log_complete(): void
    {
        // what ContactController::update does: delete all phones, create the new ones
        [, $contact] = $this->newLead('Edit form', '+919811100048');
        $old = ContactCompanyPhone::where('contact_id', $contact->id)->first();
        $this->clearLog();

        ChangeLog::beforeBulkDelete($contact->phones());
        $contact->phones()->delete();
        $new = ContactCompanyPhone::create(['contact_id' => $contact->id, 'phone' => '+919811100049', 'type' => 'Personal']);

        $this->assertSame(['delete'], $this->ops('contact_company_phones', $old->id));
        $this->assertSame(['upsert'], $this->ops('contact_company_phones', $new->id));
    }

    // ---------------------------------------------------------------- the nudge

    public function test_a_change_nudges_setu_sms_once_signed_with_the_company_and_the_scope(): void
    {
        $told = $this->nudged(function () {
            $this->newLead('Nudge', '+919811100050');   // a contact, a phone and a lead: three log rows, one nudge
        });

        $this->assertCount(1, $told);
        $this->assertSame(['admin_id' => $this->owner->id, 'scopes' => ['big']], $told[0]);
        Http::assertSent(function ($r) {
            $ts = $r->header('X-SetuCRM-Timestamp')[0] ?? '';

            return $r->url() === 'https://sms.example.com/api/crm/v1/changed' && $r->method() === 'POST'
                && ($r->header('X-SetuCRM-Signature')[0] ?? '') === SetuSms::sign($ts, $r->body(), 's3cret') && abs(now()->timestamp - (int) $ts) < 10;
        });
        $this->assertTrue(Status::forCompany($this->owner->id)['nudge']['ok']);
    }

    public function test_changes_of_one_request_are_one_nudge_with_every_scope_it_needs(): void
    {
        $told = $this->nudged(function () {
            $this->newLead('Both', '+919811100051');
            $this->asha->update(['name' => 'Asha Again']);
        });
        $this->assertCount(1, $told);
        $this->assertSame(['directory', 'big'], $told[0]['scopes']);
    }

    public function test_a_change_in_the_next_request_is_told_too_even_a_moment_after_the_first_and_each_company_is_told_apart(): void
    {
        $first = $this->nudged(fn () => $this->newLead('One', '+919811100052'));
        $this->assertCount(1, $first);

        // a second request right after the first used to be DROPPED (a two-second window), so that change waited for the next minute's pull
        SetuSms::resetNudges();
        $this->newLead('Two', '+919811100053');
        SetuSms::flushNudges();
        $this->assertCount(2, $this->nudges(), 'a quick second change is told as well (the website joins hints that arrive while it copies)');

        // another company is told for itself
        $this->otherLead->update(['title' => 'Theirs changed']);
        SetuSms::flushNudges();
        $this->assertSame([$this->owner->id, $this->owner->id, $this->otherOwner->id], array_column($this->nudges(), 'admin_id'));
    }

    public function test_the_nudge_is_sent_once_at_the_end_of_the_request_not_while_saving(): void
    {
        SetuSms::resetNudges();
        Cache::flush();
        $this->newLead('Waiting', '+919811100055');
        $this->assertSame([], $this->nudges(), 'queued, not sent yet');
        $this->app->terminate();                       // the end of the request
        $this->assertCount(1, $this->nudges());
        $this->app->terminate();                       // a long-lived process terminates again: the empty queue sends nothing
        $this->assertCount(1, $this->nudges());
    }

    public function test_a_site_that_is_down_never_breaks_anything_and_is_left_alone_for_30_seconds(): void
    {
        Http::swap(new Factory);
        Http::fake(['sms.example.com/*' => Http::response('boom', 500)]);
        $told = $this->nudged(fn () => $this->newLead('Down', '+919811100056'));
        $this->assertCount(1, $told, 'it was tried');
        $this->assertFalse(Status::forCompany($this->owner->id)['nudge']['ok']);

        SetuSms::resetNudges();
        $this->newLead('Still down', '+919811100057');
        SetuSms::flushNudges();
        $this->assertCount(1, $this->nudges(), 'for 30 seconds after a failure nobody waits for it again');

        // a connection that cannot even be made is the same
        Cache::flush();
        Http::swap(new Factory);
        Http::fake(['sms.example.com/*' => fn () => throw new ConnectionException('refused')]);
        $this->nudged(fn () => $this->newLead('Refused', '+919811100058'));
        $this->assertTrue(Cache::has('setusms:nudge:down'));
        $this->assertFalse(Status::forCompany($this->owner->id)['nudge']['ok']);
    }

    public function test_with_the_link_off_nothing_is_nudged(): void
    {
        config(['services.setu_sms.url' => '']);
        $this->newLead('Off', '+919811100059');
        $this->asha->update(['name' => 'Asha Off']);
        SetuSms::nudge($this->owner->id, ['big']);
        SetuSms::flushNudges();
        Http::assertNothingSent();
    }

    public function test_the_nudge_can_be_switched_off_and_the_change_log_is_written_all_the_same(): void
    {
        config(['services.setu_sms.nudge' => false]);   // SETU_SMS_NUDGE=false: pull only
        [$lead] = $this->newLead('Pull only', '+919811100061');
        $this->asha->update(['name' => 'Asha Pull']);
        SetuSms::flushNudges();
        Http::assertNothingSent();
        $this->assertSame(['upsert'], $this->ops('leads', $lead->id), 'Setu-SMS finds it with its next pull');
    }

    public function test_an_unknown_scope_or_company_is_ignored(): void
    {
        SetuSms::nudge($this->owner->id, ['everything']);
        SetuSms::nudge(0, ['big']);
        SetuSms::flushNudges();
        Http::assertNothingSent();
    }

    // ---------------------------------------------------------------- the directory

    public function test_a_change_to_a_person_is_nudged_only_when_something_setu_sms_copies_changed(): void
    {
        $this->assertSame([['admin_id' => $this->owner->id, 'scopes' => ['directory']]], $this->nudged(fn () => $this->asha->update(['name' => 'Renamed'])));
        $this->assertSame([], $this->nudged(fn () => $this->asha->forceFill(['remember_token' => 'abc'])->save()), 'a token is not copied');
        $this->assertSame([['admin_id' => $this->owner->id, 'scopes' => ['directory']]], $this->nudged(fn () => \App\Models\User::factory()->create(['name' => 'New hire', 'admin_id' => $this->owner->id])));
    }

    public function test_roles_pipelines_stages_responsibles_and_templates_nudge_their_company(): void
    {
        $dir = [['admin_id' => $this->owner->id, 'scopes' => ['directory']]];

        $this->assertSame($dir, $this->nudged(fn () => $role = Role::create(['name' => 'Caller', 'guard_name' => 'web', 'admin_id' => $this->owner->id])));
        $role = Role::where('name', 'Caller')->first();
        $this->assertSame($dir, $this->nudged(fn () => $this->asha->assignRole($role)), 'a role given to a person (Spatie event)');
        $this->assertSame($dir, $this->nudged(fn () => $this->asha->removeRole($role)));
        $this->assertSame($dir, $this->nudged(fn () => $role->givePermissionTo('sms_chat.view')), 'a permission given to a role');
        $this->assertSame($dir, $this->nudged(fn () => $this->pipeline->update(['name' => 'Sales renamed'])));
        $this->assertSame($dir, $this->nudged(fn () => PiplelineStages::create(['pipeline_id' => $this->pipeline->id, 'name' => 'Extra', 'position' => 5])));
        $this->assertSame($dir, $this->nudged(fn () => PipelineResponsible::create(['pipeline_id' => $this->pipeline->id, 'responsible_id' => $this->asha->id, 'assigned_by' => $this->owner->id])));
        $tpl = null;
        $this->assertSame($dir, $this->nudged(function () use (&$tpl) { $tpl = $this->template('Hello', 'Hi ##contact_name##'); }));
        $this->assertSame($dir, $this->nudged(fn () => $tpl->update(['message' => 'Hi there'])));
        $this->assertSame([], $this->nudged(fn () => $tpl->update(['ai_hint' => 'Use for greetings'])), 'the AI hint is not copied');
        // MSG91's own templates never leave SetuCRM: no nudge for them, whatever happens to them
        $gw = null;
        $this->assertSame([], $this->nudged(function () use (&$gw) { $gw = $this->msg91Template('Gateway', 'Hello'); }));
        $this->assertSame([], $this->nudged(fn () => $gw->update(['message' => 'Hello again'])));
        $this->assertSame([], $this->nudged(fn () => $gw->delete()));
        $this->assertSame($dir, $this->nudged(fn () => $tpl->delete()));

        // another company's role nudges THAT company
        $this->assertSame([['admin_id' => $this->otherOwner->id, 'scopes' => ['directory']]],
            $this->nudged(fn () => Role::create(['name' => 'Theirs', 'guard_name' => 'web', 'admin_id' => $this->otherOwner->id])));
    }

    public function test_the_one_company_setting_setu_sms_reads_nudges_and_others_do_not(): void
    {
        $this->assertSame([['admin_id' => $this->owner->id, 'scopes' => ['directory']]], $this->nudged(fn () => Settings::put($this->owner->id, ['shares.enabled' => '0'])));
        $this->assertSame([], $this->nudged(fn () => Settings::put($this->owner->id, ['some.other.setting' => 'x'])));
    }

    public function test_sharing_a_lead_nudges_its_company(): void
    {
        $told = $this->nudged(fn () => \App\SetuGroups\Services\Shares::share($this->lead, $this->asha->id, 'manual', null, $this->owner->id));
        $this->assertSame([['admin_id' => $this->owner->id, 'scopes' => ['directory']]], $told);
        $shareId = (int) DB::table('setu_lead_shares')->where('lead_id', $this->lead->id)->value('id');
        $this->assertSame([['admin_id' => $this->owner->id, 'scopes' => ['directory']]], $this->nudged(fn () => \App\SetuGroups\Services\Shares::unshare($shareId, $this->owner->id)));
    }

    // ---------------------------------------------------------------- the card

    public function test_the_link_card_shows_the_calls_and_how_far_behind_setu_sms_is(): void
    {
        $this->owner->givePermissionTo('sms_chat.view');
        app(\Spatie\Permission\PermissionRegistrar::class)->forgetCachedPermissions();

        $page = $this->actingAs($this->owner)->get('/setusms/settings')->assertOk();
        $page->assertSee('Setu-SMS link')->assertSee('Waiting for Setu-SMS to connect')->assertSee('Changes waiting for it');

        $this->newLead('Earlier', '+919811100062');   // the log has history, as a running system's does (the newest row is never pruned)
        $cursor = $this->sync('changes', ['admin_id' => $this->owner->id])->json('next_cursor');
        $this->assertGreaterThan(0, $cursor);
        $this->sync('changes', ['admin_id' => $this->owner->id, 'cursor' => $cursor])->assertOk();
        $this->sync('directory', ['admin_id' => $this->owner->id])->assertOk();
        $this->newLead('Waiting', '+919811100060');   // three log rows after the cursor Setu-SMS sent last

        $status = Status::forCompany($this->owner->id);
        $this->assertSame($cursor, $status['cursor']);
        $this->assertGreaterThanOrEqual(3, $status['waiting']);
        $this->assertNotNull($status['calls']['directory']);
        $this->assertNull($status['calls']['timeline']);
        $this->actingAs($this->owner)->get('/setusms/settings')->assertOk()->assertSee('Behind by')->assertSee('People, roles, templates');

        $next = $this->sync('changes', ['admin_id' => $this->owner->id, 'cursor' => $cursor])->assertOk()->json('next_cursor');   // it reads what was waiting...
        $this->sync('changes', ['admin_id' => $this->owner->id, 'cursor' => $next])->assertOk();                                  // ...and asks again from the cursor it was given
        $this->assertSame(0, Status::forCompany($this->owner->id)['waiting']);
        $this->actingAs($this->owner)->get('/setusms/settings')->assertOk()->assertSee('In step');

        config(['services.setu_sms.url' => '', 'services.setu_sms.secret' => '']);
        $this->actingAs($this->owner)->get('/setusms/settings')->assertNotFound();   // no link, no page
    }
}
