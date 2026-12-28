<?php

namespace App\Modules\Payments\Contracts;

use RuntimeException;

/**
 * Thrown by `RefundsPayments` when no refund was made. The message is for the
 * person who asked for it, so it says what they can do and holds no secrets.
 */
final class RefundRefused extends RuntimeException {}
