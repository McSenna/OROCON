"""Retire stale prebuild wording in living records; immutable receipts remain unchanged."""
from pathlib import Path
import hashlib,json
B=Path(__file__).resolve().parents[1];D=B/'docs'
def read(p):return json.loads(p.read_bytes())
def write(p,v):p.write_text(json.dumps(v,indent=2)+'\n',encoding='utf-8')
p=D/'ANDROID-V14-RELEASE-STATUS.json';v=read(p)
for c in v['corrections']:
 if c['module']in ['Complaint camera','Camera return','Complaint gallery','Bottom navigation','OroBot position','Appointment presentation']:c['physical_v14']='PASS_OWNER_REPORTED'
v['verification']['physical_v14']='Owner PASS:install,startup,login,session,bottom tabs,OroBot placement,calendar,camera/gallery. Attachment upload and basic registration remain separate.'
v['verification']['basic_manual_local']='52 actual HTTP checks;9 staff mounted tests;31 policy checks;35 notification checks;compiled1440/390 browser. Captured OTP only;no native basic registration or real Gmail delivery.'
v['verification']['basic_admin_current_assets']='LOCALHOST-INSPECTION-R7-COMPILE.json;served and readback verified;actual compiled browser PASS.'
write(p,v)
p=D/'FINAL-MODULE-ACCEPTANCE.json';v=read(p)
for r in v.get('rows',[]):
 module=r.get('module')
 if module in ['Android installation','Android startup']:
  r.update(production_runtime='PASS',integration='PASS',current_scope='Original-signed v14 APK verified;owner physical install/startup/login/session pass.',remaining='Final publication remains held for remaining acceptance and policy requirements.')
 if module in ['Appointments','Automatic appointment processing']:
  r.update(production_runtime='PASS',integration='PASS',current_scope='APT-00000011 mobile/database/live-admin verified;v14 calendar physically accepted.',remaining='Preserve accepted workflow;no duplicate production booking.')
 if module=='Complaints':
  r.update(current_scope='Owner v13 receipt/history plus v14 camera/gallery pass;isolated actual JPEG upload and authorized admin retrieval pass.',remaining='Physical Android attachment upload and admin response synchronization acceptance.')
 if module=='OroBot':
  r.update(production_runtime='PASS',current_scope='Genuine Qwen acceptance reused;owner phone functional result and v14 positioning pass.',remaining='Preserve resource safeguards;no repeated model benchmark.')
v['evidence_levels']=['v14-owner-physical-core-and-camera-gallery-pass','v13-apt11-production-database-and-owner-live-admin-pass','actual-isolated-basic-registration-Tesseract-capturedOTP-manual-decision-HTTP','compiled-local-admin-1440-390-browser','physical-attachment-upload-and-basic-registration-pending','real-registration-Gmail-and-production-authority-pending']
write(p,v)
p=D/'V14-CONFIGURATION-AND-DEVICE-GATES.txt';s=p.read_text(encoding='utf-8')
s='CURRENT UPDATE — v14 is built,original-signed and owner physically accepted for startup/login/session,tabs,OroBot placement,calendar,camera/gallery. No further build or publication authorized. Basic OCR/manual review is the selected design;see BASIC-REGISTRATION-ACTIVATION-CHECKLIST.txt and REMAINING-PRODUCTION-CONFIGURATION-DECISIONS.txt. The older checklist below is historical prebuild detail;current status is ANDROID-V14-RELEASE-STATUS.json.\n\n'+s
p.write_text(s,encoding='utf-8')
manifest=D/'PRODUCTION-DEPLOYMENT-REVIEW-SHA256SUMS.txt';names={line.split('  ',1)[1]for line in manifest.read_text().splitlines()};names.add('tools/finalize-v14-basic-checkpoint.py')
manifest.write_text(''.join(hashlib.sha256((B/n).read_bytes()).hexdigest()+'  '+n+'\n'for n in sorted(names)),encoding='utf-8')
print(json.dumps({'status':'CURRENT_V14_BASIC_CHECKPOINT_RECONCILED','living_review_files':len(names),'frozen_releases_modified':False,'production_changed':False}))
