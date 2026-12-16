-- =============================================================================
-- 008_official_fee_schedule.sql
-- Official fee schedule (owner-directed 2026-12-13), converted from the
-- MariaDB reference's final statement.
--
--   Barangay Business Clearance  PHP 150.00  = 15000 centavos
--   Barangay Certification       PHP  70.00  =  7000 centavos
--   Certificate of Indigency     PHP   0.00  =     0 centavos
--
-- Idempotent, and inserts only once an administrator exists: each fee version
-- records that administrator as the actor. On a database with no admin yet the
-- statement inserts nothing and the migration still succeeds — re-run
-- `npm run db:migrate` after creating one, or use `npm run db:seed-fees`.
--
--   MD5(CONCAT(...))        -> md5(...)
--   SHA2(CONCAT(...), 256)  -> encode(sha256(convert_to(..., 'UTF8')), 'hex')
--   UTC_TIMESTAMP()         -> now()   (the column is timestamptz)
-- =============================================================================

INSERT INTO document_fee_versions
  (id, document_type, amount_centavos, currency, policy_ref, actor_id,
   operation_key, payload_sha256, created_at)
SELECT
  md5('official-fee-schedule-2026:' || s.document_type),
  s.document_type,
  s.amount_centavos,
  'PHP',
  'OFFICIAL-SCHEDULE-2026',
  a.id,
  encode(sha256(convert_to('official-fee-schedule-2026:operation:' || s.document_type, 'UTF8')), 'hex'),
  encode(sha256(convert_to('official-fee-schedule-2026:' || s.document_type || ':' || s.amount_centavos, 'UTF8')), 'hex'),
  now()
FROM (VALUES
  ('Barangay Business Clearance', 15000),
  ('Barangay Certification',       7000),
  ('Certificate of Indigency',        0)
) AS s(document_type, amount_centavos)
JOIN (SELECT min(id) AS id FROM users WHERE role = 'admin') a ON a.id IS NOT NULL
WHERE NOT EXISTS (
  SELECT 1 FROM document_fee_versions f WHERE f.document_type = s.document_type
);
