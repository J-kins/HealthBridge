CREATE TABLE IF NOT EXISTS staff_invitations (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    clinic_id INT UNSIGNED NOT NULL,
    email VARCHAR(190) NOT NULL,
    name VARCHAR(120) NOT NULL,
    phone VARCHAR(20) NULL,
    role VARCHAR(30) NOT NULL,
    invited_by INT UNSIGNED NOT NULL,
    token VARCHAR(64) NOT NULL,
    expires_at TIMESTAMP NOT NULL,
    status VARCHAR(20) NOT NULL DEFAULT 'pending',
    accepted_at TIMESTAMP NULL DEFAULT NULL,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    UNIQUE KEY uniq_staff_inv_token (token),
    INDEX idx_staff_inv_clinic (clinic_id),
    INDEX idx_staff_inv_email (email),
    INDEX idx_staff_inv_clinic_email_status (clinic_id, email, status)
);
