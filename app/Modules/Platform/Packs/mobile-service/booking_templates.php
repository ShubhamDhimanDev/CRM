<?php

/**
 * The customer emails about booked jobs (DES-0010 "Reminders"), Markdown with
 * merge tags, and the SMS that go with them once an SMS service is connected
 * (DES-0034). The packs whose businesses book jobs use them.
 */
return [
    [
        'key' => 'booking_confirmation',
        'channel' => 'email',
        'name' => 'Job booked',
        'subject' => 'Your booking with {{ brand.name }} on {{ booking.date }}',
        'body' => <<<'MARKDOWN'
            Hi {{ contact.first_name | "there" }},

            Your booking is confirmed.

            Day: **{{ booking.date }}**
            Time: **{{ booking.window }}**
            Address: {{ booking.address | "to be confirmed" }}

            {{ booking.technician_first_name }} will arrive within this time. If the day or time does not suit you, just reply to this email.

            Kind regards,
            {{ brand.name }}
            MARKDOWN,
    ],
    [
        'key' => 'booking_reminder_24h',
        'channel' => 'email',
        'name' => 'Job reminder, one day before',
        'subject' => 'Reminder: your booking on {{ booking.date }}',
        'body' => <<<'MARKDOWN'
            Hi {{ contact.first_name | "there" }},

            This is a reminder of your booking with {{ brand.name }}.

            Day: **{{ booking.date }}**
            Time: **{{ booking.window }}**
            Address: {{ booking.address | "to be confirmed" }}

            If something came up, please reply to this email as soon as you can.

            Kind regards,
            {{ brand.name }}
            MARKDOWN,
    ],
    [
        'key' => 'booking_reminder_2h',
        'channel' => 'email',
        'name' => 'Job reminder, two hours before',
        'subject' => 'We will be with you today, {{ booking.window }}',
        'body' => <<<'MARKDOWN'
            Hi {{ contact.first_name | "there" }},

            {{ booking.technician_first_name }} from {{ brand.name }} will be with you today between **{{ booking.window }}**.

            Address: {{ booking.address | "to be confirmed" }}

            See you soon,
            {{ brand.name }}
            MARKDOWN,
    ],
    [
        'key' => 'booking_rescheduled',
        'channel' => 'email',
        'name' => 'Job moved',
        'subject' => 'Your booking was moved to {{ booking.date }}',
        'body' => <<<'MARKDOWN'
            Hi {{ contact.first_name | "there" }},

            Your booking has a new time.

            Day: **{{ booking.date }}**
            Time: **{{ booking.window }}**
            Address: {{ booking.address | "to be confirmed" }}

            If the new time does not suit you, just reply to this email.

            Kind regards,
            {{ brand.name }}
            MARKDOWN,
    ],
    [
        'key' => 'booking_cancelled',
        'channel' => 'email',
        'name' => 'Job cancelled',
        'subject' => 'Your booking on {{ booking.date }} was cancelled',
        'body' => <<<'MARKDOWN'
            Hi {{ contact.first_name | "there" }},

            Your booking on {{ booking.date }}, {{ booking.window }}, was cancelled.

            If you would like another time, or did not expect this, just reply to this email.

            Kind regards,
            {{ brand.name }}
            MARKDOWN,
    ],
    [
        'key' => 'technician_on_the_way',
        'channel' => 'email',
        'name' => 'Technician on the way',
        'subject' => '{{ booking.technician_first_name }} from {{ brand.name }} is on the way',
        'body' => <<<'MARKDOWN'
            Hi {{ contact.first_name | "there" }},

            {{ booking.technician_first_name }} from {{ brand.name }} is on the way to you.

            Expected arrival: **{{ booking.arrival_time | "soon" }}**
            Address: {{ booking.address | "as agreed" }}

            Traffic can change the time a little.

            See you soon,
            {{ brand.name }}
            MARKDOWN,
    ],
    [
        'key' => 'review_request',
        'channel' => 'email',
        'name' => 'Review request',
        'subject' => 'How was our visit?',
        'body' => <<<'MARKDOWN'
            Hi {{ contact.first_name | "there" }},

            Thank you for choosing {{ brand.name }}. We hope everything went well with our visit on {{ booking.date }}.

            Would you take a minute to tell others about it? It helps us a lot.

            [Write a review]({{ brand.review_url }})

            If something was not right, just reply to this email and we will sort it out.

            Kind regards,
            {{ brand.name }}
            MARKDOWN,
    ],
    [
        'key' => 'service_reminder',
        'channel' => 'email',
        'name' => 'Service reminder',
        'subject' => 'Time for your next service',
        'body' => <<<'MARKDOWN'
            Hi {{ contact.first_name | "there" }},

            The next service is coming up for: **{{ service.vehicles | "your vehicle" }}**

            It is due around {{ service.due_date }}. Just reply to this email and we will find a day that suits you.

            If it is done already, or you no longer have the vehicle, let us know and we will not remind you again.

            Kind regards,
            {{ brand.name }}
            MARKDOWN,
    ],
    [
        'key' => 'booking_confirmation',
        'channel' => 'sms',
        'name' => 'Job booked',
        'body' => '{{ brand.name }}: your booking is confirmed for {{ booking.date }}, {{ booking.window }}. We will come to {{ booking.address | "your address" }}.',
    ],
    [
        'key' => 'booking_reminder_24h',
        'channel' => 'sms',
        'name' => 'Job reminder, one day before',
        'body' => '{{ brand.name }}: a reminder of your booking on {{ booking.date }}, {{ booking.window }}.',
    ],
    [
        'key' => 'booking_reminder_2h',
        'channel' => 'sms',
        'name' => 'Job reminder, two hours before',
        'body' => '{{ brand.name }}: {{ booking.technician_first_name }} will be with you today between {{ booking.window }}.',
    ],
    [
        'key' => 'booking_rescheduled',
        'channel' => 'sms',
        'name' => 'Job moved',
        'body' => '{{ brand.name }}: your booking was moved to {{ booking.date }}, {{ booking.window }}.',
    ],
    [
        'key' => 'booking_cancelled',
        'channel' => 'sms',
        'name' => 'Job cancelled',
        'body' => '{{ brand.name }}: your booking on {{ booking.date }}, {{ booking.window }}, was cancelled.',
    ],
    [
        'key' => 'technician_on_the_way',
        'channel' => 'sms',
        'name' => 'Technician on the way',
        'body' => '{{ brand.name }}: {{ booking.technician_first_name }} is on the way to you. Expected arrival: {{ booking.arrival_time | "soon" }}.',
    ],
];
