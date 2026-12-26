<?php

/**
 * The automation rules of the generic pack, which also fit on-site service,
 * and those about booked jobs.
 */
return [
    ...require dirname(__DIR__).'/generic/automation.php',
    ...require __DIR__.'/booking_automation.php',
];
