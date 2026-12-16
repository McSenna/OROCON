"""Offline payload/closure checks. No deployment, network, database or providers."""
from pathlib import Path,PurePosixPath
import hashlib,json,os,re,subprocess,sys,tarfile
B=Path(__file__).resolve().parents[2]
assert sys.argv[1:]in([],['--dynamic-controller-closure-r2'],['--route-map-controller-closure-r3'],['--runtime-schema-metadata-r4'],['--basic-staff-scope-r5'],['--basic-retention-r6'])
R=B/('releases/official-coordinated-deployment-20261211-r5'if sys.argv[1:]==['--basic-retention-r6']else'releases/official-coordinated-deployment-20261211-r4'if sys.argv[1:]==['--basic-staff-scope-r5']else'releases/official-coordinated-deployment-20261211-r2'if sys.argv[1:]==['--runtime-schema-metadata-r4']else'releases/official-coordinated-deployment-20261211-r1')
r2=bool(sys.argv[1:])
revision='r6'if sys.argv[1:]==['--basic-retention-r6']else'r5'if sys.argv[1:]==['--basic-staff-scope-r5']else'r4'if sys.argv[1:]==['--runtime-schema-metadata-r4']else'r3'if sys.argv[1:]==['--route-map-controller-closure-r3']else'r2'if r2 else'r1'
O=B/('docs/verification/coordinated-production-payload-20261211-'+revision)
assert not O.exists(),'PRESERVE_VERIFICATION_ATTEMPT'
O.mkdir()
read=lambda p:json.loads(p.read_bytes())
sha=lambda p:hashlib.sha256(p.read_bytes()).hexdigest()
rows=read(R/'PAYLOAD-INVENTORY.json')['inventory'];plan=read(R/'DEPLOYMENT-PLAN.json')
checks=[]
def check(label,value):
    checks.append({'check':label,'pass':bool(value)})
    assert value,label
failure=None
try:
    check('payload_archive_pin',sha(R/'PRODUCTION-PAYLOAD.tar')==plan['payload_sha256'])
    expected={row['path']:row for row in rows}
    check('unique_inventory',len(expected)==len(rows)==plan['payload_files'])
    actual={p.relative_to(R/'payload').as_posix()for p in(R/'payload').rglob('*')if p.is_file()}
    check('exact_payload_inventory',actual==set(expected))
    for row in rows:
        p=R/'payload'/row['path'];rel=PurePosixPath(row['path'])
        check('member:'+row['path'],not p.is_symlink()and p.resolve().is_relative_to(R/'payload')and sha(p)==row['sha256'])
        check('no_test_private_or_demo:'+row['path'],not any(v.lower()in{'tests','synthetic','private','uploads','.git','.env','node_modules'}for v in rel.parts)and not row['path'].startswith('backend/integration/demo'))
    with tarfile.open(R/'PRODUCTION-PAYLOAD.tar')as archive:
        members=archive.getmembers();check('archive_count',len(members)==len(rows))
        for member in members:
            check('archive:'+member.name,member.isfile()and member.name in expected and not member.issym()and not member.islnk()
                  and hashlib.sha256(archive.extractfile(member).read()).hexdigest()==expected[member.name]['sha256'])
    # Known local-only branches are not loaded during official admission. Their
    # exact references stay visible in this receipt instead of packaging demos.
    optional={
        'backend/tests/RegistrationIntakeDFixture.php':'Explicit isolated-development guard in Module01AAuthorization::syntheticFixture',
        'backend/staging/LinuxAcceptanceBootstrap.php':'Legacy acceptance profile rejected by native HTTP admission',
        'backend/staging/StagingNotificationAdapters.php':'Legacy staging profile rejected by native HTTP admission',
    }
    missing=[];optional_seen=[];dynamic=[]
    pattern=re.compile(r"(?:require|include)(?:_once)?\s*(?:\(\s*)?__DIR__\s*\.\s*(['\"])([^'\"]+)\1")
    for row in rows:
        if not row['path'].startswith('backend/')or'/vendor/'in row['path']or not row['path'].endswith('.php'):continue
        p=R/'payload'/row['path']
        text=p.read_text(encoding='utf-8-sig')
        for match in pattern.finditer(text):
            target=(p.parent/match.group(2).lstrip('/\\')).resolve()
            # PHP concatenates __DIR__ and '/..', not filesystem root semantics.
            try:name=target.relative_to(R/'payload').as_posix()
            except ValueError:missing.append({'from':row['path'],'reason':'outside-payload'});continue
            if name in expected:continue
            if r2 and row['path']=='backend/index.php'and name=='backend/controllers'and text[match.end():].lstrip().startswith(". $className . '.php'"):
                route_text=(R/'payload/backend/routes/api.php').read_text(encoding='utf-8-sig')if revision in ['r3','r4','r5','r6']else text
                controllers=sorted(set(re.findall(r"\[\s*['\"]([A-Za-z][A-Za-z0-9]*Controller)['\"]\s*,",route_text)))
                check('bounded_controller_route_files',bool(controllers)and all('backend/controllers/'+v+'.php'in expected for v in controllers))
                dynamic.append({'from':row['path'],'prefix':name,'controller_files':controllers,'request_path_not_concatenated':True})
                continue
            if name in optional:optional_seen.append({'from':row['path'],'target':name,'guard':optional[name]})
            else:missing.append({'from':row['path'],'target':name})
    (O/'STATIC-INCLUDE-CLOSURE.json').write_text(json.dumps({'missing':missing,'guarded_local_only':optional_seen,'bounded_dynamic':dynamic},indent=2)+'\n')
    check('production_static_include_closure',missing==[])
    if revision in ['r4','r5','r6']:
        metadata=R/'payload/backend/migrations/20261209_scheduled_email_dispatches.REVIEW.sql'
        check('scheduled_email_schema_hash_metadata_present',metadata.is_file()and sha(metadata)==expected['backend/migrations/20261209_scheduled_email_dispatches.REVIEW.sql']['sha256'])
        check('schema_metadata_does_not_authorize_migration_or_worker',plan['scheduled_email_schema_executed']is False and plan['sms_worker_enabled']is False)
    env={k:v for k,v in os.environ.items()if not k.startswith(('OROCONNECT_','EXPO_','AWS_','EAS_'))}
    php=['C:/xampp/php/php.exe','-n','-d','extension_dir=C:/xampp/php/ext','-d','extension=mbstring','-d','extension=openssl',
         '-d','memory_limit=128M','-d','zend.exception_ignore_args=1','-d','allow_url_fopen=0',
         '-d','disable_functions=mail,curl_exec,curl_multi_exec,stream_socket_client,fsockopen,pfsockopen,exec,shell_exec,system,passthru,popen,proc_open']
    probe=O/'bootstrap-no-test-fixtures.php'
    probe.write_text('''<?php
declare(strict_types=1);
if(PHP_SAPI!=='cli'||$argc!==2)exit(2);
$root=realpath($argv[1]);if($root===false||is_dir($root.'/tests'))exit(3);
require $root.'/integration/Authorization.php';
if(!class_exists('Module01AAuthorization',false)||class_exists('RegistrationIntakeDFixture',false))exit(4);
require $root.'/vendor/autoload.php';
foreach(['PHPMailer\\\\PHPMailer\\\\PHPMailer','setasign\\\\Fpdi\\\\Tcpdf\\\\Fpdi','TCPDF']as $name)if(!class_exists($name))exit(5);
echo json_encode(['status'=>'PASS','production_bootstrap_without_test_fixture'=>true,'locked_mail_and_pdf_classes_loaded'=>true,
    'database_connections'=>0,'provider_calls'=>0,'native_web_runtime_tested'=>false,'production_changed'=>false]),PHP_EOL;
''',encoding='utf-8')
    run=subprocess.run(php+[str(probe),str(R/'payload/backend')],env=env,capture_output=True,timeout=30)
    (O/'PHP-BOOTSTRAP.log').write_bytes(run.stdout+run.stderr)
    check('actual_packaged_php_bootstrap_and_dependency_autoload',run.returncode==0)
    for name in ['backend/integration/router.php','backend/integration/Authorization.php']:
        run=subprocess.run(php+['-l',str(R/'payload'/name)],env=env,capture_output=True,timeout=15)
        (O/(Path(name).stem+'-syntax.log')).write_bytes(run.stdout+run.stderr)
        check('syntax:'+name,run.returncode==0)
    check('no_activation_or_deployment_authority',not plan['registration_enabled']and not plan['document_issuance_enabled']and not plan['sms_worker_enabled']and plan['status']=='HELD_NO_PRODUCTION_EXECUTION_AUTHORIZATION')
except (AssertionError,Exception)as error:
    failure=str(error)if re.fullmatch(r'[A-Za-z0-9_:./-]{1,240}',str(error))else'OFFLINE_PAYLOAD_CHECK_STOP_PRESERVE'
result={'status':'PASS'if failure is None else'STOP_PRESERVE','failure':failure,'checks':checks,'files':len(rows),
        'production_changed':False,'private_configuration_read':False,'database_connections':0,'sms_sent':0,
        'cloud_builds':0,'native_web_runtime_tested':False,'deployment_authorized':False}
(O/'RESULT.json').write_text(json.dumps(result,indent=2)+'\n',encoding='utf-8')
print(json.dumps({k:v for k,v in result.items()if k!='checks'}|{'checks_passed':sum(c['pass']for c in checks)}))
raise SystemExit(0 if failure is None else 1)
