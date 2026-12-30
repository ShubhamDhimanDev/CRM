<?php

namespace App\Modules\Activities\Data;

use RuntimeException;

/**
 * The phone provider did not start a call. The text is shown to staff, so it
 * never holds the provider's own text.
 */
final class CallNotStarted extends RuntimeException {}
