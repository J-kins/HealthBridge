<?php

declare(strict_types=1);

require_once __DIR__ . '/../helpers/Database.php';
require_once __DIR__ . '/../helpers/Response.php';
require_once __DIR__ . '/../middleware/InputSanitizer.php';
require_once __DIR__ . '/../validators/AppointmentValidator.php';

final class AppointmentController
{
    /**
     * POST /api/appointments — patient books a visit (authenticated patients only).
     */
    public static function create(PDO $db, array $jwtUser): void
    {
        self::ensureAppointmentsTable($db);

        $stmt = $db->prepare('SELECT id, role FROM users WHERE id = :id LIMIT 1');
        $stmt->execute(['id' => (int) $jwtUser['user_id']]);
        $me = $stmt->fetch(PDO::FETCH_ASSOC);
        if ($me === false) {
            Response::error('Authentication required', 401);
            return;
        }

        if ((string) ($me['role'] ?? '') !== 'patient') {
            Response::error('Only patient accounts can book appointments this way', 403);
            return;
        }

        $raw = json_decode((string) file_get_contents('php://input'), true);
        $input = is_array($raw) ? InputSanitizer::sanitizeArray($raw) : [];

        $errors = AppointmentValidator::validateCreate($input);
        if ($errors !== []) {
            Response::error('Validation failed', 400, $errors);
            return;
        }

        $clinicId = (int) $input['clinic_id'];
        $doctorName = trim((string) ($input['doctor_name'] ?? 'General consultation'));
        if ($doctorName === '') {
            $doctorName = 'General consultation';
        }

        $startsAt = self::parseStartsAt((string) $input['starts_at']);
        if ($startsAt === null) {
            Response::error('Invalid starts_at datetime', 400);
            return;
        }

        $now = new \DateTimeImmutable('now');
        if ($startsAt <= $now) {
            Response::error('Appointment time must be in the future', 400);
            return;
        }

        $cStmt = $db->prepare('SELECT id, name, status FROM clinics WHERE id = :id LIMIT 1');
        $cStmt->execute(['id' => $clinicId]);
        $clinic = $cStmt->fetch(PDO::FETCH_ASSOC);
        if ($clinic === false) {
            Response::error('Clinic not found', 404);
            return;
        }

        if ((string) ($clinic['status'] ?? '') !== 'active') {
            Response::error('This clinic is not accepting bookings', 400);
            return;
        }

        $clinicName = (string) $clinic['name'];
        $startsSql = $startsAt->format('Y-m-d H:i:s');

        try {
            $db->beginTransaction();

            $ins = $db->prepare(
                'INSERT INTO appointments (user_id, clinic_id, clinic_name, doctor_name, starts_at, status, created_at)
                 VALUES (:uid, :cid, :cname, :doc, :starts, \'scheduled\', NOW())'
            );
            $ins->execute([
                'uid' => (int) $me['id'],
                'cid' => $clinicId,
                'cname' => $clinicName,
                'doc' => $doctorName,
                'starts' => $startsSql,
            ]);
            $apptId = (int) $db->lastInsertId();

            self::notifyClinicStaff($db, $clinicId, $clinicName, (int) $me['id'], $startsAt);

            $db->commit();

            Response::success(
                [
                    'id' => $apptId,
                    'clinic_id' => $clinicId,
                    'clinic_name' => $clinicName,
                    'doctor_name' => $doctorName,
                    'starts_at' => $startsSql,
                    'status' => 'scheduled',
                ],
                201
            );
        } catch (Throwable $e) {
            if ($db->inTransaction()) {
                $db->rollBack();
            }
            Response::error('Could not create appointment', 500);
        }
    }

    /**
     * GET /api/clinic/appointments — upcoming appointments for the signed-in user's clinic (owner / admin / receptionist).
     */
    public static function listForClinic(PDO $db, array $jwtUser): void
    {
        self::ensureAppointmentsTable($db);

        $stmt = $db->prepare('SELECT id, role, clinic_id, name FROM users WHERE id = :id LIMIT 1');
        $stmt->execute(['id' => (int) $jwtUser['user_id']]);
        $me = $stmt->fetch(PDO::FETCH_ASSOC);
        if ($me === false) {
            Response::error('Authentication required', 401);
            return;
        }

        $role = (string) ($me['role'] ?? '');
        $cid = isset($me['clinic_id']) ? (int) $me['clinic_id'] : 0;
        if ($cid < 1 || !in_array($role, ['clinic_owner', 'clinic_admin', 'receptionist'], true)) {
            Response::error('You do not have access to clinic appointments', 403);
            return;
        }

        $status = isset($_GET['status']) ? (string) $_GET['status'] : 'upcoming';
        if ($status !== 'upcoming') {
            Response::error('Only status=upcoming is supported', 400);
            return;
        }

        $q = $db->prepare(
            'SELECT a.id,
                    a.user_id,
                    u.name AS patient_name,
                    u.email AS patient_email,
                    u.phone AS patient_phone,
                    a.clinic_name,
                    a.doctor_name,
                    a.starts_at,
                    a.status,
                    a.created_at
             FROM appointments a
             INNER JOIN users u ON u.id = a.user_id
             WHERE a.clinic_id = :cid
               AND a.status IN (\'scheduled\', \'confirmed\')
               AND a.starts_at >= NOW()
             ORDER BY a.starts_at ASC
             LIMIT 100'
        );
        $q->execute(['cid' => $cid]);
        $rows = $q->fetchAll(PDO::FETCH_ASSOC) ?: [];

        $items = array_map(static function (array $r): array {
            return [
                'id' => (int) $r['id'],
                'user_id' => (int) $r['user_id'],
                'patient_name' => (string) $r['patient_name'],
                'patient_email' => (string) $r['patient_email'],
                'patient_phone' => (string) ($r['patient_phone'] ?? ''),
                'clinic_name' => (string) $r['clinic_name'],
                'doctor_name' => (string) $r['doctor_name'],
                'starts_at' => (string) $r['starts_at'],
                'status' => (string) $r['status'],
                'created_at' => (string) $r['created_at'],
            ];
        }, $rows);

        Response::success(['items' => $items]);
    }

    private static function notifyClinicStaff(PDO $db, int $clinicId, string $clinicName, int $patientUserId, \DateTimeImmutable $startsAt): void
    {
        try {
            self::ensureNotificationsTable($db);
            $pStmt = $db->prepare('SELECT name FROM users WHERE id = :id LIMIT 1');
            $pStmt->execute(['id' => $patientUserId]);
            $pName = (string) ($pStmt->fetchColumn() ?: 'A patient');

            $staffStmt = $db->prepare(
                'SELECT id FROM users
                 WHERE clinic_id = :cid
                   AND role IN (\'clinic_owner\', \'clinic_admin\', \'receptionist\')'
            );
            $staffStmt->execute(['cid' => $clinicId]);
            $ids = $staffStmt->fetchAll(PDO::FETCH_COLUMN);
            if ($ids === []) {
                return;
            }

            $when = $startsAt->format('Y-m-d H:i');
            $title = 'New appointment booked';
            $body = sprintf('%s booked a visit at %s — %s.', $pName, $clinicName, $when);

            $ins = $db->prepare(
                'INSERT INTO notifications (user_id, title, body, created_at) VALUES (:uid, :t, :b, NOW())'
            );
            foreach ($ids as $sid) {
                $ins->execute(['uid' => (int) $sid, 't' => $title, 'b' => $body]);
            }
        } catch (Throwable $e) {
            /* booking still succeeds */
        }
    }

    private static function ensureNotificationsTable(PDO $db): void
    {
        $db->exec(
            'CREATE TABLE IF NOT EXISTS notifications (
                id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
                user_id INT UNSIGNED NOT NULL,
                title VARCHAR(180) NOT NULL,
                body TEXT NULL,
                created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
                read_at TIMESTAMP NULL DEFAULT NULL
            )'
        );
    }

    private static function ensureAppointmentsTable(PDO $db): void
    {
        $db->exec(
            'CREATE TABLE IF NOT EXISTS appointments (
                id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
                user_id INT UNSIGNED NOT NULL,
                clinic_id INT UNSIGNED NULL,
                clinic_name VARCHAR(180) NOT NULL,
                doctor_name VARCHAR(120) NOT NULL,
                starts_at DATETIME NOT NULL,
                status VARCHAR(30) NOT NULL DEFAULT \'scheduled\',
                created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
                INDEX idx_appt_user_time (user_id, starts_at, status),
                INDEX idx_appt_clinic (clinic_id, starts_at)
            )'
        );
    }

    private static function parseStartsAt(string $raw): ?\DateTimeImmutable
    {
        $raw = trim($raw);
        if ($raw === '') {
            return null;
        }

        try {
            if (preg_match('/^(\d{4}-\d{2}-\d{2})[T ](\d{2}:\d{2})(:\d{2})?/', $raw, $m)) {
                $s = $m[1] . ' ' . $m[2] . (isset($m[3]) && $m[3] !== '' ? $m[3] : ':00');

                return new \DateTimeImmutable($s);
            }

            return new \DateTimeImmutable($raw);
        } catch (Throwable $e) {
            return null;
        }
    }
}
