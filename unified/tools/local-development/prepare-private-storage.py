"""Supply the missing deny marker in the owned fictional private image root."""
from pathlib import Path
import hashlib,json,os
B=Path(__file__).resolve().parents[2];D=B/'docs/verification/local-development-20261210';O=D/'PRIVATE-IMAGE-STORAGE-CORRECTION.json'
assert not O.exists(),'PRESERVE_PREVIOUS_STORAGE_CORRECTION'
s=json.loads((D/'LOCAL-SERVICES.json').read_text());root=Path(s['private_root']);assert root.parent==Path(os.environ['TEMP']) and root.name.startswith('oroconnect-unified-local-') and root.resolve()==root and not root.is_junction()
c=json.loads((root/'configuration.json').read_text());assert c['environment']=='isolated-development' and c['db_port']==33975 and c['production_enabled']is False and c['provider_dispatch_enabled']is False
p=root/'private-images';assert p.is_dir() and p.resolve()==p and not p.is_junction() and not p.is_symlink()
marker=p/'.htaccess';assert not marker.exists(),'UNEXPECTED_EXISTING_STORAGE_MARKER'
raw=b'Require all denied\n'
with marker.open('xb')as f:assert f.write(raw)==len(raw)
assert marker.read_bytes()==raw
report={'status':'LOCAL_PRIVATE_IMAGE_DENY_MARKER_CORRECTED','cause':'Private directory existed but initialization omitted the deny marker required by both identity and complaint evidence storage.','marker_sha256':hashlib.sha256(raw).hexdigest(),'existing_images_modified':0,'database_connections':0,'production_changes':0,'security_checks_removed':False}
O.write_text(json.dumps(report,indent=2)+'\n');print(json.dumps(report))
