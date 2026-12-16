"""Hash-only custody and local upload inventory reconciliation. Never uploads or starts services."""
from pathlib import Path
import hashlib,json,subprocess,sys,zipfile,csv,io
r=Path(__file__).resolve().parents[1];repo=r.parents[2]
out=r/'docs/verification/appointment-automation-20261204-r1/CUSTODY.json';assert not out.exists()
def sha(p):
 h=hashlib.sha256()
 with p.open('rb')as f:
  for b in iter(lambda:f.read(1048576),b''):h.update(b)
 return h.hexdigest()
packages=[]
for name,pin,count in [('automatic-approval-20261202-r1','a75bde48173fff862d4e586653e21165292c8e971f75b079236816f828148990',70),('registration-completion-20261202-r1','a6fee95cace4cbf29d1e8241b3abc4e5159ec24bcc8c7c3193a41a47d25c6e82',267),('eas-module01b-existing-project-20261202-r1','7d727d9800f39e60c54bb954eba9d84a2b6b1e8004e627134143bb5cef56a416',442)]:
 manifest=r.parent/name/'SHA256SUMS.txt';assert sha(manifest)==pin
 lines=manifest.read_text(encoding='utf-8').splitlines();assert len(lines)==count
 for line in lines:
  digest,path=line.split('  ',1);assert (repo/path).resolve().is_relative_to(repo) and sha(repo/path)==digest,path
 packages.append({'name':name,'entries':count,'status':'PASS'})
sys.path.insert(0,str(r.parent/'tools'))
from NativeAcceptanceCheckpoint import protected
evidence=protected()
status=subprocess.run(['git','--no-optional-locks','-c','core.fsmonitor=false','status','--porcelain=v1','--untracked-files=no'],cwd=repo,capture_output=True,text=True,timeout=90,check=True)
assert status.stdout==(r.parent/'automatic-approval-20261202-r1/GIT-AFTER.txt').read_text(encoding='utf-8')
allowed={'src/screens/AppointmentScreen.tsx','src/screens/MyAppointmentsScreen.tsx','src/components/services/DatePickerModal.tsx','src/utils/appointmentWorkflow.ts','src/types/appointment.ts','tests/appointmentWorkflow.test.cjs','tests/formsPhase4.test.cjs','tests/appointmentCancellationScreen.test.cjs'}
with zipfile.ZipFile(r/'docs/checkpoints/appointment-automation-before-20261204.zip')as z:
 old=list(csv.DictReader(io.StringIO(z.read('docs/ORIGINAL-PLAN-DECISIONS.csv').decode('utf-8-sig'))));new=list(csv.DictReader((r/'docs/ORIGINAL-PLAN-DECISIONS.csv').open(encoding='utf-8')));assert old==new
 inventory=json.loads(z.read('docs/MOBILE-UPLOAD-SCOPE.json'));changed=[]
 for f in inventory['inventory']:
  if sha(r/'mobile'/f['path'])!=f['sha256']:assert f['path']in allowed,f['path'];changed.append(f['path'])
 assert (r/'docs/MOBILE-UPLOAD-SCOPE.json').read_bytes()==z.read('docs/MOBILE-UPLOAD-SCOPE.json')
names={f['path']for f in inventory['inventory']}|{'src/components/services/AppointmentReschedule.tsx'}
if any(p.startswith('tests/')for p in names):names.add('tests/appointmentAutomation.test.cjs')
inventory['inventory']=[{'path':p,'bytes':(r/'mobile'/p).stat().st_size,'sha256':sha(r/'mobile'/p)}for p in sorted(names)]
inventory['files']=len(names);inventory['bytes']=sum(f['bytes']for f in inventory['inventory'])
assert sha(r/'mobile/package-lock.json')=='3a3a5800492c12fd13926b99e6575c77e1b63ca321ce66299e030b04f4aad15c'
(r/'docs/MOBILE-UPLOAD-SCOPE.json').write_text(json.dumps(inventory,indent=2)+'\n',encoding='utf-8')
report={'status':'PASS','protected':evidence,'pinned_packages':packages,'original_tracked_tree_unchanged':True,'owner_decisions_unchanged':True,'mobile_scope_modified_paths':changed,'mobile_scope_files':len(names),'SDK54_lock_unchanged':True,'services_started':0,'production_operations':0,'main_XAMPP_database_connections':0,'provider_calls':0,'uploads':0}
out.open('x',encoding='utf-8').write(json.dumps(report,indent=2)+'\n');print(json.dumps(report))
