from pathlib import Path
import subprocess
B=Path(__file__).resolve().parents[1];out=B/'docs/verification/android-cookie-crash-20261210/gradle-wrapper-wait.txt'
assert not out.exists()
p=subprocess.run(['C:/Program Files/Android/Android Studio/jbr/bin/jcmd.exe','17048','Thread.print'],capture_output=True,text=True,timeout=15)
out.write_text(p.stdout+p.stderr)
for line in p.stdout.splitlines():
 if any(x in line for x in ['FileLock','ExclusiveFileAccess','Socket','gradle.wrapper','RUNNABLE','WAITING']):print(line)
print('OWNED_GRADLE_WAIT_EXIT',p.returncode)
