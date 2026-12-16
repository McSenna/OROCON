"""Bind queried EAS commit metadata to the preserved local Git object,not archive."""
from pathlib import Path
import hashlib,json,subprocess
B=Path(__file__).resolve().parents[1];R=B.parents[2];D=B/'docs/verification/android-runtime-crash-20261209';O=D/'GIT-V10-PROVENANCE.json'
assert not O.exists(),'PRESERVE_PREVIOUS_SOURCE_PROVENANCE'
metadata=json.loads((D/'EAS-V10-V11-PROVENANCE.json').read_text());old,new=metadata['builds'];commit=old['gitCommitHash'];assert commit=='a24f4cbd96ada274752231ffe1ec36fd30225bac'
def git(*args):return subprocess.run(['git','-C',str(R/'mobile'),*args],capture_output=True,check=True,timeout=10).stdout
assert git('cat-file','-t',commit).strip()==b'commit'
tracked=git('show',commit+':package.json');candidate=(R/'release-candidates/mobile-hybrid-phase4-20261126/metro-source/package.json').read_bytes()
a=json.loads(tracked);b=json.loads(candidate)
report={'status':'OLDER_EAS_GIT_COMMIT_FOUND_LOCALLY_ARCHIVE_BINDING_STILL_UNVERIFIED','older_build_id':old['id'],'older_version_code':10,'git_commit':commit,
 'git_repository':'mobile','tracked_package_sha256':hashlib.sha256(tracked).hexdigest(),'preserved_candidate_package_sha256':hashlib.sha256(candidate).hexdigest(),
 'tracked_entrypoint':a['main'],'preserved_candidate_entrypoint':b['main'],'tracked_package_matches_preserved_candidate':tracked==candidate,
 'native_android_tracked_at_commit':b'android' in git('ls-tree','--name-only',commit).splitlines(),
 'interpretation':'EAS names an available initial scaffold commit. Its package differs from the preserved hybrid candidate and native Android is untracked at that commit. Commit metadata alone cannot recover the uncommitted uploaded build source.',
 'v11_eas_git_commit':new['gitCommitHash'],'current_original_apk_digests_and_signers':'OWNER-V10-V11-COMPARISON.json','production_changes':0,'builds_submitted':0}
O.write_text(json.dumps(report,indent=2)+'\n');print(json.dumps(report))
