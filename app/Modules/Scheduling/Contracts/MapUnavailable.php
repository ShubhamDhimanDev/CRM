<?php

namespace App\Modules\Scheduling\Contracts;

use RuntimeException;

/**
 * The map service gave no answer about an address; a later try may. The
 * message never holds the address.
 */
final class MapUnavailable extends RuntimeException {}
