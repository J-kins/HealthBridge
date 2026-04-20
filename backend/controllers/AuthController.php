<?php

declare(strict_types=1);

require_once __DIR__ . '/../helpers/Database.php';
require_once __DIR__ . '/../helpers/Response.php';
require_once __DIR__ . '/../middleware/InputSanitizer.php';
require_once __DIR__ . '/../validators/UserValidator.php';
require_once __DIR__ . '/../services/JWTService.php';

final class AuthController
{
    /**
     * POST /api/auth/register — clinic owner only (spec).
     * Does not return JWT or verification token in the response body.
     */
    public static function register(array $config): void
    {
        $rawBody = file_get_contents('php://input');
        $decoded = json_decode($rawBody ?: '{}', true);
        $decoded = is_array($decoded) ? $decoded : [];

        $password = self::rawString($decoded, 'password');
        $passwordConfirmation = self::rawString($decoded, 'password_confirmation');
        $sanitized = InputSanitizer::sanitizeArray($decoded);
        $sanitized['password'] = $password;
        $sanitized['password_confirmation'] = $passwordConfirmation;

        $errors = UserValidator::validateClinicOwnerRegister($sanitized);
        if (!empty($errors)) {
            Response::error('Validation failed', 400, $errors);
            return;
        }

        $name = (string) $sanitized['name'];
        $email = strtolower((string) $sanitized['email']);
        $phone = (string) $sanitized['phone'];
        $passwordPlain = $password;

        try {
            $db = Database::connection();
            self::ensureFailedLoginsTable($db);
            self::ensureUsersColumns($db);
            self::ensureEmailVerificationTable($db);

            $checkStmt = $db->prepare('SELECT id FROM users WHERE email = :email LIMIT 1');
            $checkStmt->execute(['email' => $email]);
            if ($checkStmt->fetch()) {
                Response::error('Email already registered', 409);
                return;
            }

            $passwordHash = password_hash($passwordPlain, PASSWORD_BCRYPT, ['cost' => 10]);
            if ($passwordHash === false) {
                Response::error('Could not secure password', 500);
                return;
            }

            $db->beginTransaction();

            $insertStmt = $db->prepare(
                'INSERT INTO users (name, email, phone, password_hash, role, is_verified, email_verified_at, created_at)
                 VALUES (:name, :email, :phone, :password_hash, :role, 0, NULL, NOW())'
            );
            $insertStmt->execute([
                'name' => $name,
                'email' => $email,
                'phone' => $phone,
                'password_hash' => $passwordHash,
                'role' => 'clinic_owner',
            ]);
            $userId = (int) $db->lastInsertId();

            $verificationToken = bin2hex(random_bytes(32));
            $verifyStmt = $db->prepare(
                'INSERT INTO email_verifications (user_id, token, expires_at, created_at)
                 VALUES (:user_id, :token, DATE_ADD(NOW(), INTERVAL 24 HOUR), NOW())'
            );
            $verifyStmt->execute([
                'user_id' => $userId,
                'token' => $verificationToken,
            ]);

            $db->commit();

            http_response_code(201);
            echo json_encode([
                'status' => 'success',
                'message' => 'Account created. Please verify your email to continue setting up your clinic.',
                'redirect' => '/verify-email-pending',
                'data' => [
                    'user_id' => $userId,
                ],
            ], JSON_UNESCAPED_SLASHES);
        } catch (Throwable $exception) {
            if (isset($db) && $db->inTransaction()) {
                $db->rollBack();
            }
            Response::error('Something went wrong. Try again.', 500);
        }
    }

    /**
     * POST /api/auth/signup — patient registration (legacy / simple path).
     */
    public static function signup(array $config): void
    {
        $rawBody = file_get_contents('php://input');
        $decoded = json_decode($rawBody ?: '{}', true);
        $input = is_array($decoded) ? InputSanitizer::sanitizeArray($decoded) : [];

        $errors = UserValidator::validateSignup($input);
        if (!empty($errors)) {
            Response::error('Validation failed', 400, $errors);
            return;
        }

        $name = (string) $input['name'];
        $email = strtolower((string) $input['email']);
        $phone = (string) $input['phone'];
        $password = (string) ($decoded['password'] ?? '');

        try {
            $db = Database::connection();
            self::ensureFailedLoginsTable($db);
            self::ensureUsersColumns($db);

            $checkStmt = $db->prepare('SELECT id FROM users WHERE email = :email LIMIT 1');
            $checkStmt->execute(['email' => $email]);
            if ($checkStmt->fetch()) {
                Response::error('Email already registered', 409);
                return;
            }

            $passwordHash = password_hash($password, PASSWORD_BCRYPT, ['cost' => 10]);
            if ($passwordHash === false) {
                Response::error('Could not secure password', 500);
                return;
            }

            $insertStmt = $db->prepare(
                'INSERT INTO users (name, email, phone, password_hash, role, is_verified, email_verified_at, created_at)
                 VALUES (:name, :email, :phone, :password_hash, :role, 1, NOW(), NOW())'
            );

            $insertStmt->execute([
                'name' => $name,
                'email' => $email,
                'phone' => $phone,
                'password_hash' => $passwordHash,
                'role' => 'patient',
            ]);

            $userId = (int) $db->lastInsertId();
            $token = JWTService::issue(
                ['user_id' => $userId, 'email' => $email, 'role' => 'patient', 'is_verified' => 1],
                (string) ($config['jwt_secret'] ?? 'change-this-secret'),
                (int) ($config['jwt_expiry'] ?? 86400)
            );

            http_response_code(201);
            echo json_encode([
                'status' => 'success',
                'message' => 'Account created successfully',
                'data' => [
                    'user_id' => $userId,
                    'name' => $name,
                    'email' => $email,
                    'role' => 'patient',
                    'is_verified' => true,
                    'token' => $token,
                ],
            ], JSON_UNESCAPED_SLASHES);
        } catch (Throwable $exception) {
            Response::error('Something went wrong. Try again.', 500);
        }
    }

    public static function verifyEmail(array $config): void
    {
        $token = (string) ($_GET['token'] ?? '');
        if ($token === '') {
            Response::error('Invalid or expired verification link', 400);
            return;
        }

        try {
            $db = Database::connection();
            self::ensureUsersColumns($db);
            self::ensureEmailVerificationTable($db);

            $stmt = $db->prepare(
                'SELECT user_id, expires_at
                 FROM email_verifications
                 WHERE token = :token
                 LIMIT 1'
            );
            $stmt->execute(['token' => $token]);
            $verification = $stmt->fetch(PDO::FETCH_ASSOC);
            if (!$verification) {
                Response::error('Invalid or expired verification link', 400);
                return;
            }

            $expiresAt = strtotime((string) $verification['expires_at']);
            if ($expiresAt === false || $expiresAt < time()) {
                Response::error('Invalid or expired verification link', 400);
                return;
            }

            $userId = (int) $verification['user_id'];
            $db->prepare(
                'UPDATE users SET is_verified = 1, email_verified_at = NOW() WHERE id = :id'
            )->execute(['id' => $userId]);
            $db->prepare('DELETE FROM email_verifications WHERE token = :token')
                ->execute(['token' => $token]);

            $userStmt = $db->prepare('SELECT id, name, email, phone, role, clinic_id FROM users WHERE id = :id LIMIT 1');
            $userStmt->execute(['id' => $userId]);
            $user = $userStmt->fetch(PDO::FETCH_ASSOC);
            if (!$user) {
                Response::error('User not found', 404);
                return;
            }

            $jwt = JWTService::issue(
                [
                    'user_id' => (int) $user['id'],
                    'name' => (string) $user['name'],
                    'email' => (string) $user['email'],
                    'role' => (string) $user['role'],
                    'clinic_id' => isset($user['clinic_id']) ? (int) $user['clinic_id'] : null,
                    'is_verified' => 1,
                ],
                (string) ($config['jwt_secret'] ?? 'change-this-secret'),
                (int) ($config['jwt_expiry'] ?? 86400)
            );

            Response::success([
                'message' => 'Email verified successfully',
                'token' => $jwt,
                'user' => [
                    'user_id' => (int) $user['id'],
                    'name' => (string) $user['name'],
                    'email' => (string) $user['email'],
                    'phone' => (string) $user['phone'],
                    'role' => (string) $user['role'],
                    'clinic_id' => isset($user['clinic_id']) ? (int) $user['clinic_id'] : null,
                    'is_verified' => true,
                ],
                'redirect' => '/clinic/setup',
            ]);
        } catch (Throwable $exception) {
            Response::error('Could not verify email', 500);
        }
    }

    public static function login(array $config): void
    {
        $rawBody = file_get_contents('php://input');
        $decoded = json_decode($rawBody ?: '{}', true);
        $input = is_array($decoded) ? InputSanitizer::sanitizeArray($decoded) : [];

        $email = strtolower((string) ($input['email'] ?? ''));
        $password = (string) ($decoded['password'] ?? '');
        $ipAddress = (string) ($_SERVER['REMOTE_ADDR'] ?? 'unknown');

        if (!filter_var($email, FILTER_VALIDATE_EMAIL) || $password === '') {
            Response::error('Validation failed', 400, ['message' => 'Enter a valid email and password.']);
            return;
        }

        try {
            $db = Database::connection();
            self::ensureFailedLoginsTable($db);
            self::ensureUsersColumns($db);

            $windowMinutes = 15;
            $maxAttempts = 5;
            $attemptStmt = $db->prepare(
                'SELECT COUNT(*) AS attempts
                 FROM failed_logins
                 WHERE email = :email
                   AND ip_address = :ip
                   AND attempted_at >= (NOW() - INTERVAL :window MINUTE)'
            );
            $attemptStmt->bindValue('email', $email);
            $attemptStmt->bindValue('ip', $ipAddress);
            $attemptStmt->bindValue('window', $windowMinutes, PDO::PARAM_INT);
            $attemptStmt->execute();
            $attempts = (int) (($attemptStmt->fetch()['attempts'] ?? 0));

            if ($attempts >= $maxAttempts) {
                Response::error('Account temporarily locked', 429);
                return;
            }

            $userStmt = $db->prepare(
                'SELECT id, name, email, phone, password_hash, role, clinic_id, is_verified
                 FROM users
                 WHERE email = :email
                 LIMIT 1'
            );
            $userStmt->execute(['email' => $email]);
            $user = $userStmt->fetch();

            if (!$user || !password_verify($password, (string) ($user['password_hash'] ?? ''))) {
                self::recordFailedLogin($db, $email, $ipAddress);
                Response::error('Invalid credentials', 401);
                return;
            }

            if ((string) ($user['role'] ?? '') === 'clinic_owner' && (int) ($user['is_verified'] ?? 0) !== 1) {
                Response::error('Please verify your email before setting up a clinic', 403);
                return;
            }

            $clearAttemptsStmt = $db->prepare('DELETE FROM failed_logins WHERE email = :email AND ip_address = :ip');
            $clearAttemptsStmt->execute(['email' => $email, 'ip' => $ipAddress]);

            $updateLoginStmt = $db->prepare('UPDATE users SET last_login = NOW() WHERE id = :id');
            $updateLoginStmt->execute(['id' => $user['id']]);

            $token = JWTService::issue(
                [
                    'user_id' => (int) $user['id'],
                    'name' => (string) $user['name'],
                    'email' => (string) $user['email'],
                    'role' => (string) $user['role'],
                    'clinic_id' => isset($user['clinic_id']) ? (int) $user['clinic_id'] : null,
                    'is_verified' => (int) ($user['is_verified'] ?? 0),
                ],
                (string) ($config['jwt_secret'] ?? 'change-this-secret'),
                (int) ($config['jwt_expiry'] ?? 86400)
            );

            echo json_encode([
                'status' => 'success',
                'message' => 'Login successful',
                'data' => [
                    'user_id' => (int) $user['id'],
                    'name' => (string) $user['name'],
                    'email' => (string) $user['email'],
                    'phone' => (string) $user['phone'],
                    'role' => (string) $user['role'],
                    'clinic_id' => isset($user['clinic_id']) ? (int) $user['clinic_id'] : null,
                    'is_verified' => (int) ($user['is_verified'] ?? 0) === 1,
                    'token' => $token,
                ],
            ], JSON_UNESCAPED_SLASHES);
        } catch (Throwable $exception) {
            Response::error('Internal server error', 500);
        }
    }

    private static function rawString(array $decoded, string $key): string
    {
        if (!isset($decoded[$key]) || !is_string($decoded[$key])) {
            return '';
        }

        return $decoded[$key];
    }

    private static function ensureFailedLoginsTable(PDO $db): void
    {
        $db->exec(
            'CREATE TABLE IF NOT EXISTS failed_logins (
                id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
                email VARCHAR(190) NOT NULL,
                ip_address VARCHAR(64) NOT NULL,
                attempted_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
                INDEX idx_failed_login_lookup (email, ip_address, attempted_at)
            )'
        );
    }

    private static function ensureUsersColumns(PDO $db): void
    {
        $stmt = $db->query("SHOW COLUMNS FROM users LIKE 'last_login'");
        if (!$stmt->fetch()) {
            $db->exec('ALTER TABLE users ADD COLUMN last_login TIMESTAMP NULL DEFAULT NULL');
        }

        $isVerifiedCol = $db->query("SHOW COLUMNS FROM users LIKE 'is_verified'");
        if (!$isVerifiedCol->fetch()) {
            $db->exec('ALTER TABLE users ADD COLUMN is_verified TINYINT(1) NOT NULL DEFAULT 0');
        }

        $emailVerifiedAtCol = $db->query("SHOW COLUMNS FROM users LIKE 'email_verified_at'");
        if (!$emailVerifiedAtCol->fetch()) {
            $db->exec('ALTER TABLE users ADD COLUMN email_verified_at TIMESTAMP NULL DEFAULT NULL');
        }

        $clinicIdCol = $db->query("SHOW COLUMNS FROM users LIKE 'clinic_id'");
        if (!$clinicIdCol->fetch()) {
            $db->exec('ALTER TABLE users ADD COLUMN clinic_id INT UNSIGNED NULL');
        }
    }

    private static function ensureEmailVerificationTable(PDO $db): void
    {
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
    }

    private static function recordFailedLogin(PDO $db, string $email, string $ipAddress): void
    {
        $insertFailedStmt = $db->prepare(
            'INSERT INTO failed_logins (email, ip_address, attempted_at)
             VALUES (:email, :ip, NOW())'
        );
        $insertFailedStmt->execute(['email' => $email, 'ip' => $ipAddress]);
    }
}
