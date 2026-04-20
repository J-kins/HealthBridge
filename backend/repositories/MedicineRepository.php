<?php

declare(strict_types=1);

final class MedicineRepository
{
    public static function ensureTables(PDO $db): void
    {
        $db->exec(
            'CREATE TABLE IF NOT EXISTS medicines (
                id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
                name VARCHAR(180) NOT NULL,
                description VARCHAR(500) NULL,
                created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP
            )'
        );

        $descCol = $db->query("SHOW COLUMNS FROM medicines LIKE 'description'");
        if ($descCol && !$descCol->fetch()) {
            $db->exec('ALTER TABLE medicines ADD COLUMN description VARCHAR(500) NULL AFTER name');
        }

        $db->exec(
            'CREATE TABLE IF NOT EXISTS medicine_inventory (
                id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
                clinic_id INT UNSIGNED NOT NULL,
                medicine_id INT UNSIGNED NOT NULL,
                stock_status VARCHAR(32) NOT NULL,
                quantity INT UNSIGNED NULL,
                last_updated TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
                UNIQUE KEY uniq_clinic_medicine (clinic_id, medicine_id),
                INDEX idx_mi_clinic (clinic_id),
                INDEX idx_mi_medicine (medicine_id)
            )'
        );
    }

    /**
     * @return array<string,mixed>|null
     */
    public static function findMedicineById(PDO $db, int $medicineId): ?array
    {
        $stmt = $db->prepare('SELECT id, name, description FROM medicines WHERE id = :id LIMIT 1');
        $stmt->execute(['id' => $medicineId]);
        $row = $stmt->fetch(PDO::FETCH_ASSOC);

        return $row === false ? null : $row;
    }

    /**
     * @return array<string,mixed>|null
     */
    public static function findInventoryRow(PDO $db, int $inventoryId, int $clinicId): ?array
    {
        $stmt = $db->prepare(
            'SELECT id, clinic_id, medicine_id, stock_status, quantity, last_updated
             FROM medicine_inventory
             WHERE id = :id AND clinic_id = :clinic_id
             LIMIT 1'
        );
        $stmt->execute(['id' => $inventoryId, 'clinic_id' => $clinicId]);
        $row = $stmt->fetch(PDO::FETCH_ASSOC);

        return $row === false ? null : $row;
    }

    /**
     * @return array<string,mixed>|null
     */
    public static function findInventoryByClinicAndMedicine(PDO $db, int $clinicId, int $medicineId): ?array
    {
        $stmt = $db->prepare(
            'SELECT id, clinic_id, medicine_id, stock_status, quantity, last_updated
             FROM medicine_inventory
             WHERE clinic_id = :clinic_id AND medicine_id = :medicine_id
             LIMIT 1'
        );
        $stmt->execute(['clinic_id' => $clinicId, 'medicine_id' => $medicineId]);
        $row = $stmt->fetch(PDO::FETCH_ASSOC);

        return $row === false ? null : $row;
    }

    /**
     * @return array<int, array<string,mixed>>
     */
    public static function listByClinic(PDO $db, int $clinicId): array
    {
        $stmt = $db->prepare(
            'SELECT mi.id AS inventory_id, mi.medicine_id, mi.stock_status, mi.quantity, mi.last_updated,
                    m.name AS medicine_name, m.description AS medicine_description
             FROM medicine_inventory mi
             INNER JOIN medicines m ON m.id = mi.medicine_id
             WHERE mi.clinic_id = :clinic_id
             ORDER BY m.name ASC'
        );
        $stmt->execute(['clinic_id' => $clinicId]);

        return $stmt->fetchAll(PDO::FETCH_ASSOC) ?: [];
    }

    /**
     * @return array<int, array<string,mixed>>
     */
    public static function searchMedicinesNotInInventory(PDO $db, int $clinicId, string $query, int $limit = 20): array
    {
        $pattern = '%' . str_replace(['%', '_'], ['\\%', '\\_'], $query) . '%';
        $stmt = $db->prepare(
            'SELECT m.id, m.name, m.description
             FROM medicines m
             WHERE m.name LIKE :pattern
               AND m.id NOT IN (
                   SELECT medicine_id FROM medicine_inventory WHERE clinic_id = :clinic_id
               )
             ORDER BY m.name ASC
             LIMIT ' . (int) $limit
        );
        $stmt->execute(['pattern' => $pattern, 'clinic_id' => $clinicId]);

        return $stmt->fetchAll(PDO::FETCH_ASSOC) ?: [];
    }

    public static function insertInventory(
        PDO $db,
        int $clinicId,
        int $medicineId,
        string $stockStatus,
        ?int $quantity
    ): int {
        $stmt = $db->prepare(
            'INSERT INTO medicine_inventory (clinic_id, medicine_id, stock_status, quantity, last_updated)
             VALUES (:clinic_id, :medicine_id, :stock_status, :quantity, NOW())'
        );
        $stmt->execute([
            'clinic_id' => $clinicId,
            'medicine_id' => $medicineId,
            'stock_status' => $stockStatus,
            'quantity' => $quantity,
        ]);

        return (int) $db->lastInsertId();
    }

    public static function updateInventory(
        PDO $db,
        int $inventoryId,
        int $clinicId,
        string $stockStatus,
        ?int $quantity,
        bool $setQuantity
    ): void {
        if ($setQuantity) {
            $stmt = $db->prepare(
                'UPDATE medicine_inventory
                 SET stock_status = :stock_status, quantity = :quantity, last_updated = NOW()
                 WHERE id = :id AND clinic_id = :clinic_id'
            );
            $stmt->execute([
                'stock_status' => $stockStatus,
                'quantity' => $quantity,
                'id' => $inventoryId,
                'clinic_id' => $clinicId,
            ]);
        } else {
            $stmt = $db->prepare(
                'UPDATE medicine_inventory
                 SET stock_status = :stock_status, last_updated = NOW()
                 WHERE id = :id AND clinic_id = :clinic_id'
            );
            $stmt->execute([
                'stock_status' => $stockStatus,
                'id' => $inventoryId,
                'clinic_id' => $clinicId,
            ]);
        }
    }

    /**
     * @param array{stock_status: string, quantity: ?int, set_quantity: bool} $data
     */
    public static function updateInventoryByMedicine(
        PDO $db,
        int $clinicId,
        int $medicineId,
        array $data
    ): void {
        if ($data['set_quantity']) {
            $stmt = $db->prepare(
                'UPDATE medicine_inventory
                 SET stock_status = :stock_status, quantity = :quantity, last_updated = NOW()
                 WHERE clinic_id = :clinic_id AND medicine_id = :medicine_id'
            );
            $stmt->execute([
                'stock_status' => $data['stock_status'],
                'quantity' => $data['quantity'],
                'clinic_id' => $clinicId,
                'medicine_id' => $medicineId,
            ]);
        } else {
            $stmt = $db->prepare(
                'UPDATE medicine_inventory
                 SET stock_status = :stock_status, last_updated = NOW()
                 WHERE clinic_id = :clinic_id AND medicine_id = :medicine_id'
            );
            $stmt->execute([
                'stock_status' => $data['stock_status'],
                'clinic_id' => $clinicId,
                'medicine_id' => $medicineId,
            ]);
        }
    }
}
