<?php

namespace Tests\Controller\Setup;

use App\Settings\SystemSettings;
use Dotenv\Dotenv;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\File;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class DatabaseControllerTest extends TestCase
{
    use RefreshDatabase;

    public function test_database_form_does_not_expose_configured_password(): void
    {
        SystemSettings::fake([
            'setup_completed' => false,
        ]);

        $originalServer = $_SERVER['DB_PASSWORD'] ?? null;
        $originalEnv = $_ENV['DB_PASSWORD'] ?? null;
        $_SERVER['DB_PASSWORD'] = $_ENV['DB_PASSWORD'] = 'configured-secret-password';

        try {
            $this->get('setup/database')
                ->assertOk()
                ->assertDontSee('configured-secret-password');
        } finally {
            $_SERVER['DB_PASSWORD'] = $originalServer;
            $_ENV['DB_PASSWORD'] = $originalEnv;
        }
    }

    /**
     * Regression test for GHSA-xwcp-8f2w-wph6: a reference to another variable
     * must be stored as plain text. Otherwise its value, e.g. the APP_KEY, is
     * sent to the configured database server.
     */
    #[DataProvider('databaseFields')]
    public function test_database_setup_does_not_resolve_variables(string $field, string $variable): void
    {
        $env = $this->submitDatabaseSetup([$field => '${APP_KEY}']);

        $this->assertSame('${APP_KEY}', $env[$variable]);
        $this->assertSame('base64:test-app-key=', $env['APP_KEY']);
    }

    public static function databaseFields(): array
    {
        return [
            'host' => ['db_host', 'DB_HOST'],
            'name' => ['db_name', 'DB_DATABASE'],
            'user' => ['db_user', 'DB_USERNAME'],
            'password' => ['db_password', 'DB_PASSWORD'],
        ];
    }

    #[DataProvider('specialPasswords')]
    public function test_database_setup_keeps_special_characters_in_password(string $password): void
    {
        $env = $this->submitDatabaseSetup(['db_password' => $password]);

        $this->assertSame($password, $env['DB_PASSWORD']);
        $this->assertSame('linkace', $env['DB_USERNAME']);
    }

    public static function specialPasswords(): array
    {
        return [
            'double quote' => ['pass"word'],
            'single quote' => ["pass'word"],
            'backslash' => ['pass\\word'],
            'backslash at the end' => ['password\\'],
            'dollar sign with number' => ['pass$1word'],
            'hash and space' => ['pass #word'],
        ];
    }

    public function test_database_setup_replaces_empty_values(): void
    {
        $env = $this->submitDatabaseSetup(['db_password' => 'secret'], oldPassword: '');

        $this->assertSame('secret', $env['DB_PASSWORD']);
    }

    /**
     * Submits the database form without touching the real .env file or running
     * the migrations, and returns the variables parsed from the written file.
     */
    private function submitDatabaseSetup(array $input, string $oldPassword = 'old-password'): array
    {
        SystemSettings::fake([
            'setup_completed' => false,
        ]);

        $envFile = implode("\n", [
            'APP_KEY=base64:test-app-key=',
            'DB_CONNECTION=mysql',
            'DB_HOST=db',
            'DB_PORT=3306',
            'DB_DATABASE=old-database',
            'DB_USERNAME=old-user',
            'DB_PASSWORD=' . $oldPassword,
            '',
        ]);
        $written = null;

        Artisan::shouldReceive('call')->once()->andReturn(0);
        File::partialMock();
        File::shouldReceive('get')->with(base_path('.env'))->andReturn($envFile);
        File::shouldReceive('put')->once()->withArgs(function ($path, $content) use (&$written) {
            $written = $content;
            return $path === base_path('.env');
        })->andReturn(true);

        // Nothing listens on port 1, so no real database is contacted
        $this->post('setup/database', array_merge([
            'connection' => 'mysql',
            'db_host' => '127.0.0.1',
            'db_port' => 1,
            'db_name' => 'linkace',
            'db_user' => 'linkace',
            'db_password' => 'secret',
        ], $input))->assertRedirect('setup/account');

        return Dotenv::parse($written);
    }
}
