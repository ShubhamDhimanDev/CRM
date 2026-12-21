<?php

return [
    ['key' => 'tyre_size', 'entity' => 'testing.service_job', 'label' => 'Tyre dimensions', 'type' => 'text', 'group' => 'Vehicle', 'show_on_documents' => true],
    ['key' => 'rego', 'entity' => 'testing.vehicle', 'label' => 'Registration', 'type' => 'text'],
    ['key' => 'wheel_count', 'entity' => 'testing.service_job', 'label' => 'Wheels', 'type' => 'number', 'config' => ['decimals' => 0]],
];
