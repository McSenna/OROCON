"""Preserve first seals; fix only Windows manifest CRLF in new review revisions."""
from pathlib import Path
import hashlib,json,re,shutil,subprocess
B=Path(__file__).resolve().parents[2];D=B/'docs/verification'
sha=lambda p:hashlib.sha256(p.read_bytes()).hexdigest()
read=lambda p:json.loads(p.read_bytes())
previous=read(D/'COORDINATED-CANDIDATES-SEALED-20261211-r1.json')
out=D/'COORDINATED-CANDIDATES-SEALED-20261211-r2.json'
assert not out.exists(),'PRESERVE_CANONICAL_REVISION'
roots=[(B/previous['android_review'],B/'releases/android-final-v16-20261211-r2','android_manifest_sha256'),
       (B/previous['deployment_review'],B/'releases/official-coordinated-deployment-20261211-r3','deployment_manifest_sha256')]
result=dict(previous);changes=[]
for original,target,field in roots:
    assert not target.exists()and sha(original/'REVIEW-SHA256SUMS.txt')==previous[field]
    raw=(original/'REVIEW-SHA256SUMS.txt').read_bytes()
    assert b'\r\n'in raw,'OBSERVED_WINDOWS_LINE_ENDING_STOP_REQUIRED'
    names=[]
    for line in raw.decode('ascii').splitlines():
        match=re.fullmatch(r'([a-f0-9]{64})  ([A-Za-z0-9_.@/-]+)',line)
        assert match and'..'not in match[2]and not match[2].startswith('/')
        p=original/match[2]
        assert p.is_file()and not p.is_symlink()and sha(p)==match[1],'SEALED_FILE_CHANGED'
        names.append(match[2])
    target.mkdir()
    for name in names:
        p=target/name;p.parent.mkdir(parents=True,exist_ok=True);shutil.copyfile(original/name,p)
    archived='evidence/PREVIOUS-CRLF-REVIEW-SHA256SUMS.txt'
    p=target/archived;p.parent.mkdir(parents=True,exist_ok=True);shutil.copyfile(original/'REVIEW-SHA256SUMS.txt',p)
    names.append(archived)
    change={'status':'TOOLING_ONLY_CANONICAL_LF_MANIFEST','previous_review':original.relative_to(B).as_posix(),
        'previous_manifest_sha256':previous[field],'previous_review_preserved':True,
        'all_existing_review_member_bytes_identical':True,'application_source_changed':False,
        'reason':'Strict real build operator rejects trailing CR from Windows manifest lines. New seal uses LF; hashes and operator guards remain strict.',
        'new_cloud_builds':0,'production_changed':False}
    name='CANONICAL-MANIFEST-REVISION.json';(target/name).write_text(json.dumps(change,indent=2)+'\n',encoding='utf-8');names.append(name)
    if field=='android_manifest_sha256':
        assert not(original/'OWNER-V16-ONE-BUILD-AUTHORIZATION.json').exists()and not(original/'BUILD-ATTEMPT.json').exists()
        # Export acceptance is tied to exact immutable sources; retain bytecode
        # itself in the review evidence to avoid dangling copied relative paths.
        export=read(original/'HERMES-EXPORT-VERIFICATION.json');bundle=original/export['bundle']
        assert sha(bundle)==export['sha256']
        name='evidence/accepted-code16-export.hbc';shutil.copyfile(bundle,target/name);names.append(name)
        name='evidence/EXPORT-ORIGIN.json';(target/name).write_text(json.dumps({'source_review':original.relative_to(B).as_posix(),
            'source_inventory_sha256':sha(original/'SOURCE-INVENTORY.json'),'bundle_sha256':export['sha256'],
            'bundle_copy':'evidence/accepted-code16-export.hbc','source_archive_unchanged':True},indent=2)+'\n',encoding='utf-8');names.append(name)
        r=subprocess.run(['cmd.exe','/d','/c','mklink','/J',str(target/'source/node_modules'),str(B/'mobile/node_modules')],capture_output=True)
        assert r.returncode==0
        result['android_review']=target.relative_to(B).as_posix()
        assert sha(target/'PUBLIC-SOURCE.tar')==previous['android_source_archive_sha256']
    else:
        result['deployment_review']=target.relative_to(B).as_posix()
        assert sha(target/'PRODUCTION-PAYLOAD.tar')==previous['deployment_payload_sha256']
    manifest=target/'REVIEW-SHA256SUMS.txt'
    manifest.write_bytes(''.join(sha(target/name)+'  '+name+'\n'for name in sorted(names)).encode('ascii'))
    assert b'\r'not in manifest.read_bytes()
    result[field]=sha(manifest);changes.append(change)
result.update(status='CANONICAL_REVIEWED_CANDIDATES_SEALED_AUTHORIZATION_HELD',tooling_only_revisions=changes,
    source_archives_and_payload_unchanged=True,authorization_consumed_by_this_correction=False)
out.write_text(json.dumps(result,indent=2)+'\n',encoding='utf-8')
print(json.dumps(result))
