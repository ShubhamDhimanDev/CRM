<?php

namespace App\Modules\Communications\Data;

use RuntimeException;

/**
 * An email could not be handed to the mail server. The message is stored and
 * shown to staff, so it never holds the mail server's own text, which can
 * name the account.
 */
final class MessageNotDelivered extends RuntimeException {}
