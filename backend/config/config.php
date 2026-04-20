<?php

declare(strict_types=1);

return [
    'app_name' => 'HealthBridge',
    'env' => $_ENV['APP_ENV'] ?? 'development',
    'jwt_secret' => $_ENV['JWT_SECRET'] ?? 'change-this-secret',
    'jwt_expiry' => (int) ($_ENV['JWT_EXPIRY'] ?? 86400),
];
