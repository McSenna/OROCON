"""Hash-only custody, then update existing exact mobile upload inventory. No upload."""
from pathlib import Path
import hashlib,json,subprocess,sys,zipfile
r=Path(__file__).resolve().parents[1];repo=r.parents[2];out=r/'docs/verification/complaint-automation-20261205-r1/CUSTODY.json';assert not out.exists()
def sha(p):
 h=hashlib.sha256()
 with p.open('rb')as f:
  for b in iter(lambda:f.read(1048576),b''):h.update(b)
 return h.hexdigest()
packages=[]
for name,pin,count in [('automatic-approval-20261202-r1','a75bde48173fff862d4e586653e21165292c8e971f75b079236816f828148990',70),('registration-completion-20261202-r1','a6fee95cace4cbf29d1e8241b3abc4e5159ec24bcc8c7c3193a41a47d25c6e82',267),('eas-module01b-existing-project-20261202-r1','7d727d9800f39e60c54bb954eba9d84a2b6b1e8004e627134143bb5cef56a416',442)]:
 m=r.parent/name/'SHA256SUMS.txt';assert sha(m)==pin;lines=m.read_text(encoding='utf-8').splitlines();assert len(lines)==count
 for line in lines:
  digest,p=line.split('  ',1);assert(repo/p).resolve().is_relative_to(repo)and sha(repo/p)==digest,p
 packages.append({'name':name,'entries':count,'status':'PASS'})
sys.path.insert(0,str(r.parent/'tools'))
from NativeAcceptanceCheckpoint import protected
evidence=protected()
status=subprocess.run(['git','--no-optional-locks','-c','core.fsmonitor=false','status','--porcelain=v1','--untracked-files=no'],cwd=repo,capture_output=True,text=True,timeout=90,check=True)
assert status.stdout==(r.parent/'automatic-approval-20261202-r1/GIT-AFTER.txt').read_text(encoding='utf-8')
allowed={'src/screens/ComplaintScreen.tsx','src/screens/MyComplaintsScreen.tsx','src/utils/complaintWorkflow.ts','src/types/complaint.ts','src/utils/residentBadges.ts','src/theme/styles.ts'}
with zipfile.ZipFile(r/'docs/checkpoints/complaint-automation-before-20261205.zip')as z:
 assert(r/'docs/ORIGINAL-PLAN-DECISIONS.csv').read_bytes()==z.read('docs/ORIGINAL-PLAN-DECISIONS.csv')
 inventory=json.loads(z.read('docs/MOBILE-UPLOAD-SCOPE.json'));changed=[]
 for f in inventory['inventory']:
  if sha(r/'mobile'/f['path'])!=f['sha256']:assert f['path']in allowed,f['path'];changed.append(f['path'])
 assert(r/'docs/MOBILE-UPLOAD-SCOPE.json').read_bytes()==z.read('docs/MOBILE-UPLOAD-SCOPE.json')
index={p:pin for pin,p in(line.split('  ',1)for line in(r/'SHA256SUMS.txt').read_text(encoding='utf-8').splitlines())}
assert sha(r/'mobile/.easignore')==index['mobile/.easignore']
inventory['inventory']=[{'path':f['path'],'bytes':(r/'mobile'/f['path']).stat().st_size,'sha256':sha(r/'mobile'/f['path'])}for f in inventory['inventory']];inventory['bytes']=sum(f['bytes']for f in inventory['inventory'])
assert sha(r/'mobile/package-lock.json')=='3a3a5800492c12fd13926b99e6575c77e1b63ca321ce66299e030b04f4aad15c'
(r/'docs/MOBILE-UPLOAD-SCOPE.json').write_text(json.dumps(inventory,indent=2)+'\n',encoding='utf-8')
report={'status':'PASS','protected':evidence,'pinned_packages':packages,'original_tracked_tree_unchanged':True,'owner_decisions_unchanged':True,'mobile_scope_modified_paths':changed,'mobile_scope_files':inventory['files'],'SDK54_lock_unchanged':True,'services_started':0,'production_operations':0,'main_XAMPP_database_connections':0,'provider_calls':0,'uploads':0}
out.open('x',encoding='utf-8').write(json.dumps(report,indent=2)+'\n');print(json.dumps(report))
