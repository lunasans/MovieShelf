<?php

namespace Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class SecurityHeadersTest extends TestCase
{
    use RefreshDatabase;

    public function test_web_responses_carry_security_headers()
    {
        $response = $this->get(route('impressum'));

        $response->assertStatus(200);
        $response->assertHeader('X-Content-Type-Options', 'nosniff');
        $response->assertHeader('X-Frame-Options', 'SAMEORIGIN');
        $response->assertHeader('Referrer-Policy', 'strict-origin-when-cross-origin');

        $csp = $response->headers->get('Content-Security-Policy');
        $this->assertNotNull($csp, 'Content-Security-Policy header fehlt');
        $this->assertStringContainsString("default-src 'self'", $csp);
        $this->assertStringContainsString('youtube-nocookie.com', $csp);
        // Turnstile gehoert zur Cloud und ist hier bewusst nicht freigegeben.
        $this->assertStringNotContainsString('challenges.cloudflare.com', $csp);
    }

    public function test_hsts_on_https_does_not_cover_subdomains_by_default()
    {
        // Eine Instanz auf der Hauptdomain darf nicht ungefragt HTTPS fuer alle
        // Subdomains erzwingen.
        $this->get('https://localhost/impressum')
            ->assertOk()
            ->assertHeader('Strict-Transport-Security', 'max-age=31536000');
    }

    public function test_no_hsts_on_plain_http()
    {
        $this->get('http://localhost/impressum')
            ->assertOk()
            ->assertHeaderMissing('Strict-Transport-Security');
    }
}
