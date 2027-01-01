<?php

/**
 * Every optional module switched on (DES-0006 "First pack"). A module that
 * is not built yet is seeded by the upgrade that ships it.
 */
return [
    ['key' => 'catalogue', 'enabled' => true],
    ['key' => 'quotes', 'enabled' => true],
    ['key' => 'billing', 'enabled' => true],
    ['key' => 'payments', 'enabled' => true],
    ['key' => 'scheduling', 'enabled' => true],
    ['key' => 'reporting', 'enabled' => true],
    ['key' => 'accounting', 'enabled' => true],
    ['key' => 'ai', 'enabled' => true],
];
