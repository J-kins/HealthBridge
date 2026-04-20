<?php

declare(strict_types=1);

require_once __DIR__ . '/../helpers/Response.php';
require_once __DIR__ . '/../repositories/MedicineRepository.php';
require_once __DIR__ . '/../repositories/SearchRepository.php';
require_once __DIR__ . '/../validators/SearchValidator.php';

final class SearchController
{
    /**
     * GET /api/search
     * Query: medicine_id (int) OR medicine (name substring), optional lat, lng, limit.
     * Returns clinics that list the medicine as in_stock or low (active clinics only).
     */
    public static function search(PDO $db): void
    {
        MedicineRepository::ensureTables($db);

        $medicineId = isset($_GET['medicine_id']) && $_GET['medicine_id'] !== ''
            ? (int) $_GET['medicine_id']
            : 0;
        $medicineName = isset($_GET['medicine']) ? trim((string) $_GET['medicine']) : '';

        if ($medicineId < 1 && $medicineName === '') {
            Response::error('Provide medicine_id or medicine (name) to search by medicine.', 400);
            return;
        }

        if ($medicineId < 1) {
            $resolved = SearchRepository::resolveMedicineIdByName($db, $medicineName);
            if ($resolved === null) {
                Response::error('No medicine matched that name.', 404);
                return;
            }
            $medicineId = $resolved;
        } else {
            if (MedicineRepository::findMedicineById($db, $medicineId) === null) {
                Response::error('Medicine not found', 404);
                return;
            }
        }

        $lat = isset($_GET['lat']) && $_GET['lat'] !== '' ? (float) $_GET['lat'] : null;
        $lng = isset($_GET['lng']) && $_GET['lng'] !== '' ? (float) $_GET['lng'] : null;
        if (($lat !== null && $lng === null) || ($lat === null && $lng !== null)) {
            Response::error('Provide both lat and lng, or neither.', 400);
            return;
        }

        $limit = isset($_GET['limit']) ? (int) $_GET['limit'] : 20;

        $rows = SearchRepository::clinicsWithMedicine($db, $medicineId, $lat, $lng, $limit);
        Response::success([
            'medicine_id' => $medicineId,
            'clinics' => self::formatClinicRows($rows),
        ]);
    }

    /**
     * GET /api/search/nearby — same as search but lat & lng required (geo ordering).
     */
    public static function searchNearby(PDO $db): void
    {
        MedicineRepository::ensureTables($db);

        $lat = isset($_GET['lat']) && $_GET['lat'] !== '' ? (float) $_GET['lat'] : null;
        $lng = isset($_GET['lng']) && $_GET['lng'] !== '' ? (float) $_GET['lng'] : null;
        $coordErrors = SearchValidator::validateCoordinates($lat, $lng);
        if ($coordErrors !== []) {
            Response::error('Validation failed', 400, $coordErrors);
            return;
        }

        $medicineId = isset($_GET['medicine_id']) && $_GET['medicine_id'] !== ''
            ? (int) $_GET['medicine_id']
            : 0;
        $medicineName = isset($_GET['medicine']) ? trim((string) $_GET['medicine']) : '';

        if ($medicineId < 1 && $medicineName === '') {
            Response::error('Provide medicine_id or medicine (name) to search by medicine.', 400);
            return;
        }

        if ($medicineId < 1) {
            $resolved = SearchRepository::resolveMedicineIdByName($db, $medicineName);
            if ($resolved === null) {
                Response::error('No medicine matched that name.', 404);
                return;
            }
            $medicineId = $resolved;
        } else {
            if (MedicineRepository::findMedicineById($db, $medicineId) === null) {
                Response::error('Medicine not found', 404);
                return;
            }
        }

        $limit = isset($_GET['limit']) ? (int) $_GET['limit'] : 10;

        $rows = SearchRepository::clinicsWithMedicine($db, $medicineId, $lat, $lng, $limit);
        Response::success([
            'medicine_id' => $medicineId,
            'clinics' => self::formatClinicRows($rows),
        ]);
    }

    /**
     * GET /api/medicines — public master list for patient dropdowns.
     */
    public static function listMedicines(PDO $db): void
    {
        MedicineRepository::ensureTables($db);

        $limit = isset($_GET['limit']) ? (int) $_GET['limit'] : 200;
        $limit = min(500, max(1, $limit));

        $q = isset($_GET['q']) ? trim((string) $_GET['q']) : '';
        if ($q !== '') {
            $pattern = '%' . str_replace(['%', '_'], ['\\%', '\\_'], $q) . '%';
            $stmt = $db->prepare(
                'SELECT id, name, description FROM medicines WHERE name LIKE :pattern ORDER BY name ASC LIMIT ' . $limit
            );
            $stmt->execute(['pattern' => $pattern]);
        } else {
            $stmt = $db->prepare(
                'SELECT id, name, description FROM medicines ORDER BY name ASC LIMIT ' . $limit
            );
            $stmt->execute();
        }
        $rows = $stmt->fetchAll(PDO::FETCH_ASSOC) ?: [];

        $items = array_map(static function (array $r): array {
            return [
                'id' => (int) $r['id'],
                'name' => (string) $r['name'],
                'description' => $r['description'] !== null ? (string) $r['description'] : null,
            ];
        }, $rows);

        Response::success(['items' => $items]);
    }

    /**
     * GET /api/search/clinics — public: find clinics by name/address/district (q) and/or location (lat,lng).
     */
    public static function searchClinics(PDO $db): void
    {
        MedicineRepository::ensureTables($db);

        $q = isset($_GET['q']) ? trim((string) $_GET['q']) : '';
        $lat = isset($_GET['lat']) && $_GET['lat'] !== '' ? (float) $_GET['lat'] : null;
        $lng = isset($_GET['lng']) && $_GET['lng'] !== '' ? (float) $_GET['lng'] : null;

        $hasQ = $q !== '';
        $hasCoords = $lat !== null && $lng !== null;
        if (($lat !== null && $lng === null) || ($lat === null && $lng !== null)) {
            Response::error('Provide both lat and lng, or neither.', 400);
            return;
        }

        if ($hasCoords && ($lat < -90.0 || $lat > 90.0 || $lng < -180.0 || $lng > 180.0)) {
            Response::error('Invalid coordinates', 400, ['lat' => 'lat must be -90..90, lng -180..180']);
            return;
        }

        if (!$hasQ && !$hasCoords) {
            Response::error('Provide search text (q) and/or lat and lng.', 400);
            return;
        }

        if ($hasQ && strlen($q) < 2 && !$hasCoords) {
            Response::error('Use at least 2 characters for name search, or add your location (lat & lng).', 400);
            return;
        }

        $limit = isset($_GET['limit']) ? (int) $_GET['limit'] : 25;
        $rows = SearchRepository::searchClinicsByNameOrLocation($db, $q, $lat, $lng, $limit);

        Response::success([
            'clinics' => self::formatGeneralClinicRows($rows),
        ]);
    }

    /**
     * @param array<int, array<string, mixed>> $rows
     * @return array<int, array<string, mixed>>
     */
    private static function formatGeneralClinicRows(array $rows): array
    {
        $out = [];
        foreach ($rows as $r) {
            $km = $r['distance_km'] ?? null;
            $distanceLabel = null;
            if ($km !== null && $km !== '') {
                $kmf = (float) $km;
                $distanceLabel = $kmf < 1 ? round($kmf * 1000) . 'm' : round($kmf, 1) . 'km';
            }

            $out[] = [
                'id' => (int) $r['id'],
                'name' => (string) $r['name'],
                'official_name' => $r['official_name'] !== null ? (string) $r['official_name'] : null,
                'district' => $r['district'] !== null ? (string) $r['district'] : null,
                'address' => $r['address'] !== null ? (string) $r['address'] : null,
                'lat' => $r['lat'] !== null ? (float) $r['lat'] : null,
                'lng' => $r['lng'] !== null ? (float) $r['lng'] : null,
                'rating' => $r['rating'] !== null ? (float) $r['rating'] : null,
                'distance_km' => $km !== null && $km !== '' ? round((float) $km, 2) : null,
                'distance' => $distanceLabel,
            ];
        }

        return $out;
    }

    /**
     * @param array<int, array<string, mixed>> $rows
     * @return array<int, array<string, mixed>>
     */
    private static function formatClinicRows(array $rows): array
    {
        $out = [];
        foreach ($rows as $r) {
            $km = $r['distance_km'] ?? null;
            $distanceLabel = null;
            if ($km !== null && $km !== '') {
                $kmf = (float) $km;
                $distanceLabel = $kmf < 1 ? round($kmf * 1000) . 'm' : round($kmf, 1) . 'km';
            }

            $out[] = [
                'id' => (int) $r['id'],
                'name' => (string) $r['name'],
                'district' => $r['district'] !== null ? (string) $r['district'] : null,
                'address' => $r['address'] !== null ? (string) $r['address'] : null,
                'lat' => $r['lat'] !== null ? (float) $r['lat'] : null,
                'lng' => $r['lng'] !== null ? (float) $r['lng'] : null,
                'rating' => $r['rating'] !== null ? (float) $r['rating'] : null,
                'medicine_id' => (int) $r['medicine_id'],
                'medicine_name' => (string) $r['medicine_name'],
                'stock_status' => (string) $r['stock_status'],
                'medicine_quantity' => $r['medicine_quantity'] !== null ? (int) $r['medicine_quantity'] : null,
                'distance_km' => $km !== null && $km !== '' ? round((float) $km, 2) : null,
                'distance' => $distanceLabel,
            ];
        }

        return $out;
    }
}
