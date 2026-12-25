<?php

namespace App\Modules\Leads\Contracts;

use RuntimeException;

/**
 * An ad platform could not give its lead forms. The message is shown to the
 * administrator, so it never holds a token or a reply of the platform.
 */
final class AdPlatformFailed extends RuntimeException {}
