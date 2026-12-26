<?php

/**
 * The automation rules of the generic pack, which also fit on-site service
 * (DES-0008 "Rules seeded by packs"). After an outage a customer gets only
 * the latest reminder that is due, and accounts only the latest alert.
 */
$afterDueDate = fn (int $days, ?string $at = null): array => [
    'value' => $days,
    'unit' => 'days',
    'direction' => 'after',
    'anchor' => 'invoice.due_on',
    'at' => $at,
];

$steps = [
    ['key' => 'mark_overdue', 'action' => 'billing.mark_overdue', 'offset' => $afterDueDate(1)],
];

foreach ([3, 7, 14] as $days) {
    $steps[] = [
        'key' => "remind_customer_day_{$days}",
        'action' => 'communications.send_customer_message',
        'params' => ['template' => 'invoice_overdue'],
        'offset' => $afterDueDate($days, '09:00'),
        'latest_only' => true,
    ];
    $steps[] = [
        'key' => "alert_accounts_day_{$days}",
        'action' => 'billing.alert_accounts_overdue',
        'offset' => $afterDueDate($days, '09:00'),
        'latest_only' => true,
    ];
}

$followUps = [];

foreach ([1, 3, 7] as $days) {
    $followUps[] = [
        'key' => "call_day_{$days}",
        'action' => 'activities.create_task',
        'params' => ['title' => 'Call about the quote', 'type' => 'call', 'due_days' => 0],
        'offset' => ['value' => $days, 'unit' => 'days', 'direction' => 'after', 'anchor' => 'trigger', 'at' => '09:00', 'business_days' => true],
        'latest_only' => true,
    ];
}

return [
    [
        'key' => 'quotes.follow_up_tasks',
        'name' => 'Follow up sent quotes',
        'description' => 'Gives the person responsible for the deal a call to make 1, 3 and 7 business days after a quote was sent, until it is answered.',
        'trigger' => 'quotes.quote_sent',
        'conditions' => [['condition' => 'quotes.quote_is_open'], ['condition' => 'pipelines.deal_is_open']],
        'steps' => $followUps,
    ],
    [
        'key' => 'billing.overdue_reminders',
        'name' => 'Overdue invoice reminders',
        'description' => 'Marks an unpaid invoice overdue the day after it was due, then reminds the customer and tells accounts after 3, 7 and 14 days.',
        'trigger' => 'billing.invoice_issued',
        'conditions' => [['condition' => 'billing.invoice_is_unpaid']],
        'steps' => $steps,
    ],
];
