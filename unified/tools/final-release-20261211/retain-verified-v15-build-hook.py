"""Retain the exact successful v15 build hook in maintained source; never run it."""
from pathlib import Path
import hashlib,json
B=Path(__file__).resolve().parents[2];M=B/'mobile';R=B/'releases/android-final-v15-20261211-r3'
source=R/'source/eas-ensure-android-sdk.cjs';target=M/source.name
assert hashlib.sha256(source.read_bytes()).hexdigest()=='7e653af85c907e69df85d325c1cc125d7254953c8171e1a6be2f1cb2a5dbdf53'
assert not target.exists(),'PRESERVE_CURRENT_BUILD_HOOK'
package=M/'package.json';value=json.loads(package.read_bytes())
assert 'eas-build-post-install'not in value['scripts'],'REVIEW_EXISTING_BUILD_HOOK'
value['scripts']['eas-build-post-install']='node eas-ensure-android-sdk.cjs'
with target.open('xb')as f:f.write(source.read_bytes())
package.write_text(json.dumps(value,indent=2)+'\n',encoding='utf-8')
ignore=M/'.easignore';raw=ignore.read_text(encoding='utf-8');assert '!eas-ensure-android-sdk.cjs'not in raw
ignore.write_text(raw+'!eas-ensure-android-sdk.cjs\n',encoding='utf-8')
out={'status':'SUCCESSFUL_V15_SDK_HOOK_RETAINED_BYTE_IDENTICAL','source_sha256':hashlib.sha256(target.read_bytes()).hexdigest(),
 'package_dependencies_changed':False,'eas_approval_gate_changed':False,'sdk_downloads':0,'hook_executed':False,'cloud_builds':0,'production_changed':False}
file=B/'docs/verification/verified-v15-build-hook-retained-20261211.json';assert not file.exists();file.write_text(json.dumps(out,indent=2)+'\n',encoding='utf-8');print(json.dumps(out))
