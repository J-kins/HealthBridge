<?php

declare(strict_types=1);

final class MedicineInventoryValidator
{
    public const STOCK_STATUSES = ['in_stock', 'low', 'out_of_stock'];

    /**
     * @return array<string, string>
     */
    public static function validateCreatePayload(array $input): array
    {
        $errors = [];
        $mid = $input['medicine_id'] ?? null;
        if (!is_numeric($mid) || (int) $mid < 1) {
            $errors['medicine_id'] = 'medicine_id must be a positive integer.';
        }
        $status = isset($input['stock_status']) ? (string) $input['stock_status'] : '';
        if ($status === '' || !in_array($status, self::STOCK_STATUSES, true)) {
            $errors['stock_status'] = "Stock status must be one of: 'in_stock', 'low', 'out_of_stock'.";
        }
        $qty = $input['quantity'] ?? null;
        if ($qty !== null && $qty !== '') {
            if (!is_numeric($qty) || (int) $qty < 0) {
                $errors['quantity'] = 'Quantity cannot be negative.';
            }
        }

        return $errors;
    }

    /**
     * @return array<string, string>
     */
    public static function validateUpdatePayload(array $input): array
    {
        $errors = [];
        $status = isset($input['stock_status']) ? (string) $input['stock_status'] : '';
        if ($status === '' || !in_array($status, self::STOCK_STATUSES, true)) {
            $errors['stock_status'] = "Stock status must be one of: 'in_stock', 'low', 'out_of_stock'.";
        }
        if (array_key_exists('quantity', $input)) {
            $qty = $input['quantity'];
            if ($qty !== null && $qty !== '' && (!is_numeric($qty) || (int) $qty < 0)) {
                $errors['quantity'] = 'Quantity cannot be negative.';
            }
        }

        return $errors;
    }

    /**
     * @param array<int, array<string, mixed>> $updates
     * @return array<string, string>
     */
    public static function validateBulkUpdates(array $updates): array
    {
        $errors = [];
        if ($updates === []) {
            $errors['updates'] = 'updates array cannot be empty.';

            return $errors;
        }
        foreach ($updates as $i => $row) {
            if (!is_array($row)) {
                $errors["updates.$i"] = 'Each update must be an object.';

                continue;
            }
            $mid = $row['medicine_id'] ?? null;
            if (!is_numeric($mid) || (int) $mid < 1) {
                $errors["updates.$i.medicine_id"] = 'medicine_id must be a positive integer.';
            }
            $status = isset($row['stock_status']) ? (string) $row['stock_status'] : '';
            if ($status === '' || !in_array($status, self::STOCK_STATUSES, true)) {
                $errors["updates.$i.stock_status"] = 'Invalid stock_status.';
            }
            $qty = $row['quantity'] ?? null;
            if ($qty !== null && $qty !== '' && (!is_numeric($qty) || (int) $qty < 0)) {
                $errors["updates.$i.quantity"] = 'Quantity cannot be negative.';
            }
        }

        return $errors;
    }
}
