<?php

namespace Tests\Unit;

use App\WaLite\Models\WaLiteAccount;
use App\WaLite\Services\MessageIngestor;
use PHPUnit\Framework\TestCase;

class WaLiteGatewayPayloadTest extends TestCase
{
    public function test_gateway_v2_message_is_mapped_to_the_crm_shape(): void
    {
        $account = new WaLiteAccount();
        $account->session_key = 'abc123';

        $m = MessageIngestor::gatewayMessage($account, [
            'id' => 'X1', 'jid' => '919183436635@s.whatsapp.net', 'type' => 'image', 'body' => 'Hello there',
            'quoted_id' => 'Q1', 'media' => ['mime' => 'image/jpeg', 'name' => null, 'size' => 10, 'file' => 'f00.jpg'],
        ], true);

        $this->assertSame('Hello there', $m['text']);
        $this->assertTrue($m['history']);
        $this->assertSame('Q1', $m['quoted']['id']);
        $this->assertSame('image/jpeg', $m['media']['mimetype']);
        $this->assertSame('/media/abc123/f00.jpg', $m['media']['path']);
    }

    public function test_old_gateway_message_is_left_unchanged(): void
    {
        $account = new WaLiteAccount();
        $account->session_key = 'abc123';
        $old = ['id' => 'X2', 'jid' => 'j', 'text' => 'Hi', 'history' => false, 'media' => ['mimetype' => 'a/b', 'filename' => 'x.pdf', 'path' => '/media/abc123/x.pdf']];

        $this->assertSame($old, MessageIngestor::gatewayMessage($account, $old, true));
    }
}
