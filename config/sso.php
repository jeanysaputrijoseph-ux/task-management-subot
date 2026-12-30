<?php

$allowedRoles = array_values(array_filter(array_map(
    'trim',
    explode(',', (string) env('SSO_ALLOWED_ROLES', 'admin,superadmin')),
)));

return [
    'issuer' => env('SSO_ISSUER'),
    'verification_url' => env('SSO_VERIFY_URL', env('SSO_ISSUER')),
    'audience' => env('SSO_PROJECT_B_AUDIENCE', 'project-b'),
    'shared_secret' => env('SSO_SHARED_SECRET'),
    'allowed_roles' => $allowedRoles,
    'role_map' => [
        'admin' => 'super_admin',
        'superadmin' => 'super_admin',
        'trainer' => 'staff',
    ],
    'token_ttl_seconds' => (int) env('SSO_TOKEN_TTL_SECONDS', 300),
    'clock_skew_seconds' => (int) env('SSO_CLOCK_SKEW_SECONDS', 30),
    'cache_prefix' => env('SSO_CACHE_PREFIX', 'sso_project_b'),
];
