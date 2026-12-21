<?php

/**
 * Settings defaults (DES-0006 "First pack"), one field per item, applied
 * only to fields never written. Platform's part: business days Monday to
 * Saturday. The other values (response escalation 15 minutes, daily agenda
 * 07:00, business hours 07:00-18:00, booking window 2 hours, invoice trigger
 * "deal won") are added with the settings groups of Leads, Scheduling and
 * Billing.
 */
return [
    ['key' => 'platform.regional.business_days', 'value' => [1, 2, 3, 4, 5, 6]],
];
