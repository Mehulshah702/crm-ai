<?php

namespace Tests\Unit;

use App\Models\User;
use App\WaLite\Http\Controllers\AccountController;
use App\WaLite\Automation\Outbox;
use App\WaLite\Http\Controllers\ChatController;
use App\WaLite\Models\WaLiteAccount;
use App\WaLite\Models\WaLiteChat;
use App\WaLite\Models\WaLiteMessage;
use App\WaLite\Services\GatewayClient;
use App\WaLite\Services\GatewayMedia;
use App\WaLite\Services\MessageIngestor;
use App\WaLite\Services\Sender;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request as HttpRequest;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;
use Tests\TestCase;

/**
 * Files WhatsApp delivers stay on the gateway: the CRM keeps a reference (GatewayMedia) and streams the file from
 * the gateway when it is opened. Needs MySQL:
 *   DB_CONNECTION=mysql DB_DATABASE=setucrm_test php vendor/phpunit/phpunit/phpunit tests/Unit/WaLiteGatewayOnlyMediaTest.php
 */
class WaLiteGatewayOnlyMediaTest extends TestCase
{
    use RefreshDatabase;

    private User $owner;
    private WaLiteAccount $account;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('local');
        config([
            'walite.media_disk' => 'local',
            'walite.auto_create_leads' => false,
            'walite.gateway.url' => 'http://gw.test',
            'walite.gateway.key' => 'secret-key',
        ]);
        $this->owner = User::factory()->create(['name' => 'Owner']);
        $this->account = WaLiteAccount::create(['admin_id' => $this->owner->id, 'name' => 'Sales 1', 'phone' => '919000000001', 'status' => 'connected', 'is_active' => true]);
    }

    private function ingestPhoto(string $id = 'WAID1', array $media = []): WaLiteMessage
    {
        app(MessageIngestor::class)->handle($this->account, 'messages', ['messages' => [[
            'id' => $id, 'jid' => '919876543210@s.whatsapp.net', 'phone' => '919876543210', 'type' => 'image', 'body' => 'my photo',
            'from_me' => false, 'timestamp' => time(),
            'media' => $media + ['mime' => 'image/jpeg', 'name' => null, 'size' => 9, 'file' => 'a1b2c3d4e5f6a1b2c3d4e5f6.jpg'],
        ]]]);

        return WaLiteMessage::where('wa_message_id', $id)->firstOrFail();
    }

    public function test_a_received_file_is_not_copied_into_the_crm(): void
    {
        Http::fake();

        $m = $this->ingestPhoto();

        $this->assertSame('gateway:/media/'.$this->account->session_key.'/a1b2c3d4e5f6a1b2c3d4e5f6.jpg', $m->media_path);
        $this->assertSame('image/jpeg', $m->media_mime);
        $this->assertSame([], Storage::disk('local')->allFiles(), 'nothing may be written to storage/app');
        Http::assertNothingSent();   // and the gateway is not asked to hand the file over
    }

    public function test_a_file_the_gateway_skipped_has_no_media_path(): void
    {
        Http::fake();

        $m = $this->ingestPhoto('WAID2', ['file' => null, 'skipped' => 'too_large']);

        $this->assertNull($m->media_path);
        $this->assertSame([], Storage::disk('local')->allFiles());
    }

    public function test_opening_a_received_file_streams_it_from_the_gateway(): void
    {
        Http::fake(['gw.test/media/*' => Http::response('JPEGBYTES', 200)]);
        $m = $this->ingestPhoto();

        $this->actingAs($this->owner);
        $response = app(ChatController::class)->media($m, app(GatewayClient::class));

        $this->assertSame(200, $response->getStatusCode());
        $this->assertSame('JPEGBYTES', $response->getContent());
        $this->assertSame('image/jpeg', $response->headers->get('Content-Type'));
        $this->assertStringStartsWith('inline;', $response->headers->get('Content-Disposition'));
        $this->assertStringContainsString('private', $response->headers->get('Cache-Control'));
        Http::assertSent(fn (HttpRequest $r) => $r->url() === 'http://gw.test/media/'.$this->account->session_key.'/a1b2c3d4e5f6a1b2c3d4e5f6.jpg'
            && $r->hasHeader('X-API-Key', 'secret-key'));
        $this->assertSame([], Storage::disk('local')->allFiles(), 'viewing must not cache a copy on the CRM disk either');
    }

    public function test_a_file_the_gateway_no_longer_has_is_a_404(): void
    {
        Http::fake(['gw.test/media/*' => Http::response('', 404)]);
        $m = $this->ingestPhoto();

        $this->actingAs($this->owner);
        $this->expectException(NotFoundHttpException::class);
        app(ChatController::class)->media($m, app(GatewayClient::class));
    }

    public function test_another_company_cannot_open_the_file(): void
    {
        Http::fake(['gw.test/media/*' => Http::response('JPEGBYTES', 200)]);
        $m = $this->ingestPhoto();

        $this->actingAs(User::factory()->create(['name' => 'Someone else']));
        try {
            app(ChatController::class)->media($m, app(GatewayClient::class));
            $this->fail('expected 403');
        } catch (\Symfony\Component\HttpKernel\Exception\HttpException $e) {
            $this->assertSame(403, $e->getStatusCode());
        }
        Http::assertNothingSent();
    }

    public function test_older_messages_still_open_from_the_crm_disk(): void
    {
        Http::fake();
        Storage::disk('local')->put('walite/1/2026/11/abc12345-old.jpg', 'OLDBYTES');
        $chat = WaLiteChat::create(['account_id' => $this->account->id, 'jid' => '919111111111@s.whatsapp.net', 'phone' => '919111111111']);
        $m = WaLiteMessage::create(['account_id' => $this->account->id, 'chat_id' => $chat->id, 'wa_message_id' => 'OLD1', 'from_me' => false, 'type' => 'image',
            'media_path' => 'walite/1/2026/11/abc12345-old.jpg', 'media_mime' => 'image/jpeg', 'sent_at' => now()]);

        $this->actingAs($this->owner);
        $response = app(ChatController::class)->media($m, app(GatewayClient::class));

        $this->assertSame(200, $response->getStatusCode());
        Http::assertNothingSent();
    }

    public function test_purging_a_number_deletes_its_gateway_files_and_its_crm_disk_files(): void
    {
        Http::fake(['gw.test/*' => Http::response(['ok' => true], 200)]);
        $received = $this->ingestPhoto();
        Storage::disk('local')->put('walite/1/2026/11/sent-by-us.pdf', 'PDF');
        WaLiteMessage::create(['account_id' => $this->account->id, 'chat_id' => $received->chat_id, 'wa_message_id' => 'OUT1', 'from_me' => true, 'type' => 'document',
            'media_path' => 'walite/1/2026/11/sent-by-us.pdf', 'sent_at' => now()]);

        $this->actingAs($this->owner);
        app(AccountController::class)->destroy(Request::create('/', 'DELETE', ['purge' => 1]), $this->account, app(GatewayClient::class));

        Http::assertSent(fn (HttpRequest $r) => $r->method() === 'DELETE' && $r->url() === 'http://gw.test/sessions/'.$this->account->session_key.'/media');
        $this->assertSame([], Storage::disk('local')->allFiles());
        $this->assertSame(0, WaLiteMessage::where('account_id', $this->account->id)->count());
    }

    public function test_purging_still_works_when_the_gateway_is_down(): void
    {
        Http::fake(['gw.test/*' => Http::response('', 500)]);
        $this->ingestPhoto();

        $this->actingAs($this->owner);
        app(AccountController::class)->destroy(Request::create('/', 'DELETE', ['purge' => 1]), $this->account, app(GatewayClient::class));

        $this->assertSame(0, WaLiteMessage::where('account_id', $this->account->id)->count());
        $this->assertNull(WaLiteAccount::withTrashed()->find($this->account->id));
    }

    private function gatewayAnswersSend(array $extra = []): void
    {
        Http::fake(['gw.test/sessions/*/send' => Http::response([
            'id' => 'OUT9', 'jid' => '919876543210@s.whatsapp.net', 'phone' => '919876543210', 'status' => 'sent', 'timestamp' => time(),
        ] + $extra, 200)]);
    }

    public function test_a_file_we_send_is_kept_by_the_gateway_only(): void
    {
        $this->gatewayAnswersSend(['media' => ['file' => 'f00d'.str_repeat('a', 28).'.pdf', 'path' => '/media/'.$this->account->session_key.'/f00d'.str_repeat('a', 28).'.pdf']]);
        $this->actingAs($this->owner);

        $m = app(Sender::class)->send($this->account, '919876543210', 'our offer', UploadedFile::fake()->createWithContent('offer.pdf', 'PDFBYTES'));

        $this->assertSame('gateway:/media/'.$this->account->session_key.'/f00d'.str_repeat('a', 28).'.pdf', $m->media_path);
        $this->assertSame('document', $m->type);
        $this->assertSame('offer.pdf', $m->media_name);
        $this->assertSame([], Storage::disk('local')->allFiles(), 'sending a file must not leave a copy in storage/app');
        // the gateway is told to keep it (it is the only holder), and gets the file once
        Http::assertSent(fn (HttpRequest $r) => str_ends_with($r->url(), '/send') && $r['media']['store'] === true
            && $r['media']['filename'] === 'offer.pdf' && $r['media']['base64'] === base64_encode('PDFBYTES'));
    }

    public function test_a_sent_file_opens_from_the_gateway(): void
    {
        $this->gatewayAnswersSend(['media' => ['path' => '/media/'.$this->account->session_key.'/f00d'.str_repeat('b', 28).'.png']]);
        $this->actingAs($this->owner);
        $m = app(Sender::class)->send($this->account, '919876543210', null, UploadedFile::fake()->image('pic.png'));

        Http::fake(['gw.test/media/*' => Http::response('PNGBYTES', 200)]);
        $response = app(ChatController::class)->media($m, app(GatewayClient::class));

        $this->assertSame('PNGBYTES', $response->getContent());
        $this->assertSame([], Storage::disk('local')->allFiles());
    }

    public function test_an_older_gateway_that_does_not_keep_files_still_sends_and_records_the_message(): void
    {
        $this->gatewayAnswersSend();   // answer without "media"
        $this->actingAs($this->owner);

        $m = app(Sender::class)->send($this->account, '919876543210', 'hi', UploadedFile::fake()->createWithContent('offer.pdf', 'PDFBYTES'));

        $this->assertNull($m->media_path);   // shown as "open on phone"; still no second copy made as a fallback
        $this->assertSame('offer.pdf', $m->media_name);
        $this->assertSame([], Storage::disk('local')->allFiles());
    }

    public function test_the_echo_of_a_sent_file_is_not_overwritten_when_the_gateway_gave_no_path(): void
    {
        // WhatsApp's echo reached the CRM first and already carries the reference...
        $this->ingestPhoto('OUT10', ['file' => 'echo00000000000000000000.jpg']);
        $echo = WaLiteMessage::where('wa_message_id', 'OUT10')->firstOrFail();
        // ...then the send finishes with no path of its own: the reference stays.
        app(MessageIngestor::class)->recordOutgoing($this->account, ['id' => 'OUT10', 'jid' => '919876543210@s.whatsapp.net', 'phone' => '919876543210', 'timestamp' => time()],
            null, ['type' => 'image', 'path' => null, 'mime' => 'image/jpeg', 'name' => 'a.jpg', 'size' => 9], $this->owner->id);

        $this->assertSame($echo->media_path, WaLiteMessage::where('wa_message_id', 'OUT10')->value('media_path'));
        $this->assertNotNull($echo->media_path);
    }

    public function test_a_template_attachment_is_sent_without_asking_the_gateway_to_keep_another_copy(): void
    {
        Storage::disk('local')->put('walite/templates/1/catalogue.pdf', 'PDFBYTES');
        $this->gatewayAnswersSend();

        $m = Outbox::send($this->account, '919876543210', 'catalogue', ['path' => 'walite/templates/1/catalogue.pdf', 'mime' => 'application/pdf', 'name' => 'catalogue.pdf'], 'template:1');

        // one file in the whole system: the template's own. The message points at it.
        $this->assertSame('walite/templates/1/catalogue.pdf', $m->media_path);
        $this->assertSame(['walite/templates/1/catalogue.pdf'], Storage::disk('local')->allFiles());
        Http::assertSent(fn (HttpRequest $r) => str_ends_with($r->url(), '/send') && ! isset($r['media']['store']));
    }

    public function test_only_paths_the_gateway_serves_become_references(): void
    {
        $this->assertSame('gateway:/media/acc-7/abc_12-3.ogg', GatewayMedia::ref('/media/acc-7/abc_12-3.ogg'));
        foreach (['/media/acc-7/../../.env', '/media/acc-7/noextension', 'http://evil.test/media/a/b.jpg', '/other/acc-7/a.jpg', '/media/acc 7/a.jpg', ''] as $bad) {
            $this->assertNull(GatewayMedia::ref($bad), $bad);
        }
        $this->assertTrue(GatewayMedia::isRef('gateway:/media/acc-7/a.jpg'));
        $this->assertFalse(GatewayMedia::isRef('walite/1/2026/11/a.jpg'));
        $this->assertFalse(GatewayMedia::isRef(null));
        $this->assertSame('/media/acc-7/a.jpg', GatewayMedia::gatewayPath('gateway:/media/acc-7/a.jpg'));
    }
}
