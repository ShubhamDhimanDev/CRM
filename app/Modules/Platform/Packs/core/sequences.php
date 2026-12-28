<?php

/**
 * How documents are numbered (DES-0009 "Numbering"), unless a module's own
 * pack or an admin sets another pattern.
 *
 * @return list<array<string, mixed>>
 */
return [
    ['key' => 'quotes.quote', 'pattern' => 'Q-{SEQ:5}', 'reset_period' => 'never'],
    ['key' => 'billing.invoice', 'pattern' => 'INV-{SEQ:5}', 'reset_period' => 'never'],
    ['key' => 'billing.credit_note', 'pattern' => 'CN-{SEQ:5}', 'reset_period' => 'never'],
];
