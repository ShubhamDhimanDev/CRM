<?php

/**
 * Pipelines with their stages (DES-0006 "Core defaults and packs", DES-0007
 * "Pack sections"): one "Sales" pipeline for any business.
 */
return [
    [
        'key' => 'sales',
        'name' => 'Sales',
        'stages' => [
            ['key' => 'new', 'name' => 'New', 'type' => 'open'],
            ['key' => 'contacted', 'name' => 'Contacted', 'type' => 'open'],
            ['key' => 'proposal_sent', 'name' => 'Proposal sent', 'type' => 'open'],
            ['key' => 'negotiation', 'name' => 'Negotiation', 'type' => 'open'],
            ['key' => 'won', 'name' => 'Won', 'type' => 'won'],
            ['key' => 'lost', 'name' => 'Lost', 'type' => 'lost'],
        ],
    ],
];
