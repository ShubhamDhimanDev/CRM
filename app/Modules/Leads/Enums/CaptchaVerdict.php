<?php

namespace App\Modules\Leads\Enums;

/**
 * What a captcha provider said about a visitor's token (#7).
 */
enum CaptchaVerdict
{
    case Passed;

    /**
     * The token is wrong, used or too old, or the visitor looks like a bot.
     */
    case Failed;

    /**
     * The provider could not say: it is unreachable or refuses the install's
     * own keys. It tells nothing about the visitor.
     */
    case Unknown;
}
