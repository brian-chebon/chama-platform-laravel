<?php

declare(strict_types=1);

use App\Domain\Identity\Email\ConfirmationLink;
use App\Domain\Identity\Notifications\ConfirmEmailAddress;
use App\Models\User;
use Illuminate\Contracts\Queue\ShouldBeEncrypted;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\AnonymousNotifiable;
use Illuminate\Support\Facades\Notification;

// A member adds or changes their own email from the app (SPEC §12, §13). The confirmation page is in
// tests/Feature/Auth/ConfirmEmailTest.php.

beforeEach(function (): void {
    Notification::fake();
    $this->member = User::factory()->phoneOnly()->create(['name' => 'Amani Mfano', 'locale' => 'sw']);
    $this->withToken($this->member->createToken('Pixel 8')->plainTextToken);

    $this->change = fn (mixed $email) => $this->putJson('/api/v1/me/email', ['email' => $email]);

    /** The link in the last mail sent to an address. */
    $this->linkSentTo = function (string $email): string {
        $link = null;
        Notification::assertSentOnDemand(ConfirmEmailAddress::class, function (ConfirmEmailAddress $mail, array $channels, AnonymousNotifiable $to) use ($email, &$link): bool {
            if ($to->routeNotificationFor('mail') !== $email) {
                return false;
            }
            $link = $mail->url;

            return true;
        });

        return (string) $link;
    };
});

it('keeps a new address pending and mails a link to it, in the member\'s language', function (): void {
    ($this->change)('amani@example.com')
        ->assertAccepted()
        ->assertJsonPath('data.email', null)
        ->assertJsonPath('data.pending_email', 'amani@example.com');

    expect($this->member->fresh())
        ->email->toBeNull()
        ->email_verified_at->toBeNull()
        ->pending_email->toBe('amani@example.com');

    Notification::assertSentOnDemandTimes(ConfirmEmailAddress::class, 1);
    Notification::assertSentOnDemand(ConfirmEmailAddress::class, fn (ConfirmEmailAddress $mail, array $channels, AnonymousNotifiable $to): bool => $to->routeNotificationFor('mail') === 'amani@example.com'
        && $mail->locale === 'sw'
        && $mail->name === 'Amani Mfano'
        && str_contains($mail->url, '/email/confirm/'.$this->member->id.'/'.ConfirmationLink::hash('amani@example.com').'?'));
});

it('stores the address in lower case without spaces', function (): void {
    ($this->change)('  Amani@Example.COM ')->assertAccepted()->assertJsonPath('data.pending_email', 'amani@example.com');
});

it('replaces the pending address when asked again', function (): void {
    ($this->change)('amani@example.com')->assertAccepted();
    ($this->change)('amani.mfano@example.com')->assertAccepted()->assertJsonPath('data.pending_email', 'amani.mfano@example.com');

    expect($this->member->fresh()->pending_email)->toBe('amani.mfano@example.com');
    Notification::assertSentOnDemandTimes(ConfirmEmailAddress::class, 2);
});

it('lets a person with an email change it, keeping the old one until the new one is confirmed', function (): void {
    $user = User::factory()->create(['email' => 'old@example.com']);
    $this->app['auth']->forgetGuards();

    $this->withToken($user->createToken('Pixel 8')->plainTextToken)
        ->putJson('/api/v1/me/email', ['email' => 'new@example.com'])
        ->assertAccepted()
        ->assertJsonPath('data.email', 'old@example.com')
        ->assertJsonPath('data.pending_email', 'new@example.com');

    expect($user->fresh())->email->toBe('old@example.com')->email_verified_at->not->toBeNull();
});

it('refuses the address that is already the person\'s confirmed email', function (): void {
    $user = User::factory()->create(['email' => 'neema@example.com']);
    $this->app['auth']->forgetGuards();

    $this->withToken($user->createToken('Pixel 8')->plainTextToken)
        ->putJson('/api/v1/me/email', ['email' => 'Neema@example.com'])
        ->assertUnprocessable()
        ->assertJsonPath('code', 'domain_rule')
        ->assertJsonPath('detail', 'This is already your email address.');

    Notification::assertNothingSent();
});

it('lets a person confirm the email they signed up with but never verified', function (): void {
    $user = User::factory()->unverified()->create(['email' => 'zawadi@example.com']);
    $this->app['auth']->forgetGuards();

    $this->withToken($user->createToken('Pixel 8')->plainTextToken)
        ->putJson('/api/v1/me/email', ['email' => 'zawadi@example.com'])
        ->assertAccepted()
        ->assertJsonPath('data.pending_email', 'zawadi@example.com');
});

it('answers the same whether or not another account has the address', function (): void {
    User::factory()->create(['email' => 'taken@example.com']);

    // Same status and fields as for a free address: the caller can't tell which emails are registered.
    ($this->change)('taken@example.com')
        ->assertAccepted()
        ->assertJsonPath('data.pending_email', 'taken@example.com');

    expect(($this->linkSentTo)('taken@example.com'))->toContain('/email/confirm/');
});

it('validates the address', function (mixed $email): void {
    ($this->change)($email)
        ->assertUnprocessable()
        ->assertJsonPath('code', 'validation_failed')
        ->assertJsonValidationErrors('email');

    expect($this->member->fresh()->pending_email)->toBeNull();
    Notification::assertNothingSent();
})->with([
    'missing' => [null],
    'not an address' => ['amani at example.com'],
    'too long' => [str_repeat('a', 250).'@example.com'],
    'not a string' => [['amani@example.com']],
]);

it('needs a signed-in person', function (): void {
    $this->app['auth']->forgetGuards();

    $this->withHeader('Authorization', '')->putJson('/api/v1/me/email', ['email' => 'amani@example.com'])
        ->assertUnauthorized()
        ->assertJsonPath('code', 'unauthenticated');
});

it('allows five requests an hour, because each one mails an address the caller chose', function (): void {
    foreach (range(1, 5) as $try) {
        ($this->change)("amani{$try}@example.com")->assertAccepted();
    }

    ($this->change)('amani6@example.com')->assertTooManyRequests()->assertJsonPath('code', 'rate_limited');
    Notification::assertSentOnDemandTimes(ConfirmEmailAddress::class, 5);

    // The allowance is per person: someone else can still ask.
    $this->app['auth']->forgetGuards();
    $this->withToken(User::factory()->phoneOnly()->create()->createToken('Pixel 8')->plainTextToken)
        ->putJson('/api/v1/me/email', ['email' => 'baraka@example.com'])
        ->assertAccepted();
});

it('queues the mail encrypted, because its link is as good as a password reset', function (): void {
    $mail = new ConfirmEmailAddress('Amani Mfano', 'https://example.com/link', 60);

    expect($mail)->toBeInstanceOf(ShouldQueue::class)->toBeInstanceOf(ShouldBeEncrypted::class)
        ->and($mail->via(new AnonymousNotifiable))->toBe(['mail']);
});
