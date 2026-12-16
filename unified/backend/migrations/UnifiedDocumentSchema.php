<?php
declare(strict_types=1);

/** Additive migration PLAN. No connection, automatic execution, seed fees or user edits. */
final class UnifiedDocumentSchema
{
    public static function statements(string $driver): array
    {
        if (!in_array($driver,['mysql','sqlite'],true)) throw new InvalidArgumentException('Unsupported migration dialect.');
        $sequence=$driver==='mysql'?'BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY':'INTEGER PRIMARY KEY AUTOINCREMENT';
        $uid=$driver==='mysql'?'INT UNSIGNED':'INTEGER';
        $seq=$driver==='mysql'?'BIGINT UNSIGNED':'INTEGER';
        $suffix=$driver==='mysql'?' ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_bin':'';
        $tables=[
            'document_fee_versions'=>"sequence_id $sequence,id CHAR(32) NOT NULL UNIQUE,
                document_type VARCHAR(255) NOT NULL,amount_centavos INTEGER NOT NULL CHECK(amount_centavos BETWEEN 0 AND 2147483647),
                currency CHAR(3) NOT NULL CHECK(currency='PHP'),policy_ref VARCHAR(120) NOT NULL,actor_id $uid NOT NULL,
                operation_key CHAR(64) NOT NULL UNIQUE,payload_sha256 CHAR(64) NOT NULL,created_at DATETIME NOT NULL,
                FOREIGN KEY(actor_id) REFERENCES users(id)",
            'document_request_fees'=>"request_id $uid PRIMARY KEY,fee_version_id CHAR(32) NULL,
                amount_centavos INTEGER NULL CHECK(amount_centavos IS NULL OR amount_centavos BETWEEN 0 AND 2147483647),
                currency CHAR(3) NOT NULL CHECK(currency='PHP'),created_at DATETIME NOT NULL,
                CHECK((fee_version_id IS NULL AND amount_centavos IS NULL) OR (fee_version_id IS NOT NULL AND amount_centavos IS NOT NULL)),
                FOREIGN KEY(request_id) REFERENCES document_requests(id),FOREIGN KEY(fee_version_id) REFERENCES document_fee_versions(id)",
            'document_requester_checks'=>"sequence_id $sequence,id CHAR(32) NOT NULL UNIQUE,request_id $uid NOT NULL,
                owner_user_id $uid NULL,resident_id $uid NULL,actor_id $uid NOT NULL,
                outcome VARCHAR(20) NOT NULL CHECK(outcome IN ('verified','mismatch','manual_review')),
                reason_code VARCHAR(40) NOT NULL,policy_ref VARCHAR(120) NOT NULL,
                operation_key CHAR(64) NOT NULL UNIQUE,payload_sha256 CHAR(64) NOT NULL,created_at DATETIME NOT NULL,
                FOREIGN KEY(request_id) REFERENCES document_requests(id),FOREIGN KEY(owner_user_id) REFERENCES users(id),
                FOREIGN KEY(resident_id) REFERENCES residents(id),FOREIGN KEY(actor_id) REFERENCES users(id)",
            'document_receipts'=>"id CHAR(32) PRIMARY KEY,receipt_number VARCHAR(48) NOT NULL UNIQUE,
                request_id $uid NOT NULL UNIQUE,owner_user_id $uid NULL,resident_id $uid NULL,
                amount_centavos INTEGER NOT NULL CHECK(amount_centavos BETWEEN 0 AND 2147483647),currency CHAR(3) NOT NULL CHECK(currency='PHP'),
                payment_ref VARCHAR(120) NOT NULL UNIQUE,evidence_sha256 CHAR(64) NOT NULL,actor_id $uid NOT NULL,
                operation_key CHAR(64) NOT NULL UNIQUE,payload_sha256 CHAR(64) NOT NULL,created_at DATETIME NOT NULL,
                FOREIGN KEY(request_id) REFERENCES document_requests(id),FOREIGN KEY(owner_user_id) REFERENCES users(id),
                FOREIGN KEY(resident_id) REFERENCES residents(id),FOREIGN KEY(actor_id) REFERENCES users(id)",
            'document_receipt_events'=>"id CHAR(32) PRIMARY KEY,receipt_id CHAR(32) NOT NULL UNIQUE,
                kind VARCHAR(12) NOT NULL CHECK(kind IN ('refund','void')),ledger_ref VARCHAR(120) NOT NULL UNIQUE,
                evidence_sha256 CHAR(64) NOT NULL,actor_id $uid NOT NULL,reason_code VARCHAR(40) NOT NULL,
                operation_key CHAR(64) NOT NULL UNIQUE,payload_sha256 CHAR(64) NOT NULL,created_at DATETIME NOT NULL,
                FOREIGN KEY(receipt_id) REFERENCES document_receipts(id),FOREIGN KEY(actor_id) REFERENCES users(id)",
            'document_finance_audit'=>"id CHAR(32) PRIMARY KEY,actor_id $uid NOT NULL,request_id $uid NOT NULL,
                event_type VARCHAR(48) NOT NULL,metadata_json TEXT NOT NULL,created_at DATETIME NOT NULL,
                FOREIGN KEY(actor_id) REFERENCES users(id),FOREIGN KEY(request_id) REFERENCES document_requests(id)",
        ];
        $out=[];foreach($tables as $name=>$body) $out[]="CREATE TABLE $name ($body)$suffix";
        $out[]='CREATE INDEX idx_requester_current ON document_requester_checks(request_id,sequence_id)';
        $out[]='CREATE INDEX idx_fee_current ON document_fee_versions(document_type,sequence_id)';
        $out[]='CREATE INDEX idx_receipt_created ON document_receipts(created_at)';
        return $out;
    }
}
