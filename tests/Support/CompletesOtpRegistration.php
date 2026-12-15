<?php

namespace Tests\Support;

use App\Mail\RegistrationOtp;
use Illuminate\Support\Facades\Mail;

/**
 * Shared helper for feature tests that must walk the two-step OTP
 * registration flow. Mail is faked so no real email leaves the machine.
 */
trait CompletesOtpRegistration
{
    /**
     * Register through the pending-OTP flow and land authenticated.
     *
     * @param  array{name?: string, email?: string, password?: string}  $overrides
     */
    protected function registerThroughOtp(array $overrides = []): void
    {
        Mail::fake();

        $data = [
            'name' => $overrides['name'] ?? 'Dana Okafor',
            'email' => $overrides['email'] ?? 'dana@example.test',
            'password' => $overrides['password'] ?? 'password',
            'password_confirmation' => $overrides['password'] ?? 'password',
        ];

        $this->post('/register', $data);

        $code = null;

        Mail::assertSent(RegistrationOtp::class, function (RegistrationOtp $mail) use (&$code): bool {
            $code = $mail->code;

            return true;
        });

        $this->post('/register/verify', [
            'email' => $data['email'],
            'code' => $code,
        ]);
    }
}
