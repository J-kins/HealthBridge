<?php

declare(strict_types=1);

require_once __DIR__ . '/../helpers/Response.php';

final class DashboardController
{
    public static function upcomingAppointments(PDO $db, int $userId): void
    {
        $stmt = $db->prepare(
            'SELECT id,
                    DATE_FORMAT(starts_at, "%Y-%m-%d") AS appointment_date,
                    DATE_FORMAT(starts_at, "%l:%i %p") AS appointment_time,
                    clinic_name AS clinic,
                    doctor_name AS doctor,
                    status
             FROM appointments
             WHERE user_id = :uid
               AND status IN ("scheduled", "confirmed")
               AND starts_at >= NOW()
             ORDER BY starts_at ASC
             LIMIT 50'
        );
        $stmt->execute(['uid' => $userId]);
        $rows = $stmt->fetchAll(PDO::FETCH_ASSOC) ?: [];
        $out = [];
        foreach ($rows as $r) {
            $out[] = [
                'id' => (int) $r['id'],
                'date' => $r['appointment_date'],
                'time' => trim((string) $r['appointment_time']),
                'clinic' => $r['clinic'],
                'doctor' => $r['doctor'],
                'status' => $r['status'],
            ];
        }
        Response::success($out);
    }

    public static function savedClinics(PDO $db, int $userId): void
    {
        $stmt = $db->prepare(
            'SELECT c.id, c.name, c.rating, "" AS distance
             FROM saved_clinics sc
             INNER JOIN clinics c ON c.id = sc.clinic_id
             WHERE sc.user_id = :uid
             ORDER BY sc.created_at DESC
             LIMIT 100'
        );
        $stmt->execute(['uid' => $userId]);
        $rows = $stmt->fetchAll(PDO::FETCH_ASSOC) ?: [];
        Response::success($rows);
    }

    public static function userReviews(PDO $db, int $userId): void
    {
        $stmt = $db->prepare(
            'SELECT id, clinic_id, rating, body, created_at
             FROM reviews
             WHERE user_id = :uid
             ORDER BY created_at DESC
             LIMIT 200'
        );
        $stmt->execute(['uid' => $userId]);
        $items = $stmt->fetchAll(PDO::FETCH_ASSOC) ?: [];
        Response::success(['count' => count($items), 'items' => $items]);
    }

    public static function recentSearches(PDO $db, int $userId): void
    {
        $stmt = $db->prepare(
            'SELECT id, query, created_at
             FROM search_history
             WHERE user_id = :uid
             ORDER BY created_at DESC
             LIMIT 5'
        );
        $stmt->execute(['uid' => $userId]);
        Response::success($stmt->fetchAll(PDO::FETCH_ASSOC) ?: []);
    }

    public static function nearbyClinics(PDO $db, float $lat, float $lng): void
    {
        $stmt = $db->prepare(
            'SELECT id, name, rating, medicine_status AS status,
                    ROUND(
                        6371 * ACOS(
                            LEAST(1.0, GREATEST(-1.0,
                                COS(RADIANS(:lat)) * COS(RADIANS(lat)) * COS(RADIANS(lng) - RADIANS(:lng))
                                + SIN(RADIANS(:lat2)) * SIN(RADIANS(lat))
                            ))
                        ),
                        1
                    ) AS distance_km
             FROM clinics
             WHERE lat IS NOT NULL AND lng IS NOT NULL
             HAVING distance_km IS NOT NULL
             ORDER BY distance_km ASC
             LIMIT 10'
        );
        $stmt->execute(['lat' => $lat, 'lng' => $lng, 'lat2' => $lat]);
        $rows = $stmt->fetchAll(PDO::FETCH_ASSOC) ?: [];
        $out = [];
        foreach ($rows as $r) {
            $km = (float) ($r['distance_km'] ?? 0);
            $out[] = [
                'id' => (int) $r['id'],
                'name' => $r['name'],
                'distance' => $km < 1 ? round($km * 1000) . 'm' : round($km, 1) . 'km',
                'status' => $r['status'] ?? '',
                'rating' => $r['rating'],
            ];
        }
        Response::success($out);
    }

    public static function unreadNotifications(PDO $db, int $userId): void
    {
        $stmt = $db->prepare(
            'SELECT id, title, body AS message, created_at AS `when`, read_at
             FROM notifications
             WHERE user_id = :uid AND read_at IS NULL
             ORDER BY created_at DESC
             LIMIT 50'
        );
        $stmt->execute(['uid' => $userId]);
        Response::success($stmt->fetchAll(PDO::FETCH_ASSOC) ?: []);
    }
}
