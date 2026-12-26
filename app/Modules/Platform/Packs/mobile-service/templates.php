<?php

/**
 * The customer emails of the generic pack, which also fit on-site service,
 * and those about booked jobs.
 */
return [
    ...require dirname(__DIR__).'/generic/templates.php',
    ...require __DIR__.'/booking_templates.php',
];
