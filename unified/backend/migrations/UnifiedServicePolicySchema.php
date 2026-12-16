<?php
declare(strict_types=1);
/** Additive plan only. No migration is automatically run by a controller. */
final class UnifiedServicePolicySchema
{
    public static function statements(string $driver):array
    {
        if(!in_array($driver,['mysql','sqlite'],true))throw new InvalidArgumentException('Unsupported schema dialect.');
        $uid=$driver==='mysql'?'INT UNSIGNED':'INTEGER';
        $seq=$driver==='mysql'?'BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY':'INTEGER PRIMARY KEY AUTOINCREMENT';
        $suffix=$driver==='mysql'?' ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_bin':'';
        return [
            "CREATE TABLE document_request_policy_snapshots(request_id $uid PRIMARY KEY,policy_version VARCHAR(80) NOT NULL,policy_sha256 CHAR(64) NOT NULL,schema_json TEXT NOT NULL,created_at DATETIME NOT NULL,FOREIGN KEY(request_id) REFERENCES document_requests(id))$suffix",
            "CREATE TABLE document_requester_contexts(check_id CHAR(32) PRIMARY KEY,stage VARCHAR(20) NOT NULL CHECK(stage IN ('processing','pickup')),attendee_type VARCHAR(20) NOT NULL CHECK(attendee_type IN ('resident','representative')),proof_codes_json TEXT NOT NULL,requirements_json TEXT NOT NULL,request_context_sha256 CHAR(64) NOT NULL,policy_sha256 CHAR(64) NOT NULL,review_payload_sha256 CHAR(64) NOT NULL,previous_check_id CHAR(32) NULL,FOREIGN KEY(check_id) REFERENCES document_requester_checks(id),FOREIGN KEY(previous_check_id) REFERENCES document_requester_checks(id))$suffix",
            "CREATE TABLE document_eligibility_decisions(sequence_id $seq,id CHAR(32) NOT NULL UNIQUE,request_id $uid NOT NULL,actor_id $uid NOT NULL,request_context_sha256 CHAR(64) NOT NULL,policy_sha256 CHAR(64) NOT NULL,outcome VARCHAR(20) NOT NULL CHECK(outcome IN ('eligible','ineligible','manual_review')),reason_code VARCHAR(60) NOT NULL,source_evidence_sha256 CHAR(64) NOT NULL,operation_key CHAR(64) NOT NULL UNIQUE,payload_sha256 CHAR(64) NOT NULL,created_at DATETIME NOT NULL,FOREIGN KEY(request_id) REFERENCES document_requests(id),FOREIGN KEY(actor_id) REFERENCES users(id))$suffix",
            'CREATE INDEX idx_document_eligibility_current ON document_eligibility_decisions(request_id,sequence_id)',
        ];
    }
}
