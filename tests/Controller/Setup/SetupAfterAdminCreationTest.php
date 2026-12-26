<?php

namespace Tests\Controller\Setup;

use App\Enums\Role;
use App\Models\User;
use App\Settings\SystemSettings;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\File;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

/**
 * Regression tests for GHSA-r6qv-vvq2-x2wc: the setup is completed by the page that follows
 * the account form. Until then, nobody may use the other setup steps once there is an admin.
 */
class SetupAfterAdminCreationTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        SystemSettings::fake([
            'setup_completed' => false,
        ]);
    }

    public function test_setup_flow_ends_with_completion_page(): void
    {
        $this->get('setup/account')->assertOk();

        $this->post('setup/account', $this->accountData('admin'))->assertRedirect('setup/complete');
        $this->assertTrue(User::where('name', 'admin')->firstOrFail()->hasRole(Role::ADMIN));

        $this->get('setup/complete')->assertOk()->assertSee('Setup completed!');
        $this->assertTrue(app(SystemSettings::class)->setup_completed);

        $this->get('dashboard')->assertOk();
    }

    #[DataProvider('pages')]
    public function test_pages_redirect_to_completion_page(string $page): void
    {
        $this->createAdmin();

        $this->get($page)->assertRedirect('setup/complete');
    }

    public static function pages(): array
    {
        return [
            'front page' => ['/'],
            'dashboard' => ['dashboard'],
            'setup start' => ['setup/start'],
            'setup requirements' => ['setup/requirements'],
            'setup database' => ['setup/database'],
            'setup account' => ['setup/account'],
        ];
    }

    public function test_second_admin_cannot_be_created(): void
    {
        $this->createAdmin();

        $this->post('setup/account', $this->accountData('attacker'))->assertRedirect('setup/complete');

        $this->assertDatabaseMissing('users', ['name' => 'attacker']);
        $this->assertGuest();
    }

    public function test_database_cannot_be_overwritten(): void
    {
        $this->createAdmin();

        // Neither the migrations nor changes to the real .env file may be run, even if this test fails
        $migrationCalled = false;
        Artisan::shouldReceive('call')->andReturnUsing(function () use (&$migrationCalled) {
            $migrationCalled = true;
            return 1;
        });
        File::partialMock()->shouldReceive('put')->never();

        // Nothing listens on port 1, so no real database is contacted
        $response = $this->post('setup/database', [
            'connection' => 'mysql',
            'db_host' => '127.0.0.1',
            'db_port' => 1,
            'db_name' => 'linkace',
            'db_user' => 'linkace',
            'db_password' => 'secret',
            'overwrite_data' => '1',
        ]);

        $this->assertFalse($migrationCalled, 'The database was wiped although there is an admin account.');
        $response->assertRedirect('setup/complete');
    }

    public function test_health_check_is_still_available(): void
    {
        $this->createAdmin();

        $this->get('_health')->assertOk();
    }

    public function test_regular_users_do_not_close_the_setup(): void
    {
        User::factory()->create();

        $this->get('setup/account')->assertOk();
    }

    private function createAdmin(): void
    {
        User::factory()->create()->assignRole(Role::ADMIN);
    }

    private function accountData(string $name): array
    {
        return [
            'name' => $name,
            'email' => $name . '@example.com',
            'password' => 'somepassword',
            'password_confirmation' => 'somepassword',
        ];
    }
}
