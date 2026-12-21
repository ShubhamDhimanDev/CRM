<?php

namespace App\Modules\Integrations\Enums;

/**
 * How an administrator connects a provider (DES-0004 "Contracts and adapters").
 */
enum AuthType: string
{
    /**
     * Through the provider's consent screen (authorisation code flow).
     */
    case OAuth = 'oauth';

    /**
     * By entering keys in the connect form.
     */
    case ApiKey = 'api_key';

    /**
     * Nothing secret to enter; only settings.
     */
    case None = 'none';
}
