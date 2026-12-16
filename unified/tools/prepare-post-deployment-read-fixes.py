"""Freeze four reviewed replacement/additional files and one guarded operator."""
from pathlib import Path
import hashlib, json, shutil, tarfile

BASE=Path(__file__).resolve().parents[1]
OUT=BASE/'releases/production-read-fixes-20261209-r1'
COMPILED=BASE/'frontend/.build-private/post-audit-compile-20261209-r1'

def sha(raw):return hashlib.sha256(raw).hexdigest()
def encoded(value):return (json.dumps(value,indent=2)+'\n').encode()

def main():
    if OUT.exists():raise RuntimeError('PRESERVE_EXISTING_READ_FIX_PACKET')
    inventory=json.loads((BASE/'tools/production-cutover-r1/SOURCE-INVENTORY.json').read_bytes())
    old={v['path']:v for v in inventory}
    replacements={name:BASE/name for name in ['backend/services/DocumentQueueService.php','backend/services/DocumentFinanceService.php']}
    for p in COMPILED.rglob('*'):
        if not p.is_file():continue
        name='public/'+p.relative_to(COMPILED).as_posix()
        if name not in old or sha(p.read_bytes())!=old[name]['sha256']:replacements[name]=p
    assert len(replacements)==4,replacements.keys()
    assert 'public/index.html'in replacements
    js=[name for name in replacements if name.startswith('public/assets/')]
    assert len(js)==1 and js[0].endswith('.js')
    assert 'Identity capture and verification approval are unavailable pending institutional policy approval.'in replacements[js[0]].read_text(encoding='utf-8')
    OUT.mkdir();members=[];patches=[]
    for name,p in replacements.items():
        dest=OUT/'payload'/name;dest.parent.mkdir(parents=True,exist_ok=True);shutil.copyfile(p,dest)
        raw=dest.read_bytes();patches.append({'path':name,'bytes':len(raw),'sha256':sha(raw)})
        members.append('payload/'+name)
    (OUT/'PATCH-INVENTORY.json').write_bytes(encoded(patches));members.append('PATCH-INVENTORY.json')
    shutil.copyfile(BASE/'tools/apply-post-deployment-read-fixes.py',OUT/'operator.py');members.append('operator.py')
    notes='''TARGETED POST-DEPLOYMENT READ/FRONTEND UPDATE -- EXISTING OFFICIAL RELEASE
Target https://oroconnect.tech and existing oro_live_v2. No other final website/DB.
The authenticated owner audit passed17/23 checks. Three KYC503 responses are
intentional. Appointment settings422 came from omitting its required date;
the existing editor already supplies date. No schedule default/change is made.
Fix the existing document queue read without loading an unavailable policy,
and return false for fee-edit capability instead of denying fee-status visibility.
Document mutations/fees/issuance retain their existing policy/staff checks.
Frontend: preserve valid sessions on ordinary403 denials; keep401 expiry redirect;
embed existing core-services-kyc-disabled scope so KYC policy notices render;
show retained requests with decisions/generation disabled while policy is absent.
Four uploaded application leaves only: two PHP services, index.html and a new
hashed JS asset. All prior files/assets remain in the preserved original release.
The operator verifies all629 original files, builds a root-owned immutable R3
copy, records the exact supplemental manifest over that authorized base, and
switches both website/API routes together after configtest. HTML revalidates.
No migration, database connection/write, account/credential/private configuration
change, biometric activation, fee invention, new staff grant, provider restart,
model benchmark or backup repetition. The original technical authorization and
its expiration/security gates remain unchanged; this supplemental code manifest
records this exact authorized fix and does not fabricate institutional authority.
Code-only routing rollback restores the preserved original routes if smoke fails;
no database backup is restored over new records. Unknown edits stop, no retries.
Afterward recheck only corrected authenticated reads, then separately conduct
authorized fictional write acceptance and one genuine OroBot HTTP acceptance.
The unidentified browser404 requires its actual resource URL; it is not assumed
to be an application API failure. Dedicated staff account-management UI is not
implemented in this release; Appointment Officials is a distinct existing module.
'''
    (OUT/'RUN-SHEET.txt').write_text(notes,encoding='utf-8',newline='\n');members.append('RUN-SHEET.txt')
    review=''.join(sha((OUT/name).read_bytes())+'  '+name+'\n'for name in sorted(members))
    (OUT/'REVIEW-SHA256SUMS.txt').write_text(review,encoding='utf-8',newline='\n')
    pin=sha(review.encode());archive=OUT/'patch.tar'
    with tarfile.open(archive,'x',format=tarfile.USTAR_FORMAT)as tar:
        for name in sorted(members+['REVIEW-SHA256SUMS.txt']):
            raw=(OUT/name).read_bytes();info=tarfile.TarInfo(name);info.size=len(raw);info.mode=0o400;info.uid=info.gid=0;info.mtime=0
            import io
            tar.addfile(info,io.BytesIO(raw))
    transfer=''.join(sha((OUT/name).read_bytes())+'  '+name+'\n'for name in ['patch.tar','REVIEW-SHA256SUMS.txt'])
    (OUT/'TRANSFER-SHA256SUMS.txt').write_text(transfer,encoding='utf-8',newline='\n')
    record={'status':'TARGETED_READ_FIX_PACKET_PREPARED_NOT_UPLOADED_OR_DEPLOYED','review_sha256':pin,
        'archive_sha256':sha(archive.read_bytes()),'archive_bytes':archive.stat().st_size,'archive_members':len(members)+1,
        'application_changed_leaves':list(replacements),'old_source_files_verified_before_apply':len(inventory),
        'source_after_apply_files':len(inventory)+1,'database_changes':False,'production_changed':False}
    (OUT/'PREPARATION.json').write_bytes(encoded(record));print(json.dumps(record))

if __name__=='__main__':main()
