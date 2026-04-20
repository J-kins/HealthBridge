<?php

declare(strict_types=1);

require_once __DIR__ . '/../helpers/Database.php';
require_once __DIR__ . '/../helpers/Response.php';
require_once __DIR__ . '/../middleware/InputSanitizer.php';

final class ClinicController
{
    public static function setup(array $user): void
    {
        $rawBody = file_get_contents('php://input');
        $decoded = json_decode($rawBody ?: '{}', true);
        $input = is_array($decoded) ? InputSanitizer::sanitizeArray($decoded) : [];

        $role = (string) ($user['role'] ?? '');
        if (!in_array($role, ['clinic_owner', 'clinic_admin'], true)) {
            Response::error('You do not have permission to perform this action', 403);
            return;
        }

        $name = (string) ($input['name'] ?? '');
        $address = (string) ($input['address'] ?? '');
        $district = (string) ($input['district'] ?? '');
        $phone = (string) ($input['phone'] ?? '');
        $lat = isset($input['lat']) ? (float) $input['lat'] : null;
        $lng = isset($input['lng']) ? (float) $input['lng'] : null;
        $services = is_array($input['services'] ?? null) ? $input['services'] : [];
        $hours = is_array($input['hours'] ?? null) ? $input['hours'] : [];

        if ($name === '' || $address === '' || $district === '' || $phone === '' || $lat === null || $lng === null) {
            Response::error('Validation failed', 400, ['message' => 'Required clinic fields are missing.']);
            return;
        }

        if ($lat < -90.0 || $lat > 90.0 || $lng < -180.0 || $lng > 180.0) {
            Response::error('Validation failed', 400, ['message' => 'Invalid GPS coordinates.']);
            return;
        }

        $hoursErrors = self::validateOperatingHours($hours);
        if ($hoursErrors !== []) {
            Response::error('Validation failed', 400, $hoursErrors);
            return;
        }

        if (!self::isValidUgandaPhoneClinic($phone)) {
            Response::error('Validation failed', 400, ['phone' => 'Invalid Uganda phone number.']);
            return;
        }

        $alt = (string) ($input['alternate_phone'] ?? '');
        if ($alt !== '' && !self::isValidUgandaPhoneClinic($alt)) {
            Response::error('Validation failed', 400, ['alternate_phone' => 'Invalid Uganda phone number.']);
            return;
        }

        try {
            $db = Database::connection();
            self::ensureSetupTables($db);

            $userStmt = $db->prepare(
                'SELECT id, role, is_verified FROM users WHERE id = :id LIMIT 1'
            );
            $userStmt->execute(['id' => (int) $user['user_id']]);
            $dbUser = $userStmt->fetch(PDO::FETCH_ASSOC);
            if (!$dbUser || (int) ($dbUser['is_verified'] ?? 0) !== 1) {
                Response::error('Please verify your email before setting up a clinic', 403);
                return;
            }

            if (!in_array((string) ($dbUser['role'] ?? ''), ['clinic_owner', 'clinic_admin'], true)) {
                Response::error('You do not have permission to perform this action', 403);
                return;
            }

            $existingClinicStmt = $db->prepare('SELECT id, status FROM clinics WHERE owner_id = :owner_id LIMIT 1');
            $existingClinicStmt->execute(['owner_id' => $user['user_id']]);
            $existing = $existingClinicStmt->fetch(PDO::FETCH_ASSOC);
            if ($existing) {
                Response::success([
                    'clinic_id' => (int) $existing['id'],
                    'status' => (string) $existing['status'],
                ]);
                return;
            }

            $dupStmt = $db->prepare('SELECT id FROM clinics WHERE name = :name LIMIT 1');
            $dupStmt->execute(['name' => $name]);
            if ($dupStmt->fetch()) {
                Response::error('A clinic with this name is already registered', 409);
                return;
            }

            $db->beginTransaction();

            $insertClinic = $db->prepare(
                'INSERT INTO clinics (
                    name, official_name, registration_number, address, district, lat, lng,
                    phone, alternate_phone, email, website, operating_hours, status, owner_id, created_at
                 ) VALUES (
                    :name, :official_name, :registration_number, :address, :district, :lat, :lng,
                    :phone, :alternate_phone, :email, :website, :operating_hours, :status, :owner_id, NOW()
                 )'
            );
            $insertClinic->execute([
                'name' => $name,
                'official_name' => (string) ($input['official_name'] ?? ''),
                'registration_number' => (string) ($input['registration_number'] ?? ''),
                'address' => $address,
                'district' => $district,
                'lat' => $lat,
                'lng' => $lng,
                'phone' => $phone,
                'alternate_phone' => $alt,
                'email' => (string) ($input['email'] ?? ''),
                'website' => (string) ($input['website'] ?? ''),
                'operating_hours' => json_encode($hours, JSON_UNESCAPED_SLASHES),
                'status' => 'pending_verification',
                'owner_id' => (int) $user['user_id'],
            ]);
            $clinicId = (int) $db->lastInsertId();

            if (!empty($services)) {
                $insertService = $db->prepare(
                    'INSERT INTO clinic_services (clinic_id, service_code, created_at)
                     VALUES (:clinic_id, :service_code, NOW())'
                );
                foreach ($services as $code) {
                    $serviceCode = trim((string) $code);
                    if ($serviceCode === '') {
                        continue;
                    }
                    $insertService->execute([
                        'clinic_id' => $clinicId,
                        'service_code' => $serviceCode,
                    ]);
                }
            }

            $updateUser = $db->prepare('UPDATE users SET clinic_id = :clinic_id, role = :role WHERE id = :id');
            $updateUser->execute([
                'clinic_id' => $clinicId,
                'role' => 'clinic_owner',
                'id' => (int) $user['user_id'],
            ]);

            $ownerNotification = $db->prepare(
                'INSERT INTO notifications (user_id, title, body, created_at)
                 VALUES (:user_id, :title, :body, NOW())'
            );
            $ownerNotification->execute([
                'user_id' => (int) $user['user_id'],
                'title' => 'Clinic submitted for review',
                'body' => 'Your clinic profile is pending verification by HealthBridge.',
            ]);

            self::notifyAdmins(
                $db,
                'New clinic pending verification',
                'Clinic "' . $name . '" (ID ' . $clinicId . ') is pending verification.'
            );

            $db->commit();

            Response::success([
                'clinic_id' => $clinicId,
                'status' => 'pending_verification',
                'redirect' => '/clinic/pending-verification',
            ], 201);
        } catch (Throwable $exception) {
            if (isset($db) && $db->inTransaction()) {
                $db->rollBack();
            }
            Response::error('Could not complete clinic setup', 500);
        }
    }

    public static function status(array $user): void
    {
        try {
            $db = Database::connection();
            self::ensureSetupTables($db);

            $stmt = $db->prepare(
                'SELECT u.id AS user_id, u.role, u.clinic_id, u.is_verified,
                        c.name AS clinic_name, c.status AS clinic_status
                 FROM users u
                 LEFT JOIN clinics c ON c.id = u.clinic_id
                 WHERE u.id = :uid
                 LIMIT 1'
            );
            $stmt->execute(['uid' => (int) $user['user_id']]);
            $row = $stmt->fetch(PDO::FETCH_ASSOC);
            if (!$row) {
                Response::error('User not found', 404);
                return;
            }

            $stage = 'patient';
            if ((string) $row['role'] === 'clinic_owner') {
                if ((int) $row['is_verified'] !== 1) {
                    $stage = 'awaiting_email_verification';
                } elseif (empty($row['clinic_id'])) {
                    $stage = 'clinic_setup_required';
                } elseif ((string) ($row['clinic_status'] ?? '') === 'active') {
                    $stage = 'clinic_live';
                } else {
                    $stage = 'pending_verification';
                }
            }

            Response::success([
                'stage' => $stage,
                'clinic_id' => isset($row['clinic_id']) ? (int) $row['clinic_id'] : null,
                'clinic_name' => (string) ($row['clinic_name'] ?? ''),
                'clinic_status' => (string) ($row['clinic_status'] ?? ''),
                'is_verified' => (int) $row['is_verified'] === 1,
            ]);
        } catch (Throwable $exception) {
            Response::error('Could not load clinic status', 500);
        }
    }

    public static function verify(int $clinicId, array $adminUser): void
    {
        $adminRole = (string) ($adminUser['role'] ?? '');
        if (!in_array($adminRole, ['hb_admin', 'sys_admin', 'admin'], true)) {
            Response::error('You do not have permission to perform this action', 403);
            return;
        }

        try {
            $db = Database::connection();
            self::ensureSetupTables($db);

            $clinicStmt = $db->prepare('SELECT id, status, owner_id, name FROM clinics WHERE id = :id LIMIT 1');
            $clinicStmt->execute(['id' => $clinicId]);
            $clinic = $clinicStmt->fetch(PDO::FETCH_ASSOC);
            if (!$clinic) {
                Response::error('Clinic not found', 404);
                return;
            }

            if ((string) ($clinic['status'] ?? '') === 'active') {
                Response::error('Clinic is already verified', 400);
                return;
            }

            if ((string) ($clinic['status'] ?? '') !== 'pending_verification') {
                Response::error('Clinic cannot be verified in its current state', 400);
                return;
            }

            $adminId = (int) ($adminUser['user_id'] ?? 0);
            $update = $db->prepare(
                'UPDATE clinics
                 SET status = :status, verified_at = NOW(), verified_by = :verified_by
                 WHERE id = :clinic_id AND status = :pending'
            );
            $update->execute([
                'status' => 'active',
                'verified_by' => $adminId,
                'clinic_id' => $clinicId,
                'pending' => 'pending_verification',
            ]);

            if ($update->rowCount() === 0) {
                Response::error('Clinic not found', 404);
                return;
            }

            $notification = $db->prepare(
                'INSERT INTO notifications (user_id, title, body, created_at)
                 VALUES (:user_id, :title, :body, NOW())'
            );
            $notification->execute([
                'user_id' => (int) $clinic['owner_id'],
                'title' => 'Clinic approved',
                'body' => 'Your clinic ' . ((string) $clinic['name']) . ' is now live on HealthBridge.',
            ]);

            Response::success(['clinic_id' => $clinicId, 'status' => 'active']);
        } catch (Throwable $exception) {
            Response::error('Could not verify clinic', 500);
        }
    }

    /**
     * @return array<string,string>
     */
    private static function validateOperatingHours(array $hours): array
    {
        if ($hours === []) {
            return [];
        }

        $allowedDays = [
            'monday', 'tuesday', 'wednesday', 'thursday', 'friday', 'saturday', 'sunday',
        ];

        foreach ($hours as $day => $cfg) {
            if (!is_string($day) || !in_array(strtolower($day), $allowedDays, true)) {
                return ['hours' => 'Operating hours contain an invalid day key.'];
            }
            if (!is_array($cfg)) {
                return ['hours' => 'Operating hours must be an object keyed by weekday.'];
            }
            $open = $cfg['open'] ?? null;
            if (!is_bool($open) && $open !== 0 && $open !== 1 && $open !== '0' && $open !== '1') {
                return ['hours' => 'Each day must include a boolean "open" field.'];
            }
            $isOpen = $open === true || $open === 1 || $open === '1';
            if (!$isOpen) {
                continue;
            }
            $openTime = (string) ($cfg['open_time'] ?? '');
            $closeTime = (string) ($cfg['close_time'] ?? '');
            if ($openTime === '' || $closeTime === '') {
                return ['hours' => 'Open days require open_time and close_time.'];
            }
            if (!self::isValidTimeString($openTime) || !self::isValidTimeString($closeTime)) {
                return ['hours' => 'Invalid time format. Use HH:MM or h:mm AM/PM.'];
            }
        }

        return [];
    }

    private static function isValidTimeString(string $value): bool
    {
        if (preg_match('/^([01]\\d|2[0-3]):[0-5]\\d$/', $value) === 1) {
            return true;
        }
        if (preg_match('/^(0?[1-9]|1[0-2]):[0-5]\\d\\s?(AM|PM)$/i', $value) === 1) {
            return true;
        }

        return false;
    }

    private static function isValidUgandaPhoneClinic(string $phone): bool
    {
        return (bool) preg_match('/^(\\+256|0)[0-9]{9}$/', $phone);
    }

    private static function notifyAdmins(PDO $db, string $title, string $body): void
    {
        $stmt = $db->query("SELECT id FROM users WHERE role IN ('hb_admin', 'sys_admin', 'admin')");
        if ($stmt === false) {
            return;
        }
        $admins = $stmt->fetchAll(PDO::FETCH_ASSOC);
        if ($admins === []) {
            return;
        }

        $insert = $db->prepare(
            'INSERT INTO notifications (user_id, title, body, created_at)
             VALUES (:user_id, :title, :body, NOW())'
        );
        foreach ($admins as $admin) {
            $insert->execute([
                'user_id' => (int) ($admin['id'] ?? 0),
                'title' => $title,
                'body' => $body,
            ]);
        }
    }

    private static function ensureSetupTables(PDO $db): void
    {
        $db->exec(
            'CREATE TABLE IF NOT EXISTS clinics (
                id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
                name VARCHAR(180) NOT NULL,
                official_name VARCHAR(220) NULL,
                registration_number VARCHAR(120) NULL,
                address VARCHAR(255) NULL,
                district VARCHAR(120) NULL,
                lat DECIMAL(9, 6) NULL,
                lng DECIMAL(9, 6) NULL,
                phone VARCHAR(30) NULL,
                alternate_phone VARCHAR(30) NULL,
                email VARCHAR(190) NULL,
                website VARCHAR(190) NULL,
                operating_hours JSON NULL,
                rating DECIMAL(2, 1) NOT NULL DEFAULT 0.0,
                medicine_status VARCHAR(180) NOT NULL DEFAULT \'\',
                status VARCHAR(40) NOT NULL DEFAULT \'pending_verification\',
                owner_id INT UNSIGNED NOT NULL,
                verified_at TIMESTAMP NULL DEFAULT NULL,
                verified_by INT UNSIGNED NULL,
                created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP
            )'
        );

        $ownerIdCol = $db->query("SHOW COLUMNS FROM clinics LIKE 'owner_id'");
        if (!$ownerIdCol->fetch()) {
            $db->exec('ALTER TABLE clinics ADD COLUMN owner_id INT UNSIGNED NOT NULL');
        }
        $statusCol = $db->query("SHOW COLUMNS FROM clinics LIKE 'status'");
        if (!$statusCol->fetch()) {
            $db->exec("ALTER TABLE clinics ADD COLUMN status VARCHAR(40) NOT NULL DEFAULT 'pending_verification'");
        }
        $hoursCol = $db->query("SHOW COLUMNS FROM clinics LIKE 'operating_hours'");
        if (!$hoursCol->fetch()) {
            $db->exec('ALTER TABLE clinics ADD COLUMN operating_hours JSON NULL');
        }
        $verifiedAtCol = $db->query("SHOW COLUMNS FROM clinics LIKE 'verified_at'");
        if (!$verifiedAtCol->fetch()) {
            $db->exec('ALTER TABLE clinics ADD COLUMN verified_at TIMESTAMP NULL DEFAULT NULL');
        }
        $verifiedByCol = $db->query("SHOW COLUMNS FROM clinics LIKE 'verified_by'");
        if (!$verifiedByCol->fetch()) {
            $db->exec('ALTER TABLE clinics ADD COLUMN verified_by INT UNSIGNED NULL');
        }

        $db->exec(
            'CREATE TABLE IF NOT EXISTS email_verifications (
                id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
                user_id INT UNSIGNED NOT NULL,
                token VARCHAR(128) NOT NULL UNIQUE,
                expires_at TIMESTAMP NOT NULL,
                created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
                INDEX idx_email_verifications_user (user_id)
            )'
        );

        $db->exec(
            'CREATE TABLE IF NOT EXISTS clinic_services (
                id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
                clinic_id INT UNSIGNED NOT NULL,
                service_code VARCHAR(80) NOT NULL,
                created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
                UNIQUE KEY uniq_clinic_service_code (clinic_id, service_code)
            )'
        );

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
}
