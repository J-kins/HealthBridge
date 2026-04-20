<?php

declare(strict_types=1);

final class SearchValidator
{
    /**
     * @return array<string, string>
     */
    public static function validateCoordinates(?float $lat, ?float $lng): array
    {
        $errors = [];
        if ($lat === null || $lng === null) {
            $errors['location'] = 'lat and lng are required.';

            return $errors;
        }
        if ($lat < -90.0 || $lat > 90.0) {
            $errors['lat'] = 'lat must be between -90 and 90.';
        }
        if ($lng < -180.0 || $lng > 180.0) {
            $errors['lng'] = 'lng must be between -180 and 180.';
        }

        return $errors;
    }
}
