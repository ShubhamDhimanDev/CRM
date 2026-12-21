<?php

namespace App\Modules\Notifications\Console\Commands;

use App\Modules\Notifications\Models\PushSubscription;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\File;
use Minishlink\WebPush\VAPID;
use RuntimeException;
use Throwable;

/**
 * Creates this install's push keys (VAPID) and writes them to `.env`
 * (DES-0008 "Staff notifications"). Without them push stays off.
 *
 * Browsers tie a device to the keys it was subscribed with, so `--force`
 * also removes every device. The private key is never printed.
 */
#[Signature('notifications:vapid
    {--force : Replace existing keys; every device must turn push on again}')]
#[Description('Create the keys for push notifications and write them to .env')]
class GenerateVapidKeysCommand extends Command
{
    private const string PUBLIC_KEY = 'VAPID_PUBLIC_KEY';

    private const string PRIVATE_KEY = 'VAPID_PRIVATE_KEY';

    public function handle(): int
    {
        $path = $this->laravel->environmentFilePath();

        if (! File::exists($path) || ! File::isWritable($path)) {
            $this->components->error("The file {$path} does not exist or cannot be written.");

            return self::FAILURE;
        }

        $contents = File::get($path);
        $hasKeys = $this->hasKeys($contents);

        if ($hasKeys && ! $this->option('force')) {
            $this->components->warn('This install already has push keys; nothing was changed. Use --force to replace them.');

            return self::SUCCESS;
        }

        if ($hasKeys && $this->input->isInteractive() && ! $this->components->confirm('Every device stops getting push notifications until its user turns them on again. Replace the keys?')) {
            return self::FAILURE;
        }

        try {
            /** @var array{publicKey: string, privateKey: string} $keys */
            $keys = VAPID::createVapidKeys();
        } catch (Throwable) {
            $this->components->error('PHP could not create the keys. On Windows, set the environment variable OPENSSL_CONF to the openssl.cnf file that comes with PHP (extras\ssl\openssl.cnf) and try again.');

            return self::FAILURE;
        }

        $contents = $this->withValue($contents, self::PUBLIC_KEY, $keys['publicKey']);
        $contents = $this->withValue($contents, self::PRIVATE_KEY, $keys['privateKey']);

        if (File::put($path, $contents, true) === false) {
            $this->components->error("The keys could not be written to {$path}.");

            return self::FAILURE;
        }

        if ($hasKeys) {
            PushSubscription::query()->delete();
        }

        $this->components->info('The push keys are in .env. Run `php artisan config:cache` where the configuration is cached, and restart the queue workers.');

        return self::SUCCESS;
    }

    private function hasKeys(string $contents): bool
    {
        return preg_match('/^(?:'.self::PUBLIC_KEY.'|'.self::PRIVATE_KEY.')[ \t]*=[ \t]*["\']?[A-Za-z0-9_-]/m', $contents) === 1;
    }

    /**
     * The file with the value set: on its own line when it has one, else at
     * the end.
     */
    private function withValue(string $contents, string $name, string $value): string
    {
        $replaced = preg_replace("/^{$name}[ \t]*=[^\r\n]*/m", "{$name}={$value}", $contents, count: $count);

        if ($replaced === null) {
            throw new RuntimeException('The .env file could not be read.');
        }

        return $count > 0 ? $replaced : rtrim($contents).PHP_EOL."{$name}={$value}".PHP_EOL;
    }
}
