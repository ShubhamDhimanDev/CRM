<?php

namespace App\Modules\Integrations\Contracts;

use RuntimeException;

/**
 * Thrown by `WebhookHandler::process()` for an event there is nothing to do
 * about now, such as one of an account that is not connected. The call
 * becomes `ignored` instead of being tried again, and can be replayed. The
 * message is stored with it, so it never holds data of the event.
 */
final class WebhookIgnored extends RuntimeException {}
