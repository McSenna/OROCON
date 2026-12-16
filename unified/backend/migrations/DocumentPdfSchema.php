<?php
declare(strict_types=1);
/** Additive plan only. Never executed by an HTTP request or at application startup. */
final class DocumentPdfSchema
{
 public static function statements(string $driver):array{
  if(!in_array($driver,['mysql','sqlite'],true))throw new InvalidArgumentException();
  $uid=$driver==='mysql'?'INT UNSIGNED':'INTEGER';$blob=$driver==='mysql'?'MEDIUMBLOB':'BLOB';$suffix=$driver==='mysql'?' ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_bin':'';
  return ["CREATE TABLE document_pdf_artifacts(id CHAR(32) PRIMARY KEY,request_id $uid NOT NULL,revision INTEGER NOT NULL,operation_key CHAR(64) NOT NULL UNIQUE,payload_sha256 CHAR(64) NOT NULL,context_sha256 CHAR(64) NOT NULL,pdf_sha256 CHAR(64) NOT NULL,draft_sha256 CHAR(64) NOT NULL,pdf_content $blob NOT NULL,draft_content $blob NOT NULL,metadata_json TEXT NOT NULL,generated_by $uid NOT NULL,generated_at DATETIME NOT NULL,UNIQUE(request_id,revision),FOREIGN KEY(request_id) REFERENCES document_requests(id),FOREIGN KEY(generated_by) REFERENCES users(id))$suffix",
   "CREATE TABLE document_pdf_heads(request_id $uid PRIMARY KEY,current_artifact_id CHAR(32) NULL,approved_artifact_id CHAR(32) NULL,last_revision INTEGER NOT NULL DEFAULT 0,FOREIGN KEY(request_id) REFERENCES document_requests(id),FOREIGN KEY(current_artifact_id) REFERENCES document_pdf_artifacts(id),FOREIGN KEY(approved_artifact_id) REFERENCES document_pdf_artifacts(id))$suffix",
   "CREATE TABLE document_pdf_events(id CHAR(32) PRIMARY KEY,request_id $uid NOT NULL,artifact_id CHAR(32) NOT NULL,actor_id $uid NOT NULL,event_type VARCHAR(48) NOT NULL,operation_key CHAR(64) NOT NULL UNIQUE,payload_sha256 CHAR(64) NOT NULL,metadata_json TEXT NOT NULL,created_at DATETIME NOT NULL,FOREIGN KEY(request_id) REFERENCES document_requests(id),FOREIGN KEY(artifact_id) REFERENCES document_pdf_artifacts(id),FOREIGN KEY(actor_id) REFERENCES users(id))$suffix"];
 }
}
