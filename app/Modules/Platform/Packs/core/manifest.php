<?php

/**
 * The implicit `core` pack (DES-0006 "Core defaults and packs shipped in
 * 1.0.0"): module defaults every install gets, whatever its industry pack.
 * Applied by `crm:install` and again by every `crm:upgrade`, before the
 * industry pack.
 *
 * Platform's own defaults (role templates, settings defaults) come from code,
 * so the core pack has no sections yet. Modules add theirs when they are
 * built: attribution channel rules (Leads), default numbering patterns
 * (Platform, M2) and notification types.
 */
return [
    'key' => 'core',
    'label' => 'Core defaults',
    'description' => 'Module defaults applied to every install.',
    'version' => '1.0.0',
    'core_majors' => [1],
    'sections' => [],
];
