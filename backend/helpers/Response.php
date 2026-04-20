<?php

declare(strict_types=1);

final class Response {
    public static function success(array $data = [], int $status = 200): void {
        http_response_code($status);
        echo json_encode(['status' => 'success', 'data' => $data], JSON_UNESCAPED_SLASHES);
    }

    public static function error(string $message, int $status = 400, array $errors = []): void {
        http_response_code($status);
        echo json_encode([
            'status' => 'error',
            'message' => $message,
            'errors' => $errors,
        ], JSON_UNESCAPED_SLASHES);
    }
}
