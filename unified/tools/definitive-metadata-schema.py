"""Prepare narrowly authorized tombstone transitions; NEVER applies DDL."""
from pathlib import Path
r=Path(__file__).resolve().parents[1];p=r/'backend/migrations/20261129_registration_intake_a2.sql';t=p.read_text(encoding='utf-8')
specs={
'ri_revision_immutable':('registration_intake_revisions',['submitted_details_json','extraction_summary_json','corrections_json'],
    ['id','intake_id','revision','parent_revision','profile_id','id_type','draft_expires_at','created_at','sealed_at','evidence_set_sha256','extraction_result_sha256','parser_version','field_policy_version','upload_consent_json','submission_consent_json','information_confirmed_at','correction_request_id','correction_scope_json','submitted_at'],
    'OLD.intake_id','OLD.revision','OLD.id','NEW.submitted_details_json',"NEW.submitted_details_json=NEW.extraction_summary_json AND NEW.submitted_details_json=NEW.corrections_json"),
'ri_operation_immutable':('registration_intake_operations',['response_schema_json'],
    ['id','intake_id','revision','action','request_key_hash','payload_hash','status','started_at','completed_at','reservation_token_hash','lease_expires_at','result_code'],
    'OLD.intake_id','OLD.revision','(SELECT id FROM registration_intake_revisions WHERE intake_id=OLD.intake_id AND revision=OLD.revision)','NEW.response_schema_json',"OLD.action='review'"),
'ri_evidence_immutable':('registration_intake_evidence',['observed_fields_json','issues_json'],
    ['id','public_id','revision_id','side','storage_reference','mime','byte_count','content_sha256','declared_capture_source','created_at','extraction_id','extraction_outcome','recognized_type','parser_version','completeness_label','processing_ms','processed_at','retention_state','purge_after','purged_at'],
    '(SELECT intake_id FROM registration_intake_revisions WHERE id=OLD.revision_id)','(SELECT revision FROM registration_intake_revisions WHERE id=OLD.revision_id)','OLD.revision_id','NEW.observed_fields_json',"OLD.processed_at IS NOT NULL AND NEW.issues_json='[]'")}
updates=[]
for trigger,(table,changed,same,case,revision,rowid,marker,extra)in specs.items():
    start=t.index('CREATE TRIGGER '+trigger);end=t.index('-- @statement',start);original=t[start:end]
    # Add one early, proof-bound minimization path; all previous guards remain.
    opening='retention_guard: BEGIN'if trigger=='ri_evidence_immutable'else'BEGIN'
    assert opening in original and 'metadata_guard'not in original
    label='retention_guard'if trigger=='ri_evidence_immutable'else'metadata_guard'
    new=original if trigger=='ri_evidence_immutable'else original.replace('BEGIN',label+': BEGIN',1)
    declaration=" DECLARE sealed DATETIME(6);"if trigger=='ri_evidence_immutable'else''
    at=new.index(declaration)+len(declaration)if declaration else new.index('BEGIN')+len('BEGIN')
    same_sql=' AND '.join('(OLD.'+s+' <=> NEW.'+s+')'for s in same)
    guard="\n IF "+same_sql+" AND "+extra+" AND JSON_UNQUOTE(JSON_EXTRACT("+marker+",'$.retained'))='false' AND EXISTS(SELECT 1 FROM registration_intake_operations permission_row WHERE permission_row.intake_id="+case+" AND permission_row.revision="+revision+" AND permission_row.action='retention_reserved' AND permission_row.status='succeeded' AND JSON_UNQUOTE(JSON_EXTRACT(permission_row.response_schema_json,'$.category'))='intake_metadata' AND JSON_UNQUOTE(JSON_EXTRACT(permission_row.response_schema_json,'$.asset.revision_id'))=CAST("+rowid+" AS CHAR) AND JSON_UNQUOTE(JSON_EXTRACT(permission_row.response_schema_json,'$.asset.privacy_nonce'))=JSON_UNQUOTE(JSON_EXTRACT("+marker+",'$.privacy_nonce'))) THEN\n  LEAVE "+label+";\n END IF;\n"
    new=new[:at]+guard+new[at:];t=t[:start]+new+t[end:];updates.append((trigger,new))
p.write_text(t,encoding='utf-8',newline='\n')
upgrade=r/'backend/migrations/20261203_registration_completion.sql'
base=upgrade.read_text(encoding='utf-8');idx=base.index('-- @statement\nDROP TRIGGER ri_evidence_immutable;');base=base[:idx]
for trigger,new in updates:base+='-- @statement\nDROP TRIGGER '+trigger+';\n-- @statement\n'+new
upgrade.write_text(base,encoding='utf-8',newline='\n')
print('METADATA_TOMBSTONE_SOURCE_PREPARED_NOT_MIGRATED')
