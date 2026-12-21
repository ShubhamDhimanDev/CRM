<?php

namespace App\Modules\Platform\Console\Concerns;

use Illuminate\Console\View\TaskResult;
use RuntimeException;

/**
 * Runs the pending migrations inside `crm:install` and `crm:upgrade`, and
 * stops the command when `migrate` reports a failure without throwing.
 */
trait RunsMigrations
{
    /**
     * @throws RuntimeException when `migrate` exits with a failure
     */
    private function runMigrations(): void
    {
        $exitCode = self::FAILURE;

        $this->components->task('Running migrations', function () use (&$exitCode): int {
            $exitCode = $this->callSilently('migrate', ['--force' => true]);

            return $exitCode === self::SUCCESS ? TaskResult::Success->value : TaskResult::Failure->value;
        });

        if ($exitCode !== self::SUCCESS) {
            throw new RuntimeException('`php artisan migrate` did not succeed; run it to see why.');
        }
    }
}
