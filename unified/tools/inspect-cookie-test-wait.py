from pathlib import Path
import subprocess
B=Path(__file__).resolve().parents[1];j='C:/Program Files/Android/Android Studio/jbr/bin/'
rows=subprocess.run([j+'jps.exe','-l'],capture_output=True,text=True,timeout=10).stdout
for row in rows.splitlines():
 if row.split()[-1:]!=['NativeCookieRegression']:continue
 pid=row.split()[0];p=subprocess.run([j+'jcmd.exe',pid,'Thread.print'],capture_output=True,text=True,timeout=10)
 path=B/'docs/verification/android-cookie-crash-20261210'/('cookie-test-wait-'+pid+'.txt');path.write_text(p.stdout+p.stderr)
 print(p.stdout[:8500])
