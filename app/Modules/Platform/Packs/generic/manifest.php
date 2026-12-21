<?php

/**
 * The `generic` industry pack (DES-0006): a starting point for any business.
 * Roles keep their template labels. The `pipelines` ("Sales": New,
 * Contacted, Proposal sent, Negotiation, Won, Lost) and `lost_reasons`
 * sections are added by Pipelines (M1); until then they are reported as
 * pending.
 */
return [
    'key' => 'generic',
    'label' => 'Any business',
    'description' => 'One sales pipeline, basic lost reasons, the default role labels and every module switched on.',
    'version' => '1.0.0',
    'core_majors' => [1],
    'sections' => ['roles', 'modules', 'settings', 'pipelines', 'lost_reasons'],
];
