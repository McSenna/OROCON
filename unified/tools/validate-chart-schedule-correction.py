"""Validate frozen scope, scoped cache preservation and read-only schedule proof."""
from pathlib import Path
import ast,hashlib,json,tarfile
B=Path(__file__).resolve().parents[1];P=B/'releases/production-chart-schedule-20261209-r1'
sha=lambda b:hashlib.sha256(b).hexdigest()
prep=json.loads((P/'PREPARATION.json').read_bytes())
for file,key in [('REVIEW-SHA256SUMS.txt','review_sha256'),('patch.tar','archive_sha256'),('STAGE-AND-APPLY.COMMAND.txt','command_sha256')]:assert sha((P/file).read_bytes())==prep[key]
review={n:h for h,n in (line.split('  ',1)for line in (P/'REVIEW-SHA256SUMS.txt').read_text().splitlines())}
for name,pin in review.items():assert sha((P/name).read_bytes())==pin
with tarfile.open(P/'patch.tar')as t:
 assert set(t.getnames())==set(review)|{'REVIEW-SHA256SUMS.txt'}
 for m in t:assert m.isfile()and m.uid==m.gid==0 and m.mode==0o400 and t.extractfile(m).read()==(P/m.name).read_bytes()
patch=json.loads((P/'PATCH-INVENTORY.json').read_bytes());assert len(patch)==3
assert sorted(p['path'].split('/')[0]for p in patch)==['backend','public','public']
assert [p['path']for p in patch if p['path'].startswith('backend/')]==['backend/services/AppointmentWorkflowService.php']
assert sha((P/'BASE-SOURCE-INVENTORY.json').read_bytes())==prep['base_manifest_sha256']
ns={'__name__':'local_frozen_helpers_only'};raw=(P/'operator.py').read_text();exec(compile(raw,'frozen_chart_schedule','exec'),ns)
assert ns['BASE'].name.endswith('-r8')and ns['NEXT'].name.endswith('-r9')and ns['SERVICES']['oroconnect-orobot.service']=='f1ca1411a9ec45b7bc41b8391fe17eb7'
block=(B/'releases/android-publication-v11-direct/DOWNLOAD-BLOCK.txt').read_bytes()
ns['trusted']=lambda p,*args:block
html=b'<Files "index.html">\nHeader always set Cache-Control "no-cache, must-revalidate"\n</Files>\n'
test=b'<Directory "/opt/oroconnect-official-release-20261209-r8/public">\n'+html+b'</Directory>\n'+block+b'\nSetEnv OROCONNECT_UNIFIED_CONFIG /etc/oroconnect/release-20261209-r2/runtime.json\nSetEnv OROCONNECT_UNIFIED_CONFIG_SHA256 7c6f640d7869aab4ed90149997ad65239d8d4fe24dfa980afd545dcae3135f1c\n'
result=ns['patched_vhost'](test)
assert result.count(html)==result.count(block)==1 and result.replace(b'20261209-r9',b'20261209-r8')==test
for bad in (test+html,test.replace(block,b''),test.replace(b'7c6f640d7869',b'000000000000')):
 try:ns['patched_vhost'](bad)
 except RuntimeError:pass
 else:raise AssertionError('BAD_SCOPED_ROUTING_ACCEPTED')
assert 'START TRANSACTION READ ONLY; SELECT 1 FROM appointment_settings'in raw
assert 'MATCHING_PRESERVED_SCHEDULE_AUDIT_REQUIRED'in raw and '2b438e4592c38a01cf068b26a42870075b3667a3b3a4a03277de10acf8b03d97'in raw
assert not any(x in raw for x in ('systemctl\',\'restart','DROP TABLE','INSERT INTO','UPDATE appointment','DELETE FROM'))
assert 'PRIOR_ROUTING_RESTORED_NO_DATABASE_RESTORE'in raw
out={'status':'FROZEN_CHART_SCHEDULE_PACKET_VALIDATION_PASS','application_files':3,'cache_scope_checks':4,'read_only_schedule_proof_required':True,'policy_gates_preserved':True,'database_writes':0,'model_restart':False,'review_sha256':prep['review_sha256']}
target=P/'LOCAL-VALIDATION.json';assert not target.exists();target.write_text(json.dumps(out,indent=2)+'\n',encoding='utf-8');print(json.dumps(out))
