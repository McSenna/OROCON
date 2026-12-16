"""Record actual exclusive source upload and already submitted APK metadata."""
from pathlib import Path
import ast,hashlib,json
BASE=Path(__file__).resolve().parents[1]
root=BASE/'releases/production-source-20261209-r1'
status_path=BASE/'docs/PRODUCTION-DEPLOYMENT-STATUS.json'
s=json.loads(status_path.read_bytes())
upload=json.loads((root/'OWNER-UPLOAD-RESULT.json').read_bytes())
assert upload['exit_code']==0 and upload['stdout']=='EXCLUSIVE_PRODUCTION_SOURCE_UPLOAD_VERIFIED_NOT_DEPLOYED\n'
s['production_source_upload']=upload|{'archive_sha256':'51a5c8f7d8b54cc0515831d103fa3f039768db26a0db0005a644f456adc374f5','deployed':False}
s['production_source_packet'].update(source_upload_completed=True,root_staging_completed=False,
    staging_review_sha256='c2f50b397fdf03970c713b5f168d5a35653cd208af35389923e663b37764106b',
    stage_command_sha256='c8ecaa1aea56d0c93bd41965e352b0d7ae0db9fd9719ddf53f5cdd790e252fe3')
candidate=BASE/'releases/android-20261209-r3'
latest=json.loads(sorted(candidate.glob('BUILD-STATUS-*.json'))[-1].read_bytes())
s['android_candidate'].update(build_status=latest['build_status'],build_observed_at=latest['observed_at'])
s['website_apk_download_integration']['latest_existing_build']=latest
s['engineering_blockers'][-1]='Owner-approved SDK-corrected Android version11 build is IN_QUEUE. Actual artifact, original signer, endpoint and physical-device acceptance remain pending; no automatic resubmission.'
stage=(root/'00-STAGE.READABLE.COMMAND.txt').read_text(encoding='utf-8')
start=stage.index('from pathlib');end=stage.index('\nORO_OFFICIAL_INACTIVE_STAGE',start)
ast.parse(stage[start:end]);maximum=max(len(x.encode())for x in stage.splitlines());assert maximum<1800
status_path.write_text(json.dumps(s,indent=2)+'\n',encoding='utf-8',newline='\n')
manifest=BASE/'docs/PRODUCTION-DEPLOYMENT-REVIEW-SHA256SUMS.txt'
names=[x.split('  ',1)[1]for x in manifest.read_text().splitlines()if x]
manifest.write_text(''.join(hashlib.sha256((BASE/n).read_bytes()).hexdigest()+'  '+n+'\n'for n in names),encoding='utf-8',newline='\n')
print(json.dumps({'status':'STAGING_COMMAND_INTEGRITY_AND_ISOLATED_PYTHON_SYNTAX_PASS','maximum_paste_line_bytes':maximum,'source_upload_verified':True,'root_staging_executed':False,'production_deployed':False}))
