"""Renew only the expired local synthetic policy window; no fee/account/DB edits."""
from pathlib import Path
import hashlib,importlib.util,json,os,time
B=Path(__file__).resolve().parents[2];D=B/'docs/verification/local-development-20261210'
O=D/'DOCUMENT-V14-FICTIONAL-WINDOW.json';assert not O.exists()
spec=importlib.util.spec_from_file_location('local_private',Path(__file__).with_name('local-test-access.py'));helper=importlib.util.module_from_spec(spec);spec.loader.exec_module(helper)
root,accounts,state=helper.context();path=root/'configuration.json';raw=helper.file_bytes(path,16384);c=json.loads(raw);p=c['document_service_policy']
assert p['approved']is True and p['synthetic_only']is True and p['version']=='FICTIONAL-TEST-ONLY-v1'and p['approval_ref']=='SYNTHETIC-POLICY'
assert p['approval_sha256']==hashlib.sha256(b'FICTIONAL-TEST-POLICY').hexdigest()and p['expires_at']<int(time.time())
assert set(p['services'])=={'Barangay Business Clearance','Barangay Certification','Certificate of Indigency'}
for service in p['services'].values():
 assert service['signatory_approval_ref']=='FICTIONAL-NOT-AN-OFFICIAL-SIGNATORY'
 assert all(r['label'].startswith('FICTIONAL TEST REQUIREMENT')for r in service['supporting_requirements'])
before=json.loads(raw);backup=root/'BEFORE-V14-FICTIONAL-WINDOW.PRIVATE.json';assert not backup.exists();backup.write_bytes(raw);helper.private_acl(backup)
p['expires_at']=int(time.time())+12*3600
unchanged=json.loads(json.dumps(c));unchanged['document_service_policy']['expires_at']=before['document_service_policy']['expires_at'];assert unchanged==before
temporary=root/'configuration.v14-window.PRIVATE.tmp';assert not temporary.exists();temporary.write_text(json.dumps(c),encoding='utf-8');helper.private_acl(temporary)
assert path.read_bytes()==raw;os.replace(temporary,path);helper.private_acl(path)
result={'status':'EXPIRED_LOCAL_SYNTHETIC_DOCUMENT_WINDOW_RENEWED','synthetic_only':True,'only_changed_field':'document_service_policy.expires_at','private_original_preserved':True,'window_hours':12,'fees_accounts_permissions_or_database_changed':False,'production_changed':False,'institutional_policy_claimed':False}
O.write_text(json.dumps(result,indent=2)+'\n');print(json.dumps(result))
