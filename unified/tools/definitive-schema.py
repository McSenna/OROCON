"""Prepare unified-only schema source; NEVER connects to a database/applies DDL."""
from pathlib import Path
r=Path(__file__).resolve().parents[1];p=r/'backend/migrations/20261129_registration_intake_a2.sql';t=p.read_text()
start=t.index('CREATE TRIGGER ri_evidence_immutable');end=t.index('-- @statement',start)
old=t[start:end];assert 'OLD.processed_at IS NOT NULL'in old
columns=['id','public_id','revision_id','side','storage_reference','mime','byte_count','content_sha256','declared_capture_source','created_at','extraction_id','extraction_outcome','observed_fields_json','recognized_type','issues_json','parser_version','completeness_label','processing_ms','processed_at','purge_after']
same=' AND '.join('(OLD.'+c+' <=> NEW.'+c+')'for c in columns)
body="""CREATE TRIGGER ri_evidence_immutable BEFORE UPDATE ON registration_intake_evidence FOR EACH ROW
retention_guard: BEGIN
 DECLARE sealed DATETIME(6);
 IF NOT (OLD.retention_state <=> NEW.retention_state) OR NOT (OLD.purged_at <=> NEW.purged_at) THEN
  IF OLD.retention_state='retained' AND NEW.retention_state='purged' AND OLD.purged_at IS NULL AND NEW.purged_at IS NOT NULL
   AND SAME_COLUMNS
   AND EXISTS(SELECT 1 FROM registration_intake_operations o WHERE o.revision=(SELECT r.revision FROM registration_intake_revisions r WHERE r.id=OLD.revision_id)
    AND o.intake_id=(SELECT r.intake_id FROM registration_intake_revisions r WHERE r.id=OLD.revision_id) AND o.action='retention_deleted' AND o.status='succeeded'
    AND JSON_UNQUOTE(JSON_EXTRACT(o.response_schema_json,'$.evidence_id'))=OLD.public_id) THEN
   LEAVE retention_guard;
  END IF;
  SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT='INTAKE_RETENTION_AUTHORIZATION_REQUIRED';
 END IF;
 SELECT sealed_at INTO sealed FROM registration_intake_revisions WHERE id=OLD.revision_id;
 ORIGINAL_CONDITION
END;
""".replace('SAME_COLUMNS',same)
original=old[old.index(' IF NOT'):old.rindex('END;')].strip()
body=body.replace(' ORIGINAL_CONDITION',original)
p.write_text(t[:start]+body+t[end:],encoding='utf-8',newline='\n')
upgrade=r/'backend/migrations/20261203_registration_completion.sql'
with upgrade.open('x',encoding='utf-8')as f:
    f.write('-- PREPARED ONLY. Old-index schema upgrade; NOT production authorization.\n-- Verify old unique index exists and new index is absent BEFORE execution.\n-- Fresh schemas already use revised base migrations: DO NOT APPLY THIS UPGRADE there.\n-- MariaDB implicit DDL commit: stop on partial state, no automatic repair/down.\n-- @statement\nALTER TABLE registration_kyc_attempts ADD UNIQUE KEY uq_rka_intake_revision(intake_id,revision);\n-- @statement\nALTER TABLE registration_kyc_attempts DROP INDEX uq_rka_intake;\n-- @statement\nDROP TRIGGER ri_evidence_immutable;\n-- @statement\n'+body)
print('SCHEMA_SOURCE_PREPARED_NOT_EXECUTED')
