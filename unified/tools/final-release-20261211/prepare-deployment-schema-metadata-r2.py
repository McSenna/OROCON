"""Retain the SQL metadata file read by the existing scheduled-mail validator.
This adds source metadata, not a schema execution or worker activation.
"""
from pathlib import Path
import hashlib,io,json,shutil,tarfile
B=Path(__file__).resolve().parents[2]
P=B/'releases/official-coordinated-deployment-20261211-r1'
R=B/'releases/official-coordinated-deployment-20261211-r2'
sha=lambda p:hashlib.sha256(p.read_bytes()).hexdigest()
read=lambda p:json.loads(p.read_bytes())
assert not R.exists(),'PRESERVE_CANDIDATE_REVISION'
prior=read(B/'docs/verification/coordinated-production-payload-20261211-r3/RESULT.json')
assert prior['status']=='PASS'and prior['files']==665
rows=read(P/'PAYLOAD-INVENTORY.json')['inventory']
for row in rows:assert sha(P/'payload'/row['path'])==row['sha256'],'PREVIOUS_PAYLOAD_CHANGED'
correction='backend/services/scheduled/ScheduledEmailRuntime.php'
result=read(B/'docs/verification/basic-scheduled-mail-regression-20261211-r1/RESULT.json')
assert result['status']=='PASS'and result['source_sha256'][correction]==sha(B/correction),'SCHEDULED_BASIC_SCOPE_CORRECTION_MUST_PASS'
name='backend/migrations/20261209_scheduled_email_dispatches.REVIEW.sql'
sql=B/name
assert sql.is_file()and not sql.is_symlink()
runtime=(P/'payload/backend/services/scheduled/ScheduledEmailRuntime.php').read_text()
assert "hash_file('sha256',__DIR__.'/../../migrations/20261209_scheduled_email_dispatches.REVIEW.sql')"in runtime
R.mkdir()
for row in rows:
    p=R/'payload'/row['path'];p.parent.mkdir(parents=True,exist_ok=True)
    origin=B/row['path']if row['path']==correction else P/'payload'/row['path']
    shutil.copyfile(origin,p)
    if row['path']==correction:row.update(bytes=p.stat().st_size,sha256=sha(p),provenance='affected-tested-basic-scope-scheduled-email-compatibility')
p=R/'payload'/name;p.parent.mkdir(parents=True,exist_ok=True);shutil.copyfile(sql,p)
rows.append({'path':name,'bytes':sql.stat().st_size,'sha256':sha(sql),'provenance':'existing-scheduled-email-schema-hash-metadata-NOT-DDL-authorization'})
rows.sort(key=lambda v:v['path'])
(R/'PAYLOAD-INVENTORY.json').write_text(json.dumps({'schema':'oroconnect.production-payload.v1','files':len(rows),'inventory':rows},indent=2)+'\n',encoding='utf-8')
with tarfile.open(R/'PRODUCTION-PAYLOAD.tar','x',format=tarfile.USTAR_FORMAT)as archive:
    for row in rows:
        info=tarfile.TarInfo(row['path']);info.size=row['bytes'];info.mode=0o444;info.uid=info.gid=info.mtime=0
        archive.addfile(info,io.BytesIO((R/'payload'/row['path']).read_bytes()))
plan=read(P/'DEPLOYMENT-PLAN.json');plan.update(payload_files=len(rows),payload_sha256=sha(R/'PRODUCTION-PAYLOAD.tar'),
    previous_payload_preserved=P.relative_to(B).as_posix(),
    scheduled_email_schema_metadata_included=True,scheduled_email_schema_executed=False,
    scheduled_email_activation_requires_separate_compatible_table_and_unit_acceptance=True)
(R/'DEPLOYMENT-PLAN.json').write_text(json.dumps(plan,indent=2)+'\n',encoding='utf-8')
for name in ['DEPENDENCIES.json','REVIEW-ONLY-ADDITIVE-PDF.sql','REVIEW-NOTES.txt']:shutil.copyfile(P/name,R/name)
with(R/'REVIEW-NOTES.txt').open('a',encoding='utf-8')as f:
    f.write('\nR2 packages the existing scheduled-email REVIEW.sql because the runtime reads\nits source hash. It is metadata only; no migration or worker activation is\nauthorized. Only the separate exact three-table PDF plan is currently reviewed\nfor additive deployment. Existing/absent scheduled-mail schema must be resolved\nthrough its own current compatibility/approval before activating that feature.\n')
    f.write('The scheduled-email policy validator now recognizes an admitted basic manual\nregistration scope while retaining every separate email/private policy/source/\nunit/quota/expiry requirement. This avoids disabling scheduled mail when basic\nregistration is activated; it does not activate any timer or send a message.\n')
print(json.dumps({'status':'RUNTIME_SCHEMA_METADATA_INCLUDED_REVIEW_ONLY','files':len(rows),
    'payload_sha256':plan['payload_sha256'],'prior_payload_preserved':True,'ddl_executed':False,'production_changed':False}))
