-- =============================================================================
-- 007_reference_data.sql
-- Converted from the MariaDB reference, PART 6: reference data.
--   ON DUPLICATE KEY UPDATE -> ON CONFLICT ... DO UPDATE
-- Idempotent: safe to re-run.
--
-- No administrator account is seeded here, matching the reference schema's
-- deliberate omission. Create one with `npm run db:create-admin`, which hashes
-- a password you choose. The official fee schedule is seeded in 008, after an
-- administrator exists, because the fee rows record that admin as the actor.
-- =============================================================================

-- Document types the application offers.
INSERT INTO document_types (name, description, is_active) VALUES
  ('Barangay Business Clearance', 'Business permit and compliance clearance.', true),
  ('Barangay Certification',      'Barangay certification for an approved purpose.', true),
  ('Certificate of Indigency',    'Certificate of indigency for an approved purpose.', true)
ON CONFLICT (lower(name)) DO UPDATE SET is_active = true;

-- Appointment officials directory.
INSERT INTO barangay_officials (full_name, position, is_active, appointment_eligible)
SELECT seed.full_name, seed.position, true, true
FROM (VALUES
  ('Hon. Mariano Oriel A. Maddela', 'Punong Barangay'),
  ('Hon. Jose Howard S. Guan',      'SK Chairman'),
  ('Hon. Josephine A. Bandola',     'Barangay Kagawad'),
  ('Hon. Joanne Marie Lee-Buban',   'Barangay Kagawad'),
  ('Hon. Eliza F. Cas',             'Barangay Kagawad'),
  ('Hon. Jalaloden D. Cawasatig',   'Barangay Kagawad'),
  ('Hon. Manuel L. Deladia',        'Barangay Kagawad'),
  ('Hon. Jose L. Lumbes',           'Barangay Kagawad'),
  ('Hon. Analiza B. Sultan',        'Barangay Kagawad')
) AS seed(full_name, position)
WHERE NOT EXISTS (
  SELECT 1 FROM barangay_officials existing
   WHERE lower(existing.full_name) = lower(seed.full_name)
);
