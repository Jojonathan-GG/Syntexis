<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Mail\RegistrationOtp;
use App\Models\Organization;
use App\Models\User;
use App\Services\PendingRegistration;
use App\Services\TrialService;
use Illuminate\Auth\Events\Registered;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Str;
use Illuminate\Validation\Rules;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

class RegisteredUserController extends Controller
{
    /**
     * Display the registration view.
     */
    public function create(): Response
    {
        return Inertia::render('Auth/Register');
    }

    /**
     * Validate the registration form and email a one-time code. The account
     * is only created once the code is confirmed — see verify().
     *
     * @throws ValidationException
     */
    public function store(Request $request): RedirectResponse
    {
        $request->validate([
            'name' => 'required|string|max:255',
            'email' => 'required|string|lowercase|email|max:255|unique:'.User::class,
            'password' => ['required', 'confirmed', Rules\Password::defaults()],
        ]);

        $code = PendingRegistration::start(
            $request->name,
            $request->email,
            Hash::make($request->password),
        );

        Cache::put(PendingRegistration::throttleKey($request->email), true, 60);

        Mail::to($request->email)->send(new RegistrationOtp($code, $request->name));

        return redirect()->route('register.verify', ['email' => $request->email]);
    }

    /**
     * Display the code entry view.
     */
    public function verifyForm(Request $request): Response
    {
        return Inertia::render('Auth/VerifyRegistration', [
            'email' => (string) $request->query('email', ''),
        ]);
    }

    /**
     * Confirm the emailed code and create the account.
     *
     * @throws ValidationException
     */
    public function verify(Request $request): RedirectResponse
    {
        $request->validate([
            'email' => 'required|string|lowercase|email|max:255',
            'code' => 'required|digits:6',
        ]);

        $pending = PendingRegistration::pull($request->email);

        if ($pending === null) {
            throw ValidationException::withMessages([
                'code' => 'This verification request expired. Please register again.',
            ]);
        }

        if (! PendingRegistration::codeMatches($pending, $request->code)) {
            $attemptsLeft = PendingRegistration::recordFailedAttempt($request->email);

            throw ValidationException::withMessages([
                'code' => $attemptsLeft > 0
                    ? "That code is not correct. {$attemptsLeft} attempts remaining."
                    : 'Too many incorrect attempts. Please register again.',
            ]);
        }

        PendingRegistration::forget($request->email);

        $user = $this->createUserAndWorkspace(
            $pending['name'],
            $pending['email'],
            $pending['password'],
        );

        event(new Registered($user));

        Auth::login($user);

        return redirect(route('dashboard', absolute: false));
    }

    /**
     * Re-send the code for a still-pending registration.
     *
     * @throws ValidationException
     */
    public function resend(Request $request): RedirectResponse
    {
        $request->validate([
            'email' => 'required|string|lowercase|email|max:255',
        ]);

        if (Cache::has(PendingRegistration::throttleKey($request->email))) {
            throw ValidationException::withMessages([
                'code' => 'Please wait a minute before requesting another code.',
            ]);
        }

        $pending = PendingRegistration::pull($request->email);
        $code = PendingRegistration::regenerate($request->email);

        if ($code === null || $pending === null) {
            throw ValidationException::withMessages([
                'code' => 'This verification request expired. Please register again.',
            ]);
        }

        Cache::put(PendingRegistration::throttleKey($request->email), true, 60);

        Mail::to($request->email)->send(new RegistrationOtp($code, $pending['name']));

        return back();
    }

    /**
     * Create the workspace and its admin — the same shape the old
     * register-immediately flow used.
     */
    private function createUserAndWorkspace(string $name, string $email, string $passwordHash): User
    {
        $organization = Organization::create([
            'name' => $name."'s Workspace",
            'slug' => (Str::slug($name) ?: 'workspace').'-'.Str::lower(Str::random(6)),
            'plan' => 'free',
            'brand_color' => '#D6462F',
        ]);
        TrialService::start($organization);

        $user = User::create([
            'name' => $name,
            'email' => $email,
            'password' => $passwordHash,
            'organization_id' => $organization->id,
            'role' => 'admin',
            'avatar_color' => '#D6462F',
        ]);
        $user->forceFill(['email_verified_at' => now()])->save();

        return $user;
    }
}
