<?php

declare(strict_types=1);

require_once __DIR__ . '/MedicineRepository.php';

final class SearchRepository
{
    /**
     * Resolve a single medicine id from a partial name (first match by name order).
     *
     * @return int|null medicine id or null if none
     */
    public static function resolveMedicineIdByName(PDO $db, string $nameQuery): ?int
    {
        $trim = trim($nameQuery);
        if ($trim === '') {
            return null;
        }

        $pattern = '%' . str_replace(['%', '_'], ['\\%', '\\_'], $trim) . '%';
        $stmt = $db->prepare(
            'SELECT id FROM medicines WHERE name LIKE :pattern ORDER BY name ASC LIMIT 1'
        );
        $stmt->execute(['pattern' => $pattern]);
        $id = $stmt->fetchColumn();

        return $id !== false ? (int) $id : null;
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    public static function clinicsWithMedicine(
        PDO $db,
        int $medicineId,
        ?float $lat,
        ?float $lng,
        int $limit
    ): array {
        $lim = min(50, max(1, $limit));

        if ($lat !== null && $lng !== null
            && $lat >= -90.0 && $lat <= 90.0 && $lng >= -180.0 && $lng <= 180.0) {
            $sql = '
                SELECT c.id, c.name, c.district, c.address, c.lat, c.lng, c.rating,
                       mi.stock_status,
                       mi.quantity AS medicine_quantity,
                       m.id AS medicine_id,
                       m.name AS medicine_name,
                       ROUND(
                           6371 * ACOS(
                               LEAST(1.0, GREATEST(-1.0,
                                   COS(RADIANS(:lat)) * COS(RADIANS(c.lat)) * COS(RADIANS(c.lng) - RADIANS(:lng))
                                   + SIN(RADIANS(:lat2)) * SIN(RADIANS(c.lat))
                               ))
                           ),
                           2
                       ) AS distance_km
                FROM clinics c
                INNER JOIN medicine_inventory mi ON mi.clinic_id = c.id
                INNER JOIN medicines m ON m.id = mi.medicine_id
                WHERE mi.medicine_id = :mid
                  AND mi.stock_status IN (\'in_stock\', \'low\')
                  AND c.status = \'active\'
                  AND c.lat IS NOT NULL AND c.lng IS NOT NULL
                HAVING distance_km IS NOT NULL
                ORDER BY distance_km ASC
                LIMIT ' . $lim;

            $stmt = $db->prepare($sql);
            $stmt->execute([
                'mid' => $medicineId,
                'lat' => $lat,
                'lng' => $lng,
                'lat2' => $lat,
            ]);
        } else {
            $stmt = $db->prepare(
                'SELECT c.id, c.name, c.district, c.address, c.lat, c.lng, c.rating,
                        mi.stock_status,
                        mi.quantity AS medicine_quantity,
                        m.id AS medicine_id,
                        m.name AS medicine_name,
                        NULL AS distance_km
                 FROM clinics c
                 INNER JOIN medicine_inventory mi ON mi.clinic_id = c.id
                 INNER JOIN medicines m ON m.id = mi.medicine_id
                 WHERE mi.medicine_id = :mid
                   AND mi.stock_status IN (\'in_stock\', \'low\')
                   AND c.status = \'active\'
                 ORDER BY c.name ASC
                 LIMIT ' . $lim
            );
            $stmt->execute(['mid' => $medicineId]);
        }

        return $stmt->fetchAll(PDO::FETCH_ASSOC) ?: [];
    }

    /**
     * Patient search: active clinics by name/address/district match and/or distance from lat/lng.
     * At least one of: non-empty q, or valid lat+lng pair.
     *
     * @return array<int, array<string, mixed>>
     */
    public static function searchClinicsByNameOrLocation(
        PDO $db,
        string $q,
        ?float $lat,
        ?float $lng,
        int $limit
    ): array {
        $lim = min(50, max(1, $limit));
        $qTrim = trim($q);
        $hasQ = $qTrim !== '';
        $pattern = '%' . str_replace(['%', '_'], ['\\%', '\\_'], $qTrim) . '%';

        $hasCoords = $lat !== null && $lng !== null
            && $lat >= -90.0 && $lat <= 90.0 && $lng >= -180.0 && $lng <= 180.0;

        if ($hasCoords) {
            $nameFilter = $hasQ
                ? ' AND (c.name LIKE :pat OR IFNULL(c.official_name, \'\') LIKE :pat
                    OR c.district LIKE :pat OR IFNULL(c.address, \'\') LIKE :pat)'
                : '';

            $sql = '
                SELECT c.id, c.name, c.official_name, c.district, c.address, c.lat, c.lng, c.rating,
                       ROUND(
                           6371 * ACOS(
                               LEAST(1.0, GREATEST(-1.0,
                                   COS(RADIANS(:lat)) * COS(RADIANS(c.lat)) * COS(RADIANS(c.lng) - RADIANS(:lng))
                                   + SIN(RADIANS(:lat2)) * SIN(RADIANS(c.lat))
                               ))
                           ),
                           2
                       ) AS distance_km
                FROM clinics c
                WHERE c.status = \'active\'
                  AND c.lat IS NOT NULL AND c.lng IS NOT NULL
                  ' . $nameFilter . '
                HAVING distance_km IS NOT NULL
                ORDER BY distance_km ASC
                LIMIT ' . $lim;

            $stmt = $db->prepare($sql);
            $params = [
                'lat' => $lat,
                'lng' => $lng,
                'lat2' => $lat,
            ];
            if ($hasQ) {
                $params['pat'] = $pattern;
            }
            $stmt->execute($params);
        } else {
            if (!$hasQ) {
                return [];
            }

            $stmt = $db->prepare(
                'SELECT c.id, c.name, c.official_name, c.district, c.address, c.lat, c.lng, c.rating,
                        NULL AS distance_km
                 FROM clinics c
                 WHERE c.status = \'active\'
                   AND (c.name LIKE :pat OR IFNULL(c.official_name, \'\') LIKE :pat
                        OR c.district LIKE :pat OR IFNULL(c.address, \'\') LIKE :pat)
                 ORDER BY c.name ASC
                 LIMIT ' . $lim
            );
            $stmt->execute(['pat' => $pattern]);
        }

        return $stmt->fetchAll(PDO::FETCH_ASSOC) ?: [];
    }
}
