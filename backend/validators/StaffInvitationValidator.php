<?php

declare(strict_types=1);

final class StaffInvitationValidator
{
    public const ROLES = ['clinic_admin', 'receptionist'];

    /**
     * @return array<string, string>
     */
    public static function validateInvite(array $input): array
    {
        $errors = [];
        $name = trim((string) ($input['name'] ?? ''));
        $email = trim((string) ($input['email'] ?? ''));
        $phone = isset($input['phone']) ? trim((string) $input['phone']) : '';
        $role = trim((string) ($input['role'] ?? 'clinic_admin'));

        if ($name === '' || strlen($name) < 2) {
            $errors['name'] = 'Name is required.';
        }

        if ($email === '' || !filter_var($email, FILTER_VALIDATE_EMAIL)) {
            $errors['email'] = 'Enter a valid email address.';
        }

        if ($phone !== '' && !self::isUgandaPhone($phone)) {
            $errors['phone'] = 'Use a valid Uganda phone format if provided.';
        }

        if (!in_array($role, self::ROLES, true)) {
            $errors['role'] = 'Role must be clinic_admin or receptionist.';
        }

        return $errors;
    }

    /**
     * @return array<string, string>
     */
    public static function validateAcceptNewUser(array $input): array
    {
        $errors = [];
        $token = trim((string) ($input['token'] ?? ''));
        $password = (string) ($input['password'] ?? '');
        $confirm = (string) ($input['password_confirmation'] ?? '');
        $phone = trim((string) ($input['phone'] ?? ''));

        if ($token === '') {
            $errors['token'] = 'Invitation token is required.';
        }

        if (strlen($password) < 8 || !preg_match('/\d/', $password)) {
            $errors['password'] = 'Password must be at least 8 characters with a number.';
        }

        if ($password !== $confirm) {
            $errors['password_confirmation'] = 'Passwords do not match.';
        }

        if ($phone !== '' && !self::isUgandaPhone($phone)) {
            $errors['phone'] = 'Use a valid Uganda phone format.';
        }

        return $errors;
    }

    /**
     * @return array<string, string>
     */
    public static function validateAcceptExistingUser(array $input): array
    {
        $errors = [];
        $token = trim((string) ($input['token'] ?? ''));
        $password = (string) ($input['password'] ?? '');

        if ($token === '') {
            $errors['token'] = 'Invitation token is required.';
        }

        if ($password === '') {
            $errors['password'] = 'Password is required to verify your account.';
        }

        return $errors;
    }

    private static function isUgandaPhone(string $phone): bool
    {
        return (bool) preg_match('/^(\+256|0)[0-9]{9}$/', $phone);
    }
}
