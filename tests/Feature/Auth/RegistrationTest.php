<?php

namespace Tests\Feature\Auth;

use App\Mail\RegistrationOtp;
use App\Models\Organization;
use App\Models\User;
use App\Services\PendingRegistration;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Mail;
use Tests\TestCase;

class RegistrationTest extends TestCase
{
    use RefreshDatabase;

    public function test_registration_screen_can_be_rendered(): void
    {
        $response = $this->get('/register');

        $response->assertStatus(200);
    }

    public function test_new_users_can_register(): void
    {
        Mail::fake();

        // Step one: no account exists yet, a code is mailed.
        $response = $this->post('/register', [
            'name' => 'Test User',
            'email' => 'test@example.com',
            'password' => 'password',
            'password_confirmation' => 'password',
        ]);

        $response->assertRedirect(route('register.verify', ['email' => 'test@example.com'], absolute: false));
        $this->assertGuest();
        $this->assertSame(0, User::count());

        Mail::assertSent(RegistrationOtp::class, fn (RegistrationOtp $mail): bool => $mail->hasTo('test@example.com'));

        // Step two: the emailed code creates the verified account.
        $code = $this->captureOtpCode();

        $response = $this->post('/register/verify', [
            'email' => 'test@example.com',
            'code' => $code,
        ]);

        $response->assertRedirect(route('dashboard', absolute: false));
        $this->assertAuthenticated();

        $user = User::query()->where('email', 'test@example.com')->firstOrFail();
        $this->assertNotNull($user->email_verified_at);
    }

    public function test_registration_starts_a_thirty_day_pro_trial(): void
    {
        Mail::fake();
        $this->freezeTime();

        $this->post('/register', [
            'name' => 'Test User',
            'email' => 'test@example.com',
            'password' => 'password',
            'password_confirmation' => 'password',
        ]);

        $code = $this->captureOtpCode();
        $this->post('/register/verify', ['email' => 'test@example.com', 'code' => $code]);

        $organization = Organization::query()->firstOrFail();

        // The DB column keeps whole seconds, so compare to the second.
        $this->assertSame(now()->addDays(30)->timestamp, $organization->trial_ends_at->timestamp);
        $this->assertSame('free', $organization->plan);
    }

    public function test_a_wrong_code_does_not_create_an_account(): void
    {
        Mail::fake();

        $this->post('/register', [
            'name' => 'Test User',
            'email' => 'test@example.com',
            'password' => 'password',
            'password_confirmation' => 'password',
        ]);

        $response = $this->from(route('register.verify', ['email' => 'test@example.com'], absolute: false))
            ->post('/register/verify', ['email' => 'test@example.com', 'code' => '000000']);

        $response->assertSessionHasErrors('code');
        $this->assertGuest();
        $this->assertSame(0, User::count());
        $this->assertNotNull(PendingRegistration::pull('test@example.com'), 'pending entry must survive a wrong attempt');
    }

    public function test_five_wrong_codes_expire_the_pending_registration(): void
    {
        Mail::fake();

        $this->post('/register', [
            'name' => 'Test User',
            'email' => 'test@example.com',
            'password' => 'password',
            'password_confirmation' => 'password',
        ]);

        foreach (range(1, 5) as $attempt) {
            $this->post('/register/verify', ['email' => 'test@example.com', 'code' => '000000']);
        }

        $this->assertNull(PendingRegistration::pull('test@example.com'));

        // And even the correct code can no longer create the account.
        $code = $this->captureOtpCode();
        $this->post('/register/verify', ['email' => 'test@example.com', 'code' => $code]);
        $this->assertGuest();
        $this->assertSame(0, User::count());
    }

    public function test_resending_is_throttled_to_one_per_minute(): void
    {
        Mail::fake();

        $this->post('/register', [
            'name' => 'Test User',
            'email' => 'test@example.com',
            'password' => 'password',
            'password_confirmation' => 'password',
        ]);

        $this->from(route('register.verify', ['email' => 'test@example.com'], absolute: false))
            ->post('/register/resend', ['email' => 'test@example.com'])
            ->assertSessionHasErrors('code');

        // After the throttle window a new code arrives.
        $this->travel(61)->seconds();
        $this->post('/register/resend', ['email' => 'test@example.com'])->assertSessionHasNoErrors();

        Mail::assertSent(RegistrationOtp::class, 2);
    }

    public function test_an_already_registered_email_is_rejected_upfront(): void
    {
        Mail::fake();

        User::factory()->create(['email' => 'taken@example.com']);

        $response = $this->post('/register', [
            'name' => 'Test User',
            'email' => 'taken@example.com',
            'password' => 'password',
            'password_confirmation' => 'password',
        ]);

        $response->assertSessionHasErrors('email');
        Mail::assertNothingOutgoing();
    }

    public function test_an_expired_pending_registration_sends_the_user_back(): void
    {
        Mail::fake();

        $this->post('/register', [
            'name' => 'Test User',
            'email' => 'test@example.com',
            'password' => 'password',
            'password_confirmation' => 'password',
        ]);

        PendingRegistration::forget('test@example.com');

        $code = $this->captureOtpCode(); // the code from step one, no longer valid

        $this->from(route('register.verify', ['email' => 'test@example.com'], absolute: false))
            ->post('/register/verify', ['email' => 'test@example.com', 'code' => $code])
            ->assertSessionHasErrors('code');

        $this->assertGuest();
        $this->assertSame(0, User::count());
    }

    /**
     * Read the code out of the most recently sent mailable. Mail is faked, so
     * nothing actually leaves the machine.
     */
    private function captureOtpCode(): ?string
    {
        $code = null;

        Mail::assertSent(RegistrationOtp::class, function (RegistrationOtp $mail) use (&$code): bool {
            $code = $mail->code;

            return true;
        });

        return $code;
    }
}
