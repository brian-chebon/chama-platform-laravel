<?php

declare(strict_types=1);

// Security headers and the Content Security Policy (SPEC §24).

it('sends a CSP whose nonce the page\'s own inline script carries', function (): void {
    $response = $this->get(route('login'))->assertOk();
    $csp = (string) $response->headers->get('Content-Security-Policy');

    expect(preg_match("/'nonce-([^']+)'/", $csp, $nonce))->toBe(1)
        ->and($response->getContent())->toContain('<script nonce="'.$nonce[1].'">')
        ->and($csp)->toContain("default-src 'self'")
        ->and($csp)->toContain("frame-ancestors 'none'")
        ->and($csp)->toContain("object-src 'none'")
        ->and($csp)->not->toContain('unsafe-eval')
        ->and($csp)->not->toContain('upgrade-insecure-requests');

    $response->assertHeader('X-Frame-Options', 'DENY')
        ->assertHeader('X-Content-Type-Options', 'nosniff')
        ->assertHeader('Referrer-Policy', 'strict-origin-when-cross-origin')
        ->assertHeaderMissing('Strict-Transport-Security');
});

it('uses a new nonce for every request', function (): void {
    $first = (string) $this->get(route('login'))->headers->get('Content-Security-Policy');
    $second = (string) $this->get(route('login'))->headers->get('Content-Security-Policy');

    expect($first)->not->toBe($second);
});

it('asks browsers to stay on HTTPS once they are on it', function (): void {
    $response = $this->get('https://localhost/login')->assertOk();

    $response->assertHeader('Strict-Transport-Security', 'max-age=31536000; includeSubDomains');
    expect((string) $response->headers->get('Content-Security-Policy'))->toContain('upgrade-insecure-requests');
});

it('sends the plain headers on API answers, without a CSP', function (): void {
    $this->getJson('/api/v1/me')->assertUnauthorized()
        ->assertHeader('X-Content-Type-Options', 'nosniff')
        ->assertHeader('X-Frame-Options', 'DENY')
        ->assertHeaderMissing('Content-Security-Policy');
});
