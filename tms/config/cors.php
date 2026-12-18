<?php

/*
 * No cross-origin access: the external API (/api/v1) is called server to
 * server only, never from a visitor's browser, so its keys never sit in
 * a web page (docs/api.md). Laravel's default would open api/* to any
 * origin.
 */
return [
    'paths' => [],
    'allowed_methods' => [],
    'allowed_origins' => [],
    'allowed_origins_patterns' => [],
    'allowed_headers' => [],
    'exposed_headers' => [],
    'max_age' => 0,
    'supports_credentials' => false,
];
