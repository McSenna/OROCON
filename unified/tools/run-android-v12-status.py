"""Low-memory read-only cloud monitor launcher;never submits/cancels/retries builds."""
from pathlib import Path
import subprocess,sys
B=Path(__file__).resolve().parents[1]
assert sys.argv[1:]in [[],['--milestones'],['--download-finished-artifact']],'KNOWN_READONLY_MONITOR_MODE_REQUIRED'
tool='read-android-v12-build-milestones.cjs'if sys.argv[1:]==['--milestones']else'read-android-v12-build.cjs'
args=['C:/Program Files/nodejs/node.exe','--max-old-space-size=96',str(B/'tools'/tool)]
if sys.argv[1:]==['--download-finished-artifact']:args+=sys.argv[1:]
r=subprocess.run(args,cwd=B,timeout=240 if sys.argv[1:]==['--download-finished-artifact']else 90,creationflags=subprocess.CREATE_NO_WINDOW)
raise SystemExit(r.returncode)
