<?php

/**
 * Lead sources every install has (DES-0007 "Pack sections", K18). `manual`
 * and `import` are always on; the website form stays off until an admin maps
 * its fields.
 */
return [
    ['key' => 'manual', 'name' => 'Manual entry', 'type' => 'manual', 'is_active' => true],
    ['key' => 'import', 'name' => 'Import', 'type' => 'import', 'is_active' => true],
    ['key' => 'website', 'name' => 'Website', 'type' => 'form', 'is_active' => false],
];
