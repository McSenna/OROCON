"""Record scoped regression and real local registration evidence;no providers."""
from pathlib import Path
import ast,datetime,hashlib,json,subprocess
B=Path(__file__).resolve().parents[2];D=B/'docs/verification/local-development-20261210';O=D/'IDENTITY-TRANSPORT-CHECKPOINT.json'
assert not O.exists(),'PRESERVE_PREVIOUS_IDENTITY_TRANSPORT_CHECKPOINT'
E=B/'docs/verification/local-baseline-20261209';checks=[]
for folder in ['mobile-types-full-regression-r2','mobile-identity-transport-r1']:
 result=json.loads((E/folder/'RESULT.json').read_text());stale=[p for p,pin in result['source_pins'].items()if not(B/p).is_file()or hashlib.sha256((B/p).read_bytes()).hexdigest()!=pin]
 checks.append({'check':folder,'passed':result['status']=='PASS'and not stale,'mismatched_source_paths':stale,'tests':result.get('tests')})
for name,args in [('local_lan_boundary',['C:/xampp/php/php.exe','-n',str(B/'backend/tests/LocalLanDevelopmentTest.php')]),('unified_cors_boundary',['C:/xampp/php/php.exe','-n',str(B/'backend/tests/unified-cors.php')]),('intake_router_syntax',['C:/xampp/php/php.exe','-n','-l',str(B/'backend/integration/router.php')])]:
 p=subprocess.run(args,cwd=B,capture_output=True,timeout=25);raw=p.stdout+p.stderr;(D/(name+'-identity-transport.txt')).write_bytes(raw)
 checks.append({'check':name,'passed':p.returncode==0,'exit_code':p.returncode,'output_sha256':hashlib.sha256(raw).hexdigest()})
for name in ['serve-localhost.py','prepare-private-storage.py','verify-localhost-only.py','check-registration-admin-sync.py']:
 ast.parse(Path(__file__).with_name(name).read_text());checks.append({'check':name+'_syntax','passed':True})
for name in ['REGISTRATION-CLIENT-HTTP-r4.json','REGISTRATION-ADMIN-SYNC-r1.json','LOCALHOST-ONLY-READINESS.json']:
 r=json.loads((D/name).read_text());checks.append({'check':name,'passed':r['status'].endswith('_PASS')})
report={'status':'IDENTITY_TRANSPORT_CHECKPOINT_PASS'if all(v['passed']for v in checks)else'IDENTITY_TRANSPORT_REQUIRES_REVIEW','recorded_at_utc':datetime.datetime.now(datetime.timezone.utc).isoformat(),'checks':checks,
 'corrections':['Explicit synthetic registration/KYC clients use the selected local API rather than loopback.','Synthetic fixture follows the same selected transport.','Intake inner origin gate reuses the admitted security origin list.','Fictional private image initialization creates its required deny marker.','Localhost-only mode preserves the private DB without Metro or a LAN listener.'],
 'preserved_failures':['REGISTRATION-CLIENT-HTTP-r1.json:extraction failed before fixed-code trace.','REGISTRATION-CLIENT-HTTP-r2.json:no HTTP response;owned session had closed during memory pressure.','REGISTRATION-CLIENT-HTTP-r3.json:evidence503 INTAKE_IMAGE_INVALID;missing deny marker confirmed before correction.'],
 'real_tesseract_on_labeled_fictional_image':True,'captured_email_otp_not_gmail_inbox':True,'real_face_comparison_or_native_camera_tested':False,'android_startup_crash_cause':'UNCONFIRMED','production_changes':0,'eas_builds_submitted':0}
report['source_pins']={p:hashlib.sha256((B/p).read_bytes()).hexdigest()for p in ['mobile/src/config/localExpoGo.ts','mobile/src/features/module01aIntegration/client.ts','mobile/src/features/kycFoundation/client.ts','mobile/tests/localIdentityTransport.test.cjs','backend/integration/router.php','tools/local-development/launch.py','tools/local-development/serve-localhost.py']}
O.write_text(json.dumps(report,indent=2)+'\n');print(json.dumps({k:v for k,v in report.items()if k!='source_pins'}));raise SystemExit(0 if report['status'].endswith('_PASS')else 1)
