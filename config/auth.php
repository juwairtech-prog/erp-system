<?php

return [
    'guards' => [
        'web' => ['driver' => 'session', 'provider' => 'users'],
        'platform' => ['driver' => 'session', 'provider' => 'platform_admins'],
    ],
    'providers' => [
        'users' => ['driver' => 'eloquent', 'model' => App\Modules\Core\Models\User::class],
        'platform_admins' => ['driver' => 'eloquent', 'model' => App\Modules\Platform\Models\PlatformAdmin::class],
    ],
];
