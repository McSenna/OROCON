#!/usr/bin/env bash
# Owner-run: apply the official barangay fee schedule to oro_live_v2.
# Run on the VPS as root (MariaDB socket auth):  bash 20261213_official_fee_schedule.APPLY.sh
# Safe to re-run: types that already have a fee version are left unchanged.
set -euo pipefail
DB=oro_live_v2
STAMP=$(date -u +%Y%m%dT%H%M%SZ)
BACKUP=/root/fee_versions_backup_${STAMP}.sql

echo "== 1/3 Backup document_fee_versions -> ${BACKUP}"
mysqldump --single-transaction "$DB" document_fee_versions > "$BACKUP"
test -s "$BACKUP"

echo "== 2/3 Apply official fee schedule"
mysql "$DB" <<'SQL'
INSERT INTO document_fee_versions
    (id, document_type, amount_centavos, currency, policy_ref, actor_id, operation_key, payload_sha256, created_at)
SELECT MD5(CONCAT('official-fee-schedule-2026:', s.document_type)),
       s.document_type, s.amount_centavos, 'PHP', 'OFFICIAL-SCHEDULE-2026', a.id,
       SHA2(CONCAT('official-fee-schedule-2026:operation:', s.document_type), 256),
       SHA2(CONCAT('official-fee-schedule-2026:', s.document_type, ':', s.amount_centavos), 256),
       UTC_TIMESTAMP()
FROM (
    SELECT 'Barangay Business Clearance' AS document_type, 15000 AS amount_centavos
    UNION ALL SELECT 'Barangay Certification', 7000
    UNION ALL SELECT 'Certificate of Indigency', 0
) s
JOIN (SELECT MIN(id) AS id FROM users WHERE role = 'admin') a ON a.id IS NOT NULL
WHERE NOT EXISTS (SELECT 1 FROM document_fee_versions f WHERE f.document_type = s.document_type);
SQL

echo "== 3/3 Current fee per document (expect 15000 / 7000 / 0)"
mysql "$DB" -e "SELECT f.document_type, f.amount_centavos, f.policy_ref, f.created_at
  FROM document_fee_versions f
  WHERE f.sequence_id = (SELECT MAX(g.sequence_id) FROM document_fee_versions g WHERE g.document_type = f.document_type)
  ORDER BY f.document_type;"
echo "Done. Backup: ${BACKUP}"
