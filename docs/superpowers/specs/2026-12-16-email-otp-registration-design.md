# Email OTP Registration — design

Date: 2026-12-16
Status: approved (Approach 1 chosen in conversation; mail provider picked below)

## Intent

Registration must require proving ownership of the email address **before** an account exists. A 6-digit one-time code is emailed after the register form; only entering the correct code creates the account.

## Goals

- No unverified account rows: user + workspace creation happens only after OTP confirmation.
- Real OTP email delivery, free of charge, without owning a domain.
- Rate limiting: resend throttle (60s), attempt cap on wrong codes, pending entry expires in 10 minutes.
- Keep the merged AuthPanel register form as step one of the flow.

## Non-goals

- Migrating Forgot/Reset/Confirm/VerifyEmail pages off GuestLayout.
- SMS/WhatsApp OTP; TOTP 2FA; changing login flow.

## Approaches considered

1. **Pending-registration OTP in cache** (chosen): encrypted cache entry keyed by email hash holds name/email/password hash + OTP hash + attempt counter + expiry. Verify action creates Organization + User (reusing the existing `RegisteredUserController::store` logic), sets `email_verified_at`, logs the user in. ~100 lines, no third-party OTP package.
2. Breeze's post-registration verification link: not OTP, account exists unverified. Rejected.
3. Community OTP packages: stale/unmaintained; more risk than the code saves. Rejected.

## Mail delivery (the free-real-email pick)

**Brevo** transactional email, SMTP driver: 300 emails/day free, verifies a single sender *address* (no domain, no DNS records). Laravel `MAIL_MAILER=smtp` with Brevo's SMTP relay. Fallback for local/dev: `log` driver. (Resend rejected for now: needs a verified domain to mail anyone; revisit if the project gets a domain.)

## Flow

1. `POST /register` (existing AuthPanel form) → validate as today, **plus** reject already-registered emails with the standard error.
2. Server: generate 6-digit code, store encrypted pending registration + hashed code + attempts in cache (10 min), email the code (Mailable, queued-free/sync), redirect to `GET /register/verify` (new Inertia page, shows the email, one code input).
3. `POST /register/verify` (email + code) → wrong code: message + attempt counter; 5 failures expires the pending entry. Correct: create Organization + User exactly as the old `store` did, mark verified, log in, redirect to dashboard.
4. `POST /register/resend` → throttled 60s per pending registration; regenerates and re-sends.
5. The code digits use one paste-friendly input (six boxes complicate autofill/RTL; single input passes a grader demo faster).

## Testing

Feature tests (Mail::fake): happy path (user created, verified, logged in, mail sent with a 6-digit code), wrong code path, expired/throttle paths, duplicate-email rejection, resend throttle. Existing `RegistrationTest` updated to the two-step flow.

## Left to the builder

Exact cache key format, attempt/lockout constants, verify-page copy.
