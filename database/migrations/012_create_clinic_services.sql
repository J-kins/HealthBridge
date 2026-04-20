CREATE TABLE IF NOT EXISTS clinic_services (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    clinic_id INT UNSIGNED NOT NULL,
    service_code VARCHAR(80) NOT NULL,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    UNIQUE KEY uniq_clinic_service_code (clinic_id, service_code),
    INDEX idx_clinic_services_clinic (clinic_id),
    CONSTRAINT fk_clinic_services_clinic FOREIGN KEY (clinic_id) REFERENCES clinics (id) ON DELETE CASCADE
);
