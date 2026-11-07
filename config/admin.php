<?php

$localEnvironment = in_array(env('APP_ENV', 'production'), ['local', 'testing'], true);

return [
    'super_admin' => [
        'name' => env('SUPER_ADMIN_NAME') ?: 'Super Admin',
        'username' => env('SUPER_ADMIN_USERNAME') ?: ($localEnvironment ? 'superadmin' : null),
        'email' => env('SUPER_ADMIN_EMAIL') ?: ($localEnvironment ? 'superadmin@sukarobot.local' : null),
        'password' => env('SUPER_ADMIN_PASSWORD'),
    ],
];
