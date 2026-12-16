"""ROOT VPS READ ONLY: policy/configuration fields and current document fees.
No accounts, transactions, identities, keys, passwords or raw config are printed.
"""
from pathlib import Path
import hashlib,json,os,re,stat,subprocess
assert os.geteuid()==0 and os.uname().nodename.split('.')[0]=='srv2145834','EXPECTED_ROOT_HOST_REQUIRED'

def trusted(p,limit=131072,private=False):
    s=p.lstat()
    assert p.resolve()==p and stat.S_ISREG(s.st_mode) and ((s.st_uid,s.st_gid,stat.S_IMODE(s.st_mode)) in ((0,0,0o400),(33,33,0o400)) if private else s.st_uid==0) and s.st_nlink==1 and not s.st_mode&0o022 and s.st_size<=limit,'CONFIGURATION_CUSTODY_REQUIRED'
    return p.read_bytes()

ssl=trusted(Path('/etc/apache2/sites-available/oroconnect-ssl.conf'))
matches=re.findall(rb'^\s*SetEnv\s+OROCONNECT_UNIFIED_CONFIG\s+"?([^"\s]+)"?\s*$',ssl,re.M)
assert len(matches)==1,'EXACT_ACTIVE_CONFIG_REFERENCE_REQUIRED'
path=Path(matches[0].decode('utf-8'))
assert path.is_absolute() and str(path).startswith('/etc/oroconnect/') and path.suffix=='.json','ACTIVE_PRIVATE_CONFIG_REQUIRED'
assert (path.parent.lstat().st_uid,path.parent.lstat().st_gid,stat.S_IMODE(path.parent.lstat().st_mode))==(0,33,0o750),'PRIVATE_PARENT_CUSTODY_REQUIRED'
raw=trusted(path,private=True);c=json.loads(raw)
scope=c.get('release_scope');basic=c.get('basic_registration_artifacts');policy=c.get('document_service_policy')
registration={'scope':scope if scope in ('core-services-kyc-disabled','basic-ocr-manual-registration') else 'OTHER_REVIEW_REQUIRED',
    'public_registration_authorized':c.get('public_registration_authorized') is True,
    'real_id_processing_authorized':c.get('real_id_processing_authorized') is True,
    'basic_artifact_references_present':isinstance(basic,dict),
    'approved_release_reference_present':isinstance(c.get('official_release'),dict)}
if isinstance(basic,dict):
    artifacts={}
    for name in ('basic','notices','profiles','retention','masterlist'):
        ref=basic.get(name,{})
        if not isinstance(ref,dict) or not isinstance(ref.get('path'),str):continue
        p=Path(ref['path'])
        if not str(p).startswith('/etc/oroconnect/'):continue
        data=trusted(p,private=True);assert hashlib.sha256(data).hexdigest()==ref.get('sha256'),'POLICY_PIN_CHANGED'
        v=json.loads(data)
        artifacts[name]={'present':True,'version':v.get('version'),'approval_reference':v.get('approval_reference'),
                         'approved_by_present':isinstance(v.get('approved_by'),str),'synthetic_only':v.get('synthetic_only')}
    registration['artifact_metadata']=artifacts
documents={'policy_present':isinstance(policy,dict),'approved_non_synthetic':isinstance(policy,dict) and policy.get('approved') is True and policy.get('synthetic_only') is False}
if isinstance(policy,dict):
    documents.update(version=policy.get('version'),approval_reference=policy.get('approval_ref'),expires_at=policy.get('expires_at'),services={})
    for name in ('Barangay Business Clearance','Barangay Certification','Certificate of Indigency'):
        service=policy.get('services',{}).get(name)
        if isinstance(service,dict):
            documents['services'][name]={key:service.get(key) for key in ('required_resident_fields','supporting_requirements','proof_codes','processing_required','pickup_required','representatives_allowed','automatic_approval_enabled','signatory_approval_ref')}

php=r'''<?php
declare(strict_types=1);ini_set('display_errors','0');ini_set('log_errors','0');
try{
 $db=new PDO('mysql:unix_socket=/run/mysqld/mysqld.sock;dbname=oro_live_v2;charset=utf8mb4','root','',[PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION,PDO::ATTR_EMULATE_PREPARES=>false,PDO::MYSQL_ATTR_MULTI_STATEMENTS=>false]);
 $db->exec('SET SESSION max_statement_time=2');$db->exec('SET SESSION TRANSACTION READ ONLY');$db->beginTransaction();
 $types=$db->query("SELECT name,is_active FROM document_types WHERE name IN ('Barangay Business Clearance','Barangay Certification','Certificate of Indigency') ORDER BY name LIMIT 3")->fetchAll(PDO::FETCH_ASSOC);
 $q=$db->query("SELECT COUNT(*) FROM information_schema.tables WHERE table_schema='oro_live_v2' AND table_name='document_fee_versions'");
 $fees=[];
 if((int)$q->fetchColumn()===1){
  $fees=$db->query("SELECT document_type,amount_centavos,currency,policy_ref,created_at FROM document_fee_versions f WHERE document_type IN ('Barangay Business Clearance','Barangay Certification','Certificate of Indigency') AND sequence_id=(SELECT MAX(f2.sequence_id) FROM document_fee_versions f2 WHERE f2.document_type=f.document_type) ORDER BY document_type LIMIT 3")->fetchAll(PDO::FETCH_ASSOC);
 }
 $pdf=$db->query("SELECT table_name FROM information_schema.tables WHERE table_schema='oro_live_v2' AND table_name IN ('document_pdf_artifacts','document_pdf_heads','document_pdf_events') ORDER BY table_name")->fetchAll(PDO::FETCH_COLUMN);
 $db->rollBack();echo json_encode(['status'=>'READ_ONLY_PUBLIC_DOCUMENT_CONFIGURATION','document_catalogue'=>$types,'current_saved_fees'=>$fees,'existing_pdf_tables'=>$pdf,'database_connections'=>1,'database_writes'=>0,'resident_or_transaction_rows_read'=>0]);
}catch(Throwable){echo json_encode(['status'=>'PUBLIC_POLICY_DATABASE_READ_UNCONFIRMED','database_writes'=>0,'raw_error_printed'=>false]);exit(1);}
'''
run=subprocess.run(['/usr/bin/timeout','12s','/usr/bin/php8.3','-d','auto_prepend_file=','-d','auto_append_file=','-d','display_errors=0','-d','log_errors=0'],input=php,text=True,capture_output=True,timeout=15)
db=json.loads(run.stdout)
assert trusted(Path('/etc/apache2/sites-available/oroconnect-ssl.conf'))==ssl and trusted(path,private=True)==raw,'ACTIVE_CONFIGURATION_CHANGED_PRESERVE'
print(json.dumps({'status':'ACTIVE_PRODUCTION_POLICY_READ_ONLY','active_configuration_sha256':hashlib.sha256(raw).hexdigest(),
    'registration':registration,'documents':documents,'database':db,'configuration_changed':False,'credentials_printed':False,
    'model_requests':0,'sms_sent':0,'services_started':False,'source_executed':False,'automatic_retry':False}))
raise SystemExit(run.returncode)
