"""Read back the entire source tar and frozen review evidence without extraction."""
from pathlib import Path,PurePosixPath
import hashlib,json,sys,tarfile
B=Path(__file__).resolve().parents[1];assert sys.argv[1:]in [['r1'],['r2']],'NAMED_LOCAL_REVIEW_REQUIRED'
revision=sys.argv[1];R=B/('releases/consolidated-local-review-20261210-'+revision);D=B/'docs/verification/local-baseline-20261209';O=D/('CONSOLIDATED-LOCAL-'+revision.upper()+'-READBACK.json')
assert not O.exists(),'PRESERVE_LOCAL_REVIEW_READBACK'
for line in(R/'REVIEW-SHA256SUMS.txt').read_text().splitlines():
 pin,name=line.split('  ',1);rel=PurePosixPath(name);assert not rel.is_absolute()and'..'not in rel.parts
 assert hashlib.sha256(R.joinpath(*rel.parts).read_bytes()).hexdigest()==pin,'REVIEW_FILE_CHANGED'
review=json.loads((R/'REVIEW.json').read_text());archive=R/'PUBLIC-SOURCE-REVIEW.tar'
assert hashlib.file_digest(archive.open('rb'),'sha256').hexdigest()==review['source_archive_sha256']
inventory=json.loads((R/'SOURCE-INVENTORY.json').read_text());expected={v['path']:v for v in inventory};assert len(expected)==len(inventory)
with tarfile.open(archive,'r')as tar:
 members=tar.getmembers();assert len(members)==len(expected)and{m.name for m in members}==set(expected)
 for member in members:
  rel=PurePosixPath(member.name);assert member.isfile()and not rel.is_absolute()and'..'not in rel.parts and member.uid==0 and member.gid==0 and member.mode==0o444
  raw=tar.extractfile(member).read();row=expected[member.name];assert len(raw)==row['bytes']and hashlib.sha256(raw).hexdigest()==row['sha256'],'ARCHIVE_SOURCE_CHANGED'
frozen=D/'immutable-review-evidence';frozen.mkdir(exist_ok=True);evidence={}
for name,pin in review['evidence_pins'].items():
 packet=R/'EVIDENCE'/Path(name).name
 raw=packet.read_bytes()if packet.exists()else(B/name).read_bytes();assert hashlib.sha256(raw).hexdigest()==pin,'REVIEW_EVIDENCE_CHANGED'
 target=frozen/(pin+'.json')
 if target.exists():assert target.read_bytes()==raw
 else:target.write_bytes(raw)
 evidence[name]={'sha256':pin,'immutable_copy':target.relative_to(B).as_posix()}
report={'status':'CONSOLIDATED_PUBLIC_SOURCE_REVIEW_READBACK_PASS_RELEASE_STILL_HELD','revision':revision,'source_files_readback_verified':len(members),'archive_sha256':review['source_archive_sha256'],
 'evidence':evidence,'archive_extracted':False,'deployment_authorized':False,'new_eas_builds':0,'production_changed':False,'native_android_runtime_tested':False}
O.write_text(json.dumps(report,indent=2)+'\n',encoding='utf-8');print(json.dumps({k:v for k,v in report.items()if k!='evidence'}))
