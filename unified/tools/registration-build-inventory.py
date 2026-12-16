"""Local source inventory only, exclusive checkpoint, no service/network/build."""
from pathlib import Path
import hashlib,json,subprocess,sys
root=Path(__file__).resolve().parents[1]
capture=root/'docs/verification/REGISTRATION-EXPORT-SOURCE-INVENTORY.json'
if capture.exists():raise SystemExit('Exclusive inventory already exists; preserve it.')
subprocess.run([sys.executable,str(root/'tools/prepare-build-scope.py')],check=True)
subprocess.run(['C:/Program Files/nodejs/node.exe',str(root/'tools/check-upload.cjs')],check=True)
scope=root/'docs/MOBILE-UPLOAD-SCOPE.json'
capture.write_bytes(scope.read_bytes())
print(json.dumps({'status':'SOURCE_SCOPE_CAPTURED_NOT_UPLOADED','files':json.loads(capture.read_text())['files'],
    'inventory_sha256':hashlib.sha256(capture.read_bytes()).hexdigest(),'network_calls':0}))
