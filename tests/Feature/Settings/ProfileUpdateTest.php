<?php

namespace Tests\Feature\Settings;

use App\Domain\Identity\Actions\RequestEmailChange;
use App\Domain\Identity\Notifications\ConfirmEmailAddress;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Notifications\AnonymousNotifiable;
use Illuminate\Support\Facades\Notification;
use Tests\TestCase;

class ProfileUpdateTest extends TestCase
{
    use RefreshDatabase;

    public function test_profile_page_is_displayed(): void
    {
        $user = User::factory()->create();

        $response = $this
            ->actingAs($user)
            ->get(route('profile.edit'));

        $response->assertOk();
    }

    public function test_profile_information_can_be_updated(): void
    {
        Notification::fake();
        $user = User::factory()->create(['email' => 'old@example.com']);

        $response = $this
            ->actingAs($user)
            ->patch(route('profile.update'), [
                'name' => 'Test User',
                'email' => 'test@example.com',
            ]);

        $response
            ->assertSessionHasNoErrors()
            ->assertRedirect(route('profile.edit'));

        $user->refresh();

        // The new email waits for its link (SPEC §12); until then the person signs in, and resets, with the old one.
        $this->assertSame('Test User', $user->name);
        $this->assertSame('old@example.com', $user->email);
        $this->assertNotNull($user->email_verified_at);
        $this->assertSame('test@example.com', $user->pending_email);
        Notification::assertSentOnDemand(ConfirmEmailAddress::class, fn (ConfirmEmailAddress $mail, array $channels, AnonymousNotifiable $to): bool => $to->routeNotificationFor('mail') === 'test@example.com');
    }

    public function test_email_is_stored_in_lowercase_so_the_user_can_still_log_in(): void
    {
        Notification::fake();
        $user = User::factory()->create();

        $this
            ->actingAs($user)
            ->patch(route('profile.update'), [
                'name' => 'Test User',
                'email' => 'Test@Example.com',
            ])
            ->assertSessionHasNoErrors();

        $this->assertSame('test@example.com', $user->refresh()->pending_email);

        $link = '';
        Notification::assertSentOnDemand(ConfirmEmailAddress::class, function (ConfirmEmailAddress $mail) use (&$link): bool {
            $link = $mail->url;

            return true;
        });
        $this->post(route('logout'));
        $this->post($link)->assertRedirect(route('login'));

        $this->post(route('login.store'), [
            'email' => 'Test@Example.com',
            'password' => 'password',
        ]);

        $this->assertAuthenticatedAs($user);
    }

    public function test_another_accounts_email_is_not_revealed(): void
    {
        Notification::fake();
        User::factory()->create(['email' => 'taken@example.com']);

        $user = User::factory()->create();

        // No "already taken" error: the page behind the link tells the address's owner instead.
        $this
            ->actingAs($user)
            ->from(route('profile.edit'))
            ->patch(route('profile.update'), [
                'name' => 'Test User',
                'email' => 'Taken@Example.com',
            ])
            ->assertSessionHasNoErrors()
            ->assertRedirect(route('profile.edit'));

        $this->assertSame('taken@example.com', $user->refresh()->pending_email);
    }

    public function test_putting_the_current_email_back_cancels_a_pending_change(): void
    {
        $user = User::factory()->create(['pending_email' => 'new@example.com']);

        $this->actingAs($user)
            ->patch(route('profile.update'), ['name' => $user->name, 'email' => $user->email])
            ->assertSessionHasNoErrors();

        $this->assertNull($user->refresh()->pending_email);
    }

    public function test_saving_the_form_again_does_not_mail_the_pending_address_again(): void
    {
        Notification::fake();
        $user = User::factory()->create(['pending_email' => 'new@example.com']);

        $this->actingAs($user)
            ->patch(route('profile.update'), ['name' => 'A New Name', 'email' => 'new@example.com'])
            ->assertSessionHasNoErrors();

        $this->assertSame('A New Name', $user->refresh()->name);
        $this->assertSame('new@example.com', $user->pending_email);
        Notification::assertNothingSent();
    }

    public function test_the_link_can_be_sent_again(): void
    {
        Notification::fake();
        $user = User::factory()->create(['pending_email' => 'new@example.com']);

        $this->actingAs($user)
            ->post(route('profile.email.resend'))
            ->assertSessionHasNoErrors()
            ->assertRedirect(route('profile.edit'));

        Notification::assertSentOnDemandTimes(ConfirmEmailAddress::class, 1);
    }

    public function test_email_changes_share_the_apps_hourly_limit(): void
    {
        Notification::fake();
        $user = User::factory()->create();

        foreach (range(1, RequestEmailChange::MAX_PER_HOUR) as $try) {
            resolve(RequestEmailChange::class)->handle($user, "app{$try}@example.com");
        }

        $this->actingAs($user)
            ->from(route('profile.edit'))
            ->patch(route('profile.update'), ['name' => 'A New Name', 'email' => 'web@example.com'])
            ->assertSessionHasErrors('email')
            ->assertRedirect(route('profile.edit'));

        // Refused as a whole: the name typed in the same form isn't saved either.
        $this->assertNotSame('A New Name', $user->refresh()->name);
        $this->assertSame('app5@example.com', $user->pending_email);
    }

    public function test_email_verification_status_is_unchanged_when_the_email_address_is_unchanged(): void
    {
        $user = User::factory()->create();

        $response = $this
            ->actingAs($user)
            ->patch(route('profile.update'), [
                'name' => 'Test User',
                'email' => $user->email,
            ]);

        $response
            ->assertSessionHasNoErrors()
            ->assertRedirect(route('profile.edit'));

        $this->assertNotNull($user->refresh()->email_verified_at);
    }

    public function test_user_can_delete_their_account(): void
    {
        $user = User::factory()->create();

        $response = $this
            ->actingAs($user)
            ->delete(route('profile.destroy'), [
                'password' => 'password',
            ]);

        $response
            ->assertSessionHasNoErrors()
            ->assertRedirect(route('home'));

        $this->assertGuest();
        $this->assertNull($user->fresh());
    }

    public function test_correct_password_must_be_provided_to_delete_account(): void
    {
        $user = User::factory()->create();

        $response = $this
            ->actingAs($user)
            ->from(route('profile.edit'))
            ->delete(route('profile.destroy'), [
                'password' => 'wrong-password',
            ]);

        $response
            ->assertSessionHasErrors('password')
            ->assertRedirect(route('profile.edit'));

        $this->assertNotNull($user->fresh());
    }
}
