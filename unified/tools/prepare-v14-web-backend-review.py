"""Prepare one held official-endpoint web/backend packet; no cutover or database access."""
from pathlib import Path,PurePosixPath
import hashlib,io,json,subprocess,tarfile
B=Path(__file__).resolve().parents[1];D=B/'docs';R=B/'releases/consolidated-web-backend-v14-20261210-r1'
read=lambda p:json.loads(p.read_bytes());sha=lambda p:hashlib.sha256(p.read_bytes()).hexdigest();enc=lambda v:(json.dumps(v,indent=2)+'\n').encode()
assert not R.exists(),'PRESERVE_CONSOLIDATED_PACKET'
compiled=read(D/'verification/local-baseline-20261209/CONSOLIDATED-V14-OFFICIAL-COMPILE.json');assert compiled['api']=='https://oroconnect.tech/api/index.php'and compiled['local_only_fictional_identity_interfaces']is False and compiled['identity_interface_scope']=='core-services-kyc-disabled'
out=B/compiled['output_directory'];assert sha(out/'index.html')==compiled['index_sha256']
for asset in compiled['assets']:assert sha(out/asset['route'].lstrip('/'))==asset['sha256']
sources=read(D/'verification/local-baseline-20261209/CONSOLIDATED-V14-OFFICIAL-SOURCE-INVENTORY.json')
for row in sources:assert sha(B/'frontend'/row['path'])==row['sha256'],'COMPILED_FRONTEND_SOURCE_CHANGED'
names={row['path']for row in read(D/'verification/local-baseline-20261209/FULL-R11-BACKEND-RECONCILIATION.json')}
names.update(p.relative_to(B).as_posix()for p in (B/'backend/services').rglob('*.php')if p.is_file())
assert 'backend/services/AppointmentWorkflowService.php'in names and 'backend/services/AppointmentCalendarDay.php'in names
assert sha(B/'backend/services/AppointmentWorkflowService.php')==sha(B/'releases/production-chart-schedule-20261209-r1/payload/backend/services/AppointmentWorkflowService.php'),'WORKING_BOOKING_BACKEND_CHANGED'
preserved_local_composition={'backend/integration/Authorization.php','backend/integration/Profile.php','backend/integration/router.php'}
assert not any('/tests/'in n or('/integration/'in n and n not in preserved_local_composition)or n.endswith(('.env','.key','.sql'))for n in names)
inputs={}
for name in sorted(names):
 p=B/name;assert p.is_file()and not p.is_symlink()and p.resolve().is_relative_to(B)
 assert p.suffix in ['.php','.json','.lock','.pdf']or p.name=='.htaccess',name
 inputs[name]=p.read_bytes()
for p in out.rglob('*'):
 if not p.is_file():continue
 name=p.relative_to(out).as_posix();assert not p.is_symlink()and not name.startswith('empty-build-env/')
 assert p.suffix in ['.html','.js','.css','.png','.svg','.webp','.ico','.json','.jpg','.jpeg'],name
 inputs['public/'+name]=p.read_bytes()
js=b'\n'.join(raw for name,raw in inputs.items()if name.startswith('public/assets/')and name.endswith('.js'))
assert b'https://oroconnect.tech/api/index.php'in js and b'DEMO Linked Accounts'not in js and b'LOCAL DEVELOPMENT'not in js
R.mkdir();rows=[]
for name,raw in sorted(inputs.items()):
 p=R/'payload'/name;p.parent.mkdir(parents=True,exist_ok=True);p.write_bytes(raw);rows.append({'path':'payload/'+name,'bytes':len(raw),'sha256':hashlib.sha256(raw).hexdigest()})
syntax=[]
for row in rows:
 if not row['path'].endswith('.php'):continue
 p=subprocess.run(['C:/xampp/php/php.exe','-n','-l',str(R/row['path'])],capture_output=True,timeout=10)
 assert p.returncode==0,'PACKAGED_PHP_SYNTAX_FAILED';syntax.append(row['path'])
(R/'PAYLOAD-INVENTORY.json').write_bytes(enc(rows))
archive=R/'PUBLIC-WEB-BACKEND.tar'
with tarfile.open(archive,'x',format=tarfile.USTAR_FORMAT)as t:
 for row in rows:
  info=tarfile.TarInfo(row['path']);info.size=row['bytes'];info.mode=0o444;info.uid=info.gid=info.mtime=0;t.addfile(info,io.BytesIO((R/row['path']).read_bytes()))
with tarfile.open(archive)as t:
 assert len(t.getmembers())==len(rows)
 for member,row in zip(t.getmembers(),rows):assert member.isfile()and member.name==row['path']and hashlib.sha256(t.extractfile(member).read()).hexdigest()==row['sha256']
review={'status':'CONSOLIDATED_OFFICIAL_WEB_BACKEND_PACKET_HELD_FOR_FINAL_ACCEPTANCE','production_base':'R11','official_api':compiled['api'],'payload_files':len(rows),'php_syntax_files_passed':len(syntax),'archive_sha256':sha(archive),'compiled_frontend_receipt':'docs/verification/local-baseline-20261209/CONSOLIDATED-V14-OFFICIAL-COMPILE.json','backend_runtime_source_only':True,'working_appointment_workflow_byte_identical_to_R11':True,'database_dump_or_credentials_included':False,'apk_included':False,'cutover_operator_included':False,'schema_migration_or_worker_activation_executed':False,'new_eas_builds':0,'production_changed':False,'gates':['Physical v14 acceptance and signed artifact verification','Final reviewed production routing/runtime custody and compatibility admission','Privileged guarded cutover and rollback command against then-current R11 state','Approved document policies,fees and staff permissions remain separate','Real identity activation remains institutionally restricted','TextBee postponed until physical v14 acceptance']}
(R/'REVIEW.json').write_bytes(enc(review))
(R/'DEPLOYMENT-GATES.txt').write_text('HELD CONSOLIDATED PACKET — NO EXECUTABLE DEPLOYMENT AUTHORIZATION\n\nUse only the existing official website/backend and current production database.\nPreserve the published APK/alias,private runtime configuration,Qwen unit and caps,\nupload/evidence directories,accounts,permissions and accepted backups.\n\nAfter physical v14 acceptance,verify then-current R11 routing/source/runtime\ncustody before preparing a pinned privileged operator. Stage a new immutable\nrelease;do not overwrite database/configuration/upload directories. Carry forward\nexisting Apache download/cache blocks and private configuration bindings. Compare\ncode only and run PHP/router/read-only admission;do not infer a safe cutover from\nsyntax checks. Use atomic routing and a configuration-tested graceful reload.\n\nRollback code/routing only if guarded acceptance fails. Never restore an older\ndatabase over newer transactions or restart Qwen merely for a frontend change.\nDo not repeat accepted migrations,backups,relationship audits or model benchmarks.\nNo SQL migration,scheduled worker,mail/SMS provider,financial permission or identity\nactivation is authorized by this packet. If deployment reveals an unmet schema\nrequirement,stop and review the exact additive change before execution.\n\nAfter acceptance,publish only the verified original-signed v14 artifact through\nthe existing stable download and update its metadata/hash. The crash notice stays\nuntil that verified publication.\n',encoding='utf-8')
(R/'CONFIGURATION-AND-DEVICE-GATES.txt').write_bytes((D/'V14-CONFIGURATION-AND-DEVICE-GATES.txt').read_bytes())
files=sorted(p for p in R.rglob('*')if p.is_file());(R/'REVIEW-SHA256SUMS.txt').write_text(''.join(sha(p)+'  '+p.relative_to(R).as_posix()+'\n'for p in files),encoding='ascii')
print(json.dumps(review))
