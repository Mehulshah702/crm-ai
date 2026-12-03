<?php

namespace Tests\Unit;

use App\Models\Contact;
use App\Models\ContactCompanyEmail;
use App\Models\ContactCompanyPhone;
use App\Models\Lead;
use App\Models\Pipeline;
use App\Models\PiplelineStages;
use App\Models\User;
use App\SetuSms\SetuSms;
use Illuminate\Support\Facades\DB;

/**
 * Setu-SMS's own database and the sync with this one (docs/setu-sms-sync.md): a company (MessengerTestCase), a second company that must never leak in,
 * signed calls to /api/setusms/v1/..., and helpers that read the change log.
 * DB_CONNECTION=mysql DB_DATABASE=setucrm_test php vendor/phpunit/phpunit/phpunit tests/Unit/<Test>.php
 */
abstract class SyncTestCase extends MessengerTestCase
{
    protected User $otherOwner;
    protected Lead $otherLead;
    protected Contact $otherContact;

    protected function setUp(): void
    {
        parent::setUp();
        config(['services.setu_sms.nudge' => true]);   // the sync tests are about the nudge (MessengerTestCase switches it off for the older tests that count requests)
        $this->otherOwner =User::factory()->create(['name' => 'Other Company']);
        $pipeline = Pipeline::create(['name' => 'Their pipeline', 'admin_id' => $this->otherOwner->id, 'created_by' => $this->otherOwner->id, 'is_master' => true]);
        $stage = PiplelineStages::create(['pipeline_id' => $pipeline->id, 'name' => 'New', 'position' => 1]);
        $this->otherContact = Contact::create(['name' => 'Their Customer', 'admin_id' => $this->otherOwner->id, 'created_by' => $this->otherOwner->id]);
        ContactCompanyPhone::create(['contact_id' => $this->otherContact->id, 'phone' => '+919800000099', 'type' => 'Personal']);
        $this->otherLead = Lead::create(['contact_id' => $this->otherContact->id, 'title' => 'Their lead', 'pipeline_id' => $pipeline->id, 'stage_id' => $stage->id, 'admin_id' => $this->otherOwner->id,
            'status' => 'open', 'priority' => 'low']);
    }

    /** A call from Setu-SMS, signed the way it signs. */
    protected function sync(string $path, array $body = [], ?string $secret = 's3cret', ?string $sig = null, ?int $ts = null)
    {
        $json = $body === [] ? '{}' : json_encode($body);
        $ts ??= now()->timestamp;
        $headers = ['CONTENT_TYPE' => 'application/json', 'HTTP_ACCEPT' => 'application/json', 'HTTP_X_SETUSMS_TIMESTAMP' => (string) $ts,
            'HTTP_X_SETUSMS_SIGNATURE' => $sig ?? SetuSms::signEvent((string) $ts, $json, (string) $secret)];

        return $this->call('POST', '/api/setusms/v1/'.$path, [], [], [], $headers, $json);
    }

    /** A second contact and lead in the main company, with a phone number. @return array{0: Lead, 1: Contact} */
    protected function newLead(string $title = 'Another lead', ?string $phone = '+919811100001', string $name = 'Another Customer'): array
    {
        $contact = Contact::create(['name' => $name, 'admin_id' => $this->owner->id, 'created_by' => $this->owner->id]);
        if ($phone) {
            ContactCompanyPhone::create(['contact_id' => $contact->id, 'phone' => $phone, 'type' => 'Personal']);
        }
        $lead = Lead::create(['contact_id' => $contact->id, 'title' => $title, 'pipeline_id' => $this->pipeline->id, 'stage_id' => $this->stage->id, 'admin_id' => $this->owner->id,
            'assigned_to' => $this->ravi->id, 'status' => 'open', 'priority' => 'medium', 'value' => 1500]);

        return [$lead, $contact];
    }

    /** What is in the change log (newest last), without the marker row. @return list<array{id: int, admin_id: int, tbl: string, row_id: int, op: string}> */
    protected function log(?int $adminId = null): array
    {
        $q = DB::table('setusms_changes')->where('tbl', '!=', 'mark')->orderBy('id');
        if ($adminId !== null) {
            $q->where('admin_id', $adminId);
        }

        return $q->get(['id', 'admin_id', 'tbl', 'row_id', 'op'])->map(fn ($r) => ['id' => (int) $r->id, 'admin_id' => (int) $r->admin_id, 'tbl' => $r->tbl, 'row_id' => (int) $r->row_id, 'op' => $r->op])->all();
    }

    protected function clearLog(): void
    {
        DB::table('setusms_changes')->delete();
    }

    /** Every POST made to Setu-SMS's /crm/v1/changed (decoded bodies). @return list<array> */
    protected function nudges(): array
    {
        return collect(\Illuminate\Support\Facades\Http::recorded())->filter(fn ($p) => str_ends_with($p[0]->url(), '/api/crm/v1/changed'))
            ->map(fn ($p) => json_decode($p[0]->body(), true))->values()->all();
    }
}
