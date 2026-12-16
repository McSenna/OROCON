"""Admit a one-mail owner-approved acceptance; no SMTP or production connection."""
from pathlib import Path
import hashlib,importlib.util,json,os,re,secrets,subprocess,sys,time
B=Path(__file__).resolve().parents[2];O=B/'docs/verification/v15-integration-20261210-r1';phase='LOCAL_CUSTODY'
def main():
 global phase
 spec=importlib.util.spec_from_file_location('local_private',Path(__file__).with_name('local-test-access.py'));h=importlib.util.module_from_spec(spec);spec.loader.exec_module(h);root,accounts,state=h.context()
 old=(root/'configuration.json').read_bytes();c=json.loads(old);assert 'registration_mail_acceptance'not in c
 assert c['basic_registration']['synthetic_only']is True and c['basic_registration']['capabilities']['enhanced_facial_comparison']is False
 assert c['basic_registration']['approval_reference']=='OWNER-AUTHORIZED-LOCAL-FICTIONAL-TESTS-NOT-BARANGAY-POLICY'
 phase='PREVIOUS_MAILBOX_CUSTODY';source=(B/'tools/smtp-one-email-test.php').read_text();address=re.search(r"const ORO_SMTP_ADDRESS = '([^']+)';",source)[1]
 credential=Path('C:/Users/USER/AppData/Local/oroconnect-unified-registration-mail/smtp-app-password.txt');h.private_acl(credential);assert credential.stat().st_size==16
 phase='PRIVATE_ONE_ATTEMPT_POLICY';directory=root/'genuine-registration-mail-r1';directory.mkdir();h.private_acl(directory)
 digest=lambda p:hashlib.sha256(p.read_bytes()).hexdigest()
 p={'schema':'oroconnect.registration-mail-acceptance.v1','authorized_test_mailbox':True,'synthetic_identity_only':True,'max_messages':1,'automatic_retry':False,'issued_at':int(time.time()),'expires_at':int(time.time())+3600,'mailbox_sha256':hashlib.sha256(address.lower().encode()).hexdigest(),'sender_source_sha256':digest(Path(__file__).with_name('send-one-registration-gmail.php')),'smtp_helper_sha256':digest(B/'tools/smtp-one-email-test.php'),'authorization_sha256':digest(O/'OWNER-STEERING.json'),'reference':secrets.token_hex(16),'private_directory':str(directory)}
 policy=directory/'POLICY.PRIVATE.json';policy.write_text(json.dumps(p),encoding='utf-8');h.private_acl(policy)
 (directory/'BEFORE-CONFIGURATION.PRIVATE.json').write_bytes(old);h.private_acl(directory/'BEFORE-CONFIGURATION.PRIVATE.json')
 c['registration_mail_acceptance']={'path':str(policy),'sha256':digest(policy)}
 # Renew the existing fictional-only acceptance window, never its authority or values.
 c['basic_registration']['expires_at']=max(c['basic_registration']['expires_at'],int(time.time())+12*3600)
 temp=root/'configuration.gmail-acceptance.PRIVATE.tmp';assert not temp.exists();temp.write_text(json.dumps(c),encoding='utf-8');h.private_acl(temp);assert(root/'configuration.json').read_bytes()==old;os.replace(temp,root/'configuration.json')
 phase='FICTIONAL_MASTERLIST';env={k:v for k,v in os.environ.items()if not k.startswith(('OROCONNECT_','AWS_','EXPO_PUBLIC_','EAS_','VITE_'))};env['OROCONNECT_UNIFIED_CONFIG']=str(root/'configuration.json')
 r=subprocess.run(['C:/xampp/php/php.exe','-n','-d','extension_dir=C:/xampp/php/ext','-d','extension=pdo_mysql','-d','extension=mbstring',str(Path(__file__).with_name('fixture-gmail-masterlist.php'))],env=env,capture_output=True,timeout=20,creationflags=subprocess.CREATE_NO_WINDOW)
 assert r.returncode==0 and json.loads(r.stdout)['status']=='FICTIONAL_GMAIL_MASTERLIST_PREPARED','MASTERLIST_SETUP_STOP'
 h.private_acl(directory/'MASTERLIST.PRIVATE.json')
 helper=directory/'ENTER-INBOX-CODE.PRIVATE.ps1'
 helper.write_text("$ErrorActionPreference='Stop'\n$oroPrivate='"+str(directory).replace("'","''")+"'\n$oroTarget=Join-Path $oroPrivate 'OWNER-INBOX-CODE.PRIVATE.txt'\nif(Test-Path -LiteralPath $oroTarget){throw 'STOP: preserve previous input'}\n$oroSecret=Read-Host 'Enter the newest registration code received in the authorized Gmail inbox (hidden)' -AsSecureString\n$oroPointer=[Runtime.InteropServices.Marshal]::SecureStringToBSTR($oroSecret)\ntry { $oroPlain=[Runtime.InteropServices.Marshal]::PtrToStringBSTR($oroPointer); if($oroPlain -notmatch '^[0-9]{6}$'){throw 'STOP: six digits required'}; $oroHandle=[IO.File]::Open($oroTarget,[IO.FileMode]::CreateNew,[IO.FileAccess]::Write,[IO.FileShare]::None); try {$oroBytes=[Text.Encoding]::ASCII.GetBytes($oroPlain);$oroHandle.Write($oroBytes,0,$oroBytes.Length);$oroHandle.Flush($true)} finally {$oroHandle.Dispose()}; Write-Output 'REGISTRATION_INBOX_CODE_STORED_PRIVATELY' } finally { [Runtime.InteropServices.Marshal]::ZeroFreeBSTR($oroPointer);$oroPlain=$null;$oroSecret.Dispose() }\n",encoding='utf-8');h.private_acl(helper)
 result={'status':'ONE_GMAIL_REGISTRATION_ACCEPTANCE_PREPARED_NOT_SENT','reference':p['reference'],'credential_contents_read':False,'max_messages':1,'automatic_retry':False,'fictional_masterlist_records_created':1,'private_code_entry_ready':True,'production_changed':False}
 assert not(O/'GMAIL-PREPARED.json').exists();(O/'GMAIL-PREPARED.json').write_text(json.dumps(result,indent=2)+'\n');print(json.dumps(result))
if __name__=='__main__':
 try:main()
 except Exception:print(json.dumps({'status':'GMAIL_PREPARATION_STOP_PRESERVE','phase':phase,'smtp_requests':0}));sys.exit(1)
