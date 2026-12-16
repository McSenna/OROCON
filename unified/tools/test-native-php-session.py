"""Real OkHttp/RN Java classes against preserved isolated PHP; private stdin."""
from pathlib import Path
import importlib.util,json,subprocess,sys
assert sys.argv[1:] in [[],['--preserved-invalid-contract'],['--resident-session-route']]
B=Path(__file__).resolve().parents[1];D=B/'.build-private/cookie-network-20261210';E=B/'docs/verification/android-cookie-crash-20261210';O=E/('NATIVE-PHP-SESSION-r3.json'if sys.argv[1:]==['--resident-session-route']else'NATIVE-PHP-SESSION-r2.json'if sys.argv[1:]else'NATIVE-PHP-SESSION.json');assert not O.exists()
spec=importlib.util.spec_from_file_location('private_local_access',B/'tools/local-development/local-test-access.py');local=importlib.util.module_from_spec(spec);spec.loader.exec_module(local)
root,accounts,state=local.context()
account=accounts['resident'];assert account['email']=='resident@fixture.invalid'
C=B.parent/'.build/kyc-recovery-gradle/caches/modules-2/files-2.1'
def artifact(g,a,v):
 paths=list((C/g/a/v).glob('*/*.jar'));assert len(paths)==1;return paths[0]
cp=';'.join(map(str,[D/'test-classes',D/'react-network-0.81.5.jar',D/'okhttp-jvm-5.4.0.jar',D/'okhttp-urlconnection-5.4.0.jar',D/'okhttp-java-net-cookiejar-5.4.0.jar',artifact('com.squareup.okio','okio-jvm','3.17.0'),artifact('org.jetbrains.kotlin','kotlin-stdlib','2.2.21')]))
j=Path('C:/Program Files/Android/Android Studio/jbr/bin')
p=subprocess.run([str(j/'javac.exe'),'-J-Xmx96m','-cp',cp,'-d',str(D/'test-classes'),str(B/'tools/tests/NativePhpSessionRegression.java')],capture_output=True,text=True,timeout=30)
assert p.returncode==0,p.stderr
payload='http://127.0.0.1:33939/api/index.php\n'+json.dumps({'email':account['email'],'password':'invalid-fictional-password-only'})+'\n'+json.dumps({'email':account['email'],'password':account['password']})+'\n'
p=subprocess.run([str(j/'java.exe'),'-Xmx96m','-XX:+UseSerialGC','-XX:ActiveProcessorCount=1','-cp',cp,'NativePhpSessionRegression'],input=payload,capture_output=True,text=True,timeout=40)
payload=None;accounts=None;account=None
# Fixed test names and exception classes only. No response, cookie or credential output.
lines=[line for line in p.stdout.splitlines()if line.startswith(('PASS ','NATIVE_PHP_SESSION_PASS'))]
failure=None
if p.returncode!=0:
 import re
 m=re.search(r'(?:AssertionError|ConnectException|SocketTimeoutException|NoClassDefFoundError|SocketException): ([A-Z_]+)',p.stderr)
 failure=m[1]if m else'LOCAL_NATIVE_PHP_CHECK_NOT_PASSED'
result={'status':'PASS'if p.returncode==0 else'STOP_PRESERVE','checks':lines,'failure':failure,'exit_code':p.returncode,'real_php_database_authentication':p.returncode==0,'actual_rn_cookie_container':True,'transport_core_variant':'official JVM 5.4.0;Android decoder separately tested','physical_android_tested':False,'session_process_restart_tested':False,'resident_or_service_records_created':0,'production_requests':0,'real_email_sent':False,'credentials_printed':False,'eas_builds':0}
O.write_text(json.dumps(result,indent=2)+'\n');print(json.dumps(result));raise SystemExit(0 if p.returncode==0 else 1)
