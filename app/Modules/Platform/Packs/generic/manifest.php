<?php

/**
 * The `generic` industry pack (DES-0006): a starting point for any business.
 * Roles keep their template labels. Pipelines seeds `pipelines` ("Sales":
 * New, Contacted, Proposal sent, Negotiation, Won, Lost) and `lost_reasons`;
 * Communications seeds `templates`, the texts of the customer emails;
 * Automation seeds `automation`, the rules.
 */
return [
    'key' => 'generic',
    'label' => 'Any business',
    'description' => 'One sales pipeline, basic lost reasons, the default role labels and every module switched on.',
    'version' => '1.0.0',
    'core_majors' => [1],
    'sections' => ['roles', 'modules', 'settings', 'pipelines', 'lost_reasons', 'templates', 'automation'],
];
