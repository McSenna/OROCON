"""Seal the diagnosed resource-deferral fix plus unchanged admitted UI delta."""
from pathlib import Path
import hashlib,io,json,re,tarfile
B=Path(__file__).resolve().parents[1];PRIOR=B/'releases/production-operational-ui-20261209-r1';OUT=B/'releases/production-pressure-ui-20261209-r1'
def sha(b):return hashlib.sha256(b).hexdigest()
def main():
    assert not OUT.exists(),'PRESERVE_EXISTING_REPAIR_PACKET'
    assert sha((PRIOR/'REVIEW-SHA256SUMS.txt').read_bytes())=='7748eb7ef2b874bbdec135ff955b84c4815dbf0a14342638834d9c0c7b30e2c7'
    runtime=(B/'local-ai/release_orobot.py').read_bytes();pin=sha(runtime)
    linux=json.loads((B/'docs/verification/official-local-integration-20261208-r1/PRESSURE-REAL-LINUX-SIGNAL-PASS.json').read_bytes())
    assert linux['runner_sha256']==pin and linux['status']=='REAL_LINUX_OWNED_SLEEP_PRESSURE_SIGNAL_PASS'
    constants={'RUNNER_PIN':pin,'UI_OPERATOR_PIN':sha((PRIOR/'operator.py').read_bytes()),'UI_REVIEW_PIN':sha((PRIOR/'REVIEW-SHA256SUMS.txt').read_bytes()),'UI_FILES':{v['path']for v in json.loads((PRIOR/'PATCH-INVENTORY.json').read_bytes())},'APK_SHA':'a9dce84d651dea51d81b531f7b4c2ef4ccb1fe49e46faf302e911a8418e98925','DOWNLOAD_BLOCK_PIN':sha((B/'releases/android-publication-v11-direct/DOWNLOAD-BLOCK.txt').read_bytes())}
    source='\n'.join(k+'='+repr(v)for k,v in constants.items())+'\n'+(B/'tools/official-release-config/pressure-ui-continuation.py.in').read_text(encoding='utf-8')
    compile(source,'reviewed_pressure_ui_continuation','exec')
    # Pure fictional configuration proof: only the linked guard/factory reference changes.
    ns={'__name__':'offline_rebind_review'};exec(compile(source,'offline_rebind_review','exec'),ns)
    factory={'schema':'oroconnect.hosted-orobot-factory.v1','guard_sha256':ns['OLD_RUNNER'],'lock_directory':'UNCHANGED_FIXTURE_LOCK','other':'UNCHANGED'}
    enc=lambda v:json.dumps(v,separators=(',',':'),ensure_ascii=False).encode()
    f=enc(factory);c={'db_name':'FICTIONAL_ONLY','db_password':'FICTIONAL_ONLY_24_BYTES_NOT_A_CREDENTIAL','local_application':{'enabled':True,'orobot_factory':{'path':str(ns['OLD']/'orobot-factory.json'),'sha256':sha(f)}},'biometric_processing_authorized':False,'notifications':{'email_enabled':True}}
    newc,newf=ns['rebind'](enc(c),f);actualc=json.loads(newc);actualf=json.loads(newf)
    expectedf=dict(factory,guard_sha256=pin);assert actualf==expectedf
    expectedc=json.loads(enc(c));expectedc['local_application']['orobot_factory']={'path':str(ns['NEW']/'orobot-factory.json'),'sha256':sha(newf)};assert actualc==expectedc
    OUT.mkdir();(OUT/'payload').mkdir();(OUT/'payload/release_orobot.py').write_bytes(runtime);(OUT/'operator.py').write_text(source,encoding='utf-8',newline='\n')
    notes='''DIAGNOSED QWEN PRESSURE REPAIR AND PREVIOUSLY ADMITTED UI CONTINUATION
Owner root journal confirms SUSTAINED_HOST_PRESSURE, failed invocation7a007f19,
exit1 at03:30:13UTC. Peak572,907,520bytes, below2GiB; no memory limit is increased.
Change only persistent runner's CPU-pressure response: after3 hot samples pause
its owned llama server and atomically withdraw the admission receipt. After6 quiet
samples resume the SAME process and SAME receipt. No model restart/inference retry.
Memory/swap/reserve checks keep running and remain fatal/fail closed. One CPU,
2GiB cap, zero swap, native guard/model/server hashes, DynamicUser, seccomp/network
isolation, no logs/prompts, Restart=no and loopback-only binding are unchanged.
Actual Linux owned-sleep pause/resume/receipt-custody check passed. Seven offline
pressure transition checks and six existing runtime wiring checks passed. No model
benchmark or new generation was used. Prior genuine Qwen acceptance is preserved.
Require6 quiet CPU samples and4GiB reserve before ONE explicit start of the currently
failed service. Preserve old runner. Install a versioned private config/factory;
change only guard hash and its linked reference. Old runtime/config/approval/mail
remain intact. Actual Apache-UID PHP admission and model health GET must pass.
Then finish the exact three-file UI delta7748eb7e already staged: retained locked
OCR/facial/queue/intake interfaces, wrapped navigation, no DEMO operational UI.
Do not invoke the previously failed operator entry point or change sealed source.
Preserve verified APK Alias if already published by its reviewed operator.
Graceful Apache reload only; no MariaDB restart, DB connection/write/migration,
resident/account/permission/evidence modification or biometric activation.
Guarded routing rollback and owned new-Qwen closure on failure; no old database
restore, automatic retry, automatic service restart or paid operation.
'''
    (OUT/'RUN-SHEET.txt').write_text(notes,encoding='utf-8',newline='\n')
    members=['operator.py','payload/release_orobot.py','RUN-SHEET.txt']
    review=''.join(sha((OUT/n).read_bytes())+'  '+n+'\n'for n in sorted(members));(OUT/'REVIEW-SHA256SUMS.txt').write_text(review,encoding='utf-8',newline='\n')
    with tarfile.open(OUT/'patch.tar','x',format=tarfile.USTAR_FORMAT)as t:
        for n in sorted(members+['REVIEW-SHA256SUMS.txt']):
            raw=(OUT/n).read_bytes();m=tarfile.TarInfo(n);m.size=len(raw);m.uid=m.gid=0;m.mode=0o400;m.mtime=0;t.addfile(m,io.BytesIO(raw))
    size=(OUT/'patch.tar').stat().st_size
    transfer=''.join(sha((OUT/n).read_bytes())+'  '+n+'\n'for n in ['patch.tar','REVIEW-SHA256SUMS.txt']);(OUT/'TRANSFER-SHA256SUMS.txt').write_text(transfer,encoding='utf-8',newline='\n')
    stage=(PRIOR/'STAGE-AND-APPLY.COMMAND.txt').read_text(encoding='utf-8')
    stage=re.sub(r'^SIZE=\d+$','SIZE='+str(size),stage,flags=re.M)
    stage=re.sub(r"^ARCHIVE='[a-f0-9]+'$","ARCHIVE='"+sha((OUT/'patch.tar').read_bytes())+"'",stage,flags=re.M)
    stage=re.sub(r"^REVIEW='[a-f0-9]+'$","REVIEW='"+sha(review.encode())+"'",stage,flags=re.M)
    stage=re.sub(r'^ALLOWED=.*$','ALLOWED='+repr(set(members+['REVIEW-SHA256SUMS.txt'])),stage,flags=re.M)
    stage=stage.replace('oroconnect-production-operational-ui-20261209-r1.tar','oroconnect-production-pressure-ui-20261209-r1.tar').replace('official-operational-ui-20261209-r1','official-pressure-ui-20261209-r1').replace('ORO_OPERATIONAL_UI_STAGE_AND_APPLY','ORO_PRESSURE_UI_CONTINUATION').replace('OPERATIONAL_UI_SOURCE_VERIFIED_STAGED_NO_DATABASE','PRESSURE_UI_CORRECTION_STAGED_NO_DATABASE').replace('OFFICIAL_OPERATIONAL_UI_EXIT_CODE','OFFICIAL_PRESSURE_UI_EXIT_CODE').replace('--foreground 180s','--foreground 240s')
    (OUT/'STAGE-AND-APPLY.COMMAND.txt').write_text(stage,encoding='utf-8',newline='\n')
    uploader=(PRIOR/'owner_upload.py').read_text(encoding='utf-8').replace('oroconnect-production-operational-ui-20261209-r1.tar','oroconnect-production-pressure-ui-20261209-r1.tar').replace('EXCLUSIVE_OPERATIONAL_UI_UPLOAD','EXCLUSIVE_PRESSURE_UI_UPLOAD').replace('1280001',str(size+1))
    assert str(size+1)in uploader
    (OUT/'owner_upload.py').write_text(uploader,encoding='utf-8',newline='\n')
    result={'status':'PRESSURE_DEFERRAL_AND_UI_CONTINUATION_PREPARED_NOT_UPLOADED','review_sha256':sha(review.encode()),'command_sha256':sha(stage.encode()),'transfer_sha256':sha(transfer.encode()),'archive_bytes':size,'runner_sha256':pin,'unchanged_original_unit_sha256':ns['UNIT_PIN'],'prior_admission_stop_preserved':True,'one_explicit_service_start':True,'automatic_inference_retry':False,'database_changes':False,'fake_configuration_isolated_rebind_check':'PASS','real_linux_signal_check':'PASS'}
    (OUT/'PREPARATION.json').write_text(json.dumps(result,indent=2)+'\n',encoding='utf-8');print(json.dumps(result))
if __name__=='__main__':main()
