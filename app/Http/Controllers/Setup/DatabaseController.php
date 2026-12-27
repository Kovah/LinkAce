<?php

namespace App\Http\Controllers\Setup;

use App\Http\Controllers\Controller;
use App\Http\Requests\SetupDatabaseRequest;
use Exception;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Config;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Log;
use PDOException;

class DatabaseController extends Controller
{
    protected string $connection;
    protected array $dbConfig;

    public function index(): View
    {
        return view('setup.database', [
            'pageTitle' => trans('setup.database_configure'),
        ]);
    }

    public function configure(SetupDatabaseRequest $request): RedirectResponse
    {
        $this->createTempDatabaseConnection($request->validated());

        if ($this->databaseHasData() && !$request->has('overwrite_data')) {
            flash(trans('setup.database.data_present'), 'danger');
            return redirect()->back()->with('data_present', true)->withInput();
        }

        $migrationResult = $this->migrateDatabase();

        if ($migrationResult === false) {
            return redirect()->back()->withInput();
        }

        $this->storeConfigurationInEnv();

        return redirect()->route('setup.account');
    }

    protected function createTempDatabaseConnection(array $configuration): void
    {
        $this->connection = $configuration['connection'];
        $this->dbConfig = config('database.connections.' . $this->connection);

        if ($this->connection === 'sqlite') {
            $this->dbConfig['database'] = $configuration['db_path'];
        } else {
            $this->dbConfig['host'] = $configuration['db_host'];
            $this->dbConfig['port'] = $configuration['db_port'];
            $this->dbConfig['database'] = $configuration['db_name'];
            $this->dbConfig['username'] = $configuration['db_user'];
            // The configured password is not shown in the form, so an empty field keeps it
            $this->dbConfig['password'] = $configuration['db_password'] ?? $this->dbConfig['password'];
        }

        Config::set('database.connections.' . $this->connection, $this->dbConfig);
    }

    /**
     * Instead of trying to manually detect if the database connection is
     * working we try to run the migration of the database scheme. If it fails
     * we get the exact error we can display to the user, e.g. SQLSTATE[HY000]
     * [2002] Connection refused which implies wrong credentials.
     *
     * @return bool
     */
    protected function migrateDatabase(): bool
    {
        try {
            Artisan::call('migrate:fresh', [
                '--database' => $this->connection, // Specify the correct connection
                '--force' => true, // Needed for production
                '--no-interaction' => true,
            ]);
        } catch (Exception $e) {
            $alert = trans('setup.database.config_error') . ' ' . $e->getMessage();
            flash($alert, 'danger');
            return false;
        }

        return true;
    }

    /**
     * At this point we write the database credentials to the .env file.
     * We can ignore the FileNotFoundException exception as we already checked
     * the presence and write-ability of the file in the previous setup step.
     */
    protected function storeConfigurationInEnv(): void
    {
        $envContent = File::get(base_path('.env'));

        $variables = [
            'DB_CONNECTION' => $this->connection,
            'DB_HOST' => $this->dbConfig['host'] ?? '',
            'DB_PORT' => $this->dbConfig['port'] ?? '',
            'DB_DATABASE' => $this->dbConfig['database'] ?? '',
            'DB_USERNAME' => $this->dbConfig['username'] ?? '',
            'DB_PASSWORD' => $this->dbConfig['password'] ?? '',
        ];

        foreach ($variables as $name => $value) {
            // The callback prevents that $1 or \1 in a value is replaced with parts of the old line
            $envContent = preg_replace_callback(
                '/^' . $name . '=[^\r\n]*/m',
                fn() => $name . '=' . $this->quoteEnvValue((string)$value),
                $envContent
            );
        }

        if ($envContent !== null) {
            File::put(base_path('.env'), $envContent);
        }
    }

    /**
     * Without escaping, a value like ${APP_KEY} would be replaced with the
     * content of that variable, and quotes or backslashes break the .env file.
     */
    protected function quoteEnvValue(string $value): string
    {
        return '"' . addcslashes($value, '\\"$') . '"';
    }

    /**
     * To prevent unwanted data loss we check for data in the database. It does
     * not matter which data, because users may accidentally enter the
     * credentials for a wrong database.
     *
     * @return bool
     */
    protected function databaseHasData(): bool
    {
        try {
            $presentTables = Schema::connection($this->connection)
                ->getTableListing();
        } catch (PDOException $e) {
            Log::error($e->getMessage());
            return false;
        }

        return count($presentTables) > 0;
    }
}
