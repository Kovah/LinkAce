<?php

namespace Tests\Controller\Auth;

use App\Actions\Fortify\ResetUserPassword;
use App\Models\User;
use Illuminate\Auth\Notifications\ResetPassword;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Notification;
use Tests\TestCase;

class PasswordResetTest extends TestCase
{
    use RefreshDatabase;

    public function test_forgot_password_view(): void
    {
        $confirmView = $this->get('forgot-password');
        $confirmView->assertSee('forgot-password');
    }

    public function test_forgot_password_request(): void
    {
        Notification::fake();

        $user = User::factory()->create([
            'email' => 'reset@linkace.org',
        ]);

        $response = $this->post('forgot-password', [
            'email' => 'reset@linkace.org',
        ]);

        $response->assertSessionHas('status');

        Notification::assertSentTo($user, ResetPassword::class);
    }

    public function test_reset_url_is_not_poisoned_by_forwarded_host(): void
    {
        Notification::fake();
        config(['app.url' => 'https://linkace.example.com']);

        $user = User::factory()->create([
            'email' => 'reset@linkace.org',
        ]);

        $this->post('forgot-password', ['email' => 'reset@linkace.org'], [
            'X-Forwarded-Host' => 'attacker.com',
        ]);

        $this->assertResetUrlPointsToTheApplication($user);
    }

    public function test_reset_url_is_not_poisoned_by_host_header(): void
    {
        Notification::fake();
        config(['app.url' => 'https://linkace.example.com']);

        $user = User::factory()->create([
            'email' => 'reset@linkace.org',
        ]);

        $this->post('forgot-password', ['email' => 'reset@linkace.org'], [
            'Host' => 'attacker.com',
        ]);

        $this->assertResetUrlPointsToTheApplication($user);
    }

    private function assertResetUrlPointsToTheApplication(User $user): void
    {
        Notification::assertSentTo($user, ResetPassword::class, function (ResetPassword $notification) use ($user) {
            $url = $notification->toMail($user)->actionUrl;

            $this->assertStringStartsWith('https://linkace.example.com/reset-password/', $url);
            $this->assertStringNotContainsString('attacker.com', $url);

            return true;
        });
    }

    public function test_password_reset_view(): void
    {
        $user = User::factory()->create([
            'email' => 'reset@linkace.org',
        ]);

        $token = app('auth.password.broker')->createToken($user);

        $confirmView = $this->get('reset-password/' . $token);
        $confirmView->assertSee('reset-password');
    }

    public function test_password_reset_request(): void
    {
        $user = User::factory()->create([
            'email' => 'reset@linkace.org',
        ]);

        $token = app('auth.password.broker')->createToken($user);

        $confirmView = $this->post('reset-password/', [
            'token' => $token,
            'email' => 'reset@linkace.org',
            'password' => 'newPassword',
            'password_confirmation' => 'newPassword',
        ]);

        $confirmView->assertRedirect('login');

        $loginAttempt = Auth::attempt([
            'email' => 'reset@linkace.org',
            'password' => 'newPassword',
        ]);

        self::assertTrue($loginAttempt);
    }

    public function test_password_reset_logs_out_existing_sessions(): void
    {
        $user = User::factory()->create();

        $this->actingAs($user)->get('dashboard')->assertOk();

        (new ResetUserPassword())->reset($user, [
            'password' => 'newPassword',
            'password_confirmation' => 'newPassword',
        ]);

        $this->get('dashboard')->assertRedirect('login');
        $this->assertGuest();
    }

    public function test_forgot_password_request_is_rejected_when_regular_login_is_disabled(): void
    {
        Notification::fake();
        config(['auth.sso.enabled' => true]);
        config(['auth.sso.regular_login_disabled' => true]);

        User::factory()->create([
            'email' => 'reset@linkace.org',
            'password' => null,
            'sso_id' => 'sso-user-1',
            'sso_provider' => 'authentik',
        ]);

        $this->post('forgot-password', [
            'email' => 'reset@linkace.org',
        ]);

        Notification::assertNothingSent();
    }

    public function test_password_reset_request_is_rejected_when_regular_login_is_disabled(): void
    {
        config(['auth.sso.enabled' => true]);
        config(['auth.sso.regular_login_disabled' => true]);

        $user = User::factory()->create([
            'email' => 'reset@linkace.org',
            'password' => null,
            'sso_id' => 'sso-user-1',
            'sso_provider' => 'authentik',
        ]);

        $token = app('auth.password.broker')->createToken($user);

        $this->post('reset-password', [
            'token' => $token,
            'email' => 'reset@linkace.org',
            'password' => 'newPassword',
            'password_confirmation' => 'newPassword',
        ]);

        $this->assertNull($user->refresh()->password);
    }
}
