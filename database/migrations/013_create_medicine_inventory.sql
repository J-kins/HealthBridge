-- Per-clinic medicine availability (clinic owners manage via API).
CREATE TABLE IF NOT EXISTS medicine_inventory (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    clinic_id INT UNSIGNED NOT NULL,
    medicine_id INT UNSIGNED NOT NULL,
    stock_status VARCHAR(32) NOT NULL,
    quantity INT UNSIGNED NULL,
    last_updated TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    UNIQUE KEY uniq_clinic_medicine (clinic_id, medicine_id),
    INDEX idx_mi_clinic (clinic_id),
    INDEX idx_mi_medicine (medicine_id)
);
