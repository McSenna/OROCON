"""Disassemble only already-cached SDK credential classes; no SDK calls/data."""
import hashlib,io,json,subprocess,sys,zipfile
from NativeAcceptanceBuild import CACHE,PRIVATE,REPORT,JAVA,environment
def main():
    matches=list((CACHE/'caches/modules-2/files-2.1/com.amplifyframework').glob('*/2.42.0/*/*.aar'));selected=[]
    for source in matches:
        with zipfile.ZipFile(source) as z:
            if 'classes.jar' not in z.namelist():continue
            assert z.getinfo('classes.jar').file_size<20000000;body=z.read('classes.jar')
        with zipfile.ZipFile(io.BytesIO(body)) as classes:
            if 'com/amplifyframework/auth/AWSCredentials.class' in classes.namelist():selected.append((source,body))
    assert len(selected)==1,'CREDENTIAL_CLASS_ARTIFACT_NOT_UNIQUE'
    source,body=selected[0];dest=PRIVATE/'sdk-class-inspection-r2';dest.mkdir(exist_ok=False)
    jar=dest/'credential-classes.jar';jar.write_bytes(body)
    command=[str(JAVA/'bin/javap.exe'),'-c','-p','-classpath',str(jar),'com.amplifyframework.auth.AWSCredentials','com.amplifyframework.auth.AWSTemporaryCredentials']
    r=subprocess.run(command,env=environment(),capture_output=True,timeout=30)
    with (REPORT/'SDK-CREDENTIAL-CLASSES-R2.txt').open('xb') as f:f.write(r.stdout+r.stderr)
    result={'artifact':source.relative_to(CACHE).as_posix(),'jar_sha256':hashlib.sha256(body).hexdigest(),'command':command,'exit_code':r.returncode,'method':'javap bytecode reading only; no credential values/SDK API invocation','network_calls':0}
    with (REPORT/'SDK-CREDENTIAL-CLASSES-R2.json').open('x') as f:json.dump(result,f,indent=2)
    print(json.dumps(result));raise SystemExit(r.returncode)
def factory():
    record=json.loads((REPORT/'SDK-CREDENTIAL-CLASSES-R2.json').read_text());jar=PRIVATE/'sdk-class-inspection-r2/credential-classes.jar'
    assert hashlib.sha256(jar.read_bytes()).hexdigest()==record['jar_sha256']
    command=[str(JAVA/'bin/javap.exe'),'-c','-p','-classpath',str(jar),'com.amplifyframework.auth.AWSCredentials$Factory']
    r=subprocess.run(command,env=environment(),capture_output=True,timeout=30)
    with (REPORT/'SDK-CREDENTIAL-FACTORY.txt').open('xb') as f:f.write(r.stdout+r.stderr)
    with (REPORT/'SDK-CREDENTIAL-FACTORY.json').open('x') as f:json.dump({'command':command,'exit_code':r.returncode,'network_calls':0,'sdk_methods_invoked':False,'jar_sha256':record['jar_sha256']},f,indent=2)
    print(json.dumps({'exit_code':r.returncode,'network_calls':0,'sdk_methods_invoked':False}));raise SystemExit(r.returncode)
if __name__=='__main__':factory() if '--factory' in sys.argv else main()
