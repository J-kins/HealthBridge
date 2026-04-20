<?php

declare(strict_types=1);

final class AppointmentValidator
{
    /**
     * @return array<string, string>
     */
    public static function validateCreate(array $input): array
    {
        $errors = [];
        $clinicId = isset($input['clinic_id']) ? (int) $input['clinic_id'] : 0;
        if ($clinicId < 1) {
            $errors['clinic_id'] = 'clinic_id must be a positive integer.';
        }

        $starts = trim((string) ($input['starts_at'] ?? ''));
        if ($starts === '') {
            $errors['starts_at'] = 'starts_at is required (ISO 8601 or Y-m-d H:i:s).';
        }

        $doctor = trim((string) ($input['doctor_name'] ?? 'General consultation'));
        if ($doctor === '') {
            $errors['doctor_name'] = 'doctor_name cannot be empty.';
        }

        return $errors;
    }
}
