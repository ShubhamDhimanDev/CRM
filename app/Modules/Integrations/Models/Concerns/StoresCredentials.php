<?php

namespace App\Modules\Integrations\Models\Concerns;

use App\Modules\Integrations\Data\Credentials;
use Illuminate\Contracts\Encryption\DecryptException;
use SensitiveParameter;

/**
 * The encrypted `credentials` column of a model (DES-0004 "Secrets
 * handling"): cast it `encrypted:array`, hide it and leave it out of the
 * fillable attributes.
 *
 * Secrets that can no longer be decrypted (the app key changed) count as
 * missing: `hasUnreadableCredentials()` tells that apart from none stored.
 */
trait StoresCredentials
{
    /**
     * The stored secrets; empty when there are none and when they cannot be
     * read.
     */
    public function secrets(): Credentials
    {
        try {
            return new Credentials($this->credentials ?? []);
        } catch (DecryptException) {
            return new Credentials;
        }
    }

    /**
     * Whether secrets are stored that cannot be decrypted, because `APP_KEY`
     * changed without `APP_PREVIOUS_KEYS` or the database came from an
     * install with another key. They have to be entered again.
     */
    public function hasUnreadableCredentials(): bool
    {
        try {
            return $this->credentials === null && $this->getAttributeFromArray('credentials') !== null;
        } catch (DecryptException) {
            return true;
        }
    }

    /**
     * Whether the settings hold these values. The order of the keys does not
     * count: MySQL returns JSON keys in its own order.
     *
     * @param  array<string, string>  $settings
     */
    public function hasSettings(array $settings): bool
    {
        $current = $this->settings ?? [];
        ksort($current);
        ksort($settings);

        return $current === $settings;
    }

    /**
     * Replaces the stored secrets; an empty set stores null.
     */
    public function setCredentials(#[SensitiveParameter] Credentials $credentials): void
    {
        $this->credentials = $credentials->isEmpty() ? null : $credentials->reveal();
    }

    /**
     * Compares `credentials` by its encrypted text: Eloquent would decrypt
     * the old value, which fails when it can no longer be read.
     *
     * @param  string  $key
     */
    public function originalIsEquivalent($key): bool
    {
        if ($key === 'credentials' && array_key_exists($key, $this->original)) {
            return $this->getAttributeFromArray($key) === $this->original[$key];
        }

        return parent::originalIsEquivalent($key);
    }
}
