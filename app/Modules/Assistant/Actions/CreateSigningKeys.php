<?php

namespace App\Modules\Assistant\Actions;

use Illuminate\Support\Facades\Cache;
use Laravel\Passport\Passport;
use RuntimeException;

/**
 * Creates the key pair that signs Claude's access tokens, in `storage/`,
 * when there is none. Keys given in `.env` (`PASSPORT_PRIVATE_KEY`,
 * `PASSPORT_PUBLIC_KEY`) are used instead.
 *
 * `php artisan passport:keys --force` replaces the keys, which disconnects
 * every Claude.
 */
class CreateSigningKeys
{
    private const int BITS = 4096;

    public function handle(): void
    {
        if (config('passport.private_key') || $this->exist()) {
            return;
        }

        Cache::lock('assistant.signing-keys', 60)->block(30, function (): void {
            if ($this->exist()) {
                return;
            }

            $key = openssl_pkey_new(['private_key_bits' => self::BITS, 'private_key_type' => OPENSSL_KEYTYPE_RSA]);
            $details = $key === false ? false : openssl_pkey_get_details($key);

            if ($key === false || $details === false || ! openssl_pkey_export($key, $privateKey)) {
                throw new RuntimeException('OpenSSL could not create the keys: '.openssl_error_string());
            }

            // The private key last: with it, the pair counts as complete.
            $this->write(Passport::keyPath('oauth-public.key'), $details['key']);
            $this->write(Passport::keyPath('oauth-private.key'), $privateKey);
        });
    }

    private function exist(): bool
    {
        return is_file(Passport::keyPath('oauth-private.key'));
    }

    /**
     * Through a new file that only its owner can read, so that the key is
     * never there half written or readable by others.
     */
    private function write(string $path, string $contents): void
    {
        $temporary = tempnam(dirname($path), 'key');

        if ($temporary === false || file_put_contents($temporary, $contents) === false || ! chmod($temporary, 0600) || ! rename($temporary, $path)) {
            throw new RuntimeException("The key [{$path}] could not be written.");
        }
    }
}
