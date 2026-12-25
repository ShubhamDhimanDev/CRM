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

return [
    [
        'key' => 'billing.overdue_reminders',
        'name' => 'Overdue invoice reminders',
        'description' => 'Marks an unpaid invoice overdue the day after it was due, then reminds the customer and tells accounts after 3, 7 and 14 days.',
        'trigger' => 'billing.invoice_issued',
        'conditions' => [['condition' => 'billing.invoice_is_unpaid']],
        'steps' => $steps,
    ],
];
