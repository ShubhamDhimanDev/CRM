<?php

return [

    /*
    |--------------------------------------------------------------------------
    | Redirect Domains
    |--------------------------------------------------------------------------
    |
    | Where the CRM may send a person back to after they allowed a connection:
    | Claude on the web, desktop and phone, and Claude Code on their own
    | computer. Separate several with a comma in MCP_REDIRECT_DOMAINS.
    |
    */

    'redirect_domains' => array_values(array_filter(array_map(trim(...), explode(',', (string) env(
        'MCP_REDIRECT_DOMAINS',
        'https://claude.ai,https://claude.com,http://localhost,http://127.0.0.1',
    ))))),

    'custom_schemes' => [],

    'authorization_server' => null,

    'clients' => [],

];
