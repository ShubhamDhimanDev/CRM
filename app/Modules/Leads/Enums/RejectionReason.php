<?php

namespace App\Modules\Leads\Enums;

/**
 * Why a form post or an ad platform's lead was refused, stored in `lead_submissions.rejection`
 * (DES-0007 "Lead capture"). A failed submission has a message there instead.
 */
enum RejectionReason: string
{
    case Honeypot = 'honeypot';
    case CaptchaMissing = 'captcha_missing';
    case CaptchaFailed = 'captcha_failed';
    case WebsiteNotAllowed = 'website_not_allowed';
    case NoContactDetails = 'no_contact_details';
    case SourceInactive = 'source_inactive';

    /**
     * Whether it counts as spam, rather than as a post that cannot be used.
     */
    public function status(): SubmissionStatus
    {
        return match ($this) {
            self::Honeypot, self::CaptchaMissing, self::CaptchaFailed => SubmissionStatus::RejectedSpam,
            self::WebsiteNotAllowed, self::NoContactDetails, self::SourceInactive => SubmissionStatus::RejectedInvalid,
        };
    }

    /**
     * The reason for administrators, in the inbound log.
     */
    public function label(): string
    {
        return match ($this) {
            self::Honeypot => 'Filled in the hidden field',
            self::CaptchaMissing => 'No captcha',
            self::CaptchaFailed => 'Captcha not passed',
            self::WebsiteNotAllowed => 'Sent from a website that is not allowed',
            self::NoContactDetails => 'No name, email or phone number',
            self::SourceInactive => 'The source was switched off',
        };
    }
}
