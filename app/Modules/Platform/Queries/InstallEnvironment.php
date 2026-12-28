<?php

namespace App\Modules\Platform\Queries;

use Illuminate\Support\Facades\DB;
use Throwable;

/**
 * The environment checks `crm:install` runs before it changes anything
 * (DES-0006 "crm:install" step 2). Production adds the checks a live
 * install needs: MySQL or MariaDB with utf8mb4, an HTTPS URL, a real queue and a
 * real mailer. The scheduler and the worker cannot be checked; the
 * installer prints them as next steps. Composer checks the PHP version, before
 * the application starts.
 */
class InstallEnvironment
{
    private const string MINIMUM_MYSQL_VERSION = '8.0.0';

    private const string MINIMUM_MARIADB_VERSION = '10.11.0';

    /**
     * The drivers of production databases (ADR-0010).
     *
     * @var list<string>
     */
    private const array SERVER_DRIVERS = ['mysql', 'mariadb'];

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

        $driver = (string) config('database.connections.'.config('database.default').'.driver');
        $extensions = [...self::EXTENSIONS, $production || in_array($driver, self::SERVER_DRIVERS, true) ? 'pdo_mysql' : 'pdo_sqlite'];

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
     * Whether the CRM runs on a database server that reports this version,
     * for example `8.4.3` or `10.11.20-MariaDB-ubu2204`.
     */
    public static function supportsServer(string $version): bool
    {
        $minimum = str_contains(strtolower($version), 'mariadb') ? self::MINIMUM_MARIADB_VERSION : self::MINIMUM_MYSQL_VERSION;

        return version_compare((string) preg_replace('/[^\d.].*$/', '', $version), $minimum, '>=');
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

        if ($production && ! in_array($driver, self::SERVER_DRIVERS, true)) {
            return ["Production needs MySQL 8 or MariaDB 10.11 (ADR-0010); the database driver is [{$driver}]."];
        }

        if (! in_array($driver, self::SERVER_DRIVERS, true)) {
            return [];
        }

        $failures = [];
        $version = (string) DB::scalar('select version()');

        if (! self::supportsServer($version)) {
            $failures[] = "MySQL 8.0 or MariaDB 10.11, or newer, is required; the server is [{$version}].";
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
