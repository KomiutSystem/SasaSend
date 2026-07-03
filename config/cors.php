<?php

return [
    'paths' => ['api/*', 'sanctum/csrf-cookie'],
    'allowed_methods' => ['*'],
    // Any origin. Deliberate: tenants serve the white-label frontend from
    // their OWN bought domains (e.g. niccomoversparcels.co.ke), which cannot
    // be enumerated in static config. This is safe because the API is
    // stateless bearer-token auth with supports_credentials=false — a foreign
    // page cannot read another origin's localStorage token, and no cookies
    // are honoured cross-origin.
    'allowed_origins' => ['*'],
    'allowed_origins_patterns' => [],
    'allowed_headers' => ['*'],
    'exposed_headers' => [],
    'max_age' => 0,
    // Intentionally false: the API is token-authenticated (Sanctum bearer
    // tokens) and stateless — it does not rely on cookies, so cross-origin
    // credentials are not needed. Do NOT flip this to true.
    'supports_credentials' => false,
];
