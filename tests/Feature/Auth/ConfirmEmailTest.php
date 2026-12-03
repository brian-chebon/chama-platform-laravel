<?php

declare(strict_types=1);

use App\Domain\Identity\Actions\RequestEmailChange;
use App\Domain\Identity\Email\ConfirmationLink;
use App\Domain\Identity\Notifications\ConfirmEmailAddress;
use App\Models\User;
use Illuminate\Notifications\AnonymousNotifiable;
use Illuminate\Support\Facades\Notification;
use Inertia\Testing\AssertableInertia as Assert;

// The page behind the link mailed to an address someone wants to add (SPEC §12). Asking for the change is in
// tests/Feature/Api/V1/MyEmailTest.php.

beforeEach(function (): void {
    Notification::fake();
    $this->member = User::factory()->phoneOnly()->create(['name' => 'Amani Mfano']);

    /** Asks for the address as the app would, and returns the link from the mail. */
    $this->ask = function (User $user, string $email): string {
        resolve(RequestEmailChange::class)->handle($user, $email);
        $link = '';
        // Every mail sent so far is checked in order, so the last one to this address wins.
        Notification::assertSentOnDemand(ConfirmEmailAddress::class, function (ConfirmEmailAddress $mail, array $channels, AnonymousNotifiable $to) use ($email, &$link): bool {
            if ($to->routeNotificationFor('mail') !== $email) {
                return false;
            }
            $link = $mail->url;

            return true;
        });

        return $link;
    };

    $this->link = ($this->ask)($this->member, 'amani@example.com');
});

it('shows what the link will do without changing anything', function (): void {
    $this->get($this->link)
        ->assertOk()
        ->assertInertia(fn (Assert $page): Assert => $page
            ->component('auth/confirm-email')
            ->where('state', 'ready')
            ->where('email', 'amani@example.com')
            ->where('needsPassword', true)
            ->where('confirmUrl', $this->link));

    // A mail scanner that opens the link confirms nothing.
    expect($this->member->fresh())->email->toBeNull()->pending_email->toBe('amani@example.com');
});

it('confirms the address and sends a person with no password on to choose one', function (): void {
    $response = $this->post($this->link);

    expect($this->member->fresh())
        ->email->toBe('amani@example.com')
        ->email_verified_at->not->toBeNull()
        ->pending_email->toBeNull();

    // The next stop is the usual reset page, with a fresh token for the address just proved.
    $location = (string) $response->assertRedirect()->headers->get('Location');
    expect($location)->toStartWith(url('/reset-password/'))->toEndWith('?email=amani%40example.com');
    $token = basename((string) parse_url($location, PHP_URL_PATH));

    $this->post(route('password.update'), [
        'token' => $token,
        'email' => 'amani@example.com',
        'password' => 'a-long-new-password',
        'password_confirmation' => 'a-long-new-password',
    ])->assertSessionHasNoErrors()->assertRedirect(route('login'));

    $this->post(route('login.store'), ['email' => 'amani@example.com', 'password' => 'a-long-new-password']);
    $this->assertAuthenticatedAs($this->member->fresh());
});

it('sends a person who has a password to sign in', function (): void {
    $user = User::factory()->create(['email' => 'old@example.com']);
    $link = ($this->ask)($user, 'new@example.com');

    $this->get($link)->assertInertia(fn (Assert $page): Assert => $page->where('needsPassword', false));

    $this->post($link)
        ->assertRedirect(route('login'))
        ->assertSessionHas('status', 'Your email address is confirmed. You can sign in with it.');

    expect($user->fresh())->email->toBe('new@example.com')->pending_email->toBeNull();
});

it('is harmless to use twice', function (): void {
    $this->post($this->link)->assertRedirect();
    $email = $this->member->fresh()->email;

    $this->get($this->link)
        ->assertInertia(fn (Assert $page): Assert => $page->where('state', 'confirmed')->where('email', null)->where('confirmUrl', null));
    $this->post($this->link)->assertRedirect();

    expect($this->member->fresh()->email)->toBe($email);
});

it('turns down an expired link', function (): void {
    $this->travel(61)->minutes();

    $this->get($this->link)
        ->assertOk()
        ->assertInertia(fn (Assert $page): Assert => $page->where('state', 'expired')->where('email', null)->where('confirmUrl', null));
    $this->post($this->link)->assertRedirect($this->link);

    expect($this->member->fresh())->email->toBeNull()->pending_email->toBe('amani@example.com');
});

it('turns down a link that was tampered with', function (string $tamper): void {
    $link = match ($tamper) {
        'another person' => str_replace("/email/confirm/{$this->member->id}/", '/email/confirm/'.User::factory()->create()->id.'/', $this->link),
        'another address' => str_replace(ConfirmationLink::hash('amani@example.com'), ConfirmationLink::hash('attacker@example.com'), $this->link),
        'a later expiry' => preg_replace('/expires=\d+/', 'expires='.now()->addYear()->timestamp, $this->link),
    };

    $this->get((string) $link)->assertInertia(fn (Assert $page): Assert => $page->where('state', 'expired'));
    $this->post((string) $link);

    expect(User::query()->where('email', 'amani@example.com')->orWhere('email', 'attacker@example.com')->exists())->toBeFalse();
})->with(['another person', 'another address', 'a later expiry']);

it('stops an older link working once another address is asked for', function (): void {
    $newer = ($this->ask)($this->member, 'amani.mfano@example.com');

    $this->get($this->link)->assertInertia(fn (Assert $page): Assert => $page->where('state', 'outdated'));
    $this->post($this->link)->assertRedirect($this->link);
    expect($this->member->fresh()->email)->toBeNull();

    $this->post($newer);
    expect($this->member->fresh()->email)->toBe('amani.mfano@example.com');
});

it('gives the address to whoever confirms it first', function (): void {
    $other = User::factory()->phoneOnly()->create();
    $otherLink = ($this->ask)($other, 'amani@example.com');
    $this->post($otherLink)->assertRedirect();

    $this->get($this->link)->assertInertia(fn (Assert $page): Assert => $page->where('state', 'taken')->where('confirmUrl', null));
    $this->post($this->link)->assertRedirect($this->link);

    expect($this->member->fresh())->email->toBeNull()->pending_email->toBe('amani@example.com')
        ->and($other->fresh()->email)->toBe('amani@example.com');
});

it('speaks the person\'s language unless the visitor has picked one', function (): void {
    $this->member->forceFill(['locale' => 'sw'])->save();

    $this->get($this->link)->assertInertia(fn (Assert $page): Assert => $page
        ->where('locale', 'sw')
        ->where('translations.Confirm email address', 'Thibitisha barua pepe'));

    // The choice sticks for the pages after this one, and the visitor's own switch still wins.
    $this->put(route('locale.update'), ['locale' => 'en']);
    $this->get($this->link)->assertInertia(fn (Assert $page): Assert => $page->where('locale', 'en'));
});

it('mails a link to this page in the person\'s language', function (): void {
    $this->member->forceFill(['locale' => 'sw'])->save();
    $link = ($this->ask)($this->member->fresh(), 'amani.sw@example.com');

    Notification::assertSentOnDemand(ConfirmEmailAddress::class, function (ConfirmEmailAddress $mail, array $channels, AnonymousNotifiable $to) use ($link): bool {
        if ($to->routeNotificationFor('mail') !== 'amani.sw@example.com') {
            return false;
        }

        app()->setLocale((string) $mail->locale);
        $message = $mail->toMail($to);
        $rendered = (string) $message->render();

        expect($mail->url)->toBe($link)
            ->and($message->subject)->toBe('Thibitisha anwani yako ya barua pepe kwa '.config('app.name'))
            ->and($rendered)->toContain('Habari Amani Mfano,')
            ->toContain('Thibitisha barua pepe')
            ->toContain('dakika 60')
            ->toContain(e($link));

        return true;
    });
});
