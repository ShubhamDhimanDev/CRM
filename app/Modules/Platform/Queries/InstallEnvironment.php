<?php

namespace App\Modules\Platform\Queries;

use Illuminate\Support\Facades\DB;
use Throwable;

/**
 * The environment checks `crm:install` runs before it changes anything
 * (DES-0006 "crm:install" step 2). Production adds the checks a live
 * install needs: MySQL 8 with utf8mb4, an HTTPS URL, a real queue and a
 * real mailer. The scheduler and the worker cannot be checked; the
 * installer prints them as next steps.
 */
class InstallEnvironment
{
    public const int MINIMUM_PHP_VERSION_ID = 80400;

    /**
     * PHP extensions every install needs; the database driver is checked separately.
     *
     * @var list<string>
     */
    public const array EXTENSIONS = ['bcmath', 'ctype', 'curl', 'dom', 'fileinfo', 'gd', 'intl', 'mbstring', 'openssl', 'tokenizer', 'xml', 'zip'];

    /**
     * Every failed check as a sentence naming what to fix; empty when all pass.
     *
     * @return list<string>
     */
    public function failures(): array
    {
        $production = app()->isProduction();
        $failures = [];

        if (PHP_VERSION_ID < self::MINIMUM_PHP_VERSION_ID) {
            $failures[] = 'PHP 8.4 or newer is required; this is PHP '.PHP_VERSION.'.';
        }

        $driver = (string) config('database.connections.'.config('database.default').'.driver');
        $extensions = [...self::EXTENSIONS, $production || $driver === 'mysql' ? 'pdo_mysql' : 'pdo_sqlite'];

        foreach ($extensions as $extension) {
            if (! extension_loaded($extension)) {
                $failures[] = "The PHP extension [{$extension}] is not loaded.";
            }
        }

        if (! is_string(config('app.key')) || config('app.key') === '') {
            $failures[] = 'APP_KEY is not set; run `php artisan key:generate`.';
        }

        foreach ([storage_path(), base_path('bootstrap/cache')] as $path) {
            if (! is_writable($path)) {
                $failures[] = "[{$path}] is not writable.";
            }
        }

        $failures = [...$failures, ...$this->databaseFailures($driver, $production)];

        if ($production) {
            $failures = [...$failures, ...$this->productionFailures()];
        }

        return $failures;
    }

    /**
     * Whether `public/storage` still has to be linked (`storage:link`).
     */
    public function storageLinkMissing(): bool
    {
        return ! file_exists(public_path('storage'));
    }

    /**
     * @return list<string>
     */
    private function databaseFailures(string $driver, bool $production): array
    {
        try {
            DB::connection()->getPdo();
        } catch (Throwable $exception) {
            return ['The database cannot be reached: '.$exception->getMessage()];
        }

        if ($production && $driver !== 'mysql') {
            return ["Production needs MySQL 8 (ADR-0007); the database driver is [{$driver}]."];
        }

        if ($driver !== 'mysql') {
            return [];
        }

        $failures = [];
        $version = (string) DB::scalar('select version()');

        if (version_compare($version, '8.0.0', '<') || str_contains(strtolower($version), 'mariadb')) {
            $failures[] = "MySQL 8.0 or newer is required; the server is [{$version}].";
        }

        if (config('database.connections.'.config('database.default').'.charset') !== 'utf8mb4') {
            $failures[] = 'The database connection must use the utf8mb4 charset.';
        }

        return $failures;
    }

    /**
     * @return list<string>
     */
    private function productionFailures(): array
    {
        $failures = [];

        if (! str_starts_with((string) config('app.url'), 'https://')) {
            $failures[] = 'APP_URL must be an https:// address in production.';
        }

        if (config('queue.default') === 'sync') {
            $failures[] = 'QUEUE_CONNECTION must not be [sync] in production; run a queue worker.';
        }

        if (in_array(config('mail.default'), ['log', 'array'], true)) {
            $failures[] = 'MAIL_MAILER must be a real mailer in production, not ['.config('mail.default').'].';
        }

        return $failures;
    }
}
