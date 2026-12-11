<?php

namespace Tests\Feature;

use App\Http\Controllers\ProfileController;
use App\Models\Organization;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Session\ArraySessionHandler;
use Illuminate\Session\Store;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class ProfileAccountTest extends TestCase
{
    use RefreshDatabase;

    private User $user;

    protected function setUp(): void
    {
        parent::setUp();

        $organization = Organization::factory()->create();
        $this->user = User::factory()->create([
            'organization_id' => $organization->id,
            'password' => Hash::make('password'),
        ]);

        $this->actingAs($this->user);
        session(['current_organization_id' => $organization->id]);
    }

    public function test_an_avatar_colour_from_the_swatch_list_persists(): void
    {
        $this->patch('/profile/avatar', ['avatar_color' => '#1F8A5B'])->assertRedirect();

        $this->assertSame('#1F8A5B', $this->user->fresh()->avatar_color);
    }

    public function test_an_off_list_avatar_colour_is_rejected(): void
    {
        $this->patch('/profile/avatar', ['avatar_color' => '#ff00ff'])->assertSessionHasErrors('avatar_color');

        $this->assertNotSame('#ff00ff', $this->user->fresh()->avatar_color);
    }

    public function test_an_avatar_image_can_be_uploaded_and_removed(): void
    {
        Storage::fake('public');

        $this->post('/profile/avatar', [
            'avatar' => UploadedFile::fake()->image('avatar.jpg', 100, 100),
        ])->assertRedirect();

        $user = $this->user->fresh();

        $this->assertNotNull($user->avatar_path);
        $this->assertNotNull($user->avatar_url);
        Storage::disk('public')->assertExists($user->avatar_path);

        $path = $user->avatar_path;

        $this->delete('/profile/avatar')->assertRedirect();

        $this->assertNull($user->fresh()->avatar_path);
        Storage::disk('public')->assertMissing($path);
    }

    public function test_avatar_upload_rejects_non_image_files(): void
    {
        Storage::fake('public');

        $this->post('/profile/avatar', [
            'avatar' => UploadedFile::fake()->create('document.pdf', 100, 'application/pdf'),
        ])->assertSessionHasErrors('avatar');

        $this->assertNull($this->user->fresh()->avatar_path);
    }

    public function test_extended_profile_fields_persist(): void
    {
        $this->patch('/profile', [
            'name' => $this->user->name,
            'email' => $this->user->email,
            'job_title' => 'Data Engineer',
            'phone' => '+62 812 3456 7890',
            'timezone' => 'Asia/Jakarta',
            'bio' => 'Builds reliable pipelines.',
        ])->assertSessionHasNoErrors()->assertRedirect();

        $user = $this->user->fresh();

        $this->assertSame('Data Engineer', $user->job_title);
        $this->assertSame('+62 812 3456 7890', $user->phone);
        $this->assertSame('Asia/Jakarta', $user->timezone);
        $this->assertSame('Builds reliable pipelines.', $user->bio);
    }

    public function test_extended_profile_fields_are_validated(): void
    {
        $this->patch('/profile', [
            'name' => $this->user->name,
            'email' => $this->user->email,
            'timezone' => 'Mars/Olympus_Mons',
            'bio' => str_repeat('a', 501),
        ])->assertSessionHasErrors(['timezone', 'bio']);
    }

    public function test_notification_preferences_persist_and_flip_the_model_helper(): void
    {
        $this->assertFalse($this->user->wantsNotification('run_failures'));

        $this->patch('/profile/notifications', [
            'run_failures' => true,
            'weekly_digest' => false,
        ])->assertRedirect();

        $user = $this->user->fresh();

        $this->assertTrue($user->wantsNotification('run_failures'));
        $this->assertFalse($user->wantsNotification('weekly_digest'));
        $this->assertTrue($user->settings['notifications']['run_failures']);
    }

    public function test_signing_out_other_sessions_requires_the_password(): void
    {
        DB::table('sessions')->insert([
            ['id' => 'other-session', 'user_id' => $this->user->id, 'ip_address' => '10.0.0.2', 'user_agent' => 'Other Browser', 'payload' => '', 'last_activity' => time()],
        ]);

        $this->delete('/profile/sessions', ['password' => 'wrong-password'])
            ->assertSessionHasErrors('password');

        $this->assertDatabaseHas('sessions', ['id' => 'other-session']);

        $this->delete('/profile/sessions', ['password' => 'password'])->assertRedirect();

        $this->assertDatabaseMissing('sessions', ['id' => 'other-session']);
    }

    public function test_a_single_session_belonging_to_the_user_can_be_revoked(): void
    {
        DB::table('sessions')->insert([
            ['id' => 'other-session', 'user_id' => $this->user->id, 'ip_address' => '10.0.0.2', 'user_agent' => 'Other Browser', 'payload' => '', 'last_activity' => time()],
        ]);

        $this->delete('/profile/sessions/other-session')->assertRedirect();

        $this->assertDatabaseMissing('sessions', ['id' => 'other-session']);
    }

    public function test_a_user_cannot_revoke_another_users_session(): void
    {
        $otherUser = User::factory()->create(['organization_id' => $this->user->organization_id]);

        DB::table('sessions')->insert([
            ['id' => 'foreign-session', 'user_id' => $otherUser->id, 'ip_address' => '10.0.0.3', 'user_agent' => 'Other Browser', 'payload' => '', 'last_activity' => time()],
        ]);

        $this->delete('/profile/sessions/foreign-session')->assertNotFound();

        $this->assertDatabaseHas('sessions', ['id' => 'foreign-session']);
    }

    public function test_the_current_session_cannot_be_revoked(): void
    {
        // Over HTTP the array session driver hands each request a fresh id, so
        // the "current session" guard is exercised on the controller directly.
        $currentSessionId = str_repeat('a', 40);
        $session = new Store('test-session', new ArraySessionHandler(60), $currentSessionId);
        $session->start();

        $request = Request::create('/profile/sessions/'.$currentSessionId, 'DELETE');
        $request->setLaravelSession($session);
        $request->setUserResolver(fn () => $this->user);

        $response = (new ProfileController)->destroySession($request, $currentSessionId);

        $this->assertSame(302, $response->getStatusCode());
        $this->assertSame(
            'You cannot revoke the session you are currently using.',
            $response->getSession()->get('error'),
        );
    }

    public function test_the_appearance_endpoint_persists_light_dark_and_system(): void
    {
        $this->patch('/profile/appearance', ['theme' => 'dark'])->assertRedirect();
        $this->assertSame('dark', $this->user->fresh()->theme);

        $this->patch('/profile/appearance', ['theme' => 'system'])->assertRedirect();
        $this->assertSame('system', $this->user->fresh()->theme);

        $this->patch('/profile/appearance', ['theme' => 'sepia'])->assertSessionHasErrors('theme');
    }
}
