from pathlib import Path
import ast,ctypes,json,subprocess
from ctypes import wintypes
B=Path(__file__).resolve().parents[1]
t=ast.parse((B/'tools/run-full-client-regression.py').read_text());exec(compile(ast.Module(body=[n for n in t.body if isinstance(n,ast.ClassDef)and n.name=='Memory'],type_ignores=[]),'<memory>','exec'))
m=Memory();m.length=ctypes.sizeof(m);assert ctypes.windll.kernel32.GlobalMemoryStatusEx(ctypes.byref(m))
print(json.dumps({'available':m.available,'page_available':m.page_available}),flush=True)
try:
 p=subprocess.run(['C:/Program Files/Android/Android Studio/jbr/bin/java.exe','-Xmx32m','-XX:+UseSerialGC','-XX:ActiveProcessorCount=1','-version'],capture_output=True,text=True,timeout=20)
 print(json.dumps({'java_exit':p.returncode,'java_version':p.stderr[:600]}),flush=True)
except subprocess.TimeoutExpired:print('JAVA_INITIALIZATION_TIMEOUT',flush=True)
print((B/'mobile/android/gradle/wrapper/gradle-wrapper.properties').read_text(),flush=True)
for root in [B.parent/'.build/kyc-recovery-gradle/wrapper/dists',Path('C:/Users/USER/.gradle/wrapper/dists')]:
 print(str(root),[str(p)for p in root.glob('*/*/gradle-*')],flush=True)
try:
 print(subprocess.run(['C:/Program Files/Android/Android Studio/jbr/bin/jps.exe','-l'],capture_output=True,text=True,timeout=10).stdout,flush=True)
except subprocess.TimeoutExpired:print('JPS_TIMEOUT',flush=True)
