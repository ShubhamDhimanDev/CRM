<?php

namespace App\Modules\Integrations\Contracts;

use RuntimeException;

/**
 * The sign-in worked, but its result cannot be used, for example because a
 * permission was not given. The message is shown to the administrator, so it
 * never holds a token or a reply of the provider.
 */
final class OAuthRefused extends RuntimeException {}
