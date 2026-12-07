<?php

namespace Tests\Unit;

use App\Support\ErrorReporter;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class ErrorReporterTest extends TestCase
{
    public function test_mask_removes_emails_numbers_tokens_and_literals(): void
    {
        $m = ErrorReporter::mask("fail asha@example.com 9876543210 " . str_repeat('a', 40) . " answer 'my secret answer'");
        $this->assertStringNotContainsString('asha@', $m);
        $this->assertStringNotContainsString('9876543210', $m);
        $this->assertStringNotContainsString('secret', $m);
        $this->assertStringNotContainsString('aaaa', $m);
    }

    public function test_event_carries_masked_path_and_no_user_data(): void
    {
        $e = ErrorReporter::buildEvent(new \RuntimeException('boom for a@b.in'), 'api/attempts/123/answers');
        $this->assertSame('/api/attempts/{id}/answers', $e['request']['url']);
        $this->assertSame('boom for [email]', $e['exception']['values'][0]['value']);
        $this->assertArrayNotHasKey('user', $e);
        $this->assertArrayNotHasKey('data', $e['request']);
    }

    public function test_parse_dsn(): void
    {
        $this->assertSame(['key' => 'abc', 'project' => '19', 'host' => 'https://errors.vinstitution.com'],
            ErrorReporter::parseDsn('https://abc@errors.vinstitution.com/19'));
        $this->assertNull(ErrorReporter::parseDsn('nope'));
    }

    public function test_off_by_default_sends_nothing(): void
    {
        Http::fake();
        config(['glitchtip.dsn' => '']);
        ErrorReporter::capture(new \RuntimeException('x'));
        Http::assertNothingSent();
    }

    public function test_sends_when_dsn_set_but_ignores_validation(): void
    {
        Http::fake();
        config(['glitchtip.dsn' => 'https://abc@errors.example.test/19']);
        ErrorReporter::capture(\Illuminate\Validation\ValidationException::withMessages(['a' => 'b']));
        Http::assertNothingSent();
        ErrorReporter::capture(new \RuntimeException('real bug'));
        Http::assertSent(fn ($r) => $r->url() === 'https://errors.example.test/api/19/store/'
            && str_contains($r->header('X-Sentry-Auth')[0], 'sentry_key=abc'));
    }
}
