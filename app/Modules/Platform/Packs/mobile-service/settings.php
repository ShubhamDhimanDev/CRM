<?php

/**
 * Settings defaults (DES-0006 "First pack"), one field per item, applied
 * only to fields never written. Platform's part: business days Monday to
 * Saturday. The response escalation (15 minutes), the daily agenda (07:00)
 * and the invoice trigger ("deal won") are the defaults of their groups, as
 * is the booking window of 2 hours. Jobs can be booked Monday to Saturday
 * from 07:00 to 18:00. The job sheet starts with a short checklist, and the
 * next service is due 6 months after a job (DES-0028).
 *
 * A lead scores by urgency and quantity too (DES-0021): today for a full set
 * is hot, wherever it came from.
 */
$hours = array_map(
    fn (int $weekday): array => ['weekday' => $weekday, 'is_open' => $weekday <= 6, 'open' => '07:00', 'close' => '18:00'],
    range(1, 7),
);

$answer = fn (string $field, string $value, int $points): array => ['kind' => 'field', 'field' => $field, 'values' => [$value], 'at_least' => null, 'points' => $points];
$quantity = fn (int $atLeast, int $points): array => ['kind' => 'field', 'field' => 'quantity', 'values' => [], 'at_least' => $atLeast, 'points' => $points];

return [
    ['key' => 'contacts.company_assets.singular', 'value' => 'Vehicle'],
    ['key' => 'contacts.company_assets.plural', 'value' => 'Vehicles'],
    ['key' => 'contacts.company_assets.identifier', 'value' => 'Registration'],
    ['key' => 'platform.regional.business_days', 'value' => [1, 2, 3, 4, 5, 6]],
    ['key' => 'scheduling.hours.days', 'value' => $hours],
    ['key' => 'scheduling.service_reminders.enabled', 'value' => true],
    ['key' => 'scheduling.service_reminders.vehicle_field', 'value' => 'vehicle_registration'],
    ['key' => 'leads.scoring.rules', 'value' => [
        $answer('urgency', 'today', 40),
        $answer('urgency', 'this_week', 20),
        $quantity(2, 10),
        $quantity(4, 10),
        ['kind' => 'channel', 'field' => null, 'values' => ['paid_search', 'referral'], 'at_least' => null, 'points' => 10],
        ['kind' => 'response', 'field' => null, 'values' => ['email', 'enquiry'], 'at_least' => null, 'points' => 20],
        ['kind' => 'response', 'field' => null, 'values' => ['call'], 'at_least' => null, 'points' => 10],
    ]],
    ['key' => 'scheduling.job_sheet.checklist', 'value' => [
        'Vehicle and parts checked against the job',
        'Work tested',
        'Wheel nuts tightened to the right torque',
        'Workplace left clean',
    ]],
];
