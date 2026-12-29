<?php

/**
 * The automation rules about booked jobs (DES-0010 "Reminders", #31). A
 * reminder whose time was over when the job was booked is not sent, and a
 * moved job gets its reminders for the new time only.
 */
$stillBooked = ['condition' => 'scheduling.booking_is_scheduled'];
$reachable = ['condition' => 'communications.contact_reachable'];
$message = fn (string $step, string $template): array => [
    'key' => $step,
    'action' => 'communications.send_customer_message',
    'params' => ['template' => $template],
];
$beforeStart = fn (int $hours): array => [
    'value' => $hours,
    'unit' => 'hours',
    'direction' => 'before',
    'anchor' => 'booking.starts_at',
];

return [
    [
        'key' => 'scheduling.booking_confirmation',
        'name' => 'Confirm booked jobs',
        'description' => 'Emails the customer the day and time as soon as a job is booked.',
        'trigger' => 'scheduling.booking_created',
        'conditions' => [$stillBooked, $reachable],
        'steps' => [$message('confirm', 'booking_confirmation')],
    ],
    [
        'key' => 'scheduling.booking_reminders',
        'name' => 'Remind customers of booked jobs',
        'description' => 'Emails the customer 24 hours and 2 hours before the job.',
        'trigger' => 'scheduling.booking_created',
        'conditions' => [$stillBooked, $reachable],
        'steps' => [
            [...$message('remind_24h', 'booking_reminder_24h'), 'offset' => $beforeStart(24)],
            [...$message('remind_2h', 'booking_reminder_2h'), 'offset' => $beforeStart(2)],
        ],
    ],
    [
        'key' => 'scheduling.booking_rescheduled_notice',
        'name' => 'Tell customers about a moved job',
        'description' => 'Emails the customer the new day and time when a job is moved.',
        'trigger' => 'scheduling.booking_rescheduled',
        'conditions' => [$stillBooked, $reachable],
        'steps' => [$message('tell_customer', 'booking_rescheduled')],
    ],
    [
        'key' => 'scheduling.booking_cancelled_notice',
        'name' => 'Tell customers about a cancelled job',
        'description' => 'Emails the customer when a job that was still to come is cancelled.',
        'trigger' => 'scheduling.booking_cancelled',
        'conditions' => [$reachable],
        'steps' => [$message('tell_customer', 'booking_cancelled')],
    ],
    [
        'key' => 'scheduling.technician_on_the_way_notice',
        'name' => 'Tell customers the technician is on the way',
        'description' => 'Emails the customer the expected arrival when the technician presses "On my way" on the job.',
        'trigger' => 'scheduling.technician_on_the_way',
        'conditions' => [$stillBooked, $reachable],
        'steps' => [$message('tell_customer', 'technician_on_the_way')],
    ],
    [
        'key' => 'scheduling.review_request',
        'name' => 'Ask for a review',
        'description' => 'Emails the customer a link to your review page the morning after a job is done. Starts once the link is set under Reviews and tracking.',
        'trigger' => 'scheduling.job_completed',
        'conditions' => [
            $reachable,
            ['condition' => 'communications.marketing_allowed'],
            ['condition' => 'communications.review_can_be_asked'],
        ],
        'steps' => [[
            ...$message('ask_review', 'review_request'),
            'offset' => ['value' => 1, 'unit' => 'days', 'direction' => 'after', 'anchor' => 'trigger', 'at' => '10:00'],
        ]],
    ],
    [
        'key' => 'scheduling.service_reminders',
        'name' => 'Remind customers of the next service',
        'description' => 'Emails customers before the next service of their vehicle, unless a job is booked. The days are set under Service reminders.',
        'trigger' => 'scheduling.services_due',
        'conditions' => [],
        'steps' => [['key' => 'send_reminders', 'action' => 'scheduling.send_service_reminders']],
    ],
    [
        'key' => 'scheduling.service_calls',
        'name' => 'Call customers about an overdue service',
        'description' => 'Gives a colleague a task to call when the service was due and no job is booked. The days are set under Service reminders.',
        'trigger' => 'scheduling.services_due',
        'conditions' => [],
        'steps' => [['key' => 'plan_calls', 'action' => 'scheduling.plan_service_calls']],
    ],
    [
        'key' => 'scheduling.technician_next_day_jobs',
        'name' => 'Send technicians their jobs',
        'description' => 'Sends every technician the list of their jobs on the evening before.',
        'trigger' => 'scheduling.next_day_jobs',
        'conditions' => [],
        'steps' => [['key' => 'send_lists', 'action' => 'scheduling.send_next_day_jobs']],
    ],
];
