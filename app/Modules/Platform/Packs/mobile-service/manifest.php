<?php

/**
 * The `mobile-service` industry pack (DES-0006 "First pack", REQ-0001
 * "Configurable defaults"): a business that sells products and fits them at
 * the customer's location. Industry data only: currency, tax, business
 * identifier, locale and timezone are install answers (P7).
 *
 * Platform seeds `roles`, `modules`, `settings`, `custom_fields` and
 * `saved_views`; the other sections are seeded by their modules: `pipelines`
 * and `lost_reasons` (Pipelines), `templates` (Communications) and
 * `automation` (Automation).
 */
return [
    'key' => 'mobile-service',
    'label' => 'Mobile service business',
    'description' => 'Sales and on-site service: vehicle details on deals, quotes, bookings for field technicians, invoices and payments.',
    'version' => '1.0.0',
    'core_majors' => [1],
    // The scoring rules in the settings name custom fields, so those come first.
    'sections' => ['roles', 'modules', 'pipelines', 'lost_reasons', 'custom_fields', 'settings', 'saved_views', 'templates', 'automation'],
];
