<?php

declare(strict_types=1);

final class JWTService
{
    public static function issue(array $payload, string $secret, int $expirySeconds = 86400): string
    {
        $header = ['alg' => 'HS256', 'typ' => 'JWT'];
        $now = time();
        $claims = array_merge($payload, [
            'iat' => $now,
            'exp' => $now + $expirySeconds,
        ]);

        $headerEncoded = self::base64UrlEncode(json_encode($header, JSON_UNESCAPED_SLASHES) ?: '{}');
        $payloadEncoded = self::base64UrlEncode(json_encode($claims, JSON_UNESCAPED_SLASHES) ?: '{}');

        $signature = hash_hmac('sha256', "{$headerEncoded}.{$payloadEncoded}", $secret, true);
        $signatureEncoded = self::base64UrlEncode($signature);

        return "{$headerEncoded}.{$payloadEncoded}.{$signatureEncoded}";
    }

    /**
     * @return array<string,mixed>|null
     */
    public static function decode(string $jwt, string $secret): ?array
    {
        $parts = explode('.', $jwt);
        if (count($parts) !== 3) {
            return null;
        }

        [$headerB64, $payloadB64, $signatureB64] = $parts;
        $expectedSig = self::base64UrlEncode(
            hash_hmac('sha256', "{$headerB64}.{$payloadB64}", $secret, true)
        );

        if (!hash_equals($expectedSig, $signatureB64)) {
            return null;
        }

        $payloadJson = self::base64UrlDecode($payloadB64);
        if ($payloadJson === '') {
            return null;
        }

        $claims = json_decode($payloadJson, true);
        if (!is_array($claims)) {
            return null;
        }

        $exp = $claims['exp'] ?? null;
        if (is_numeric($exp) && (int) $exp < time()) {
            return null;
        }

        return $claims;
    }

    private static function base64UrlEncode(string $value): string
    {
        return rtrim(strtr(base64_encode($value), '+/', '-_'), '=');
    }

    private static function base64UrlDecode(string $value): string
    {
        $remainder = strlen($value) % 4;
        if ($remainder) {
            $value .= str_repeat('=', 4 - $remainder);
        }
        $value = strtr($value, '-_', '+/');
        $decoded = base64_decode($value, true);

        return $decoded === false ? '' : $decoded;
    }
}
