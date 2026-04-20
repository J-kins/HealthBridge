<?php

declare(strict_types=1);

final class InputSanitizer
{
    public static function sanitizeArray(array $input): array
    {
        $clean = [];

        foreach ($input as $key => $value) {
            if (is_array($value)) {
                $clean[$key] = self::sanitizeArray($value);
                continue;
            }

            if (is_string($value)) {
                $clean[$key] = htmlspecialchars(strip_tags(trim($value)), ENT_QUOTES, 'UTF-8');
                continue;
            }

            $clean[$key] = $value;
        }

        return $clean;
    }
}
