CREATE TABLE IF NOT EXISTS appointments (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    user_id INT UNSIGNED NOT NULL,
    clinic_id INT UNSIGNED NULL,
    clinic_name VARCHAR(180) NOT NULL,
    doctor_name VARCHAR(120) NOT NULL,
    starts_at DATETIME NOT NULL,
    status VARCHAR(30) NOT NULL DEFAULT 'scheduled',
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    INDEX idx_appt_user_time (user_id, starts_at, status),
    CONSTRAINT fk_appt_user FOREIGN KEY (user_id) REFERENCES users (id) ON DELETE CASCADE,
    CONSTRAINT fk_appt_clinic FOREIGN KEY (clinic_id) REFERENCES clinics (id) ON DELETE SET NULL
);
