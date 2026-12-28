<?php

namespace Tests\Controller;

use App\Enums\ApiToken;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Exceptions;
use Laravel\Socialite\Facades\Socialite;
use Laravel\Socialite\SocialiteServiceProvider;
use App\Models\User as LinkAceUser;
use Laravel\Socialite\Two\User;
use Tests\TestCase;

class SocialiteControllerTest extends TestCase
{
    use RefreshDatabase;

    public function test_redirect(): void
    {
        $this->app->register(SocialiteServiceProvider::class);
        Socialite::shouldReceive('driver->redirect')->once()->andReturn(redirect()->to('https://sso-provider.com/auth'));

        // SSO disabled
        config()->set('auth.sso.enabled', false);
        $this->get('auth/sso/auth0/redirect')->assertStatus(403)->assertSee('Login unauthorized');

        // SSO enabled but wrong provider
        config()->set('auth.sso.enabled', true);
        $this->get('auth/sso/hello/redirect')->assertStatus(403)->assertSee('Login unauthorized');

        // SSO enabled but disabled provider
        $this->get('auth/sso/auth0/redirect')->assertStatus(403)->assertSee('The selected SSO provider is not available.');

        // SSO and corresponding driver enabled
        config()->set('services.auth0.enabled', true);
        $this->get('auth/sso/auth0/redirect')->assertRedirect('https://sso-provider.com/auth');
    }

    public function test_regular_sso_login(): void
    {
        $ssoUser = new User();
        $ssoUser->setToken('XF3hkrEeyYkLnTf1fKX');
        $ssoUser->map([
            'id' => 'sso-user-sub-123',
            'email' => 'sso-user@linkace.org',
            'name' => 'SSO User',
            'nickname' => 'SSOUser',
            'given_name' => 'SSO',
            'family_name' => 'User',
        ]);

        $this->app->register(SocialiteServiceProvider::class);
        Socialite::shouldReceive('driver->user')->once()->andReturn($ssoUser);

        config()->set('auth.sso.enabled', true);
        config()->set('services.auth0.enabled', true);

        $this->get('auth/sso/auth0/callback')->assertRedirect('dashboard');

        $this->assertDatabaseHas('users', [
            'name' => 'SSOUser',
            'email' => 'sso-user@linkace.org',
            'sso_id' => 'sso-user-sub-123',
            'sso_token' => 'XF3hkrEeyYkLnTf1fKX',
        ]);
    }

    public function test_sso_login_with_disabled_registration(): void
    {
        $ssoUser = new User();
        $ssoUser->setToken('XF3hkrEeyYkLnTf1fKX');
        $ssoUser->map([
            'id' => 'sso-user-sub-123',
            'email' => 'sso-user@linkace.org',
            'name' => 'SSO User',
            'nickname' => null,
            'given_name' => 'SSO',
            'family_name' => 'User',
        ]);

        $this->app->register(SocialiteServiceProvider::class);
        Socialite::shouldReceive('driver->user')->twice()->andReturn($ssoUser);

        config()->set('auth.sso.enabled', true);
        config()->set('auth.sso.registration_enabled', false);
        config()->set('services.auth0.enabled', true);

        $this->get('auth/sso/auth0/callback')->assertForbidden();

        // Try again after creating a user in the database
        \App\Models\User::factory()->create([
            'name' => 'MrPurpleHat',
            'email' => 'sso-user@linkace.org',
            'sso_id' => 'sso-user-sub-123',
        ]);

        $this->get('auth/sso/auth0/callback')->assertRedirect('dashboard');

        $this->assertDatabaseHas('users', [
            'name' => 'SSOUser',
            'email' => 'sso-user@linkace.org',
            'sso_id' => 'sso-user-sub-123',
            'sso_token' => 'XF3hkrEeyYkLnTf1fKX',
        ]);
    }

    public function test_login_with_existing_sso_user(): void
    {
        $ssoUser = new User();
        $ssoUser->setToken('XF3hkrEeyYkLnTf1fKX');
        $ssoUser->map([
            'id' => 'sso-user-sub-123',
            'email' => 'sso-user@linkace.org',
            'name' => 'SSO User',
            'nickname' => 'SSOUser',
            'given_name' => 'SSO',
            'family_name' => 'User',
        ]);

        \App\Models\User::factory()->create([
            'name' => 'MrPurpleHat',
            'email' => 'sso-user@linkace.org',
            'sso_id' => 'sso-user-sub-123',
        ]);

        $this->app->register(SocialiteServiceProvider::class);
        Socialite::shouldReceive('driver->user')->once()->andReturn($ssoUser);

        config()->set('auth.sso.enabled', true);
        config()->set('services.auth0.enabled', true);

        $this->get('auth/sso/auth0/callback')->assertRedirect('dashboard');

        $this->assertDatabaseHas('users', [
            'name' => 'SSOUser',
            'email' => 'sso-user@linkace.org',
            'sso_id' => 'sso-user-sub-123',
            'sso_token' => 'XF3hkrEeyYkLnTf1fKX',
        ]);
    }

    public function test_login_with_existing_sso_user_wrong_provider(): void
    {
        $ssoUser = new User();
        $ssoUser->setToken('XF3hkrEeyYkLnTf1fKX');
        $ssoUser->map([
            'id' => 'sso-user-sub-123',
            'email' => 'sso-user@linkace.org',
            'name' => 'SSO User',
            'nickname' => 'SSOUser',
            'given_name' => 'SSO',
            'family_name' => 'User',
        ]);

        \App\Models\User::factory()->create([
            'name' => 'MrPurpleHat',
            'email' => 'sso-user@linkace.org',
            'sso_id' => 'oidc123456',
            'sso_provider' => 'oidc',
        ]);

        $this->app->register(SocialiteServiceProvider::class);
        Socialite::shouldReceive('driver->user')->once()->andReturn($ssoUser);

        config()->set('auth.sso.enabled', true);
        config()->set('services.auth0.enabled', true);

        $this->get('auth/sso/auth0/callback')->assertStatus(403)->assertSee('Unable to login with Auth0. Please use OIDC to login');
    }

    public function test_login_with_existing_email(): void
    {
        $ssoUser = new User();
        $ssoUser->setToken('XF3hkrEeyYkLnTf1fKX');
        $ssoUser->map([
            'id' => 'sso-user-sub-123',
            'email' => 'sso-user@linkace.org',
            'name' => 'SSO User',
            'nickname' => 'SSOUser',
            'given_name' => 'SSO',
            'family_name' => 'User',
        ]);

        \App\Models\User::factory()->create([
            'name' => 'MrPurpleHat',
            'email' => 'sso-user@linkace.org',
        ]);

        $this->app->register(SocialiteServiceProvider::class);
        Socialite::shouldReceive('driver->user')->once()->andReturn($ssoUser);

        config()->set('auth.sso.enabled', true);
        config()->set('services.auth0.enabled', true);

        $this->get('auth/sso/auth0/callback')->assertRedirect('dashboard');

        $this->assertDatabaseHas('users', [
            'name' => 'SSOUser',
            'email' => 'sso-user@linkace.org',
            'sso_id' => 'sso-user-sub-123',
            'sso_token' => 'XF3hkrEeyYkLnTf1fKX',
        ]);
    }

    public function test_existing_sso_identity_cannot_be_rebound_by_the_same_provider(): void
    {
        LinkAceUser::factory()->create([
            'name' => 'Victim',
            'email' => 'victim@linkace.org',
            'sso_id' => 'victim-sub-123',
            'sso_provider' => 'auth0',
        ]);

        // The attacker holds a different identity on the same provider, but
        // presents the victim's email address.
        $this->mockSsoUser([
            'id' => 'attacker-sub-999',
            'email' => 'victim@linkace.org',
            'nickname' => 'Attacker',
        ]);

        $this->get('auth/sso/auth0/callback')->assertStatus(403);

        $this->assertGuest();
        $this->assertDatabaseHas('users', [
            'email' => 'victim@linkace.org',
            'sso_id' => 'victim-sub-123',
        ]);
        $this->assertDatabaseMissing('users', ['sso_id' => 'attacker-sub-999']);
    }

    public function test_first_sso_link_removes_the_old_password_and_api_tokens(): void
    {
        $user = $this->createUserWithClaimedEmail();
        $user->createToken('old-token', [ApiToken::ABILITY_USER_ACCESS]);

        $this->linkClaimedAccountViaSso();

        $this->assertAuthenticatedAs($user);
        $this->assertEquals('victim-sub-123', $user->refresh()->sso_id);
        $this->assertDatabaseCount('personal_access_tokens', 0);
        $this->get('dashboard')->assertOk()->assertSee('Your account is now linked to your SSO login.');

        auth()->logout();
        $this->post('login', ['email' => 'victim@linkace.org', 'password' => 'secretpassword']);
        $this->assertGuest();
    }

    public function test_first_sso_link_ends_existing_sessions(): void
    {
        $user = $this->createUserWithClaimedEmail();

        $this->post('login', ['email' => 'victim@linkace.org', 'password' => 'secretpassword', 'remember' => 'on']);
        $this->get('dashboard')->assertOk();
        $oldSession = session()->all();
        $oldRememberToken = $user->refresh()->remember_token;
        $this->flushSession();
        auth()->forgetGuards();

        $this->linkClaimedAccountViaSso();
        $this->get('dashboard')->assertOk();
        $this->assertNotEquals($oldRememberToken, $user->refresh()->remember_token);
        $this->flushSession();
        auth()->forgetGuards();

        $this->withSession($oldSession)->get('dashboard')->assertRedirect('login');
        $this->assertGuest();
    }

    public function test_first_sso_link_stops_a_pending_two_factor_login(): void
    {
        $user = $this->createUserWithClaimedEmail();
        $user->forceFill([
            'two_factor_secret' => encrypt('ABCDEFGHIJKLMNOP'),
            'two_factor_recovery_codes' => encrypt(json_encode(['old-recovery-code'])),
        ])->save();

        // The password was accepted before the account is linked, only the second factor is missing
        $this->post('login', ['email' => 'victim@linkace.org', 'password' => 'secretpassword'])
            ->assertRedirect('two-factor-challenge');
        $pendingSession = session()->all();
        $this->flushSession();

        $this->linkClaimedAccountViaSso();
        $this->flushSession();
        auth()->forgetGuards();

        // Without a stored second factor, the login attempt ends in an error
        Exceptions::fake();
        $this->withSession($pendingSession)->post('two-factor-challenge', ['recovery_code' => 'old-recovery-code']);
        $this->assertGuest();
    }

    public function test_later_sso_logins_keep_the_password_and_api_tokens(): void
    {
        $user = LinkAceUser::factory()->create([
            'email' => 'sso-user@linkace.org',
            'sso_id' => 'sso-user-sub-123',
            'sso_provider' => 'auth0',
        ]);
        $user->createToken('token', [ApiToken::ABILITY_USER_ACCESS]);
        $password = $user->password;

        $this->mockSsoUser(['id' => 'sso-user-sub-123', 'email' => 'sso-user@linkace.org', 'nickname' => 'SSOUser']);
        $this->get('auth/sso/auth0/callback')->assertRedirect('dashboard');

        $this->assertEquals($password, $user->refresh()->password);
        $this->assertDatabaseCount('personal_access_tokens', 1);
    }

    public function test_sso_login_is_rejected_when_the_verified_email_claim_is_missing(): void
    {
        config()->set('auth.sso.require_verified_email', true);

        LinkAceUser::factory()->create([
            'name' => 'Victim',
            'email' => 'victim@linkace.org',
        ]);

        $this->mockSsoUser([
            'id' => 'attacker-sub-999',
            'email' => 'victim@linkace.org',
            'nickname' => 'Attacker',
        ]);

        $this->get('auth/sso/auth0/callback')->assertStatus(403);

        $this->assertGuest();
        $this->assertDatabaseMissing('users', ['sso_id' => 'attacker-sub-999']);
    }

    public function test_sso_login_is_rejected_when_the_verified_email_claim_is_false(): void
    {
        config()->set('auth.sso.require_verified_email', true);

        LinkAceUser::factory()->create(['email' => 'victim@linkace.org']);

        $this->mockSsoUser(
            ['id' => 'attacker-sub-999', 'email' => 'victim@linkace.org', 'nickname' => 'Attacker'],
            ['email_verified' => false],
        );

        $this->get('auth/sso/auth0/callback')->assertStatus(403);

        $this->assertGuest();
        $this->assertDatabaseMissing('users', ['sso_id' => 'attacker-sub-999']);
    }

    public function test_sso_login_succeeds_with_a_verified_email_claim(): void
    {
        config()->set('auth.sso.require_verified_email', true);

        LinkAceUser::factory()->create(['email' => 'sso-user@linkace.org']);

        $this->mockSsoUser(
            ['id' => 'sso-user-sub-123', 'email' => 'sso-user@linkace.org', 'nickname' => 'SSOUser'],
            ['email_verified' => true],
        );

        $this->get('auth/sso/auth0/callback')->assertRedirect('dashboard');

        $this->assertDatabaseHas('users', [
            'email' => 'sso-user@linkace.org',
            'sso_id' => 'sso-user-sub-123',
            'sso_provider' => 'auth0',
        ]);
    }

    public function test_sso_login_accepts_a_verified_email_claim_sent_as_a_string(): void
    {
        config()->set('auth.sso.require_verified_email', true);

        LinkAceUser::factory()->create(['email' => 'sso-user@linkace.org']);

        $this->mockSsoUser(
            ['id' => 'sso-user-sub-123', 'email' => 'sso-user@linkace.org', 'nickname' => 'SSOUser'],
            ['email_verified' => 'true'],
        );

        $this->get('auth/sso/auth0/callback')->assertRedirect('dashboard');

        $this->assertDatabaseHas('users', [
            'email' => 'sso-user@linkace.org',
            'sso_id' => 'sso-user-sub-123',
        ]);
    }

    public function test_unverified_email_is_accepted_while_the_check_is_disabled(): void
    {
        // Off by default, so that providers which cannot supply the claim at all
        // (Azure, GitHub, GitLab) keep working.
        $this->assertFalse(config('auth.sso.require_verified_email'));

        LinkAceUser::factory()->create(['email' => 'sso-user@linkace.org']);

        $this->mockSsoUser([
            'id' => 'sso-user-sub-123',
            'email' => 'sso-user@linkace.org',
            'nickname' => 'SSOUser',
        ]);

        $this->get('auth/sso/auth0/callback')->assertRedirect('dashboard');

        $this->assertDatabaseHas('users', [
            'email' => 'sso-user@linkace.org',
            'sso_id' => 'sso-user-sub-123',
        ]);
    }

    /**
     * Register a Socialite user for a single callback request.
     *
     * @param array $attributes Attributes mapped by the provider driver
     * @param array $raw        Additional claims as returned by the provider
     * @return void
     */
    public function test_sso_registration_does_not_take_an_existing_username(): void
    {
        LinkAceUser::factory()->create(['name' => 'SSOUser']);

        $this->mockSsoUser(['id' => 'sso-user-sub-123', 'email' => 'sso-user@linkace.org', 'nickname' => 'SSOUser']);

        $this->get('auth/sso/auth0/callback')->assertRedirect('dashboard');

        $this->assertDatabaseHas('users', [
            'name' => 'SSOUser2',
            'email' => 'sso-user@linkace.org',
        ]);
        $this->assertEquals(1, LinkAceUser::where('name', 'SSOUser')->count());
    }

    public function test_sso_login_does_not_rename_a_user_to_an_existing_username(): void
    {
        LinkAceUser::factory()->create(['name' => 'SSOUser']);
        LinkAceUser::factory()->create([
            'name' => 'MrPurpleHat',
            'email' => 'sso-user@linkace.org',
            'sso_id' => 'sso-user-sub-123',
            'sso_provider' => 'auth0',
        ]);

        $this->mockSsoUser(['id' => 'sso-user-sub-123', 'email' => 'sso-user@linkace.org', 'nickname' => 'SSOUser']);

        $this->get('auth/sso/auth0/callback')->assertRedirect('dashboard');

        $this->assertDatabaseHas('users', [
            'name' => 'MrPurpleHat',
            'email' => 'sso-user@linkace.org',
        ]);
        $this->assertEquals(1, LinkAceUser::where('name', 'SSOUser')->count());
    }

    public function test_sso_account_linking_does_not_rename_a_user_to_an_existing_username(): void
    {
        LinkAceUser::factory()->create(['name' => 'SSOUser']);
        LinkAceUser::factory()->create([
            'name' => 'MrPurpleHat',
            'email' => 'sso-user@linkace.org',
        ]);

        $this->mockSsoUser(['id' => 'sso-user-sub-123', 'email' => 'sso-user@linkace.org', 'nickname' => 'SSOUser']);

        $this->get('auth/sso/auth0/callback')->assertRedirect('dashboard');

        $this->assertDatabaseHas('users', [
            'name' => 'MrPurpleHat',
            'email' => 'sso-user@linkace.org',
            'sso_id' => 'sso-user-sub-123',
        ]);
    }

    /**
     * Email addresses can be changed without a confirmation while SSO is disabled,
     * so the address of an account may belong to another person.
     */
    protected function createUserWithClaimedEmail(): LinkAceUser
    {
        $user = LinkAceUser::factory()->create(['name' => 'Attacker', 'email' => 'attacker@linkace.org']);

        $this->actingAs($user)->post('settings/account', ['name' => 'Attacker', 'email' => 'victim@linkace.org']);
        $this->flushSession();
        auth()->forgetGuards();

        return $user->refresh();
    }

    protected function linkClaimedAccountViaSso(): void
    {
        $this->mockSsoUser(['id' => 'victim-sub-123', 'email' => 'victim@linkace.org', 'nickname' => 'Victim']);

        $this->get('auth/sso/auth0/callback')->assertRedirect('dashboard');
    }

    protected function mockSsoUser(array $attributes, array $raw = []): void
    {
        $ssoUser = new User();
        $ssoUser->setToken('XF3hkrEeyYkLnTf1fKX');
        $ssoUser->map($attributes);
        $ssoUser->setRaw(array_merge($attributes, $raw));

        $this->app->register(SocialiteServiceProvider::class);
        Socialite::shouldReceive('driver->user')->once()->andReturn($ssoUser);

        config()->set('auth.sso.enabled', true);
        config()->set('services.auth0.enabled', true);
    }
}
