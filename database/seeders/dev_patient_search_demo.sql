-- Demo data for patient search (medicines, active clinics, inventory).
-- Run after migrations. Example:
--   mysql -h 127.0.0.1 -u root -p healthbridge < database/seeders/dev_patient_search_demo.sql
--
-- Demo clinic login (for owner portal tests): owner-demo@healthbridge.ug / password
-- (Uses Laravel-style bcrypt for the word "password".)

-- --- Medicines (skip if name already exists) ---
INSERT INTO medicines (name, description)
SELECT 'Paracetamol', 'Pain relief / fever' FROM DUAL
WHERE NOT EXISTS (SELECT 1 FROM medicines WHERE name = 'Paracetamol' LIMIT 1);
INSERT INTO medicines (name, description)
SELECT 'Amoxicillin', 'Antibiotic' FROM DUAL
WHERE NOT EXISTS (SELECT 1 FROM medicines WHERE name = 'Amoxicillin' LIMIT 1);
INSERT INTO medicines (name, description)
SELECT 'Metformin', 'Diabetes' FROM DUAL
WHERE NOT EXISTS (SELECT 1 FROM medicines WHERE name = 'Metformin' LIMIT 1);
INSERT INTO medicines (name, description)
SELECT 'Artemisinin-based combination therapy', 'Malaria treatment' FROM DUAL
WHERE NOT EXISTS (SELECT 1 FROM medicines WHERE name = 'Artemisinin-based combination therapy' LIMIT 1);

-- --- Demo clinic owners (password = "password") ---
INSERT INTO users (name, email, phone, password_hash, role, clinic_id, is_verified, email_verified_at)
SELECT 'Demo Owner One', 'owner-demo@healthbridge.ug', '+256700000001',
       '$2y$10$92IXUNpkjO0rOQ5byMi.Ye4oKoEa3Ro9llC/.og/at2.uheWG/igi',
       'clinic_owner', NULL, 1, NOW()
FROM DUAL
WHERE NOT EXISTS (SELECT 1 FROM users WHERE email = 'owner-demo@healthbridge.ug' LIMIT 1);

INSERT INTO users (name, email, phone, password_hash, role, clinic_id, is_verified, email_verified_at)
SELECT 'Demo Owner Two', 'owner2-demo@healthbridge.ug', '+256700000002',
       '$2y$10$92IXUNpkjO0rOQ5byMi.Ye4oKoEa3Ro9llC/.og/at2.uheWG/igi',
       'clinic_owner', NULL, 1, NOW()
FROM DUAL
WHERE NOT EXISTS (SELECT 1 FROM users WHERE email = 'owner2-demo@healthbridge.ug' LIMIT 1);

SET @owner1 := (SELECT id FROM users WHERE email = 'owner-demo@healthbridge.ug' LIMIT 1);
SET @owner2 := (SELECT id FROM users WHERE email = 'owner2-demo@healthbridge.ug' LIMIT 1);

-- --- Active clinics (Mbarara area coordinates) ---
INSERT INTO clinics (name, official_name, address, district, lat, lng, phone, status, owner_id, rating)
SELECT 'HealthBridge Demo Clinic', 'HealthBridge Demo Clinic Ltd', 'Plot 12, High Street', 'Mbarara', -0.605000, 30.654000, '+256700111222', 'active', @owner1, 4.5
FROM DUAL
WHERE @owner1 IS NOT NULL
  AND NOT EXISTS (SELECT 1 FROM clinics WHERE name = 'HealthBridge Demo Clinic' LIMIT 1);

INSERT INTO clinics (name, official_name, address, district, lat, lng, phone, status, owner_id, rating)
SELECT 'Mbarara Community Clinic', 'Mbarara Community Clinic', 'Ntungamo Road', 'Mbarara', -0.610000, 30.660000, '+256700333444', 'active', @owner2, 4.2
FROM DUAL
WHERE @owner2 IS NOT NULL
  AND NOT EXISTS (SELECT 1 FROM clinics WHERE name = 'Mbarara Community Clinic' LIMIT 1);

UPDATE users SET clinic_id = (SELECT id FROM clinics WHERE name = 'HealthBridge Demo Clinic' LIMIT 1)
WHERE email = 'owner-demo@healthbridge.ug' AND clinic_id IS NULL;

UPDATE users SET clinic_id = (SELECT id FROM clinics WHERE name = 'Mbarara Community Clinic' LIMIT 1)
WHERE email = 'owner2-demo@healthbridge.ug' AND clinic_id IS NULL;

-- --- Inventory (clinic 1 only: stock for medicine search demos) ---
INSERT INTO medicine_inventory (clinic_id, medicine_id, stock_status, quantity)
SELECT c.id, m.id, 'in_stock', 120
FROM clinics c
CROSS JOIN medicines m
WHERE c.name = 'HealthBridge Demo Clinic'
  AND m.name IN ('Paracetamol', 'Amoxicillin', 'Metformin')
  AND NOT EXISTS (
    SELECT 1 FROM medicine_inventory mi WHERE mi.clinic_id = c.id AND mi.medicine_id = m.id
  );

INSERT INTO medicine_inventory (clinic_id, medicine_id, stock_status, quantity)
SELECT c.id, m.id, 'low', 8
FROM clinics c
CROSS JOIN medicines m
WHERE c.name = 'HealthBridge Demo Clinic'
  AND m.name = 'Artemisinin-based combination therapy'
  AND NOT EXISTS (
    SELECT 1 FROM medicine_inventory mi WHERE mi.clinic_id = c.id AND mi.medicine_id = m.id
  );
