<?php

/**
 * The customer emails every install has (DES-0008 "Templates and merge
 * fields"), Markdown with merge tags, and the SMS that go with them once
 * an SMS service is connected. An admin changes them in the app.
 */
return [
    [
        'key' => 'lead_acknowledgement',
        'channel' => 'email',
        'name' => 'Enquiry received',
        'subject' => 'We received your enquiry',
        'body' => <<<'MARKDOWN'
            Hi {{ contact.first_name | "there" }},

            Thank you for contacting {{ brand.name }}. We received your enquiry and will get back to you as soon as we can.

            If you would like to add something, just reply to this email.

            Kind regards,
            {{ brand.name }}
            MARKDOWN,
    ],
    // Also answers a missed call (DES-0034).
    [
        'key' => 'lead_acknowledgement',
        'channel' => 'sms',
        'name' => 'Enquiry received',
        'body' => 'Hi {{ contact.first_name | "there" }}, thank you for contacting {{ brand.name }}. We will get back to you as soon as we can.',
    ],
];
