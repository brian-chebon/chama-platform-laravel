<?php

declare(strict_types=1);

// Smoke tests: the public pages load in a real browser with no JavaScript errors or console noise.
// Critical-flow browser tests (login + 2FA, contributions, loan approval, STK) come in Phase 3.

it('renders the welcome page', function (): void {
    visit('/')
        ->assertSee('Log in')
        ->assertNoJavaScriptErrors()
        ->assertNoConsoleLogs();
});

it('renders the login page', function (): void {
    visit('/login')
        ->assertSee('Log in to your account')
        ->assertNoJavaScriptErrors()
        ->assertNoConsoleLogs();
});
