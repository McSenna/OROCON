"""Prepare bounded new regression receipts and reuse accepted v14 evidence."""
from pathlib import Path
from datetime import datetime,timezone
import hashlib,json
B=Path(__file__).resolve().parents[1];D=B/'docs';O=D/'verification/v15-integration-20261210-r1';O.mkdir(exist_ok=False)
def write(p,v):p.write_text(json.dumps(v,indent=2)+'\n',encoding='utf-8')
write(O/'OWNER-STEERING.json',{'recorded_at':datetime.now(timezone.utc).isoformat(),'v14_camera_and_gallery_capture':'PASS_REUSED','v14_photo_upload_and_admin_viewing':'PASS_OWNER_CONFIRMED','physical_upload_source_specificity':'Owner confirmed photo upload/admin visibility;individual camera-vs-gallery upload paths not independently observed.','preview_removal_replacement':'NOT_SEPARATELY_CONFIRMED','genuine_registration_mailbox':'REUSE_PREVIOUSLY_AUTHORIZED_PRIVATE_MAILBOX','textbee':'POSTPONED_NOT_A_RELEASE_BLOCKER','production_changed':False,'v15_build_started':False})
s=(B/'tools/run-full-client-regression.py').read_text(encoding='utf-8');start=s.index('official_review=');end=s.index('O=B/',start)
s=s[:start]+"assert len(sys.argv)==2 and sys.argv[1]in ['mobile','frontend','mobile-types'],'ONE_CLIENT_REQUIRED'\nofficial_review=final_sweep=consolidated_followup=camera_followup=False\nclient=sys.argv[1];folder='v15-'+client+'-integration-r1'\n"+s[end:]
with(B/'tools/run-v15-client-regression.py').open('x',encoding='utf-8')as f:f.write(s)
write(O/'CAMPAIGN.json',{'status':'AUTHORIZED_LOCAL_AND_CONTROLLED_GMAIL_ACCEPTANCE_ACTIVE','v14_original_signed_apk_sha256':'35d5d4841ee65192fcf94f302b0fdda664c539faaba1ebcc6fef93b13f600c67','package':'com.oroconnect.mobile','signer_sha256':'f5c37a86f8ffcecaea4395f8d5c22bcaa36335e836dad3f7a39562f576bae28b','production':'R11_PRESERVED','database':'PRODUCTION_UNTOUCHED_LOCAL_ISOLATED_ONLY','sms':'POSTPONED','cloud_builds_started':0,'website_download_changed':False,'separate_one_build_approval_required_before_submission':True})
print(json.dumps({'status':'V15_CAMPAIGN_PREPARED','physical_attachment_and_admin_evidence':'OWNER_PASS_RECORDED','sms':'POSTPONED','new_eas_builds':0,'production_changed':False}))
