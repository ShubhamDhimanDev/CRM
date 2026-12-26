<?php

/**
 * Shared list views (DES-0006 "First pack", DES-0005 "Saved views"), record
 * key `<list>:<key>`.
 */
return [
    [
        'key' => 'paid_social_not_contacted_today',
        'list' => 'pipelines.deals',
        'name' => 'Paid-social leads not contacted today',
        'filters' => [
            ['filter' => 'status', 'operator' => 'is_any_of', 'value' => ['open']],
            ['filter' => 'leads.channel', 'operator' => 'is_any_of', 'value' => ['paid_social']],
            ['filter' => 'created_at', 'operator' => 'today'],
            ['filter' => 'contacted', 'operator' => 'is_false'],
        ],
        'columns' => ['title', 'contact', 'stage', 'owner', 'leads.campaign', 'created_at'],
        // Whoever waits longest comes first.
        'sort' => ['column' => 'created_at', 'direction' => 'asc'],
    ],
];
