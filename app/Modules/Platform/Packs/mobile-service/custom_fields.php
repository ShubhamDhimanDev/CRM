<?php

/**
 * Custom field definitions (DES-0006 "First pack", DES-0005), record key
 * `<entity>:<key>`: deals of Pipelines and items of Catalogue.
 */
$vehicleText = fn (string $key, string $label): array => [
    'key' => $key,
    'entity' => 'pipelines.deal',
    'label' => $label,
    'type' => 'text',
    'group' => 'Vehicle',
    'show_on_documents' => true,
];

$itemText = fn (string $key, string $label): array => [
    'key' => $key,
    'entity' => 'catalogue.item',
    'label' => $label,
    'type' => 'text',
];

return [
    [...$vehicleText('vehicle_registration', 'Vehicle registration'), 'config' => ['searchable' => true]],
    $vehicleText('vehicle_make', 'Vehicle make'),
    $vehicleText('vehicle_model', 'Vehicle model'),
    $vehicleText('tyre_size', 'Tyre size'),
    [
        'key' => 'quantity',
        'entity' => 'pipelines.deal',
        'label' => 'Quantity',
        'type' => 'number',
        'config' => ['decimals' => 0],
        'group' => 'Vehicle',
    ],
    [
        'key' => 'urgency',
        'entity' => 'pipelines.deal',
        'label' => 'Urgency',
        'type' => 'select',
        'options' => [
            ['value' => 'today', 'label' => 'Today'],
            ['value' => 'this_week', 'label' => 'This week'],
            ['value' => 'flexible', 'label' => 'Flexible'],
        ],
        'group' => 'Vehicle',
    ],
    $itemText('brand', 'Brand'),
    $itemText('model', 'Model'),
    [...$itemText('tyre_size', 'Tyre size'), 'config' => ['searchable' => true]],
    $itemText('load_rating', 'Load rating'),
    $itemText('speed_rating', 'Speed rating'),
];
