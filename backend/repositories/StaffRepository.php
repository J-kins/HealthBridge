<?php

declare(strict_types=1);

final class StaffRepository
{
    public static function ensureTables(PDO $db): void
    {
        $db->exec(
            'CREATE TABLE IF NOT EXISTS staff_invitations (
                id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
                clinic_id INT UNSIGNED NOT NULL,
                email VARCHAR(190) NOT NULL,
                name VARCHAR(120) NOT NULL,
                phone VARCHAR(20) NULL,
                role VARCHAR(30) NOT NULL,
                invited_by INT UNSIGNED NOT NULL,
                token VARCHAR(64) NOT NULL,
                expires_at TIMESTAMP NOT NULL,
                status VARCHAR(20) NOT NULL DEFAULT \'pending\',
                accepted_at TIMESTAMP NULL DEFAULT NULL,
                created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
                UNIQUE KEY uniq_staff_inv_token (token),
                INDEX idx_staff_inv_clinic (clinic_id),
                INDEX idx_staff_inv_email (email)
            )'
        );

        $col = $db->query("SHOW COLUMNS FROM users LIKE 'invited_by'");
        if ($col && !$col->fetch()) {
            $db->exec('ALTER TABLE users ADD COLUMN invited_by INT UNSIGNED NULL DEFAULT NULL AFTER clinic_id');
        }
    }

    /**
     * @return array<string,mixed>|null
     */
    public static function findPendingInvitationByClinicAndEmail(PDO $db, int $clinicId, string $email): ?array
    {
        $stmt = $db->prepare(
            'SELECT * FROM staff_invitations
             WHERE clinic_id = :cid AND LOWER(email) = LOWER(:email) AND status = \'pending\'
               AND expires_at > NOW()
             LIMIT 1'
        );
        $stmt->execute(['cid' => $clinicId, 'email' => $email]);
        $row = $stmt->fetch(PDO::FETCH_ASSOC);

        return $row === false ? null : $row;
    }

    /**
     * @return array<string,mixed>|null
     */
    public static function findInvitationByToken(PDO $db, string $token): ?array
    {
        $stmt = $db->prepare('SELECT * FROM staff_invitations WHERE token = :t LIMIT 1');
        $stmt->execute(['t' => $token]);
        $row = $stmt->fetch(PDO::FETCH_ASSOC);

        return $row === false ? null : $row;
    }

    /**
     * @return array<string,mixed>|null
     */
    public static function findInvitationByIdAndClinic(PDO $db, int $invitationId, int $clinicId): ?array
    {
        $stmt = $db->prepare(
            'SELECT * FROM staff_invitations WHERE id = :id AND clinic_id = :cid LIMIT 1'
        );
        $stmt->execute(['id' => $invitationId, 'cid' => $clinicId]);
        $row = $stmt->fetch(PDO::FETCH_ASSOC);

        return $row === false ? null : $row;
    }

    public static function insertInvitation(
        PDO $db,
        int $clinicId,
        string $email,
        string $name,
        ?string $phone,
        string $role,
        int $invitedBy,
        string $token
    ): int {
        $stmt = $db->prepare(
            'INSERT INTO staff_invitations
                (clinic_id, email, name, phone, role, invited_by, token, expires_at, status, created_at)
             VALUES (:clinic_id, :email, :name, :phone, :role, :invited_by, :token, DATE_ADD(NOW(), INTERVAL 7 DAY), \'pending\', NOW())'
        );
        $stmt->execute([
            'clinic_id' => $clinicId,
            'email' => $email,
            'name' => $name,
            'phone' => $phone,
            'role' => $role,
            'invited_by' => $invitedBy,
            'token' => $token,
        ]);

        return (int) $db->lastInsertId();
    }

    public static function markAccepted(PDO $db, int $invitationId): void
    {
        $stmt = $db->prepare(
            'UPDATE staff_invitations SET status = \'accepted\', accepted_at = NOW() WHERE id = :id'
        );
        $stmt->execute(['id' => $invitationId]);
    }

    public static function refreshInvitationToken(PDO $db, int $invitationId, string $newToken): void
    {
        $stmt = $db->prepare(
            'UPDATE staff_invitations
             SET token = :token, expires_at = DATE_ADD(NOW(), INTERVAL 7 DAY), status = \'pending\'
             WHERE id = :id'
        );
        $stmt->execute(['token' => $newToken, 'id' => $invitationId]);
    }

    /**
     * @return array<int, array<string,mixed>>
     */
    public static function listPendingForClinic(PDO $db, int $clinicId): array
    {
        $stmt = $db->prepare(
            'SELECT id, email, name, phone, role, created_at, expires_at
             FROM staff_invitations
             WHERE clinic_id = :cid AND status = \'pending\' AND expires_at > NOW()
             ORDER BY created_at DESC'
        );
        $stmt->execute(['cid' => $clinicId]);

        return $stmt->fetchAll(PDO::FETCH_ASSOC) ?: [];
    }

    /**
     * @return array<int, array<string,mixed>>
     */
    public static function listStaffMembers(PDO $db, int $clinicId): array
    {
        $stmt = $db->prepare(
            'SELECT id, name, email, phone, role, created_at
             FROM users
             WHERE clinic_id = :cid
               AND role IN (\'clinic_owner\', \'clinic_admin\', \'receptionist\')
             ORDER BY
               CASE role WHEN \'clinic_owner\' THEN 0 WHEN \'clinic_admin\' THEN 1 ELSE 2 END,
               created_at ASC'
        );
        $stmt->execute(['cid' => $clinicId]);

        return $stmt->fetchAll(PDO::FETCH_ASSOC) ?: [];
    }

    /**
     * @return array<string,mixed>|null
     */
    public static function findUserByEmail(PDO $db, string $email): ?array
    {
        $stmt = $db->prepare('SELECT * FROM users WHERE LOWER(email) = LOWER(:email) LIMIT 1');
        $stmt->execute(['email' => $email]);
        $row = $stmt->fetch(PDO::FETCH_ASSOC);

        return $row === false ? null : $row;
    }

    /**
     * @return array<string,mixed>|null
     */
    public static function findUserById(PDO $db, int $userId): ?array
    {
        $stmt = $db->prepare('SELECT * FROM users WHERE id = :id LIMIT 1');
        $stmt->execute(['id' => $userId]);
        $row = $stmt->fetch(PDO::FETCH_ASSOC);

        return $row === false ? null : $row;
    }

    public static function getClinicName(PDO $db, int $clinicId): ?string
    {
        $stmt = $db->prepare('SELECT name FROM clinics WHERE id = :id LIMIT 1');
        $stmt->execute(['id' => $clinicId]);
        $name = $stmt->fetchColumn();

        return $name !== false ? (string) $name : null;
    }
}
