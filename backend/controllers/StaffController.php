<?php

declare(strict_types=1);

require_once __DIR__ . '/../helpers/Database.php';
require_once __DIR__ . '/../helpers/Response.php';
require_once __DIR__ . '/../middleware/InputSanitizer.php';
require_once __DIR__ . '/../repositories/StaffRepository.php';
require_once __DIR__ . '/../validators/StaffInvitationValidator.php';
require_once __DIR__ . '/../services/JWTService.php';

final class StaffController
{
    /**
     * POST /api/clinics/staff/invite — clinic owner only.
     */
    public static function invite(PDO $db, array $jwtUser): void
    {
        StaffRepository::ensureTables($db);
        $owner = self::requireClinicOwnerOnly($db, $jwtUser);
        if ($owner === null) {
            return;
        }

        $raw = json_decode((string) file_get_contents('php://input'), true);
        $input = is_array($raw) ? InputSanitizer::sanitizeArray($raw) : [];

        $errors = StaffInvitationValidator::validateInvite($input);
        if ($errors !== []) {
            Response::error('Validation failed', 400, $errors);
            return;
        }

        $email = strtolower(trim((string) $input['email']));
        $name = trim((string) $input['name']);
        $phone = isset($input['phone']) ? trim((string) $input['phone']) : '';
        $phone = $phone === '' ? null : $phone;
        $role = trim((string) ($input['role'] ?? 'clinic_admin'));

        if (strtolower((string) ($owner['email'] ?? '')) === $email) {
            Response::error('You cannot invite yourself', 400);
            return;
        }

        $existing = StaffRepository::findUserByEmail($db, $email);
        if ($existing !== null) {
            $cid = isset($existing['clinic_id']) ? (int) $existing['clinic_id'] : 0;
            $r = (string) ($existing['role'] ?? 'patient');
            if ($cid > 0 && $cid !== (int) $owner['clinic_id']) {
                Response::error('This person already works at another clinic', 409);
                return;
            }
            if ($cid === (int) $owner['clinic_id'] && in_array($r, ['clinic_owner', 'clinic_admin', 'receptionist'], true)) {
                Response::error('This person is already staff at your clinic', 409);
                return;
            }
        }

        if (StaffRepository::findPendingInvitationByClinicAndEmail($db, (int) $owner['clinic_id'], $email) !== null) {
            Response::error('An invitation has already been sent to this email.', 409);
            return;
        }

        $token = bin2hex(random_bytes(32));

        try {
            $db->beginTransaction();
            $invId = StaffRepository::insertInvitation(
                $db,
                (int) $owner['clinic_id'],
                $email,
                $name,
                $phone,
                $role,
                (int) $owner['user_id'],
                $token
            );

            $clinicName = StaffRepository::getClinicName($db, (int) $owner['clinic_id']) ?? 'your clinic';
            if (!self::sendInvitationEmail($email, $name, $clinicName, $token)) {
                $db->rollBack();
                Response::error('Could not send invitation email. Try again later.', 500);
                return;
            }

            $db->commit();
        } catch (Throwable $e) {
            if ($db->inTransaction()) {
                $db->rollBack();
            }
            Response::error('Could not create invitation', 500);
            return;
        }

        Response::success(
            [
                'invitation_id' => $invId,
                'message' => 'Invitation sent.',
            ],
            201
        );
    }

    /**
     * GET /api/clinics/staff — list members + pending invitations (owner only).
     */
    public static function listStaff(PDO $db, array $jwtUser): void
    {
        StaffRepository::ensureTables($db);
        $owner = self::requireClinicOwnerOnly($db, $jwtUser);
        if ($owner === null) {
            return;
        }

        $cid = (int) $owner['clinic_id'];
        $members = StaffRepository::listStaffMembers($db, $cid);
        $outMembers = array_map(static function (array $u): array {
            $role = (string) ($u['role'] ?? '');
            return [
                'id' => (int) $u['id'],
                'name' => (string) $u['name'],
                'email' => (string) $u['email'],
                'phone' => (string) ($u['phone'] ?? ''),
                'role' => $role,
                'is_owner' => $role === 'clinic_owner',
                'joined_at' => (string) ($u['created_at'] ?? ''),
            ];
        }, $members);

        $pending = StaffRepository::listPendingForClinic($db, $cid);
        $outPending = array_map(static function (array $p): array {
            return [
                'id' => (int) $p['id'],
                'email' => (string) $p['email'],
                'name' => (string) $p['name'],
                'phone' => $p['phone'] !== null ? (string) $p['phone'] : null,
                'role' => (string) $p['role'],
                'invited_at' => (string) $p['created_at'],
                'expires_at' => (string) $p['expires_at'],
            ];
        }, $pending);

        Response::success([
            'members' => $outMembers,
            'pending_invitations' => $outPending,
        ]);
    }

    /**
     * POST /api/clinics/staff/invite/resend — body: { "invitation_id": int }
     */
    public static function resendInvite(PDO $db, array $jwtUser): void
    {
        StaffRepository::ensureTables($db);
        $owner = self::requireClinicOwnerOnly($db, $jwtUser);
        if ($owner === null) {
            return;
        }

        $raw = json_decode((string) file_get_contents('php://input'), true);
        $decoded = is_array($raw) ? $raw : [];
        $invitationId = isset($decoded['invitation_id']) ? (int) $decoded['invitation_id'] : 0;
        if ($invitationId < 1) {
            Response::error('invitation_id is required', 400);
            return;
        }

        $inv = StaffRepository::findInvitationByIdAndClinic($db, $invitationId, (int) $owner['clinic_id']);
        if ($inv === null) {
            Response::error('Invitation not found', 404);
            return;
        }

        $status = (string) ($inv['status'] ?? '');
        if ($status === 'accepted') {
            Response::error('Invitation already accepted', 400);
            return;
        }

        $newToken = bin2hex(random_bytes(32));
        $clinicName = StaffRepository::getClinicName($db, (int) $owner['clinic_id']) ?? 'your clinic';
        $email = (string) $inv['email'];
        $name = (string) $inv['name'];

        try {
            StaffRepository::refreshInvitationToken($db, $invitationId, $newToken);
            if (!self::sendInvitationEmail($email, $name, $clinicName, $newToken)) {
                Response::error('Could not send invitation email', 500);
                return;
            }
        } catch (Throwable $e) {
            Response::error('Could not resend invitation', 500);
            return;
        }

        Response::success(['message' => 'Invitation resent.']);
    }

    /**
     * DELETE /api/clinics/staff/{userId}
     */
    public static function removeStaff(PDO $db, array $jwtUser, int $targetUserId): void
    {
        StaffRepository::ensureTables($db);
        $owner = self::requireClinicOwnerOnly($db, $jwtUser);
        if ($owner === null) {
            return;
        }

        if ($targetUserId === (int) $owner['user_id']) {
            Response::error('Cannot remove the clinic owner', 403);
            return;
        }

        $target = StaffRepository::findUserById($db, $targetUserId);
        if ($target === null) {
            Response::error('User not found', 404);
            return;
        }

        if ((int) ($target['clinic_id'] ?? 0) !== (int) $owner['clinic_id']) {
            Response::error('This user is not staff at your clinic', 403);
            return;
        }

        $role = (string) ($target['role'] ?? '');
        if ($role === 'clinic_owner') {
            Response::error('Cannot remove the clinic owner', 403);
            return;
        }

        if (!in_array($role, ['clinic_admin', 'receptionist'], true)) {
            Response::error('This user is not removable staff', 400);
            return;
        }

        try {
            $stmt = $db->prepare(
                'UPDATE users SET clinic_id = NULL, role = \'patient\', invited_by = NULL WHERE id = :id'
            );
            $stmt->execute(['id' => $targetUserId]);

            self::notifyUser(
                $db,
                $targetUserId,
                'Clinic access removed',
                'You no longer have staff access to manage a clinic on HealthBridge.'
            );
            self::notifyUser(
                $db,
                (int) $owner['user_id'],
                'Staff removed',
                sprintf('%s no longer has staff access to your clinic.', (string) ($target['name'] ?? 'A staff member'))
            );
        } catch (Throwable $e) {
            Response::error('Could not remove staff', 500);
            return;
        }

        Response::success(['message' => 'Staff access removed.']);
    }

    /**
     * GET /api/staff/invitation?token= — public preview (no secrets).
     */
    public static function previewInvitation(PDO $db): void
    {
        StaffRepository::ensureTables($db);
        $token = isset($_GET['token']) ? trim((string) $_GET['token']) : '';
        if ($token === '') {
            Response::error('token query parameter is required', 400);
            return;
        }

        $inv = StaffRepository::findInvitationByToken($db, $token);
        if ($inv === null) {
            Response::error('Invitation not found', 404);
            return;
        }

        $status = (string) ($inv['status'] ?? '');
        if ($status === 'accepted') {
            Response::error('Invitation already accepted', 400);
            return;
        }

        if ($status !== 'pending') {
            Response::error('Invitation is no longer valid', 400);
            return;
        }

        $expires = strtotime((string) ($inv['expires_at'] ?? ''));
        if ($expires !== false && $expires < time()) {
            Response::error('Invitation has expired. Ask for a new one.', 400);
            return;
        }

        $clinicId = (int) ($inv['clinic_id'] ?? 0);
        $clinicName = StaffRepository::getClinicName($db, $clinicId) ?? 'Clinic';

        Response::success([
            'clinic_name' => $clinicName,
            'email' => (string) $inv['email'],
            'name' => (string) $inv['name'],
            'phone' => $inv['phone'] !== null ? (string) $inv['phone'] : null,
            'role' => (string) $inv['role'],
            'expires_at' => (string) $inv['expires_at'],
            'account_exists' => StaffRepository::findUserByEmail($db, (string) $inv['email']) !== null,
        ]);
    }

    /**
     * POST /api/staff/accept-invitation — public; creates account or links existing user.
     */
    public static function acceptInvitation(PDO $db, array $config): void
    {
        StaffRepository::ensureTables($db);
        $raw = json_decode((string) file_get_contents('php://input'), true);
        $input = is_array($raw) ? $raw : [];

        $token = trim((string) ($input['token'] ?? ''));
        if ($token === '') {
            Response::error('token is required', 400);
            return;
        }

        $inv = StaffRepository::findInvitationByToken($db, $token);
        if ($inv === null) {
            Response::error('Invitation not found', 404);
            return;
        }

        if ((string) ($inv['status'] ?? '') !== 'pending') {
            Response::error('Invitation already accepted', 400);
            return;
        }

        $expires = strtotime((string) ($inv['expires_at'] ?? ''));
        if ($expires !== false && $expires < time()) {
            Response::error('Invitation has expired. Ask for a new one.', 400);
            return;
        }

        $email = strtolower((string) $inv['email']);
        $clinicId = (int) $inv['clinic_id'];
        $role = (string) $inv['role'];
        $invitedBy = (int) $inv['invited_by'];
        $invitationId = (int) $inv['id'];

        $existing = StaffRepository::findUserByEmail($db, $email);

        if ($existing === null) {
            $errors = StaffInvitationValidator::validateAcceptNewUser($input);
            $name = trim((string) ($input['name'] ?? $inv['name']));
            $phone = trim((string) ($input['phone'] ?? $inv['phone'] ?? ''));
            if ($phone === '') {
                $errors['phone'] = 'Phone is required to create your account.';
            }
            if ($errors !== []) {
                Response::error('Validation failed', 400, $errors);
                return;
            }

            $password = (string) $input['password'];
            $hash = password_hash($password, PASSWORD_BCRYPT, ['cost' => 10]);
            if ($hash === false) {
                Response::error('Could not secure password', 500);
                return;
            }

            try {
                $db->beginTransaction();
                $stmt = $db->prepare(
                    'INSERT INTO users (name, email, phone, password_hash, role, clinic_id, is_verified, invited_by, email_verified_at, created_at)
                     VALUES (:name, :email, :phone, :ph, :role, :cid, 1, :invby, NOW(), NOW())'
                );
                $stmt->execute([
                    'name' => $name,
                    'email' => $email,
                    'phone' => $phone,
                    'ph' => $hash,
                    'role' => $role,
                    'cid' => $clinicId,
                    'invby' => $invitedBy,
                ]);
                $newId = (int) $db->lastInsertId();
                StaffRepository::markAccepted($db, $invitationId);
                $db->commit();

                self::afterAcceptNotifications($db, $clinicId, $newId, $invitedBy, (string) $inv['name']);
                self::jsonLoginSuccess($db, $config, $newId);
            } catch (Throwable $e) {
                if ($db->inTransaction()) {
                    $db->rollBack();
                }
                Response::error('Could not create account', 500);
            }
            return;
        }

        $errors = StaffInvitationValidator::validateAcceptExistingUser($input);
        if ($errors !== []) {
            Response::error('Validation failed', 400, $errors);
            return;
        }

        $password = (string) $input['password'];
        if (!password_verify($password, (string) ($existing['password_hash'] ?? ''))) {
            Response::error('Invalid password for this email', 401);
            return;
        }

        $exRole = (string) ($existing['role'] ?? 'patient');
        $exCid = isset($existing['clinic_id']) ? (int) $existing['clinic_id'] : 0;

        if ($exRole === 'clinic_owner' && $exCid > 0 && $exCid !== $clinicId) {
            Response::error('This account already owns a different clinic', 409);
            return;
        }

        if ($exCid > 0 && $exCid !== $clinicId) {
            Response::error('This person already works at another clinic', 409);
            return;
        }

        if ($exCid === $clinicId && in_array($exRole, ['clinic_admin', 'receptionist', 'clinic_owner'], true)) {
            Response::error('You already belong to this clinic', 400);
            return;
        }

        try {
            $db->beginTransaction();
            $stmt = $db->prepare(
                'UPDATE users SET clinic_id = :cid, role = :role, invited_by = :invby WHERE id = :id'
            );
            $stmt->execute([
                'cid' => $clinicId,
                'role' => $role,
                'invby' => $invitedBy,
                'id' => (int) $existing['id'],
            ]);
            StaffRepository::markAccepted($db, $invitationId);
            $db->commit();

            self::afterAcceptNotifications($db, $clinicId, (int) $existing['id'], $invitedBy, (string) $existing['name']);
            self::jsonLoginSuccess($db, $config, (int) $existing['id']);
        } catch (Throwable $e) {
            if ($db->inTransaction()) {
                $db->rollBack();
            }
            Response::error('Could not accept invitation', 500);
        }
    }

    /**
     * @return array{user_id: int, clinic_id: int, email: string}|null
     */
    private static function requireClinicOwnerOnly(PDO $db, array $jwtUser): ?array
    {
        $stmt = $db->prepare('SELECT id, email, role, clinic_id FROM users WHERE id = :id LIMIT 1');
        $stmt->execute(['id' => (int) $jwtUser['user_id']]);
        $row = $stmt->fetch(PDO::FETCH_ASSOC);
        if ($row === false) {
            Response::error('Authentication required', 401);
            return null;
        }

        if ((string) ($row['role'] ?? '') !== 'clinic_owner') {
            Response::error('Only clinic owner can invite staff', 403);
            return null;
        }

        $cid = $row['clinic_id'] ?? null;
        if ($cid === null || (int) $cid < 1) {
            Response::error('Complete clinic setup first', 403);
            return null;
        }

        return [
            'user_id' => (int) $row['id'],
            'clinic_id' => (int) $cid,
            'email' => (string) $row['email'],
        ];
    }

    private static function sendInvitationEmail(string $toEmail, string $toName, string $clinicName, string $token): bool
    {
        $base = $_ENV['APP_PUBLIC_URL'] ?? 'https://healthbridge.ug';
        $link = rtrim($base, '/') . '/#/staff/accept?token=' . urlencode($token);
        $line = sprintf(
            '[HealthBridge] Invite %s to %s — open: %s',
            $toName,
            $clinicName,
            $link
        );
        error_log($line);

        return true;
    }

    private static function notifyUser(PDO $db, int $userId, string $title, string $body): void
    {
        try {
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
            $ins = $db->prepare(
                'INSERT INTO notifications (user_id, title, body, created_at) VALUES (:uid, :t, :b, NOW())'
            );
            $ins->execute(['uid' => $userId, 't' => $title, 'b' => $body]);
        } catch (Throwable $e) {
            /* ignore */
        }
    }

    private static function afterAcceptNotifications(
        PDO $db,
        int $clinicId,
        int $staffUserId,
        int $ownerUserId,
        string $staffName
    ): void {
        $clinicName = StaffRepository::getClinicName($db, $clinicId) ?? 'the clinic';
        self::notifyUser(
            $db,
            $staffUserId,
            'Welcome to the team',
            sprintf('You have been added as staff at %s.', $clinicName)
        );
        self::notifyUser(
            $db,
            $ownerUserId,
            'Invitation accepted',
            sprintf('%s has accepted your invitation and can now help manage the clinic.', $staffName)
        );
    }

    private static function jsonLoginSuccess(PDO $db, array $config, int $userId): void
    {
        $stmt = $db->prepare(
            'SELECT id, name, email, phone, role, clinic_id, is_verified FROM users WHERE id = :id LIMIT 1'
        );
        $stmt->execute(['id' => $userId]);
        $u = $stmt->fetch(PDO::FETCH_ASSOC);
        if ($u === false) {
            Response::error('User not found', 500);
            return;
        }

        $token = JWTService::issue(
            [
                'user_id' => (int) $u['id'],
                'name' => (string) $u['name'],
                'email' => (string) $u['email'],
                'role' => (string) $u['role'],
                'clinic_id' => isset($u['clinic_id']) ? (int) $u['clinic_id'] : null,
                'is_verified' => (int) ($u['is_verified'] ?? 0),
            ],
            (string) ($config['jwt_secret'] ?? 'change-this-secret'),
            (int) ($config['jwt_expiry'] ?? 86400)
        );

        http_response_code(200);
        echo json_encode([
            'status' => 'success',
            'message' => 'Invitation accepted',
            'data' => [
                'user_id' => (int) $u['id'],
                'name' => (string) $u['name'],
                'email' => (string) $u['email'],
                'phone' => (string) ($u['phone'] ?? ''),
                'role' => (string) $u['role'],
                'clinic_id' => isset($u['clinic_id']) ? (int) $u['clinic_id'] : null,
                'is_verified' => (int) ($u['is_verified'] ?? 0) === 1,
                'token' => $token,
            ],
        ], JSON_UNESCAPED_SLASHES);
    }
}
