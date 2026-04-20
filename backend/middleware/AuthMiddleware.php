<?php

declare(strict_types=1);

require_once __DIR__ . '/../services/JWTService.php';

final class AuthMiddleware
{
    /**
     * @return array{user_id:int,email:string,role:string}|null
     */
    public static function requireUser(array $config): ?array
    {
        $header = $_SERVER['HTTP_AUTHORIZATION'] ?? '';
        if (!preg_match('/Bearer\s+(\S+)/i', $header, $m)) {
            return null;
        }

        $token = $m[1];
        $secret = (string) ($config['jwt_secret'] ?? '');
        $claims = JWTService::decode($token, $secret);
        if ($claims === null) {
            return null;
        }

        $userId = (int) ($claims['user_id'] ?? 0);
        if ($userId <= 0) {
            return null;
        }

        return [
            'user_id' => $userId,
            'email' => (string) ($claims['email'] ?? ''),
            'role' => (string) ($claims['role'] ?? ''),
        ];
    }
}
