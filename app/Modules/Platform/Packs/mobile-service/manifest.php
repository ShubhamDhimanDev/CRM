<?php

/**
 * The `mobile-service` industry pack (DES-0006 "First pack", REQ-0001
 * "Configurable defaults"): a business that sells products and fits them at
 * the customer's location. Industry data only: currency, tax, business
 * identifier, locale and timezone are install answers (P7).
 *
 * Platform seeds `roles`, `modules`, `settings` and `custom_fields` from
 * M0. The other sections are seeded by their modules once built:
 * `saved_views` (with the deal list filters), `pipelines` and `lost_reasons`
 * (Pipelines, M1), `templates` (Communications, M2) and `automation`
 * (Automation with the trigger modules).
 */
return [
    'key' => 'mobile-service',
    'label' => 'Mobile service business',
    'description' => 'Sales and on-site service: vehicle details on deals, quotes, bookings for field technicians, invoices and payments.',
    'version' => '1.0.0',
    'core_majors' => [1],
    'sections' => ['roles', 'modules', 'settings', 'pipelines', 'lost_reasons', 'custom_fields', 'saved_views', 'templates', 'automation'],
];
