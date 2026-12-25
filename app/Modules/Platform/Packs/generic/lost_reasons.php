<?php

/**
 * Why deals are lost (DES-0006 "Core defaults and packs", DES-0007 "Pack
 * sections"): reasons that fit any business.
 */
return [
    ['key' => 'price_too_high', 'label' => 'Price too high'],
    ['key' => 'competitor', 'label' => 'Went with a competitor'],
    ['key' => 'no_response', 'label' => 'No response'],
    ['key' => 'changed_mind', 'label' => 'Customer changed mind'],
    ['key' => 'spam', 'label' => 'Spam / not a lead'],
    ['key' => 'other', 'label' => 'Other', 'requires_note' => true],
];
