<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PragmaRX\Google2FALaravel\Facade as Google2FA;
use Tests\TestCase;

/** Stellen, an denen Reste der Cloud-Version Fehler verursacht haben. */
class StandaloneTest extends TestCase
{
    use RefreshDatabase;

    public function test_app_login_with_two_factor_code()
    {
        $secret = Google2FA::generateSecretKey();
        $user = User::factory()->create(['two_factor_secret' => $secret, 'two_factor_confirmed_at' => now()]);

        $challenge = $this->postJson('/api/login', [
            'email' => $user->email, 'password' => 'password', 'device_name' => 'app',
        ])->assertOk()->assertJson(['requires_2fa' => true])->json('2fa_token');

        $this->postJson('/api/login/2fa', [
            '2fa_token' => $challenge, 'device_name' => 'app', 'code' => Google2FA::getCurrentOtp($secret),
        ])->assertOk()->assertJsonStructure(['token']);

        // Jede Anmeldung gilt nur einmal
        $this->postJson('/api/login/2fa', [
            '2fa_token' => $challenge, 'device_name' => 'app', 'code' => Google2FA::getCurrentOtp($secret),
        ])->assertUnprocessable();
    }

    public function test_log_viewer_is_for_admins_only()
    {
        $this->get('/'.config('log-viewer.route_path'))->assertRedirect('/login');

        $this->actingAs(User::factory()->create(['is_admin' => false]))
            ->get('/'.config('log-viewer.route_path'))->assertForbidden();

        $this->actingAs(User::factory()->create(['is_admin' => true]))
            ->get('/'.config('log-viewer.route_path'))->assertOk();
    }

    public function test_profile_says_what_deleting_the_account_does()
    {
        $this->actingAs(User::factory()->create())->get(route('profile.edit'))->assertOk()
            ->assertSee(__('Your account is deleted immediately.'));
    }

    public function test_both_languages_have_the_same_texts()
    {
        $keys = fn ($locale) => array_keys(json_decode(file_get_contents(lang_path("$locale.json")), true));

        $this->assertEqualsCanonicalizing($keys('de'), $keys('en'));
    }
}
