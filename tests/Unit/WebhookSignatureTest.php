<?php

namespace Tests\Unit;

use App\Pixelforge\WebhookSignature;
use PHPUnit\Framework\TestCase;

class WebhookSignatureTest extends TestCase
{
    private const string SECRET = 'whsec_test_secret';

    private const string PAYLOAD = '{"id":"evt_1","type":"generation.succeeded"}';

    private const int NOW = 1_762_265_009;

    public function test_accepts_a_valid_signature(): void
    {
        $header = WebhookSignature::header(self::PAYLOAD, self::SECRET, self::NOW);

        $this->assertTrue(WebhookSignature::verify(self::PAYLOAD, $header, self::SECRET, 300, self::NOW));
    }

    public function test_matches_the_documented_algorithm(): void
    {
        $expected = hash_hmac('sha256', self::NOW.'.'.self::PAYLOAD, self::SECRET);

        $this->assertSame('t='.self::NOW.',v1='.$expected, WebhookSignature::header(self::PAYLOAD, self::SECRET, self::NOW));
    }

    public function test_rejects_a_tampered_body(): void
    {
        $header = WebhookSignature::header(self::PAYLOAD, self::SECRET, self::NOW);

        $this->assertFalse(WebhookSignature::verify(self::PAYLOAD.' ', $header, self::SECRET, 300, self::NOW));
    }

    public function test_rejects_the_wrong_secret(): void
    {
        $header = WebhookSignature::header(self::PAYLOAD, 'whsec_other', self::NOW);

        $this->assertFalse(WebhookSignature::verify(self::PAYLOAD, $header, self::SECRET, 300, self::NOW));
    }

    public function test_rejects_old_and_future_timestamps(): void
    {
        $old = WebhookSignature::header(self::PAYLOAD, self::SECRET, self::NOW - 301);
        $future = WebhookSignature::header(self::PAYLOAD, self::SECRET, self::NOW + 301);

        $this->assertFalse(WebhookSignature::verify(self::PAYLOAD, $old, self::SECRET, 300, self::NOW));
        $this->assertFalse(WebhookSignature::verify(self::PAYLOAD, $future, self::SECRET, 300, self::NOW));
    }

    public function test_rejects_missing_or_malformed_headers(): void
    {
        foreach ([null, '', 'garbage', 't=abc,v1=def', 'v1=deadbeef', 't='.self::NOW] as $header) {
            $this->assertFalse(WebhookSignature::verify(self::PAYLOAD, $header, self::SECRET, 300, self::NOW));
        }
    }

    public function test_rejects_everything_without_a_secret(): void
    {
        $header = WebhookSignature::header(self::PAYLOAD, '', self::NOW);

        $this->assertFalse(WebhookSignature::verify(self::PAYLOAD, $header, '', 300, self::NOW));
    }
}
