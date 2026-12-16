"""Add one explicit synthetic-only manual-review policy and fixture identity. No production."""
from pathlib import Path
import hashlib,importlib.util,json,os,secrets,subprocess,time
B=Path(__file__).resolve().parents[2];D=B/'docs/verification/local-development-20261210';O=D/'BASIC-REGISTRATION-FIXTURE-ADMISSION.json';assert not O.exists()
spec=importlib.util.spec_from_file_location('private_local',Path(__file__).with_name('local-test-access.py'));helper=importlib.util.module_from_spec(spec);spec.loader.exec_module(helper)
root,accounts,state=helper.context();file=root/'configuration.json';raw=file.read_bytes();c=json.loads(raw);assert 'basic_registration'not in c
assert accounts['admin']['id']in c['synthetic_reviewer_ids']and c['synthetic_approval']['enabled']is False
policy={'schema':'oroconnect.basic-registration.v1','mode':'ocr-assisted-manual','synthetic_only':True,'approved':True,'expires_at':int(time.time())+12*3600,'version':'FICTIONAL-BASIC-v1','approval_reference':'OWNER-AUTHORIZED-LOCAL-FICTIONAL-TESTS-NOT-BARANGAY-POLICY','approval_sha256':hashlib.sha256(b'FICTIONAL BASIC MANUAL REVIEW ONLY').hexdigest(),'reviewer_ids':[accounts['admin']['id']],'accepted_id_types':['national_id'],'capabilities':dict.fromkeys(['registration','email_otp','masterlist_matching','identity_document_capture','tesseract_ocr','manual_review'],True)}
policy['capabilities']['enhanced_facial_comparison']=False
backup=root/'BEFORE-BASIC-REGISTRATION.PRIVATE.json';assert not backup.exists();backup.write_bytes(raw);helper.private_acl(backup)
c['basic_registration']=policy;temporary=root/'configuration.basic.PRIVATE.tmp';assert not temporary.exists();temporary.write_text(json.dumps(c),encoding='utf-8');helper.private_acl(temporary);assert file.read_bytes()==raw;os.replace(temporary,file);helper.private_acl(file)
result={'status':'LOCAL_BASIC_MANUAL_REVIEW_FICTIONAL_POLICY_ADMITTED','synthetic_only':True,'advanced_biometrics_required':False,'automatic_identity_approval_enabled':False,'production_changed':False,'real_identity_or_email_authorized':False,'original_private_configuration_preserved':True}
O.write_text(json.dumps(result,indent=2)+'\n');print(json.dumps(result))
