"""Preserve R2; canonical LF manifest only, no mobile-source/build changes."""
from pathlib import Path
import hashlib,json,shutil,subprocess
B=Path(__file__).resolve().parents[2];P=B/'releases/android-final-v17-20261211-r2';R=B/'releases/android-final-v17-20261211-r3'
sha=lambda p:hashlib.sha256(p.read_bytes()).hexdigest()
assert not R.exists(),'PRESERVE_CANONICAL_REVIEW'
assert sha(P/'REVIEW-SHA256SUMS.txt')=='6468541ad2076e292a189d50b962b2b4c5d5620288a6bbcfbfd594dcf67f0fa5'
names=[]
for line in(P/'REVIEW-SHA256SUMS.txt').read_text().splitlines():
 pin,name=line.split('  ',1);assert sha(P/name)==pin and(P/name).resolve().is_relative_to(P)
 dest=R/name;dest.parent.mkdir(parents=True,exist_ok=True);shutil.copyfile(P/name,dest);names.append(name)
shutil.copyfile(P/'REVIEW-SHA256SUMS.txt',R/'PREVIOUS-MANIFEST.CRLF.txt')
correction=dict(status='REVIEW_MANIFEST_LF_CANONICALIZATION_ONLY',previous_candidate=str(P.relative_to(B)),
 previous_manifest_sha256=sha(P/'REVIEW-SHA256SUMS.txt'),source_inventory_sha256=sha(P/'SOURCE-INVENTORY.json'),
 uploaded_source_archive_sha256=sha(P/'PUBLIC-SOURCE.tar'),source_files_changed=0,
 previous_hermes_artifact_root=str((P/'source/.build-private/v17-release-export-r2').relative_to(B)),
 prebuild_evidence_reused_for_exact_unchanged_source=True,previous_packet_preserved=True,build_submitted=False,production_changed=False)
(R/'CANONICAL-MANIFEST-CORRECTION.json').write_bytes((json.dumps(correction,indent=2)+'\n').encode())
names+=['PREVIOUS-MANIFEST.CRLF.txt','CANONICAL-MANIFEST-CORRECTION.json']
notes=(R/'REVIEW-NOTES.txt').read_text()+'''\nCANONICAL REVIEW R3
R2 is preserved intact. Only the review manifest newline format and review index
are canonicalized to LF. All245 mobile source files, native configuration,
archive, operator and prebuild evidence are byte-identical. No build was started.
Hermes artifacts remain under the preserved R2 directory named in the correction
record; their exact source inventory is identical to this packet. No test is
silently rerun or relabeled. This tooling-only correction consumes no build.
'''
(R/'REVIEW-NOTES.txt').write_bytes(notes.encode())
members=sorted(set(names));(R/'REVIEW-TEST-MEMBERS.json').write_bytes((json.dumps([n for n in members if n!='REVIEW-TEST-MEMBERS.json'],indent=2)+'\n').encode())
(R/'REVIEW-SHA256SUMS.txt').write_bytes(''.join(sha(R/n)+'  '+n+'\n'for n in members).encode('ascii'))
assert b'\r'not in(R/'REVIEW-SHA256SUMS.txt').read_bytes()
for row in json.loads((R/'SOURCE-INVENTORY.json').read_bytes())['inventory']:assert sha(R/'source'/row['path'])==row['sha256']
link=subprocess.run(['cmd.exe','/d','/c','mklink','/J',str(R/'source/node_modules'),str(B/'mobile/node_modules')],capture_output=True);assert link.returncode==0
print(json.dumps(dict(status='CANONICAL_CODE17_REVIEW_R3_READY_FOR_SEALED_GUARD_TEST',manifest_sha256=sha(R/'REVIEW-SHA256SUMS.txt'),source_files_changed=0,build_submitted=False,production_changed=False)))
