<?php

/**
 * Pipelines with their stages (DES-0006 "First pack", DES-0007 "Pack
 * sections"): "Retail" and "Fleet / Business" with the same stages. Quote
 * Sent, Booked and Job Completed carry the stage purposes Quotes and
 * Scheduling move deals to, so both pipelines wait (pending) until those
 * modules exist (M2).
 */
$stages = [
    ['key' => 'new_lead', 'name' => 'New Lead', 'type' => 'open'],
    ['key' => 'contacted', 'name' => 'Contacted', 'type' => 'open'],
    ['key' => 'quote_sent', 'name' => 'Quote Sent', 'type' => 'open', 'purpose' => 'quotes.quote_sent'],
    ['key' => 'follow_up', 'name' => 'Follow-up / Negotiation', 'type' => 'open'],
    ['key' => 'booked', 'name' => 'Booked', 'type' => 'open', 'purpose' => 'scheduling.booked'],
    ['key' => 'job_completed', 'name' => 'Job Completed', 'type' => 'open', 'purpose' => 'scheduling.job_completed'],
    ['key' => 'won', 'name' => 'Won', 'type' => 'won'],
    ['key' => 'lost', 'name' => 'Lost', 'type' => 'lost'],
];

return [
    ['key' => 'retail', 'name' => 'Retail', 'stages' => $stages],
    ['key' => 'fleet', 'name' => 'Fleet / Business', 'stages' => $stages],
];
