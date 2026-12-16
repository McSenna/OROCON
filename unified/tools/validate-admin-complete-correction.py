"""Validate the immutable frontend delta and guarded routing without a VPS write."""
from pathlib import Path
import hashlib,json,subprocess,tarfile
B=Path(__file__).resolve().parents[1];P=B/'releases/production-admin-complete-20261209-r1'
sha=lambda b:hashlib.sha256(b).hexdigest()
prep=json.loads((P/'PREPARATION.json').read_bytes())
for file,key in [('REVIEW-SHA256SUMS.txt','review_sha256'),('patch.tar','archive_sha256'),('STAGE-AND-APPLY.COMMAND.txt','command_sha256')]:assert sha((P/file).read_bytes())==prep[key]
review={n:h for h,n in(line.split('  ',1)for line in(P/'REVIEW-SHA256SUMS.txt').read_text().splitlines())}
for name,pin in review.items():assert sha((P/name).read_bytes())==pin
with tarfile.open(P/'patch.tar')as t:
 assert set(t.getnames())==set(review)|{'REVIEW-SHA256SUMS.txt'}
 for m in t:assert m.isfile()and m.uid==m.gid==0 and m.mode==0o400 and t.extractfile(m).read()==(P/m.name).read_bytes()
patch=json.loads((P/'PATCH-INVENTORY.json').read_bytes());assert len(patch)==3
assert all(v['path'].startswith('public/')for v in patch)
assert sorted(Path(v['path']).suffix for v in patch)==['.css','.html','.js']
assert sha((P/'BASE-SOURCE-INVENTORY.json').read_bytes())==prep['base_manifest_sha256']
ns={'__name__':'local_frozen_helpers_only'};raw=(P/'operator.py').read_text();exec(compile(raw,'frozen_admin_complete','exec'),ns)
assert ns['BASE'].name.endswith('-r9')and ns['NEXT'].name.endswith('-r10')
assert ns['SERVICES']=={'apache2.service':'9a8ba4d61d39412f9012d25aec7a5036','mariadb.service':'fc51c290c88f414f83d0c2473b117f3a','oroconnect-orobot.service':'dc84deba1aac4215b7781d92be6029b5'}
block=(B/'releases/android-publication-v11-direct/DOWNLOAD-BLOCK.txt').read_bytes();ns['trusted']=lambda p,*args:block
html=b'<Files "index.html">\nHeader always set Cache-Control "no-cache, must-revalidate"\n</Files>\n'
test=b'<Directory "/opt/oroconnect-official-release-20261209-r9/public">\n'+html+b'</Directory>\n'+block+b'\nSetEnv OROCONNECT_UNIFIED_CONFIG /etc/oroconnect/release-20261209-r2/runtime.json\nSetEnv OROCONNECT_UNIFIED_CONFIG_SHA256 7c6f640d7869aab4ed90149997ad65239d8d4fe24dfa980afd545dcae3135f1c\n'
result=ns['patched_vhost'](test)
assert result.count(html)==result.count(block)==1 and result.replace(b'20261209-r10',b'20261209-r9')==test
for bad in(test+html,test.replace(block,b''),test.replace(b'7c6f640d7869',b'000000000000')):
 try:ns['patched_vhost'](bad)
 except RuntimeError:pass
 else:raise AssertionError('ALTERED_RUNTIME_OR_CACHE_ACCEPTED')
assert not any(x in raw for x in ['/usr/bin/mariadb','START TRANSACTION','INSERT INTO','UPDATE appointment','DELETE FROM','systemctl\',\'restart'])
assert "'database_connections':0"in raw and 'PRIOR_ROUTING_RESTORED_NO_DATABASE_RESTORE'in raw
stage=P/'STAGE-AND-APPLY.COMMAND.txt'
subprocess.run(['C:/Program Files/Git/bin/bash.exe','-n',str(stage)],check=True,capture_output=True)
visual=json.loads((B/'docs/verification/admin-complete-visual-20261209/r6/RESULT.json').read_text())
recheck=json.loads((B/'docs/verification/admin-complete-visual-20261209/r7/RESULT.json').read_text())
for r in visual['results']+recheck['results']:
 assert not r['render_errors']and not r['console_warnings']and not r['horizontal_page_overflow']and not r['unexpected_routes']and r['writes']==r['identity_requests']==0
assert len(visual['results'])==38 and len(recheck['results'])==12
out={'status':'FROZEN_COHERENT_ADMIN_UI_PACKET_VALIDATION_PASS','application_files':3,'full_route_screenshots':38,'corrected_route_screenshots':12,'render_errors':0,'page_overflow':0,'external_requests_blocked':True,'cache_scope_checks':4,'bash_syntax':'PASS','database_connections':0,'production_changed':False,'model_restart':False,'review_sha256':prep['review_sha256']}
with(P/'LOCAL-VALIDATION.json').open('x')as f:json.dump(out,f,indent=2)
print(json.dumps(out),flush=True)
