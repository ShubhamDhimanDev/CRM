<?php

/**
 * Settings defaults (DES-0006 "First pack"), one field per item, applied
 * only to fields never written. Platform's part: business days Monday to
 * Saturday. The response escalation (15 minutes), the daily agenda (07:00)
 * and the invoice trigger ("deal won") are the defaults of their groups, as
 * is the booking window of 2 hours. Jobs can be booked Monday to Saturday
 * from 07:00 to 18:00. The job sheet starts with a short checklist.
 */
$hours = array_map(
    fn (int $weekday): array => ['weekday' => $weekday, 'is_open' => $weekday <= 6, 'open' => '07:00', 'close' => '18:00'],
    range(1, 7),
);

return [
    ['key' => 'platform.regional.business_days', 'value' => [1, 2, 3, 4, 5, 6]],
    ['key' => 'scheduling.hours.days', 'value' => $hours],
    ['key' => 'scheduling.job_sheet.checklist', 'value' => [
        'Vehicle and parts checked against the job',
        'Work tested',
        'Wheel nuts tightened to the right torque',
        'Workplace left clean',
    ]],
];
