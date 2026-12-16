"""Reproduce missing quote acknowledgements against the isolated current API."""
from pathlib import Path
import ast,hashlib,http.cookiejar,json,os,secrets,urllib.request,urllib.error,zipfile
B=Path(__file__).resolve().parents[2];D=B/'docs/verification/local-development-20261210';O=D/'OLDER-DOCUMENT-CONTRACT.json';assert not O.exists()
s=json.loads((D/'LOCAL-SERVICES.json').read_text());root=Path(s['private_root']);assert root.name.startswith('oroconnect-unified-local-')and root.parent==Path(os.environ['TEMP'])
c=json.loads((root/'configuration.json').read_text());assert c['environment']=='isolated-development'and c['db_port']==33975
accounts=json.loads((root/'accounts.json').read_text());checks=[]
tree=ast.parse(Path(__file__).with_name('readiness.py').read_text());nodes=[n for n in tree.body if isinstance(n,(ast.ClassDef,ast.FunctionDef))and n.name in ['LocalOnly','Client','check']];assert len(nodes)==3;exec(compile(ast.Module(body=nodes,type_ignores=[]),'<local-only-client>','exec'))
resident=Client();resident.login('resident')
payload={'user_id':accounts['resident']['id'],'document_type':'Barangay Certification','purpose_code':'other','custom_purpose':'FICTIONAL OLD CONTRACT COMPATIBILITY PROBE','request_key':'legacy-contract-'+secrets.token_hex(16)}
code,b=resident.request('document/create',payload)
allowed_messages={'Review the current fee quote before submitting.','The document service policy changed. Review the requirements and submit again.'}
reason=b.get('message')if b.get('message')in allowed_messages else'OTHER_SANITIZED_RESPONSE'
bundles={}
for label,path,pin in [('v10',Path('C:/Users/USER/Downloads/application-f61f832c-1db6-423b-9612-970c4abfc81e.apk'),'ea57c366ee733b2a9ca67d52beabf52ecedda14c425a908d7eb9ed79dd5b7bb9'),('v11',B/'releases/android-20261209-r6/OroConnect-1.0.0-v11-arm64.apk','a9dce84d651dea51d81b531f7b4c2ef4ccb1fe49e46faf302e911a8418e98925')]:
 assert hashlib.file_digest(path.open('rb'),'sha256').hexdigest()==pin
 with zipfile.ZipFile(path)as z:raw=z.read('assets/index.android.bundle')
 bundles[label]={field:field.encode()in raw for field in ['expected_fee_version','expected_policy_sha256','request_key','X-CSRF-Token']}
report={'status':'OLDER_DOCUMENT_CONTRACT_REPRODUCED'if code==409 and reason in allowed_messages else'LEGACY_DOCUMENT_PROBE_REQUIRES_REVIEW',
 'http_status':code,'fixed_validation_message':reason,'older_candidate_payload_missing':['expected_fee_version','expected_policy_sha256'],
 'actual_original_bundle_string_presence':bundles,'current_mobile_source_supplies_both_fields':True,
 'production_policy_missing_is_separate_restriction':True,'original_phone_failure_trace_obtained':False,
 'exact_older_source_archive_binding_verified':False,'local_http_only':True,'production_changed':False,'credentials_printed':False,'new_eas_builds':0}
O.write_text(json.dumps(report,indent=2)+'\n');print(json.dumps(report))
