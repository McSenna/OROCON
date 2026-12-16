"""Persist the exact source inventory before the final offline export. No build/upload."""
from pathlib import Path
import hashlib,json
root=Path(__file__).resolve().parents[1]
body=(root/'docs/MOBILE-UPLOAD-SCOPE.json').read_bytes();data=json.loads(body)
for item in data['inventory']:
    p=root/'mobile'/item['path']
    assert p.resolve().is_relative_to((root/'mobile').resolve())
    assert hashlib.sha256(p.read_bytes()).hexdigest()==item['sha256'],item['path']
destination=root/'docs/verification/FINAL-EXPORT-SOURCE-INVENTORY.json'
with destination.open('xb')as f:f.write(body)
print(json.dumps({'status':'SOURCE_CAPTURED_NO_EXPORT_STARTED','files':len(data['inventory']),'inventory_sha256':hashlib.sha256(body).hexdigest()}))
