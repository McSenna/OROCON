"""Consolidate affected-tested registration/recovery corrections. Never deploy."""
from pathlib import Path
import hashlib,io,json,shutil,tarfile
B=Path(__file__).resolve().parents[2];P=B/'releases/official-coordinated-deployment-20261211-r4';R=B/'releases/official-coordinated-deployment-20261211-r5'
assert not R.exists(),'PRESERVE_BACKEND_REVIEW_REVISION';sha=lambda p:hashlib.sha256(p.read_bytes()).hexdigest()
assert sha(P/'REVIEW-SHA256SUMS.txt')=='459bff8209f81c9465250cb685d125a675f3b6d4a68c290b61fb5b4d3de6a1d4'
proof=json.loads((B/'docs/verification/basic-retention-correction-20261211-r1/RESULT.json').read_bytes());assert proof['status']=='PASS'
changed=list(proof['source_sha256']);old=json.loads((P/'PAYLOAD-INVENTORY.json').read_bytes())['inventory'];old_names={v['path']for v in old};assert len(old)==666
assert len([n for n in changed if n in old_names])==4 and len(changed)==6
R.mkdir();rows=[]
for row in old:
 n=row['path'];src=P/'payload'/n;assert sha(src)==row['sha256'];dest=R/'payload'/n;dest.parent.mkdir(parents=True,exist_ok=True);shutil.copyfile(B/n if n in changed else src,dest)
 v=dict(row);v.update(bytes=dest.stat().st_size,sha256=sha(dest));rows.append(v)
for n in changed:
 assert sha(B/n)==proof['source_sha256'][n]
 if n in old_names:continue
 dest=R/'payload'/n;dest.parent.mkdir(parents=True,exist_ok=True);shutil.copyfile(B/n,dest);rows.append(dict(path=n,bytes=dest.stat().st_size,sha256=sha(dest),provenance='affected-tested-private-basic-retention-operator'))
rows.sort(key=lambda v:v['path']);assert len(rows)==668
(R/'PAYLOAD-INVENTORY.json').write_text(json.dumps(dict(schema='oroconnect.production-payload.v1',files=len(rows),inventory=rows),indent=2)+'\n')
with tarfile.open(R/'PRODUCTION-PAYLOAD.tar','x',format=tarfile.USTAR_FORMAT)as archive:
 for row in rows:
  t=tarfile.TarInfo(row['path']);t.size=row['bytes'];t.mode=0o444;t.uid=t.gid=t.mtime=0;archive.addfile(t,io.BytesIO((R/'payload'/row['path']).read_bytes()))
plan=json.loads((P/'DEPLOYMENT-PLAN.json').read_bytes());plan.update(payload_files=668,payload_sha256=sha(R/'PRODUCTION-PAYLOAD.tar'),previous_payload_preserved=P.relative_to(B).as_posix(),previous_review_manifest_sha256=sha(P/'REVIEW-SHA256SUMS.txt'),changed_runtime_members=changed,retention_operator_enabled=False,retention_schedule_installed=False)
(R/'DEPLOYMENT-PLAN.json').write_text(json.dumps(plan,indent=2)+'\n')
for n in ['DEPENDENCIES.json','REVIEW-ONLY-ADDITIVE-PDF.sql','INSTITUTIONAL-DECISIONS.txt','MOBILE-CANDIDATE-REFERENCE.json']:shutil.copyfile(P/n,R/n)
text=(B/'docs/OFFICIAL-COORDINATED-CUTOVER-RUNBOOK-20261211.txt').read_text();text+='\nCURRENT R5 REVIEW: use this packet inventory/payload and its REVIEW-SHA256SUMS.\nEarlier R4 references above are historical. The basic recovery checkpoint must\nbe initialized/verified before capture admission. The private basic retention\noperator is inert until separate execution/custodian authorization; no timer\nwas installed. Its metadata reservations use the existing intake_metadata SQL\nguard. No schema weakening, migration, APK change or provider call is included.\n'
(R/'CUTOVER-RUNBOOK.txt').write_text(text)
notes=(P/'REVIEW-NOTES.txt').read_text()+'''\nCURRENT R5 - REGISTRATION/RETENTION CORRECTIONS, HELD\nAvailability now fails before capture when the external recovery journal is\nuninitialized or stale; evidence reads already required this checkpoint.\nBasic-scope private retention supports immutable manual-decision timestamps,\nexplicit named operators, preservation holds and current external tombstones.\nMetadata minimization needs no facial key; enhanced records require their own\nauthority. The existing worker's review_metadata reservation is translated to\nthe intake_metadata category required by immutable-row SQL triggers. No trigger\nwas relaxed. The actual new fictional HTTP/Tesseract/local-OTP/manual-rejection\ncase and MariaDB metadata/file/journal persistence checks passed; prior stops\nremain preserved. Exact-v16/native Apache/real-Gmail acceptance is not inferred.\nFour existing runtime members change, two private operator members are added;\nother662 payload members are byte-identical. Old packets and v16 are retained.\nNo production activation, scheduled retention/SMS, DDL, email or APK build.\n'''
(R/'REVIEW-NOTES.txt').write_text(notes);(R/'CORRECTION-EVIDENCE.json').write_text(json.dumps(proof,indent=2)+'\n')
(R/'REVIEW-SHA256SUMS.txt').write_text(''.join(sha(p)+'  '+p.relative_to(R).as_posix()+'\n'for p in sorted(R.rglob('*'))if p.is_file()))
out=dict(status='REGISTRATION_RECOVERY_RETENTION_BACKEND_PREPARED_NOT_DEPLOYED',packet=R.relative_to(B).as_posix(),manifest_sha256=sha(R/'REVIEW-SHA256SUMS.txt'),payload_sha256=sha(R/'PRODUCTION-PAYLOAD.tar'),files=668,changed_existing_members=4,new_private_operator_members=2,unchanged_members=662,production_changed=False,new_builds=0)
(B/'docs/verification/basic-retention-backend-review-20261211-r5.json').write_text(json.dumps(out,indent=2)+'\n');print(json.dumps(out))
