<?php

namespace Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Log;
use Tests\TestCase;

class SecurityHeadersTest extends TestCase
{
    // The privacy page reads the database (the footer's version), so it needs one to render at all.
    use RefreshDatabase;

    public function test_web_pages_carry_baseline_security_headers(): void
    {
        $response = $this->get('/privacy')->assertOk();

        $response->assertHeader('X-Frame-Options', 'SAMEORIGIN');
        $response->assertHeader('X-Content-Type-Options', 'nosniff');
        $response->assertHeader('Content-Security-Policy', "frame-ancestors 'self'");
        $response->assertHeader('Referrer-Policy', 'strict-origin-when-cross-origin');
        $response->assertHeaderMissing('Strict-Transport-Security');
    }

    public function test_hsts_is_sent_only_over_https(): void
    {
        $this->get('https://localhost/privacy')->assertHeader('Strict-Transport-Security');
    }

    public function test_the_content_security_policy_is_reported_first_with_a_nonce_the_page_carries(): void
    {
        $response = $this->get('/privacy')->assertOk();

        $policy = $response->headers->get('Content-Security-Policy-Report-Only');
        $this->assertNotNull($policy);
        $this->assertMatchesRegularExpression("/script-src 'self' 'nonce-([A-Za-z0-9]+)'/", $policy);
        $this->assertStringNotContainsString("'unsafe-inline'", str($policy)->after('script-src')->before(';')->toString());
        $this->assertStringContainsString("object-src 'none'", $policy);
        $this->assertStringContainsString('report-uri /csp-report', $policy);

        // The inline scripts in the page carry the same nonce.
        preg_match("/'nonce-([A-Za-z0-9]+)'/", $policy, $nonce);
        $this->assertSame(2, substr_count($response->getContent(), '<script nonce="'.$nonce[1].'">'));

        // A fresh nonce for every request.
        $this->assertNotSame($policy, $this->get('/privacy')->headers->get('Content-Security-Policy-Report-Only'));
    }

    public function test_enforced_the_policy_replaces_the_framing_only_one(): void
    {
        config(['app.csp_mode' => 'enforce']);

        $response = $this->get('/privacy')->assertOk();

        $response->assertHeaderMissing('Content-Security-Policy-Report-Only');
        $this->assertStringContainsString("frame-ancestors 'self'", $response->headers->get('Content-Security-Policy'));
        $this->assertStringContainsString("script-src 'self' 'nonce-", $response->headers->get('Content-Security-Policy'));
    }

    public function test_switched_off_only_the_framing_rule_is_sent(): void
    {
        config(['app.csp_mode' => 'off']);

        $this->get('/privacy')
            ->assertHeader('Content-Security-Policy', "frame-ancestors 'self'")
            ->assertHeaderMissing('Content-Security-Policy-Report-Only');
    }

    public function test_violation_reports_are_logged_without_a_csrf_token_and_without_query_strings(): void
    {
        Log::spy();

        $this->call('POST', '/csp-report', [], [], [], ['CONTENT_TYPE' => 'application/csp-report'], json_encode(['csp-report' => [
            'document-uri' => 'https://imis.test/admin/users?search=Juan',
            'effective-directive' => 'script-src-elem',
            'blocked-uri' => 'https://evil.example/x.js',
        ]]))->assertNoContent();

        Log::shouldHaveReceived('warning')->once()->withArgs(fn (string $message, array $context) => $message === 'Content-Security-Policy violation'
            && $context['page'] === 'https://imis.test/admin/users'
            && $context['directive'] === 'script-src-elem'
            && $context['blocked'] === 'https://evil.example/x.js');
    }
}
