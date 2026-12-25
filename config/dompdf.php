<?php

/*
|--------------------------------------------------------------------------
| PDF Documents
|--------------------------------------------------------------------------
|
| Options of `barryvdh/laravel-dompdf` (DES-0009 "PDF documents"). They
| replace the options of the package as a whole. Documents hold text that
| customers and staff typed, so a document can load nothing but the images
| embedded in it, and runs no script. The font folder is made by
| `App\Modules\Platform\Actions\RenderDocument` when it is missing.
|
*/

return [

    'show_warnings' => false,

    'public_path' => null,

    // The bundled DejaVu fonts have these characters.
    'convert_entities' => false,

    'options' => [
        'font_dir' => storage_path('framework/cache/dompdf'),
        'font_cache' => storage_path('framework/cache/dompdf'),
        'temp_dir' => sys_get_temp_dir(),
        'chroot' => resource_path('views/documents'),

        // dompdf needs every protocol listed. Web addresses are refused by
        // `enable_remote`, and files outside `chroot` by its own rule.
        'allowed_protocols' => [
            'data://' => ['rules' => []],
            'file://' => ['rules' => []],
            'http://' => ['rules' => []],
            'https://' => ['rules' => []],
        ],

        'enable_remote' => false,
        'enable_php' => false,
        'enable_javascript' => false,

        // Embeds only the characters used, so files stay small.
        'enable_font_subsetting' => true,

        'pdf_backend' => 'CPDF',
        'default_media_type' => 'print',
        'default_font' => 'DejaVu Sans',
        'dpi' => 96,
        'font_height_ratio' => 1.1,
    ],

];
