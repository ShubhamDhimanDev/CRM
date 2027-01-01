<?php

namespace App\Modules\Payments\Contracts;

use RuntimeException;

/**
 * Thrown by a `CardReaderGateway` that surely did not do what it was asked.
 * The message is for the person at the reader, so it says what they can do.
 */
final class ReaderPaymentRefused extends RuntimeException {}
