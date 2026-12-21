<?php

return [

    /*
    |--------------------------------------------------------------------------
    | Code version
    |--------------------------------------------------------------------------
    |
    | The version of this code base (ADR-0008), bumped in the release commit.
    | `crm:install` records it as the installed version; `crm:upgrade`
    | compares it with the installed version before changing anything.
    |
    */

    'version' => '1.0.0',

    'upgrade' => [

        /*
        |----------------------------------------------------------------------
        | Lowest version allowed to upgrade to this major
        |----------------------------------------------------------------------
        |
        | An upgrade that crosses a major refuses to start from an installed
        | version below this one (DES-0006 "crm:upgrade" step 2). Null for 1.x.
        |
        */

        'minimum_from' => null,

    ],

    /*
    |--------------------------------------------------------------------------
    | Default industry pack
    |--------------------------------------------------------------------------
    |
    | The pack `crm:install` applies when no `--pack` is given (DES-0006).
    |
    */

    'default_pack' => 'generic',

];
