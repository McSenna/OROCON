"""Bounded local PHP checks only; no running database server or provider needed."""
from pathlib import Path
import hashlib,json,subprocess
B=Path(__file__).resolve().parents[1];D=B/'docs/verification/local-development-20261210';out=D/'REGISTRATION-ADMIN-OTP-CONTRACT-r1.json';assert not out.exists()
php='C:/xampp/php/php.exe';stages=[]
for name,args in [('database_regression',['-d','extension=pdo_sqlite','backend/tests/RegistrationIntakeEmailVerificationTest.php']),('existing_default_denial',['backend/tests/RegistrationIntakeETest.php']),('queue_syntax',['-l','backend/services/RegistrationIntakeAdminQueue.php'])]:
 p=subprocess.run([php,'-n','-d','extension_dir=C:/xampp/php/ext','-d','extension=mbstring',*args],cwd=B,capture_output=True,text=True,encoding='utf-8',timeout=20,creationflags=subprocess.CREATE_NO_WINDOW)
 try:body=json.loads(p.stdout)
 except ValueError:body={'syntax_pass':p.returncode==0}
 stages.append({'stage':name,'exit_code':p.returncode,'result':body})
 if p.returncode:break
result={'status':'LOCAL_REGISTRATION_OTP_ADMIN_CONTRACT_CHECKS_PASS'if len(stages)==3 and all(v['exit_code']==0 for v in stages)else'LOCAL_REGISTRATION_OTP_CHECK_STOP','stages':stages,'root_cause':'RegistrationIntakeReview reads detail.email_verified but admin detail omitted it. New read-only resolver requires matching issued and verified operation ledger IDs,current revision/email,and verified+consumed OTP row. Missing or inconsistent evidence stays unknown.','source_pins':{n:hashlib.sha256((B/n).read_bytes()).hexdigest()for n in ['backend/services/RegistrationIntakeAdminQueue.php','backend/services/RegistrationIntakeEmailVerification.php','backend/tests/RegistrationIntakeEmailVerificationTest.php','frontend/src/pages/RegistrationIntakeReview.jsx']},'standalone_apk_source_changed':False,'production_changed':False,'actual_http_acceptance':'PENDING_LOCALHOST_RECOVERY_AFTER_MEMORY_SAFETY_STOP','accounts_activated':0,'real_email_or_biometric_calls':0}
out.write_text(json.dumps(result,indent=2)+'\n');print(json.dumps(result));raise SystemExit(0 if result['status'].endswith('_PASS')else 1)
