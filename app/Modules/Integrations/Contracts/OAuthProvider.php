<?php

namespace App\Modules\Integrations\Contracts;

use App\Modules\Integrations\Data\ConnectedAccount;
use App\Modules\Integrations\Data\Credentials;
use App\Modules\Integrations\Data\ProviderAccount;
use App\Modules\Integrations\Models\IntegrationApp;
use App\Modules\Integrations\Models\IntegrationConnection;
use SensitiveParameter;

/**
 * How an administrator connects a provider by signing in there (DES-0004
 * "OAuth flow"). Named by `ProviderDefinition::$oauth`. The flow around it
 * checks who is asking and the `state`, keeps the tokens of the sign-in in
 * the session until an account is chosen, and stores the connection.
 *
 * Everything runs while the administrator waits, so calls use
 * `CallProvider` with `userIsWaiting`.
 */
interface OAuthProvider
{
    /**
     * The provider's page to send the administrator to.
     */
    public function signInUrl(IntegrationApp $app, string $redirectUri, string $state): string;

    /**
     * The tokens for the code the provider sent back.
     *
     * @throws IntegrationRequestFailed
     * @throws OAuthRefused when a permission the CRM needs is missing
     */
    public function exchangeCode(IntegrationApp $app, string $redirectUri, #[SensitiveParameter] string $code): Credentials;

    /**
     * What the person who signed in can connect.
     *
     * @param  Credentials  $grant  What `exchangeCode()` returned
     * @return list<ProviderAccount>
     *
     * @throws IntegrationRequestFailed
     * @throws OAuthRefused when the tokens of the sign-in are missing
     */
    public function accounts(IntegrationApp $app, #[SensitiveParameter] Credentials $grant): array;

    /**
     * Gets the account ready: its own token and, for a provider that sends
     * webhooks, the subscription. Doing it twice must do no harm.
     *
     * @param  Credentials  $grant  What `exchangeCode()` returned
     *
     * @throws IntegrationRequestFailed
     * @throws OAuthRefused when the account cannot be connected
     */
    public function connect(IntegrationApp $app, #[SensitiveParameter] Credentials $grant, string $accountId): ConnectedAccount;

    /**
     * Undoes `connect()` at the provider, before the tokens are deleted.
     *
     * @throws IntegrationRequestFailed
     */
    public function disconnect(IntegrationApp $app, IntegrationConnection $connection): void;
}
