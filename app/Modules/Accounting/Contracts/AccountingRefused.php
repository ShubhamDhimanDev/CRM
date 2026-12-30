<?php

namespace App\Modules\Accounting\Contracts;

use RuntimeException;

/**
 * The accounting system or the settings do not allow it, and asking again
 * changes nothing until a person does something. The message is for staff.
 */
final class AccountingRefused extends RuntimeException {}
