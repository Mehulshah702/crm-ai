<?php

namespace Tests\Unit;

use App\Models\User;
use App\WaLite\Automation\Outbox;
use App\WaLite\Models\WaLiteAccount;
use App\WaLite\Services\GatewayClient;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use RuntimeException;
use Tests\TestCase;

/**
 * Send from disk (walite.gateway.send_from_disk): the gateway gets the file's path instead of the file, and a
 * gateway that cannot read it gets the same message the old way (base64). Off: nothing changes.
 */
class WaLiteSendFromDiskTest extends TestCase
{
    use RefreshDatabase;

    private WaLiteAccount $account;

    private string $file;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('local');
        config(['walite.media_disk' => 'local', 'walite.auto_create_leads' => false,
            'walite.gateway.url' => 'http://gw.test', 'walite.gateway.key' => 'k']);
        $owner = User::factory()->create();
        $this->account = WaLiteAccount::create(['admin_id' => $owner->id, 'name' => 'Sales 1', 'phone' => '919000000001',
            'session_key' => 's1', 'status' => 'connected', 'is_active' => true]);
        Storage::disk('local')->put('walite/templates/brochure.pdf', '%PDF brochure');
        $this->file = Storage::disk('local')->path('walite/templates/brochure.pdf');
    }

    private function sent(): array
    {
        return Http::recorded()->map(fn ($pair) => $pair[0]->data()['media'] ?? null)->all();
    }

    private const OK = ['id' => 'MSG1', 'jid' => '919800000000@s.whatsapp.net', 'phone' => '919800000000', 'timestamp' => 1];

    public function test_off_the_file_goes_as_base64_like_before(): void
    {
        config(['walite.gateway.send_from_disk' => false]);
        Http::fake(['gw.test/*' => Http::response(self::OK)]);

        app(GatewayClient::class)->send($this->account, '919800000000', null, ['file' => $this->file, 'mimetype' => 'application/pdf', 'filename' => 'b.pdf']);

        $media = $this->sent()[0];
        $this->assertSame(base64_encode('%PDF brochure'), $media['base64']);
        $this->assertArrayNotHasKey('path', $media);
        $this->assertArrayNotHasKey('file', $media);
    }

    public function test_on_the_gateway_gets_the_path_only(): void
    {
        config(['walite.gateway.send_from_disk' => true]);
        Http::fake(['gw.test/*' => Http::response(self::OK)]);

        app(GatewayClient::class)->send($this->account, '919800000000', null, ['file' => $this->file, 'mimetype' => 'application/pdf', 'filename' => 'b.pdf']);

        $media = $this->sent()[0];
        $this->assertSame($this->file, $media['path']);
        $this->assertArrayNotHasKey('base64', $media);
        Http::assertSentCount(1);
    }

    public static function refusals(): array
    {
        return [
            'older gateway' => ['media.base64 or media.url is required'],
            'path refused' => ['media.path: file not found on the gateway server'],
        ];
    }

    /** @dataProvider refusals */
    public function test_an_older_gateway_or_a_refused_path_gets_the_same_message_the_old_way(string $refusal): void
    {
        config(['walite.gateway.send_from_disk' => true]);

        Http::fake(['gw.test/*' => Http::sequence()->push(['error' => $refusal], 422)->push(self::OK)]);

        $out = app(GatewayClient::class)->send($this->account, '919800000000', 'Hi', ['file' => $this->file, 'mimetype' => 'application/pdf', 'filename' => 'b.pdf']);

        $this->assertSame('MSG1', $out['id']);
        $sent = $this->sent();
        $this->assertCount(2, $sent, $refusal);
        $this->assertSame($this->file, $sent[0]['path']);
        $this->assertSame(base64_encode('%PDF brochure'), $sent[1]['base64']);
        $this->assertArrayNotHasKey('path', $sent[1]);
    }

    public function test_any_other_error_is_not_retried(): void
    {
        config(['walite.gateway.send_from_disk' => true]);
        Http::fake(['gw.test/*' => Http::response(['error' => 'WhatsApp number is not connected (status: reconnecting)'], 409)]);

        try {
            app(GatewayClient::class)->send($this->account, '919800000000', null, ['file' => $this->file, 'mimetype' => 'application/pdf']);
            $this->fail('expected an error');
        } catch (RuntimeException $e) {
            $this->assertStringContainsString('not connected', $e->getMessage());
        }
        Http::assertSentCount(1);
    }

    public function test_automation_sends_a_template_file_from_disk(): void
    {
        config(['walite.gateway.send_from_disk' => true]);
        Http::fake(['gw.test/*' => Http::response(self::OK)]);

        $message = Outbox::send($this->account, '919800000000', 'Our brochure',
            ['path' => 'walite/templates/brochure.pdf', 'mime' => 'application/pdf', 'name' => 'Brochure.pdf'], 'broadcast');

        $media = $this->sent()[0];
        $this->assertSame($this->file, $media['path']);
        $this->assertSame('Brochure.pdf', $media['filename']);
        $this->assertSame(strlen('%PDF brochure'), (int) $message->media_size);
    }
}
