<?php

return [
    /**
     * The base URL of your Chatwoot instance.
     * Example: https://app.chatwoot.com
     */
    'base_url' => env('CHATWOOT_BASE_URL', 'https://app.chatwoot.com'),

    /**
     * The API access token for Chatwoot.
     * This can be found in your Chatwoot profile settings.
     */
    'api_token' => env('CHATWOOT_API_TOKEN'),

    /**
     * The only Chatwoot account id reachable through the bridge. Requests to any other
     * accounts/{id} path (or with this unset) are rejected with 403.
     */
    'account_id' => env('CHATWOOT_ACCOUNT_ID'),

    /**
     * Paths outside api/v1/accounts/{account_id}/... are denied unless listed here
     * (relative to the base URL, '*' = exactly one segment), e.g. 'api/v1/accounts/*'.
     * Never list 'api/v1/profile': it returns the server token owner's access token.
     */
    'allowed_paths' => [],

    /**
     * The API prefix for the bridged routes.
     * Example: 'chatwoot' will make routes available at /chatwoot/api/v1/...
     */
    'prefix' => env('CHATWOOT_PREFIX', 'chatwoot'),

    /**
     * Configuration source: 'env' or 'database'.
     * If 'database', the package will look for settings in the 'chatwoot_configs' table.
     */
    'config_source' => env('CHATWOOT_CONFIG_SOURCE', 'env'),

    /**
     * Middleware for the bridge routes. The bridge uses the server-side API token,
     * so it must never be reachable without authentication.
     */
    'middleware' => ['api', 'auth:api'],

    /**
     * Abilities checked (Gate) before a request is forwarded.
     * Set an entry to null to skip that check.
     *  - view:         GET/HEAD/OPTIONS requests
     *  - send_message: POST to a .../messages endpoint
     *  - edit:         every other write (POST/PUT/PATCH/DELETE)
     */
    'permissions' => [
        'view' => 'Chatwoot.Resources.View',
        'send_message' => 'Chatwoot.Messages.Send',
        'edit' => 'Chatwoot.Resources.Edit',
    ],

    /**
     * Outbound HTTP timeouts in seconds.
     */
    'timeout' => env('CHATWOOT_TIMEOUT', 15),
    'connect_timeout' => env('CHATWOOT_CONNECT_TIMEOUT', 5),
];
