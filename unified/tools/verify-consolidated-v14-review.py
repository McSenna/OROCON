"""Read back frozen v14 and held web/backend manifests;no service or build action."""
from pathlib import Path,PurePosixPath
import hashlib,json,tarfile
B=Path(__file__).resolve().parents[1];sha=lambda p:hashlib.sha256(p.read_bytes()).hexdigest();read=lambda p:json.loads(p.read_bytes())
counts={}
for release in ['android-v14-20261210-r1','consolidated-web-backend-v14-20261210-r1']:
 R=B/'releases'/release;manifest=R/'REVIEW-SHA256SUMS.txt';count=0
 for line in manifest.read_text(encoding='ascii').splitlines():
  pin,name=line.split('  ',1);rel=PurePosixPath(name);p=R.joinpath(*rel.parts)
  assert not rel.is_absolute()and'..'not in rel.parts and p.is_file()and not p.is_symlink()and p.resolve().is_relative_to(R)
  assert sha(p)==pin,'FROZEN_REVIEW_CHANGED';count+=1
 counts[release]=count
R=B/'releases/android-v14-20261210-r1';inv=read(R/'SOURCE-INVENTORY.json');assert inv['files']==237
assert sha(R/'REVIEW-SHA256SUMS.txt')==read(R/'FINAL-REVIEW-READBACK.json')['review_sha256']
for row in inv['inventory']:assert sha(R/'source'/row['path'])==row['sha256']
assert read(R/'ARCHIVE-INSPECTION.json')['actual_files']==237
assert not(R/'BUILD-ATTEMPT.json').exists()and not(R/'BUILD-SUBMISSION.json').exists()
with tarfile.open(R/'PUBLIC-SOURCE.tar')as t:
 assert len(t.getmembers())==237
 for member,row in zip(t.getmembers(),inv['inventory']):assert member.isfile()and member.name==row['path']and hashlib.sha256(t.extractfile(member).read()).hexdigest()==row['sha256']
W=B/'releases/consolidated-web-backend-v14-20261210-r1';web=read(W/'REVIEW.json');assert web['production_base']=='R11'and web['production_changed']is False and web['cutover_operator_included']is False
for row in read(W/'PAYLOAD-INVENTORY.json'):assert sha(W/row['path'])==row['sha256']
assert sha(W/'PUBLIC-WEB-BACKEND.tar')==web['archive_sha256']
state=read(B/'docs/ANDROID-V14-RELEASE-STATUS.json');assert state['build_authorized']is False and state['new_eas_builds']==0 and state['production_r11_changed']is False
result={'status':'FROZEN_V14_AND_HELD_OFFICIAL_WEB_BACKEND_READBACK_PASS','review_members':counts,'v14_source_files':237,'website_backend_payload_files':web['payload_files'],'build_approval_pending':True,'new_builds':0,'production_changed':False,'physical_v14_tested':False,'textbee_started':False}
O=B/'docs/verification/mobile-v14-20261210/CONSOLIDATED-REVIEW-READBACK.json';assert not O.exists();O.write_text(json.dumps(result,indent=2)+'\n');print(json.dumps(result))
