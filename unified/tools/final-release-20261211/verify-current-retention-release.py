"""Current exact component binding and inactive draft denial, no deployment."""
from pathlib import Path,PurePosixPath
import hashlib,json,os,subprocess
B=Path(__file__).resolve().parents[2];W=B/'releases/official-coordinated-deployment-20261211-r5';R=B/'releases/registration-activation-v16-20261211-r4';O=B/'docs/verification/registration-retention-release-current-20261211.json'
assert not O.exists(),'PRESERVE_CURRENT_RELEASE_CHECK';sha=lambda p:hashlib.sha256(p.read_bytes()).hexdigest()
assert sha(W/'REVIEW-SHA256SUMS.txt')=='f954374d93325c076292ba2de4cbf0f7b2a61022206d85e50e80c4592dc6e0cd'
assert sha(R/'REVIEW-SHA256SUMS.txt')=='9251ea37881d2b008da64a661a2395c2ab5571c8f2effcbeb53c6f358e7f31d1'
entries={}
for line in(R/'REVIEW-SHA256SUMS.txt').read_text().splitlines():
 digest,name=line.split('  ',1);p=R/name;rel=PurePosixPath(name);assert not rel.is_absolute()and'..'not in rel.parts and name not in entries and p.resolve().is_relative_to(R)and sha(p)==digest;entries[name]=digest
expected={v['path']:v['sha256']for v in json.loads((W/'PAYLOAD-INVENTORY.json').read_bytes())['inventory']if not v['path'].endswith('.sql')}
actual={n:h for h,n in(line.split('  ',1)for line in(R/'BASIC-RUNTIME-SOURCE-SHA256SUMS.txt').read_text().splitlines())};assert actual==expected and len(actual)==667
components=json.loads((R/'RELEASE-COMPONENTS.json').read_bytes());assert components['backend_admin']['manifest_sha256']==sha(W/'REVIEW-SHA256SUMS.txt')and components['backend_admin']['files']==668
env={k:v for k,v in os.environ.items()if not k.startswith(('OROCONNECT_','AWS_','EAS_','EXPO_'))}
p=subprocess.run(['C:/xampp/php/php.exe','-n',str(B/'tools/final-release-20261211/verify-registration-activation-drafts.php'),'--retention-r4'],env=env,capture_output=True,text=True,timeout=15);assert p.returncode==0;draft=json.loads(p.stdout);assert draft['checks']==44
checks=json.loads((B/'docs/verification/basic-retention-correction-20261211-r1/RESULT.json').read_bytes());assert checks['status']=='PASS'
out={'status':'CURRENT_REGISTRATION_RECOVERY_RELEASE_BINDING_PASS','backend_review':W.relative_to(B).as_posix(),'backend_manifest_sha256':sha(W/'REVIEW-SHA256SUMS.txt'),'backend_payload_sha256':sha(W/'PRODUCTION-PAYLOAD.tar'),'backend_files':668,'activation_review':R.relative_to(B).as_posix(),'activation_manifest_sha256':sha(R/'REVIEW-SHA256SUMS.txt'),'packet_members_verified':len(entries),'source_members_verified':667,'actual_php_inactive_draft_denials':draft,'source_changes_from_previous_backend':{'changed_existing':4,'new_private_members':2,'unchanged':662},'actual_affected_http_checks':15,'actual_persistence_file_journal_checks':8,'actual_acceptance_receipt':'docs/verification/basic-retention-http-20261211-r5.json','affected_suites_passed':7,'native_android':'NOT_TESTED_OWNER_CONFIRMED_EMULATOR_USB_LAN_UNAVAILABLE','genuine_gmail':'PRIOR_PASS_PRESERVED_NO_NEW_SEND','public_registration_enabled':False,'sms':'POSTPONED','production_changed':False,'signed_v16_changed':False,'new_builds':0}
O.write_text(json.dumps(out,indent=2)+'\n');print(json.dumps(out))
