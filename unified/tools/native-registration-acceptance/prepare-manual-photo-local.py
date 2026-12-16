"""One fictional local photo policy/schema. Never touches production/providers."""
from pathlib import Path
import hashlib,importlib.util,json,os,secrets,subprocess,time
B=Path(__file__).resolve().parents[2];T=Path(__file__).resolve().parent
def module(name,p):
 s=importlib.util.spec_from_file_location(name,p);m=importlib.util.module_from_spec(s);s.loader.exec_module(m);return m
access=module('local_access',B/'tools/local-development/local-test-access.py')
launch=module('local_flags',B/'tools/local-development/launch.py')
def main():
 root,accounts,state=access.context();d=root/'manual-photo-local'
 assert not d.exists(),'PRESERVE_PREVIOUS_MANUAL_PHOTO_PREPARATION'
 d.mkdir();access.private_acl(d);run=secrets.token_hex(8)
 (d/'ATTEMPT.json').write_text(json.dumps(dict(run=run,production_changed=False)))
 raw=(root/'configuration.json').read_bytes();c=json.loads(raw)
 assert 'registration_manual_photo'not in c,'PRESERVE_EXISTING_PHOTO_POLICY'
 env={k:v for k,v in os.environ.items()if not k.startswith(('OROCONNECT_','EXPO_','EAS_','AWS_'))}
 env.update(OROCONNECT_UNIFIED_CONFIG=str(root/'configuration.json'),OROCONNECT_MANUAL_PHOTO_LOCAL_SETUP='1',OROCONNECT_MANUAL_PHOTO_RUN=run)
 p=subprocess.run([str(launch.PHP),*launch.phpflags(root),str(T/'prepare-manual-photo-local.php')],env=env,capture_output=True,timeout=35)
 (d/'SETUP.PRIVATE.log').write_bytes(p.stdout+p.stderr)
 assert p.returncode==0,'LOCAL_SCHEMA_PREPARATION_STOP_PRESERVE'
 access.private_acl(d/'CASE.PRIVATE.json');access.private_acl(root/'fixtures/manual-face-local.png')
 manifest=root/'fixtures/manifest.json';before=manifest.read_bytes();m=json.loads(before)
 assert 'manual_face_local'not in m
 (d/'MANIFEST-BEFORE.PRIVATE.json').write_bytes(before)
 m['manual_face_local']={'sha256':hashlib.sha256((root/'fixtures/manual-face-local.png').read_bytes()).hexdigest()}
 staged=d/'manifest.tmp';staged.write_text(json.dumps(m));access.private_acl(staged)
 assert manifest.read_bytes()==before;os.replace(staged,manifest);access.private_acl(manifest)
 now=int(time.time());body='FICTIONAL LOCAL ACCEPTANCE ONLY. A synthetic face illustration is encrypted and shown only to the assigned local administrator for manual review. No real person or biometric processing is authorized. Evidence is retained for this isolated test; no public registration is enabled.'
 c['registration_manual_photo']=dict(schema='oroconnect.manual-registration-photo.v1',enabled=True,required=True,automated_processing=False,manual_review_only=True,synthetic_only=True,effective_at=now,expires_at=now+8*3600,notice_version='FICTIONAL-MANUAL-PHOTO-v1',notice_body=body,notice_sha256=hashlib.sha256(body.encode()).hexdigest(),approval_reference='OWNER-AUTHORIZED-FICTIONAL-LOCAL-ACCEPTANCE-NOT-INSTITUTIONAL-APPROVAL')
 (d/'CONFIGURATION-BEFORE.PRIVATE.json').write_bytes(raw)
 temp=d/'configuration.tmp';temp.write_text(json.dumps(c));access.private_acl(temp)
 assert(root/'configuration.json').read_bytes()==raw;os.replace(temp,root/'configuration.json');access.private_acl(root/'configuration.json')
 receipt=dict(status='ISOLATED_MANUAL_PHOTO_PREPARATION_PASS',new_tables=1,new_fictional_masterlist_rows=1,production_changed=False,genuine_emails_sent=0,sms_sent=0,native_android_tested=False,biometric_processing=False)
 (d/'RESULT.json').write_text(json.dumps(receipt));print(json.dumps(receipt))
if __name__=='__main__':
 try:main()
 except Exception:print('LOCAL_MANUAL_PHOTO_PREPARATION_STOP_PRESERVE');raise SystemExit(1)
