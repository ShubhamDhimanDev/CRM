<?php

/**
 * The implicit `core` pack (DES-0006 "Core defaults and packs shipped in
 * 1.0.0"): module defaults every install gets, whatever its industry pack.
 * Applied by `crm:install` and again by every `crm:upgrade`, before the
 * industry pack.
 *
 * Platform's own defaults (role templates, settings defaults) come from code,
 * so the sections are the modules' own: `lead_sources` and `channel_rules`
 * (Leads), and `sequences`, how documents are numbered. Notification types
 * come later with their modules.
 */
return [
    'key' => 'core',
    'label' => 'Core defaults',
    'description' => 'Module defaults applied to every install.',
    'version' => '1.0.0',
    'core_majors' => [1],
    'sections' => ['lead_sources', 'channel_rules', 'sequences'],
];
