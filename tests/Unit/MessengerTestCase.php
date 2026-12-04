<?php

namespace Tests\Unit;

use App\Models\Contact;
use App\Models\ContactCompanyPhone;
use App\Models\Lead;
use App\Models\Pipeline;
use App\Models\PiplelineStages;
use App\Models\SmsTemplate;
use App\Models\User;
use App\SetuPro\Services\Perm;
use App\SetuSms\SetuSms;
use App\SetuSms\SetuSmsTemplate;
use App\SetuSms\SmsUnread;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Spatie\Permission\PermissionRegistrar;
use Tests\TestCase;

/**
 * A company for the Messenger tests: an owner, two employees (Ravi owns the lead, Asha does not), one lead with one saved number, the Setu-SMS link switched on.
 * Needs MySQL: DB_CONNECTION=mysql DB_DATABASE=setucrm_test php vendor/phpunit/phpunit/phpunit tests/Unit/<Test>.php
 */
abstract class MessengerTestCase extends TestCase
{
    use RefreshDatabase;

    protected const PHONE = '+919876543210';

    protected User $owner;
    protected User $ravi;
    protected User $asha;
    protected Pipeline $pipeline;
    protected PiplelineStages $stage;
    protected Contact $contact;
    protected Lead $lead;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seedCompany();
    }

    /** The company described above. Its own method so a test that has to restart its transaction can seed again. */
    protected function seedCompany(): void
    {
        app(PermissionRegistrar::class)->forgetCachedPermissions();
        Perm::seedDefaults();
        SmsUnread::forget();
        $this->owner = User::factory()->create(['name' => 'Owner']);
        $this->ravi = User::factory()->create(['name' => 'Ravi', 'admin_id' => $this->owner->id]);
        $this->asha = User::factory()->create(['name' => 'Asha', 'admin_id' => $this->owner->id]);
        foreach ([$this->ravi, $this->asha] as $u) {
            $u->givePermissionTo(['sms_chat.view', 'sms_chat.send']);
        }
        $this->pipeline = Pipeline::create(['name' => 'Sales', 'admin_id' => $this->owner->id, 'created_by' => $this->owner->id, 'is_master' => true]);
        $this->stage = PiplelineStages::create(['pipeline_id' => $this->pipeline->id, 'name' => 'New', 'position' => 1]);
        $this->contact = Contact::create(['name' => 'Asha Patel', 'admin_id' => $this->owner->id, 'created_by' => $this->owner->id]);
        ContactCompanyPhone::create(['contact_id' => $this->contact->id, 'phone' => self::PHONE, 'type' => 'Personal']);
        $this->lead = Lead::create(['contact_id' => $this->contact->id, 'title' => 'Seed order', 'pipeline_id' => $this->pipeline->id, 'stage_id' => $this->stage->id, 'admin_id' => $this->owner->id,
            'assigned_to' => $this->ravi->id, 'status' => 'open', 'priority' => 'medium']);
        // 'nudge' off: these tests count the requests made to Setu-SMS; the "something changed" hint has its own tests (SetuSmsSyncRecordingTest)
        config(['services.setu_sms.url' => 'https://sms.example.com/', 'services.setu_sms.secret' => 's3cret', 'services.setu_sms.nudge' => false, 'services.ai_reply.enabled' => false]);
        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }

    /** AI_REPLY_* switched on and pointing at a fake provider (answer it with Http::fake: 'ai.example.com/*'). */
    protected function enableAi(): void
    {
        config(['services.ai_reply.enabled' => true, 'services.ai_reply.driver' => 'openai', 'services.ai_reply.endpoint' => 'https://ai.example.com/v1/chat/completions',
            'services.ai_reply.model' => 'test-model', 'services.ai_reply.key' => 'k', 'services.ai_reply.json_mode' => true]);
    }

    /** What a chat-completions provider answers when the model says $content. */
    protected function aiAnswer(string $content): array
    {
        return ['choices' => [['message' => ['content' => $content], 'finish_reason' => 'stop']]];
    }

    /** A Setu-SMS template (its own table; MSG91's are made with msg91Template). */
    protected function template(string $name, string $message, ?string $hint = null, ?int $adminId = null): SetuSmsTemplate
    {
        return SetuSmsTemplate::create(['admin_id' => $adminId ?? $this->owner->id, 'name' => $name, 'message' => $message, 'ai_hint' => $hint]);
    }

    /** An MSG91 template: a different table, never offered to Setu-SMS. */
    protected function msg91Template(string $name, string $message, ?int $adminId = null): SmsTemplate
    {
        return SmsTemplate::create(['admin_id' => $adminId ?? $this->owner->id, 'name' => $name, 'provider' => 'MSG91', 'template_id' => 'tpl_1', 'message' => $message]);
    }

    /** The answer Setu-SMS gives for lead/conversation. */
    protected function conversation(array $over = []): array
    {
        return $over + ['lead_id' => $this->lead->id, 'numbers' => [self::PHONE], 'messages' => [['id' => 5, 'direction' => 'in', 'body' => 'What is the price?', 'time' => now()->toIso8601String(), 'source' => 'manual', 'status' => 'received']],
            'opted_out' => false, 'last_human_out_at' => null, 'newest_inbound_id' => 5];
    }
}
