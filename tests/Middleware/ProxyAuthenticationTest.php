<?php

namespace Tests\Middleware;

use App\Enums\ApiToken;
use App\Models\User;
use App\Settings\SystemSettings;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ProxyAuthenticationTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        config([
            'auth.proxy.enabled' => true,
            'auth.proxy.allowed_ips' => '10.0.0.5, 172.16.0.0/12',
        ]);
    }

    public function test_user_is_logged_in_by_name(): void
    {
        $user = User::factory()->create(['name' => 'alice']);

        $this->visit('dashboard', 'alice')->assertOk();
        $this->assertAuthenticatedAs($user);
    }

    public function test_user_is_logged_in_by_email(): void
    {
        config(['auth.proxy.header' => 'Remote-Email', 'auth.proxy.user_field' => 'email']);
        $user = User::factory()->create(['email' => 'alice@example.com']);

        $this->visit('dashboard', 'alice@example.com', header: 'Remote-Email')->assertOk();
        $this->assertAuthenticatedAs($user);
    }

    public function test_proxy_ip_can_be_in_an_allowed_subnet(): void
    {
        User::factory()->create(['name' => 'alice']);

        $this->visit('dashboard', 'alice', ip: '172.18.0.3')->assertOk();
    }

    public function test_header_is_ignored_if_disabled(): void
    {
        config(['auth.proxy.enabled' => false]);
        User::factory()->create(['name' => 'alice']);

        $this->visit('dashboard', 'alice')->assertRedirect('login');
        $this->assertGuest();
    }

    public function test_header_is_ignored_without_allowed_ips(): void
    {
        config(['auth.proxy.allowed_ips' => '']);
        User::factory()->create(['name' => 'alice']);

        $this->visit('dashboard', 'alice')->assertRedirect('login');
        $this->assertGuest();
    }

    public function test_header_is_ignored_from_other_ips(): void
    {
        User::factory()->create(['name' => 'alice']);

        $this->visit('dashboard', 'alice', ip: '10.0.0.6')->assertRedirect('login');
        $this->assertGuest();

        // TRUSTED_PROXIES is set to * by default, so the IP of the visitor can be faked
        $this->withHeader('X-Forwarded-For', '10.0.0.5');
        $this->visit('dashboard', 'alice', ip: '10.0.0.6')->assertRedirect('login');
        $this->assertGuest();
    }

    public function test_unknown_user_can_use_the_regular_login(): void
    {
        $user = User::factory()->create(['name' => 'alice']);

        $this->visit('dashboard', 'mallory')->assertRedirect('login');
        $this->visit('login', 'mallory')->assertOk()->assertSee('Login');

        $this->post('login', ['email' => $user->email, 'password' => 'secretpassword'])->assertRedirect('dashboard');
        $this->visit('dashboard', 'mallory')->assertOk();
        $this->assertAuthenticatedAs($user);
    }

    public function test_regular_login_is_kept(): void
    {
        $user = User::factory()->create(['name' => 'alice']);
        User::factory()->create(['name' => 'bob']);

        $this->post('login', ['email' => $user->email, 'password' => 'secretpassword'])->assertRedirect('dashboard');

        $this->visit('dashboard', 'bob')->assertOk();
        $this->assertAuthenticatedAs($user);
    }

    public function test_session_changes_with_the_user_of_the_proxy(): void
    {
        $alice = User::factory()->create(['name' => 'alice', 'password' => bcrypt('one')]);
        $bob = User::factory()->create(['name' => 'bob', 'password' => bcrypt('two')]);

        $this->visit('dashboard', 'alice')->assertOk();
        $this->visit('dashboard', 'alice')->assertOk();
        $this->assertAuthenticatedAs($alice);
        session(['private' => 'of alice']);

        $this->visit('dashboard', 'bob')->assertOk()->assertSessionMissing('private');
        $this->assertAuthenticatedAs($bob);

        $this->visit('dashboard', 'mallory')->assertRedirect('login');
        $this->assertGuest();
    }

    public function test_system_user_can_not_be_used(): void
    {
        $this->visit('dashboard', User::getSystemUser()->name)->assertRedirect('login');
        $this->assertGuest();
    }

    public function test_blocked_user_has_no_access(): void
    {
        User::factory()->create(['name' => 'alice', 'blocked_at' => now()]);

        $this->visit('dashboard', 'alice')->assertForbidden();
    }

    public function test_setup_is_not_affected(): void
    {
        SystemSettings::fake(['setup_completed' => false]);
        User::factory()->create(['name' => 'alice']);

        $this->visit('setup/start', 'alice')->assertOk();
        $this->assertGuest();
    }

    public function test_api_still_needs_a_token(): void
    {
        $user = User::factory()->create(['name' => 'alice']);
        $token = $user->createToken('api-test', [ApiToken::ABILITY_USER_ACCESS])->plainTextToken;
        $this->withServerVariables(['REMOTE_ADDR' => '10.0.0.5']);

        $this->getJson('api/v2/links', ['Remote-User' => 'alice'])->assertUnauthorized();
        $this->getJson('api/v2/links', ['Remote-User' => 'alice', 'Authorization' => 'Bearer ' . $token])->assertOk();
    }

    protected function visit(string $url, string $login, string $ip = '10.0.0.5', string $header = 'Remote-User')
    {
        // Load the user from the session again, as it is done for a real request
        $this->app['auth']->forgetGuards();

        return $this->withServerVariables(['REMOTE_ADDR' => $ip])->get($url, [$header => $login]);
    }
}
