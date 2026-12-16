"""Freeze two PHP corrections reusing the successful native Qwen wire contract.

No inference, model installation/restart, migration, credentials or paid services.
"""
from pathlib import Path
import hashlib
import io
import json
import shutil
import tarfile

BASE=Path(__file__).resolve().parents[1]
PRIOR=BASE/'releases/production-finance-access-20261209-r1'
OUT=BASE/'releases/production-orobot-wire-20261209-r1'


def sha(raw):return hashlib.sha256(raw).hexdigest()
def encoded(v):return (json.dumps(v,separators=(',',':'))+'\n').encode()


def main():
    assert not OUT.exists(),'PRESERVE_EXISTING_PACKET'
    assert sha((PRIOR/'REVIEW-SHA256SUMS.txt').read_bytes())=='66c5fd4924fcdf11b1614ee93b2ea96fc52e5082b09f3763ab3b3b90e54d4569'
    for line in (PRIOR/'REVIEW-SHA256SUMS.txt').read_text().splitlines():
        pin,name=line.split('  ',1)
        assert sha((PRIOR/name).read_bytes())==pin
    final={v['path']:v for v in json.loads((PRIOR/'BASE-SOURCE-INVENTORY.json').read_bytes())}
    for v in json.loads((PRIOR/'PATCH-INVENTORY.json').read_bytes()):final[v['path']]=v
    assert len(final)==631
    base_inventory=encoded(list(final.values()))
    names=['backend/services/local/LocalLlamaOroBot.php','backend/services/OroBotConversation.php']
    OUT.mkdir();members=[];patches=[]
    for name in names:
        target=OUT/'payload'/name;target.parent.mkdir(parents=True,exist_ok=True);shutil.copyfile(BASE/name,target)
        patches.append({'path':name,'bytes':target.stat().st_size,'sha256':sha(target.read_bytes())});members.append('payload/'+name)
    (OUT/'BASE-SOURCE-INVENTORY.json').write_bytes(base_inventory)
    (OUT/'PATCH-INVENTORY.json').write_bytes(encoded(patches));members.append('PATCH-INVENTORY.json')
    operator=(PRIOR/'operator.py').read_text(encoding='utf-8')
    operator=operator.replace("ROOT=Path('/root/oroconnect-backups/official-finance-access-20261209-r1')","ROOT=Path('/root/oroconnect-backups/official-orobot-wire-20261209-r1')")
    operator=operator.replace("BASE=Path('/opt/oroconnect-official-release-20261209-r3')","BASE=Path('/opt/oroconnect-official-release-20261209-r4')")
    operator=operator.replace("NEXT=Path('/opt/oroconnect-official-release-20261209-r4')","NEXT=Path('/opt/oroconnect-official-release-20261209-r5')")
    operator=operator.replace("CUTOVER=Path('/root/oroconnect-backups/official-read-fixes-20261209-r1')","CUTOVER=Path('/root/oroconnect-backups/official-finance-access-20261209-r1')")
    operator=operator.replace("BASE_MANIFEST='b3e3a54287332a65589311ca5598a0b45e27ae0d87d5b5e07a4d709705609b09'","BASE_MANIFEST='"+sha(base_inventory)+"'")
    operator=operator.replace("raw=trusted(CUTOVER/(name+'.before'),pin,0o600)","raw=trusted(Path('/root/oroconnect-backups/official-read-fixes-20261209-r1')/(name+'.before'),pin,0o600)")
    operator=operator.replace("require(name == 'public/index.html'\n                or re.fullmatch(r'public/assets/index-[A-Za-z0-9_-]+\\.js',name),'NARROW_READ_FIX_SCOPE_REQUIRED')","require(name in ('backend/services/local/LocalLlamaOroBot.php','backend/services/OroBotConversation.php'),'EXACT_OROBOT_SOURCE_SCOPE_REQUIRED')")
    assert 'EXACT_OROBOT_SOURCE_SCOPE_REQUIRED' in operator
    operator=operator.replace('EXACT_TWO_PUBLIC_FILE_UPDATE_REQUIRED','EXACT_TWO_OROBOT_FILES_REQUIRED').replace("'.oro-finance-access-r1.tmp'","'.oro-orobot-wire-r1.tmp'")
    operator=operator.replace('FRONTEND_FINANCE_ACCESS','OROBOT_WIRE_FIX')
    compile(operator,'reviewed_orobot_wire_operator','exec')
    (OUT/'operator.py').write_text(operator,encoding='utf-8',newline='\n');members.append('operator.py')
    notes='''GENUINE OROBOT APPLICATION WIRE CORRECTION -- TWO PHP FILES ONLY
Official domain oroconnect.tech, existing oro_live_v2 and existing Qwen runtime.
Actual focused owner acceptance passed all three corrected administrative GETs;
OroBot returned truthful approved_guide fallback after12.142s, not genuine AI.
Saved successful native responses took6.9286/7.2166/7.5262s and are not repeated.
The live adapter differs from that successful request: it omits the short plain
prose instruction and the maximum source-index list length. Restore those exact
wire constraints. Preserve Qwen model/hash, 256 tokens, nonthinking mode, 2048
context, 12-second transport deadline, one CPU/job,2GiB memory and no swap.
The timeout is not extended. Existing clients and frozen APK source are unchanged.
Keep genuine source/number/schema validation and honest fallback. Add fixed
private fallback reason codes and distinguish cURL timeout without logging
prompts, model answers, arbitrary exception messages or account identifiers.
105 local transport/format checks,94 conversation checks and11 private diagnostic
checks passed with synthetic transports; no genuine model benchmark repeated.
Two PHP application files only. All frontend, fees, permissions, KYC restrictions,
accounts, attachment storage, credentials and database are preserved.
The guarded operator verifies all631 current files, creates a new immutable source
copy, switches existing website/API vhost paths together, configtests, gracefully
reloads Apache and checks HTTPS/security gates. Model service is not restarted.
Failure rolls routing back only; never restore a database over current records.
No inference request is sent by deployment; one focused application acceptance
request after successful deployment is still required. No automatic retries.
'''
    (OUT/'RUN-SHEET.txt').write_text(notes,encoding='utf-8',newline='\n');members.append('RUN-SHEET.txt')
    review=''.join(sha((OUT/n).read_bytes())+'  '+n+'\n'for n in sorted(members))
    (OUT/'REVIEW-SHA256SUMS.txt').write_text(review,encoding='utf-8',newline='\n')
    with tarfile.open(OUT/'patch.tar','x',format=tarfile.USTAR_FORMAT)as tar:
        for name in sorted(members+['REVIEW-SHA256SUMS.txt']):
            raw=(OUT/name).read_bytes();info=tarfile.TarInfo(name);info.size=len(raw);info.mode=0o400;info.uid=info.gid=0;info.mtime=0
            tar.addfile(info,io.BytesIO(raw))
    transfer=''.join(sha((OUT/n).read_bytes())+'  '+n+'\n'for n in ['patch.tar','REVIEW-SHA256SUMS.txt'])
    (OUT/'TRANSFER-SHA256SUMS.txt').write_text(transfer,encoding='utf-8',newline='\n')
    record={'status':'OROBOT_WIRE_FIX_PREPARED_NOT_UPLOADED','review_sha256':sha(review.encode()),
        'archive_sha256':sha((OUT/'patch.tar').read_bytes()),'archive_bytes':(OUT/'patch.tar').stat().st_size,
        'application_leaves':2,'base_files':631,'base_manifest_sha256':sha(base_inventory),
        'model_changed':False,'resource_limits_changed':False,'http_timeout_seconds':12,
        'database_changed':False,'new_inference_sent':False}
    (OUT/'PREPARATION.json').write_bytes(encoded(record));print(json.dumps(record))


if __name__=='__main__':main()
