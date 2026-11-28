<?php

namespace Tests\Unit\TransactionLog;

use App\TransactionLog\Redactor;
use PHPUnit\Framework\TestCase;

/** Nothing sensitive may reach the transaction log. */
class RedactorTest extends TestCase
{
    public function test_secret_headers_are_masked_and_others_kept(): void
    {
        $out = Redactor::headers([
            'Authorization' => ['Bearer abcdefghijklmnop1234'],
            'Cookie' => 'session=verysecretsessionvalue',
            'X-Telecaller-Signature' => 'sha256=0123456789abcdef0123456789abcdef',
            'X-Api-Key' => 'short',
            'Content-Type' => 'application/json',
            'X-Setu-Event' => 'lead.created',
        ]);

        $this->assertSame('Bearer ****1234', $out['Authorization']);
        $this->assertStringStartsWith('****', $out['Cookie']);
        $this->assertStringNotContainsString('verysecret', $out['Cookie']);
        $this->assertStringStartsWith('****', $out['X-Telecaller-Signature']);
        $this->assertSame('[redacted]', $out['X-Api-Key']);
        $this->assertSame('application/json', $out['Content-Type']);
        $this->assertSame('lead.created', $out['X-Setu-Event']);
    }

    public function test_json_bodies_hide_sensitive_fields_at_any_depth_but_keep_customer_data(): void
    {
        $raw = json_encode([
            'name' => 'Ravi Kumar', 'phone' => '919876543210',
            'password' => 'hunter2', 'access_token' => 'tok_live_123456789',
            'contact' => ['pan' => 'ABCDE1234F', 'aadhaar_number' => '123412341234', 'city' => 'Surat'],
            'items' => [['api_key' => 'k-1', 'qty' => 2]],
            'note' => 'Authorization: Bearer abcdefghijklmnopqrstuvwxyz',
        ]);

        $text = Redactor::body($raw, 'application/json', 16384)['text'];
        $data = json_decode($text, true);

        $this->assertSame('Ravi Kumar', $data['name']);
        $this->assertSame('919876543210', $data['phone']);       // a phone number is not a secret (and 12 digits is a normal +91 number)
        $this->assertSame('Surat', $data['contact']['city']);
        $this->assertSame(2, $data['items'][0]['qty']);
        $this->assertSame('[redacted]', $data['password']);
        $this->assertSame('[redacted]', $data['access_token']);
        $this->assertSame('[redacted]', $data['contact']['pan']);
        $this->assertSame('[redacted]', $data['contact']['aadhaar_number']);
        $this->assertSame('[redacted]', $data['items'][0]['api_key']);
        $this->assertStringNotContainsString('abcdefghijklmnopqrstuvwxyz', $text);
    }

    public function test_form_bodies_are_masked_too(): void
    {
        $text = Redactor::body('name=Ravi&password=hunter2&_token=csrf123', 'application/x-www-form-urlencoded', 1000)['text'];
        $data = json_decode($text, true);

        $this->assertSame('Ravi', $data['name']);
        $this->assertSame('[redacted]', $data['password']);
        $this->assertSame('[redacted]', $data['_token']);
    }

    public function test_plain_text_is_scrubbed(): void
    {
        // 4th letter of a real PAN is its holder type (P = person)
        $text = Redactor::body('token=abc123&Authorization: Bearer abcdefghijklmnop1234 and PAN ABCPE1234F', 'text/plain', 1000)['text'];

        $this->assertStringNotContainsString('abcdefghijklmnop1234', $text);
        $this->assertStringNotContainsString('ABCPE1234F', $text);
        $this->assertStringContainsString('[PAN]', $text);
    }

    public function test_long_bodies_are_cut_and_flagged_and_binary_is_not_stored(): void
    {
        $long = Redactor::body(json_encode(['a' => str_repeat('x', 5000)]), 'application/json', 1000);
        $this->assertTrue($long['truncated']);
        $this->assertLessThanOrEqual(1000, strlen($long['text']));

        $bin = Redactor::body("\x89PNG\r\n\x1a\n\x00\x00\xff\xfe".random_bytes(64), 'image/png', 1000);
        $this->assertStringStartsWith('[binary', $bin['text']);

        $this->assertNull(Redactor::body('', 'application/json', 1000)['text']);
    }

    public function test_query_strings_hide_tokens_and_keys(): void
    {
        $q = Redactor::query(['page' => '2', 'access_token' => 'abc', 'key' => 'AIzaSy-secret', 'hub_verify_token' => 'x', 'q' => 'ravi kumar']);

        $this->assertStringContainsString('page=2', $q);
        $this->assertStringContainsString('q=ravi kumar', $q);
        $this->assertStringContainsString('access_token=[redacted]', $q);
        $this->assertStringContainsString('key=[redacted]', $q);
        $this->assertStringContainsString('hub_verify_token=[redacted]', $q);
        $this->assertStringNotContainsString('AIzaSy', $q);
        $this->assertNull(Redactor::query([]));
    }

    public function test_paths_hide_route_secrets_and_token_like_segments(): void
    {
        $secret = 'abcdefghijklmnopqrstuvwxyz123456';

        $this->assertSame('/api/v1/webhooks/receive/****3456', Redactor::path('/api/v1/webhooks/receive/'.$secret, ['secret' => $secret]));
        // no route parameter to go by: a 32+ character segment still looks like a token
        $this->assertSame('/social/webhook/indiamart/****3456', Redactor::path('/social/webhook/indiamart/'.$secret));
        $this->assertSame('/api/v1/leads/55', Redactor::path('/api/v1/leads/55'));
    }
}
