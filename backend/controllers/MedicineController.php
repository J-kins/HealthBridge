<?php

declare(strict_types=1);

require_once __DIR__ . '/../helpers/Database.php';
require_once __DIR__ . '/../helpers/Response.php';
require_once __DIR__ . '/../middleware/InputSanitizer.php';
require_once __DIR__ . '/../repositories/MedicineRepository.php';
require_once __DIR__ . '/../validators/MedicineInventoryValidator.php';

final class MedicineController
{
    /**
     * GET /api/clinics/medicines
     */
    public static function listInventory(PDO $db, array $user): void
    {
        $ctx = self::requireClinicOwner($db, $user);
        if ($ctx === null) {
            return;
        }

        $rows = MedicineRepository::listByClinic($db, $ctx['clinic_id']);
        $items = array_map(static function (array $r): array {
            return [
                'inventory_id' => (int) $r['inventory_id'],
                'medicine_id' => (int) $r['medicine_id'],
                'medicine_name' => (string) $r['medicine_name'],
                'medicine_description' => $r['medicine_description'] !== null ? (string) $r['medicine_description'] : null,
                'stock_status' => (string) $r['stock_status'],
                'quantity' => $r['quantity'] !== null ? (int) $r['quantity'] : null,
                'last_updated' => (string) $r['last_updated'],
            ];
        }, $rows);

        Response::success(['items' => $items]);
    }

    /**
     * POST /api/clinics/medicines
     */
    public static function addInventory(PDO $db, array $user): void
    {
        $ctx = self::requireClinicOwner($db, $user);
        if ($ctx === null) {
            return;
        }

        $raw = json_decode((string) file_get_contents('php://input'), true);
        $input = is_array($raw) ? InputSanitizer::sanitizeArray($raw) : [];

        $errors = MedicineInventoryValidator::validateCreatePayload($input);
        if ($errors !== []) {
            Response::error('Validation failed', 400, $errors);
            return;
        }

        $medicineId = (int) $input['medicine_id'];
        $stockStatus = (string) $input['stock_status'];
        $quantity = null;
        if (isset($input['quantity']) && $input['quantity'] !== '' && $input['quantity'] !== null) {
            $quantity = (int) $input['quantity'];
        }

        $medicine = MedicineRepository::findMedicineById($db, $medicineId);
        if ($medicine === null) {
            Response::error('Medicine not found', 404);
            return;
        }

        $existing = MedicineRepository::findInventoryByClinicAndMedicine($db, $ctx['clinic_id'], $medicineId);
        if ($existing !== null) {
            Response::error('This medicine is already in your inventory. Use update instead.', 409);
            return;
        }

        try {
            $newId = MedicineRepository::insertInventory($db, $ctx['clinic_id'], $medicineId, $stockStatus, $quantity);
            $row = MedicineRepository::findInventoryRow($db, $newId, $ctx['clinic_id']);
            if ($row === null) {
                Response::error('Could not load inventory record', 500);
                return;
            }

            Response::success(
                [
                    'inventory_id' => (int) $row['id'],
                    'medicine_id' => (int) $row['medicine_id'],
                    'medicine_name' => (string) $medicine['name'],
                    'stock_status' => (string) $row['stock_status'],
                    'quantity' => $row['quantity'] !== null ? (int) $row['quantity'] : null,
                    'last_updated' => (string) $row['last_updated'],
                ],
                201
            );
        } catch (Throwable $e) {
            Response::error('Could not save inventory', 500);
        }
    }

    /**
     * PUT /api/clinics/medicines/{inventoryId}
     */
    public static function updateInventory(PDO $db, array $user, int $inventoryId): void
    {
        $ctx = self::requireClinicOwner($db, $user);
        if ($ctx === null) {
            return;
        }

        $raw = json_decode((string) file_get_contents('php://input'), true);
        $input = is_array($raw) ? InputSanitizer::sanitizeArray($raw) : [];

        $errors = MedicineInventoryValidator::validateUpdatePayload($input);
        if ($errors !== []) {
            Response::error('Validation failed', 400, $errors);
            return;
        }

        $current = MedicineRepository::findInventoryRow($db, $inventoryId, $ctx['clinic_id']);
        if ($current === null) {
            Response::error('You don\'t own this inventory record', 403);
            return;
        }

        $stockStatus = (string) $input['stock_status'];
        $setQuantity = array_key_exists('quantity', $input);
        $quantity = null;
        if ($setQuantity) {
            $q = $input['quantity'];
            if ($q === null || $q === '') {
                $quantity = null;
            } else {
                $quantity = (int) $q;
            }
        } else {
            $quantity = $current['quantity'] !== null ? (int) $current['quantity'] : null;
        }

        $medicine = MedicineRepository::findMedicineById($db, (int) $current['medicine_id']);
        $medicineName = $medicine !== null ? (string) $medicine['name'] : 'Medicine';

        $oldStatus = (string) $current['stock_status'];

        try {
            MedicineRepository::updateInventory(
                $db,
                $inventoryId,
                $ctx['clinic_id'],
                $stockStatus,
                $quantity,
                $setQuantity
            );

            self::maybeNotifyRestock($db, $ctx['clinic_id'], $oldStatus, $stockStatus, $medicineName);

            $fresh = MedicineRepository::findInventoryRow($db, $inventoryId, $ctx['clinic_id']);
            if ($fresh === null) {
                Response::error('Could not load inventory record', 500);
                return;
            }

            Response::success([
                'inventory_id' => (int) $fresh['id'],
                'medicine_id' => (int) $fresh['medicine_id'],
                'medicine_name' => $medicineName,
                'stock_status' => (string) $fresh['stock_status'],
                'quantity' => $fresh['quantity'] !== null ? (int) $fresh['quantity'] : null,
                'last_updated' => (string) $fresh['last_updated'],
            ]);
        } catch (Throwable $e) {
            Response::error('Could not update inventory', 500);
        }
    }

    /**
     * PUT /api/clinics/medicines/bulk
     */
    public static function bulkUpsert(PDO $db, array $user): void
    {
        $ctx = self::requireClinicOwner($db, $user);
        if ($ctx === null) {
            return;
        }

        $raw = json_decode((string) file_get_contents('php://input'), true);
        $decoded = is_array($raw) ? $raw : [];
        $updates = isset($decoded['updates']) && is_array($decoded['updates']) ? $decoded['updates'] : [];

        $errors = MedicineInventoryValidator::validateBulkUpdates($updates);
        if ($errors !== []) {
            Response::error('Validation failed', 400, $errors);
            return;
        }

        foreach ($updates as $row) {
            $mid = (int) ($row['medicine_id'] ?? 0);
            if (MedicineRepository::findMedicineById($db, $mid) === null) {
                Response::error('Medicine not found', 404, ['medicine_id' => (string) $mid]);
                return;
            }
        }

        $created = 0;
        $updated = 0;

        try {
            $db->beginTransaction();

            foreach ($updates as $row) {
                $medicineId = (int) $row['medicine_id'];
                $stockStatus = (string) $row['stock_status'];
                $setQuantity = array_key_exists('quantity', $row);
                $quantity = null;
                if ($setQuantity) {
                    $q = $row['quantity'];
                    if ($q === null || $q === '') {
                        $quantity = null;
                    } else {
                        $quantity = (int) $q;
                    }
                }

                $existing = MedicineRepository::findInventoryByClinicAndMedicine($db, $ctx['clinic_id'], $medicineId);
                if ($existing === null) {
                    MedicineRepository::insertInventory($db, $ctx['clinic_id'], $medicineId, $stockStatus, $quantity);
                    ++$created;
                } else {
                    $oldStatus = (string) $existing['stock_status'];
                    $medicine = MedicineRepository::findMedicineById($db, $medicineId);
                    $medicineName = $medicine !== null ? (string) $medicine['name'] : 'Medicine';

                    MedicineRepository::updateInventoryByMedicine(
                        $db,
                        $ctx['clinic_id'],
                        $medicineId,
                        [
                            'stock_status' => $stockStatus,
                            'quantity' => $quantity,
                            'set_quantity' => $setQuantity,
                        ]
                    );
                    self::maybeNotifyRestock($db, $ctx['clinic_id'], $oldStatus, $stockStatus, $medicineName);
                    ++$updated;
                }
            }

            $db->commit();

            Response::success([
                'created' => $created,
                'updated' => $updated,
                'errors' => [],
            ]);
        } catch (Throwable $e) {
            if ($db->inTransaction()) {
                $db->rollBack();
            }
            Response::error('Bulk update failed', 500);
        }
    }

    /**
     * GET /api/medicines/search?q=
     */
    public static function searchMedicines(PDO $db, array $user): void
    {
        $ctx = self::requireClinicOwner($db, $user);
        if ($ctx === null) {
            return;
        }

        $q = isset($_GET['q']) ? trim((string) $_GET['q']) : '';
        if ($q === '') {
            Response::error('Query parameter q is required', 400);
            return;
        }

        $results = MedicineRepository::searchMedicinesNotInInventory($db, $ctx['clinic_id'], $q, 20);
        $items = array_map(static function (array $r): array {
            return [
                'id' => (int) $r['id'],
                'name' => (string) $r['name'],
                'description' => $r['description'] !== null ? (string) $r['description'] : null,
            ];
        }, $results);

        Response::success(['items' => $items]);
    }

    /**
     * @return array{user_id: int, clinic_id: int, role: string}|null
     */
    private static function requireClinicOwner(PDO $db, array $user): ?array
    {
        MedicineRepository::ensureTables($db);

        $stmt = $db->prepare('SELECT id, role, clinic_id FROM users WHERE id = :id LIMIT 1');
        $stmt->execute(['id' => (int) $user['user_id']]);
        $row = $stmt->fetch(PDO::FETCH_ASSOC);
        if ($row === false) {
            Response::error('Authentication required', 401);
            return null;
        }

        $role = (string) ($row['role'] ?? '');
        if ($role === 'receptionist') {
            Response::error('Your staff role cannot edit medicine inventory', 403);
            return null;
        }
        if (!in_array($role, ['clinic_owner', 'clinic_admin'], true)) {
            Response::error('Only clinic owners and admins can manage inventory', 403);
            return null;
        }

        $cid = $row['clinic_id'] ?? null;
        if ($cid === null || (int) $cid < 1) {
            Response::error('Complete clinic setup before adding medicines', 403);
            return null;
        }

        return [
            'user_id' => (int) $row['id'],
            'clinic_id' => (int) $cid,
            'role' => $role,
        ];
    }

    private static function maybeNotifyRestock(
        PDO $db,
        int $clinicId,
        string $oldStatus,
        string $newStatus,
        string $medicineName
    ): void {
        if ($oldStatus !== 'out_of_stock') {
            return;
        }
        if (!in_array($newStatus, ['in_stock', 'low'], true)) {
            return;
        }

        try {
            $check = $db->query("SHOW TABLES LIKE 'saved_clinics'");
            if ($check === false || $check->fetch() === false) {
                return;
            }

            $stmt = $db->prepare('SELECT DISTINCT user_id FROM saved_clinics WHERE clinic_id = :cid');
            $stmt->execute(['cid' => $clinicId]);
            $uids = $stmt->fetchAll(PDO::FETCH_COLUMN);
            if ($uids === []) {
                return;
            }

            $checkN = $db->query("SHOW TABLES LIKE 'notifications'");
            if ($checkN === false || $checkN->fetch() === false) {
                return;
            }

            $ins = $db->prepare(
                'INSERT INTO notifications (user_id, title, body, created_at)
                 VALUES (:user_id, :title, :body, NOW())'
            );
            $title = 'Medicine back in stock';
            $body = sprintf('%s is available again at a clinic you saved.', $medicineName);
            foreach ($uids as $uid) {
                $ins->execute([
                    'user_id' => (int) $uid,
                    'title' => $title,
                    'body' => $body,
                ]);
            }
        } catch (Throwable $e) {
            /* never break inventory save on notification failure */
        }
    }
}
