"""Read-only validation of the completed export left by a stopped resource runner."""
from pathlib import Path
import hashlib,json,os,subprocess
B=Path(__file__).resolve().parents[2];R=B/'releases/android-final-v17-20261211-r2';S=R/'source';E=S/'.build-private/v17-release-export-r2'
out=R/'HERMES-ARTIFACT-VERIFICATION.json';assert not out.exists(),'PRESERVE_BYTECODE_VERIFICATION'
read=lambda p:json.loads(p.read_bytes());sha=lambda p:hashlib.sha256(p.read_bytes()).hexdigest()
attempt=read(R/'EXPORT-R2-RESOURCE.json');assert attempt['status']=='CHECK_STOP_PRESERVE'and attempt['safe_stop']=='CHECK_DEADLINE'
log=(R/'EXPORT-R2.log').read_text(encoding='utf-8');assert 'Exported: '+str(E)in log,'COMPLETED_EXPORT_OUTPUT_REQUIRED'
for row in read(R/'SOURCE-INVENTORY.json')['inventory']:assert sha(S/row['path'])==row['sha256'],'FROZEN_SOURCE_CHANGED'
metadata=read(E/'metadata.json');assert metadata['bundler']=='metro'and set(metadata['fileMetadata'])=={'android'}
android=metadata['fileMetadata']['android'];bundle=E/android['bundle'];assert bundle.resolve().is_relative_to(E)and bundle.suffix=='.hbc'
raw=bundle.read_bytes();assert len(raw)>1024**2 and raw[:8].hex()=='c61fbc03c103191f','HERMES_BINARY_REQUIRED'
for marker in[b'https://oroconnect.tech/api/index.php',b'Capture face photo',b'MANUAL_PHOTO_RECEIPT_UNCONFIRMED',b'manual_photo_only']:
 assert marker in raw,'CURRENT_OFFICIAL_SOURCE_MARKER_REQUIRED'
assets=[]
for asset in android['assets']:
 p=E/asset['path'];assert p.resolve().is_relative_to(E)and p.is_file()and p.stat().st_size>0,'COMPLETE_METADATA_ASSETS_REQUIRED'
 assets.append(dict(path=asset['path'],bytes=p.stat().st_size,sha256=sha(p)))
compiler=S/'node_modules/react-native/sdks/hermesc/win64-bin/hermesc.exe'
env={k:v for k,v in os.environ.items()if not k.startswith(('OROCONNECT_','EXPO_','EAS_','AWS_'))}
with(R/'HERMES-DISASSEMBLY.log').open('xb')as output:
 run=subprocess.run([str(compiler),'-b','-dump-bytecode',str(bundle)],stdout=output,stderr=output,env=env,timeout=45,creationflags=subprocess.CREATE_NO_WINDOW)
assert run.returncode==0,'ACTUAL_HERMES_BYTECODE_DECODE_REQUIRED'
result=dict(status='PRODUCED_HERMES_ARTIFACT_VERIFIED',export_runner_status=attempt['status'],export_runner_stop=attempt['safe_stop'],
 export_runner_claimed_pass=False,export_repeated=False,metadata_sha256=sha(E/'metadata.json'),bundle=bundle.relative_to(R).as_posix(),
 bytes=len(raw),sha256=sha(bundle),magic_hex=raw[:8].hex(),actual_hermes_disassembly_exit=run.returncode,
 disassembly_sha256=sha(R/'HERMES-DISASSEMBLY.log'),all_metadata_assets_verified=True,assets=assets,
 frozen_inventory_sha256=sha(R/'SOURCE-INVENTORY.json'),version_code=17,native_android_tested=False,build_submitted=False,production_changed=False)
out.write_text(json.dumps(result,indent=2)+'\n');print(json.dumps({k:v for k,v in result.items()if k!='assets'}))
