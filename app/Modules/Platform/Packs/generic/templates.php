<?php

/**
 * The first texts of the customer emails (DES-0008 "Templates and merge
 * fields"), Markdown with merge tags. An admin changes them in the app; a
 * later upgrade never overwrites a text that is there.
 */
return [
    [
        'key' => 'quote_sent',
        'channel' => 'email',
        'name' => 'Quote sent',
        'subject' => 'Your quote {{ quote.number }} from {{ brand.name }}',
        'body' => <<<'MARKDOWN'
            Hi {{ contact.first_name | "there" }},

            Thank you for your enquiry. Your quote **{{ quote.number }}** for **{{ quote.total }}** is attached.

            [View and accept your quote]({{ quote.accept_url }})

            The quote is valid until {{ quote.valid_until }}. If you have any questions, just reply to this email.

            Kind regards,
            {{ deal.owner_name | "Your team" }}
            {{ brand.name }}
            MARKDOWN,
    ],
    [
        'key' => 'invoice_sent',
        'channel' => 'email',
        'name' => 'Invoice sent',
        'subject' => 'Invoice {{ invoice.number }} from {{ brand.name }}',
        'body' => <<<'MARKDOWN'
            Hi {{ contact.first_name | "there" }},

            Your invoice **{{ invoice.number }}** for **{{ invoice.total }}** is attached. It is due on {{ invoice.due_date }}.

            [View your invoice]({{ invoice.view_url }})

            If you have any questions, just reply to this email.

            Kind regards,
            {{ brand.name }}
            MARKDOWN,
    ],
    [
        'key' => 'payment_receipt',
        'channel' => 'email',
        'name' => 'Payment receipt',
        'subject' => 'We received your payment for invoice {{ invoice.number }}',
        'body' => <<<'MARKDOWN'
            Hi {{ contact.first_name | "there" }},

            Thank you, we received your payment of **{{ payment.amount }}** on {{ payment.date }}.

            Invoice: {{ invoice.number }}
            Payment method: {{ payment.method }}
            Still to pay: {{ invoice.balance_due }}

            [View your invoice]({{ invoice.view_url }})

            Kind regards,
            {{ brand.name }}
            MARKDOWN,
    ],
    [
        'key' => 'invoice_overdue',
        'channel' => 'email',
        'name' => 'Invoice overdue',
        'subject' => 'Reminder: invoice {{ invoice.number }} is overdue',
        'body' => <<<'MARKDOWN'
            Hi {{ contact.first_name | "there" }},

            Our records show that invoice **{{ invoice.number }}** was due on {{ invoice.due_date }}. **{{ invoice.balance_due }}** is still to be paid.

            [View your invoice]({{ invoice.view_url }})

            If you have already paid, please ignore this email. If something is not right, just reply and we will help.

            Kind regards,
            {{ brand.name }}
            MARKDOWN,
    ],
    [
        'key' => 'credit_note_sent',
        'channel' => 'email',
        'name' => 'Credit note sent',
        'subject' => '{{ credit_note.title }} {{ credit_note.number }} for invoice {{ invoice.number }}',
        'body' => <<<'MARKDOWN'
            Hi {{ contact.first_name | "there" }},

            We credited **{{ credit_note.total }}** on invoice {{ invoice.number }}. The document is attached.

            Reason: {{ credit_note.reason }}

            [View your invoice]({{ invoice.view_url }})

            If you have any questions, just reply to this email.

            Kind regards,
            {{ brand.name }}
            MARKDOWN,
    ],
    [
        'key' => 'win_back',
        'channel' => 'email',
        'name' => 'Win back a lost deal',
        'subject' => 'Can we still help you?',
        'body' => <<<'MARKDOWN'
            Hi {{ contact.first_name | "there" }},

            A while ago you asked us about {{ deal.title }}, and it did not work out then.

            If you still need it, or something new came up, we would be glad to take another look. Just reply to this email and we will get back to you.

            Kind regards,
            {{ deal.owner_name | "Your team" }}
            {{ brand.name }}
            MARKDOWN,
    ],
];
