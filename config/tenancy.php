<?php

return [

    /*
    |--------------------------------------------------------------------------
    | Platform domain
    |--------------------------------------------------------------------------
    |
    | The apex domain on which tenant subdomains are served, e.g. a provider
    | with subdomain "acme" is reachable at "acme.sasasend.app". Providers may
    | also bring a fully custom domain (custom_domain) which is matched first.
    |
    | The ResolveTenantFromHost middleware reads this to resolve the tenant
    | from the incoming request's Host header before any authentication.
    |
    */

    'platform_domain' => env('PLATFORM_DOMAIN', 'sasasend.app'),

];
