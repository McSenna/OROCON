"""Prepare one value-free installed-controller comparison. No server access."""
from pathlib import Path
import hashlib,json,subprocess

BASE=Path(__file__).resolve().parents[1]
REPO=BASE.parents[2]
PHP=Path('C:/xampp/php/php.exe')
LIB=BASE/'tools/official-release-config/DocumentSourceFingerprint.php'
OUT=BASE/'tools/PRODUCTION-DOCUMENT-FINGERPRINT.READONLY.COMMAND.txt'
EVIDENCE=BASE/'docs/verification/official-local-integration-20261208-r1/LOCAL-DOCUMENT-FINGERPRINTS.json'

def main():
    if OUT.exists()or EVIDENCE.exists():raise RuntimeError('PRESERVE_EXISTING_FINGERPRINT_PREPARATION')
    helper=LIB.read_text(encoding='utf-8')
    body=helper.removeprefix('<?php\n')
    if "'''"in body:raise RuntimeError('READABLE_EMBEDDING_BOUNDARY_STOP')
    candidates={'preserved_root_source':(REPO/'backend/controllers/DocumentController.php').read_bytes(),
        'unified_candidate_source':(BASE/'backend/controllers/DocumentController.php').read_bytes()}
    historic=subprocess.run(['git','show','HEAD:backend/controllers/DocumentController.php'],cwd=REPO,capture_output=True,check=True).stdout
    candidates['git_head_source']=historic
    local={}
    code='require '+json.dumps(str(LIB))+'; echo json_encode(DocumentSourceFingerprint::inspect(stream_get_contents(STDIN)),JSON_THROW_ON_ERROR);'
    for name,raw in candidates.items():
        r=subprocess.run([str(PHP),'-n','-r',code],input=raw,capture_output=True,timeout=10,check=True)
        local[name]=json.loads(r.stdout)
    with EVIDENCE.open('x',encoding='utf-8',newline='\n')as f:json.dump(local,f,indent=2);f.write('\n')
    expected={name:{'normalized_tokens_sha256':v['normalized_tokens_sha256'],'named_function_sha256':v['named_function_sha256']}for name,v in local.items()}
    command=r'''(
set +x
set +v
if /usr/bin/timeout 25s /usr/bin/python3 -I -S -B - <<'ORO_DOCUMENT_FINGERPRINT_READONLY'
from pathlib import Path
import hashlib,json,os,stat,subprocess
try:
    if os.geteuid()!=0 or os.uname().nodename.split('.')[0]!='srv2145834':raise RuntimeError('EXPECTED_ADMINISTRATOR_HOST_REQUIRED')
    def generations():
        values={}
        for name in ('apache2.service','mariadb.service'):
            r=subprocess.run(['/usr/bin/systemctl','show',name,'--property=ActiveState,InvocationID','--no-pager'],capture_output=True,text=True,timeout=3,check=True)
            v=dict(line.split('=',1)for line in r.stdout.splitlines()if '='in line)
            if v.get('ActiveState')!='active':raise RuntimeError('PRODUCTION_SERVICE_NOT_ACTIVE')
            values[name]=v['InvocationID']
        return values
    before=generations()
    p=Path('/var/www/oroconnect/backend-next/controllers/DocumentController.php');s=p.lstat()
    if p.resolve()!=p or not stat.S_ISREG(s.st_mode)or s.st_nlink!=1 or s.st_uid not in (0,1000)or s.st_mode&0o022 or s.st_size>524288:raise RuntimeError('DOCUMENT_SOURCE_CUSTODY_STOP')
    raw=p.read_bytes()
    if hashlib.sha256(raw).hexdigest()!='b82058600d5acd163df89cb51d6079f46d0ad5ba3931dec71cd4b91dab7d9cec':raise RuntimeError('DOCUMENT_SOURCE_GENERATION_CHANGED_STOP')
    helper=r''' + "'''"+body+"'''"+r'''
    if hashlib.sha256(('<?php\n'+helper).encode()).hexdigest()!='@@HELPER_PIN@@':raise RuntimeError('READ_ONLY_HELPER_PIN_STOP')
    probe=subprocess.run(['/usr/bin/php','-n','-r','echo ini_get("extension_dir");'],capture_output=True,text=True,timeout=3,check=True)
    directory=Path(probe.stdout)
    args=['/usr/bin/php','-n']
    extension=directory/'tokenizer.so'
    if extension.exists():
        x=extension.lstat()
        if extension.resolve()!=extension or not stat.S_ISREG(x.st_mode)or x.st_uid!=0 or x.st_mode&0o022:raise RuntimeError('INSTALLED_TOKENIZER_CUSTODY_STOP')
        args+=['-d','extension='+str(extension)]
    code=helper+'\nif(!function_exists("token_get_all")){throw new RuntimeException("EXISTING_TOKENIZER_REQUIRED");}\necho json_encode(DocumentSourceFingerprint::inspect(stream_get_contents(STDIN)),JSON_THROW_ON_ERROR);'
    r=subprocess.run(args+['-r',code],input=raw,capture_output=True,timeout=8)
    if r.returncode!=0:raise RuntimeError('READ_ONLY_PHP_TOKENIZATION_UNCONFIRMED')
    actual=json.loads(r.stdout)
    expected=@@EXPECTED@@
    comparisons={}
    for name,known in expected.items():
        observed=actual['named_function_sha256'];old=known['named_function_sha256']
        same=sorted(k for k in observed if k in old and observed[k]==old[k])
        changed=sorted(k for k in observed if k in old and observed[k]!=old[k])
        comparisons[name]={'whole_normalized_source_matches':actual['normalized_tokens_sha256']==known['normalized_tokens_sha256'],
            'same_named_functions':same,'changed_named_functions':changed,'installed_only_functions':sorted(set(observed)-set(old)),
            'local_only_functions':sorted(set(old)-set(observed))}
    a=p.lstat()
    if any(getattr(s,k)!=getattr(a,k)for k in ('st_dev','st_ino','st_mode','st_nlink','st_uid','st_gid','st_size','st_mtime_ns','st_ctime_ns')):raise RuntimeError('DOCUMENT_SOURCE_CHANGED_DURING_READ')
    if generations()!=before:raise RuntimeError('PRODUCTION_GENERATION_CHANGED_STOP')
    print(json.dumps({'status':'DOCUMENT_BUSINESS_CODE_FINGERPRINT_READ_ONLY','source_sha256':actual['source_sha256'],
        'normalized_tokens_sha256':actual['normalized_tokens_sha256'],'comparisons':comparisons,'source_executed':False,
        'literal_values_printed':False,'resident_rows_read':0,'database_connections':0,'files_changed':0,'services_started':False,
        'production_generations_unchanged':True},separators=(',',':')))
except Exception as e:
    code=str(e)if type(e)is RuntimeError else 'DOCUMENT_FINGERPRINT_READ_ONLY_UNCONFIRMED'
    print(json.dumps({'status':'READ_ONLY_STOP','code':code,'files_changed':0,'source_executed':False}));raise SystemExit(1)
ORO_DOCUMENT_FINGERPRINT_READONLY
then oro_document_exit=0; else oro_document_exit=$?; fi
printf 'PRODUCTION_DOCUMENT_FINGERPRINT_EXIT_CODE=%s\n' "$oro_document_exit"
exit "$oro_document_exit"
)
'''
    command=command.replace('@@HELPER_PIN@@',hashlib.sha256(helper.encode()).hexdigest()).replace('@@EXPECTED@@',repr(expected))
    embedded=command.split("<<'ORO_DOCUMENT_FINGERPRINT_READONLY'\n",1)[1].split('\nORO_DOCUMENT_FINGERPRINT_READONLY',1)[0]
    compile(embedded,'READ_ONLY_FINGERPRINT_COMMAND','exec')
    with OUT.open('x',encoding='utf-8',newline='\n')as f:f.write(command)
    print(json.dumps({'status':'READ_ONLY_DOCUMENT_COMPARISON_PREPARED_NO_SERVER_ACCESS','command_sha256':hashlib.sha256(OUT.read_bytes()).hexdigest(),
        'known_sources':len(local),'database_connections':0,'network_requests':0,'source_executed':False}))

if __name__=='__main__':main()
