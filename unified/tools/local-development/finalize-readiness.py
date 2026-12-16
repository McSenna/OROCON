"""Verify served local artifacts and record inspection readiness without writes."""
from pathlib import Path
import hashlib,http.client,json,sys,urllib.parse
assert sys.argv[1:]in[[],['--network-rebind']]
rebound=bool(sys.argv[1:])
B=Path(__file__).resolve().parents[2];D=B/'docs/verification/local-development-20261210';O=D/'LOCAL-READINESS.json'
if rebound:
 before=D/'LOCAL-READINESS-before-network-rebind.json';assert O.exists()and not before.exists();before.write_bytes(O.read_bytes())
else:assert not O.exists()
state=json.loads((D/'LOCAL-SERVICES.json').read_text());assert state['production']=='R11_PRESERVED'and state['existing_database_and_accounts_preserved']
host=urllib.parse.urlsplit(state['api_url']).hostname
compiled=json.loads((B/'docs/verification/local-baseline-20261209/LOCALHOST-INSPECTION-COMPILE.json').read_text())
bundle_name='EXPO-GO-BUNDLE-r3.json'if rebound else'EXPO-GO-BUNDLE-r2.json'
bundle=json.loads((D/bundle_name).read_text());assert bundle['http_status']==200 and bundle['fictional_lan_endpoint_present']
if rebound:assert bundle['api_url']==state['api_url']
checks=[]
for path,pin in [('/',compiled['index_sha256']),('/dashboard',compiled['index_sha256']),*[(v['route'],v['sha256'])for v in compiled['assets']],('/local-expo-qr.svg',hashlib.sha256((D/'EXPO-GO-QR.svg').read_bytes()).hexdigest())]:
 c=http.client.HTTPConnection('127.0.0.1',33940,timeout=10);c.request('GET',path);r=c.getresponse();data=r.read(2097152);c.close()
 checks.append({'route':path,'http_status':r.status,'exact_local_artifact_match':r.status==200 and hashlib.sha256(data).hexdigest()==pin})
for address,port,path in [('127.0.0.1',33939,'/api/index.php/csrf-token'),(host,33939,'/api/index.php/csrf-token'),(host,8081,'/status')]:
 c=http.client.HTTPConnection(address,port,timeout=10);c.request('GET',path);r=c.getresponse();raw=r.read(1048576);c.close()
 checks.append({'port':port,'loopback':address=='127.0.0.1','http_status':r.status,'ready':r.status==200 and (raw==b'packager-status:running'if port==8081 else json.loads(raw).get('success')is True)})
passed=all(v.get('exact_local_artifact_match',v.get('ready',False))for v in checks)
report={'status':'LOCAL_SERVICES_READY_FOR_USER_INSPECTION'if passed else'LOCAL_READINESS_FAILURE','checks':checks,
 'admin_url':'http://127.0.0.1:33940','expo_url':state['expo_url'],'api_url':state['api_url'],'qr_url':'http://127.0.0.1:33940/local-expo-qr.svg',
 'fictional_only':True,'phone_connectivity_verified':False,'standalone_crash_resolved':False,'original_v10_submission_problem_separate':True,
 'real_email_model_biometric_calls':0,'production':'R11_PRESERVED','new_eas_builds':0,
 'actual_api_evidence':['HTTP-ACCEPTANCE-r3.json','WORKFLOW-HTTP-ACCEPTANCE-r1.json','OLDER-DOCUMENT-CONTRACT.json'],
 'expo_bundle':bundle_name,'local_credentials_location':'See private_accounts_file in LOCAL-SERVICES.json;not returned in this receipt.'}
if rebound:report['network_rebind_acceptance']='NETWORK-REBIND-ACCEPTANCE-r1.json'
O.write_text(json.dumps(report,indent=2)+'\n');state.update(status=report['status'],phone_connectivity_verified=False,readiness_receipt=str(O));(D/'LOCAL-SERVICES.json').write_text(json.dumps(state,indent=2)+'\n')
print(json.dumps(report))
