<?php

declare(strict_types=1);

final class UserValidator
{
    public static function validateSignup(array $data): array
    {
        $errors = [];

        $name = (string) ($data['name'] ?? '');
        $email = (string) ($data['email'] ?? '');
        $phone = (string) ($data['phone'] ?? '');
        $password = (string) ($data['password'] ?? '');

        if ($name === '' || !preg_match('/^[a-zA-Z\s]+$/', $name)) {
            $errors['name'] = 'Name is required and must contain only letters and spaces.';
        }

        if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
            $errors['email'] = 'Enter a valid email address.';
        }

        if (!self::isValidUgandaPhone($phone)) {
            $errors['phone'] = 'Enter a valid Uganda phone number (+256... or 07...).';
        }

        if (strlen($password) < 8 || !preg_match('/\d/', $password)) {
            $errors['password'] = 'Password must be at least 8 characters and include at least one number.';
        }

        return $errors;
    }

    /**
     * Validation for POST /api/auth/register (clinic owner).
     *
     * @return array<string,string>
     */
    public static function validateClinicOwnerRegister(array $data): array
    {
        $errors = [];

        $name = (string) ($data['name'] ?? '');
        $email = (string) ($data['email'] ?? '');
        $phone = (string) ($data['phone'] ?? '');
        $password = (string) ($data['password'] ?? '');
        $passwordConfirmation = (string) ($data['password_confirmation'] ?? '');

        if ($name === '' || strlen($name) < 3) {
            $errors['name'] = 'Full name is required and must be at least 3 characters.';
        } elseif (!preg_match('/^[a-zA-Z\s.\-]+$/', $name)) {
            $errors['name'] = 'Name may only contain letters, spaces, periods, and hyphens.';
        }

        if ($email === '') {
            $errors['email'] = 'Email is required.';
        } elseif (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
            $errors['email'] = 'Invalid email format.';
        }

        if ($phone === '') {
            $errors['phone'] = 'Phone number is required.';
        } elseif (!self::isValidUgandaPhoneRegister($phone)) {
            $errors['phone'] = 'Invalid Uganda phone number.';
        }

        if ($password === '') {
            $errors['password'] = 'Password is required.';
        } elseif (strlen($password) < 8) {
            $errors['password'] = 'Password must be at least 8 characters.';
        } elseif (!preg_match('/[0-9]/', $password)) {
            $errors['password'] = 'Password must contain at least one number.';
        }

        if ($passwordConfirmation === '') {
            $errors['password_confirmation'] = 'Password confirmation is required.';
        } elseif ($password !== $passwordConfirmation) {
            $errors['password_confirmation'] = 'Password confirmation does not match.';
        }

        return $errors;
    }

    private static function isValidUgandaPhone(string $phone): bool
    {
        return (bool) preg_match('/^(\+256\d{9}|07\d{8})$/', $phone);
    }

    private static function isValidUgandaPhoneRegister(string $phone): bool
    {
        return (bool) preg_match('/^(\+256|0)[0-9]{9}$/', $phone);
    }
}
