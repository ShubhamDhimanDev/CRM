<?php

/**
 * The automation rules every install has, whatever its industry (DES-0008
 * "Rules seeded by packs"). An admin can switch each of them off.
 */
return [
    [
        'key' => 'leads.acknowledge_new_lead',
        'name' => 'Acknowledge new leads',
        'description' => 'Emails a customer who sends an enquiry online that you received it.',
        'trigger' => 'leads.lead_captured',
        'conditions' => [['condition' => 'leads.sent_by_customer']],
        'steps' => [
            ['key' => 'acknowledge', 'action' => 'communications.send_customer_message', 'params' => ['template' => 'lead_acknowledgement']],
        ],
    ],
    [
        'key' => 'leads.response_escalation',
        'name' => 'Escalate leads nobody contacted',
        'description' => 'Tells the managers when nobody contacted a new lead in time. The time is set under Lead response.',
        'trigger' => 'leads.lead_captured',
        'conditions' => [],
        'steps' => [
            [
                'key' => 'escalate',
                'action' => 'leads.escalate_response',
                'offset' => ['value' => ['setting' => 'leads.escalation.minutes'], 'unit' => 'minutes', 'direction' => 'after', 'anchor' => 'trigger'],
            ],
        ],
    ],
    [
        'key' => 'activities.daily_agenda',
        'name' => 'Daily agenda',
        'description' => 'Emails every user their tasks that are due today or overdue. The time is set under Daily agenda.',
        'trigger' => 'activities.daily_agenda',
        'conditions' => [],
        'steps' => [
            ['key' => 'send', 'action' => 'activities.send_daily_agendas'],
        ],
    ],
    [
        'key' => 'reporting.summary',
        'name' => 'Report email',
        'description' => 'Emails the figures of the last week or month. Off until it is switched on under Report email.',
        'trigger' => 'reporting.summary_due',
        'conditions' => [],
        'steps' => [
            ['key' => 'send', 'action' => 'reporting.send_summaries'],
        ],
    ],
];
