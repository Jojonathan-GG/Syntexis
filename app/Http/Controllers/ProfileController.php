<?php

namespace App\Http\Controllers;

use App\Http\Requests\ProfileUpdateRequest;
use App\Models\Organization;
use App\Models\User;
use App\Support\AdminPresenter;
use App\Support\BillingPresenter;
use Illuminate\Contracts\Auth\MustVerifyEmail;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Redirect;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

class ProfileController extends Controller
{
    /**
     * Display the user's profile form.
     */
    public function edit(Request $request): Response
    {
        return Inertia::render('Profile/Edit', [
            'mustVerifyEmail' => $request->user() instanceof MustVerifyEmail,
            'status' => session('status'),
            'avatarSwatches' => User::avatarSwatches(),
            'timezones' => timezone_identifiers_list(),
            'notifications' => [
                'run_failures' => $request->user()->wantsNotification('run_failures'),
                'weekly_digest' => $request->user()->wantsNotification('weekly_digest'),
            ],
            'sessions' => $this->otherSessions($request),
            'currentSessionId' => $request->session()->getId(),
            'activeTab' => $this->activeTab($request),
            'billing' => $request->user()->isAdmin() ? BillingPresenter::props() : [],
            'admin' => $request->user()->isAdmin() ? AdminPresenter::props() : [],
            'aiSettings' => $request->user()->isAdmin() ? AdminController::aiSettingsProps() : null,
        ]);
    }

    /**
     * Which settings tab to open first.
     */
    private function activeTab(Request $request): string
    {
        $allowed = ['profile', 'security', 'notifications'];

        if ($request->user()->isAdmin()) {
            $allowed[] = 'billing';
            $allowed[] = 'admin';
        }

        $tab = (string) $request->query('tab', 'profile');

        return in_array($tab, $allowed, true) ? $tab : 'profile';
    }

    /**
     * Persist the chosen avatar colour.
     */
    public function updateAvatar(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'avatar_color' => ['required', 'string', Rule::in(User::avatarSwatches())],
        ]);

        $request->user()->forceFill($validated)->save();

        return back();
    }

    /**
     * Store an uploaded avatar image.
     */
    public function storeAvatar(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'avatar' => ['required', 'image', 'mimes:jpg,jpeg,png,webp', 'max:2048'],
        ]);

        $user = $request->user();
        $previous = $user->avatar_path;

        $path = $validated['avatar']->store("avatars/{$user->id}", 'public');

        if (! is_string($path)) {
            return back()->with('error', 'The avatar could not be uploaded.');
        }

        $user->forceFill(['avatar_path' => $path])->save();

        if ($previous && $previous !== $path) {
            Storage::disk('public')->delete($previous);
        }

        return back()->with('success', 'Avatar updated.');
    }

    /**
     * Remove the uploaded avatar and fall back to the chosen colour.
     */
    public function destroyAvatar(Request $request): RedirectResponse
    {
        $user = $request->user();

        if ($user->avatar_path) {
            Storage::disk('public')->delete($user->avatar_path);
        }

        $user->forceFill(['avatar_path' => null])->save();

        return back()->with('success', 'Avatar removed.');
    }

    /**
     * Persist notification preferences.
     */
    public function updateNotifications(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'run_failures' => ['boolean'],
            'weekly_digest' => ['boolean'],
        ]);

        $user = $request->user();
        $settings = is_array($user->settings) ? $user->settings : [];
        $settings['notifications'] = [
            'run_failures' => (bool) ($validated['run_failures'] ?? false),
            'weekly_digest' => (bool) ($validated['weekly_digest'] ?? false),
        ];

        $user->forceFill(['settings' => $settings])->save();

        return back()->with('success', 'Notification preferences saved.');
    }

    /**
     * Persist the user's theme preference.
     */
    public function updateAppearance(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'theme' => ['required', 'in:light,dark,system'],
        ]);

        $request->user()->forceFill(['theme' => $validated['theme']])->save();

        return back()->with('success', 'Appearance saved.');
    }

    /**
     * Sign out a single session belonging to this user.
     */
    public function destroySession(Request $request, string $session): RedirectResponse
    {
        if ($session === $request->session()->getId()) {
            return back()->with('error', 'You cannot revoke the session you are currently using.');
        }

        $deleted = DB::table('sessions')
            ->where('id', $session)
            ->where('user_id', $request->user()->id)
            ->delete();

        if ($deleted === 0) {
            abort(404);
        }

        return back()->with('success', 'Session revoked.');
    }

    /**
     * Sign out every other session for this user.
     */
    public function destroyOtherSessions(Request $request): RedirectResponse
    {
        $request->validate([
            'password' => ['required', 'current_password'],
        ]);

        DB::table('sessions')
            ->where('user_id', $request->user()->id)
            ->where('id', '!=', $request->session()->getId())
            ->delete();

        return back()->with('success', 'Other sessions signed out.');
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    private function otherSessions(Request $request): array
    {
        return DB::table('sessions')
            ->where('user_id', $request->user()->id)
            ->orderByDesc('last_activity')
            ->get()
            ->map(fn (object $session): array => [
                'id' => $session->id,
                'ip_address' => $session->ip_address,
                'device' => $this->deviceLabel($session->user_agent),
                'last_active' => $session->last_activity,
            ])
            ->all();
    }

    private function deviceLabel(?string $userAgent): string
    {
        $agent = $userAgent ?? '';

        $browser = match (true) {
            str_contains($agent, 'Edg') => 'Edge',
            str_contains($agent, 'Firefox') => 'Firefox',
            str_contains($agent, 'Chrome') => 'Chrome',
            str_contains($agent, 'Safari') => 'Safari',
            default => 'Unknown browser',
        };

        $platform = match (true) {
            str_contains($agent, 'Windows') => 'Windows',
            str_contains($agent, 'Mac OS X') => 'macOS',
            str_contains($agent, 'Android') => 'Android',
            str_contains($agent, 'iPhone'), str_contains($agent, 'iPad') => 'iOS',
            str_contains($agent, 'Linux') => 'Linux',
            default => 'Unknown device',
        };

        return "{$browser} on {$platform}";
    }

    public function update(ProfileUpdateRequest $request): RedirectResponse
    {
        $request->user()->fill($request->validated());

        if ($request->user()->isDirty('email')) {
            $request->user()->email_verified_at = null;
        }

        $request->user()->save();

        return Redirect::route('profile.edit');
    }

    /**
     * Delete the user's account.
     */
    public function destroy(Request $request): RedirectResponse
    {
        $request->validate([
            'password' => ['required', 'current_password'],
        ]);

        $user = $request->user();

        $this->cancelSubscriptionIfSoleMember($user);

        if ($user->avatar_path) {
            Storage::disk('public')->delete($user->avatar_path);
        }

        Auth::logout();

        $user->delete();

        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return Redirect::to('/');
    }

    /**
     * A workspace with no other members must not keep paying for a plan.
     */
    private function cancelSubscriptionIfSoleMember(User $user): void
    {
        $organization = Organization::current();

        if ($organization === null) {
            return;
        }

        $otherMembers = User::withoutGlobalScopes()
            ->where('organization_id', $organization->id)
            ->whereKeyNot($user->getKey())
            ->exists();

        if ($otherMembers) {
            return;
        }

        $subscription = $organization->subscription();

        if ($subscription !== null && $subscription->valid()) {
            try {
                $subscription->cancel();
            } catch (\Throwable) {
                // Deletion must not be blocked by a Stripe outage.
            }
        }
    }
}
