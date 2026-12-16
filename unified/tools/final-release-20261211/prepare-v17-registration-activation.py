"""Refresh the inactive private activation review for the approved code17 source."""
from pathlib import Path
import hashlib,json,shutil
B=Path(__file__).resolve().parents[2];P=B/'releases/registration-activation-v16-20261211-r4';R=B/'releases/registration-activation-v17-20261211-r1';W=B/'releases/official-coordinated-deployment-20261211-r6';A=B/'releases/android-final-v17-20261211-r3'
sha=lambda p:hashlib.sha256(p.read_bytes()).hexdigest();read=lambda p:json.loads(p.read_bytes())
def write(p,value):p.write_text(json.dumps(value,indent=2)+'\n',encoding='utf-8',newline='\n')
assert not R.exists(),'PRESERVE_ACTIVATION_PACKET'
assert sha(P/'REVIEW-SHA256SUMS.txt')=='9251ea37881d2b008da64a661a2395c2ab5571c8f2effcbeb53c6f358e7f31d1'
assert sha(W/'REVIEW-SHA256SUMS.txt')=='53016819bf931e9121064967537f1b045f9a3a73b198e50642ec7ebe1e316e6c'
for source in[P,W,A]:
 for line in(source/'REVIEW-SHA256SUMS.txt').read_text().splitlines():
  pin,name=line.split('  ',1);assert sha(source/name)==pin,'REVIEWED_MEMBER_CHANGED'
shutil.copytree(P,R);(R/'REVIEW-SHA256SUMS.txt').unlink()
rows=read(W/'PAYLOAD-INVENTORY.json')['inventory'];source={v['path']:v['sha256']for v in rows if not v['path'].endswith('.sql')};assert len(source)==669
manifest=R/'BASIC-RUNTIME-SOURCE-SHA256SUMS.txt';manifest.write_text(''.join(source[n]+'  '+n+'\n'for n in sorted(source)),encoding='ascii',newline='\n');digest=sha(manifest)
draft=read(W/'INACTIVE-REGISTRATION-PHOTO-CONFIGURATION.json')
p=R/'drafts/basic.DRAFT.json';v=read(p);v['manual_photo']=draft['basic_artifact']['manual_photo'];write(p,v)
p=R/'drafts/release.DRAFT.json';v=read(p);v.update(source_manifest_sha256=digest,manual_photo_processing_authorized=False)
for key in['manual_photo_application_binding','manual_photo_staff_view','manual_photo_retention_recovery']:v['accepted'][key]=False
assert not any(v['accepted'].values())and not any(i['approved']for i in v['institutional'].values());write(p,v)
p=R/'drafts/retention.DRAFT.json';v=read(p);v['categories']['manual_face_photos']=dict(trigger=None,duration_seconds=None,deletion_authority=None);write(p,v)
p=R/'PRIVATE-CONFIGURATION-CHANGESET.DRAFT.json';v=read(p);v['intended_after_approval']['source_manifest']['sha256']=digest
v['intended_after_approval']['manual_photo_processing_authorized']=False
v['manual_photo_activation_requirement']='Set true only after actual signed ordinary-photo notice/access/retention approval and the pinned photo artifact/native receipts; never infer from an ID-only approval.'
assert v['sms']['activate']is False;write(p,v)
p=R/'DECISIONS-TO-COMPLETE.json';v=read(p)
v['ordinary_photo_additions_within_existing_six_groups']={
 'group_2':'Camera face photo for staff visual comparison; no recognition/embeddings/liveness/scoring',
 'group_3':'Specific affirmative ordinary-photo purpose/notice, controller/contact and rights',
 'group_4':'Distinct manual_face_photos retention, access, encryption/key and deletion/hold/recovery rules'}
write(p,v)
v=read(P/'RELEASE-COMPONENTS.json');v.update(status='COORDINATED_CODE17_AND_HELD_BACKEND_REVIEW',apk_rebuild_required=True,new_build_authorized=True,source_manifest_sha256=digest)
v['android'].update(directory=A.relative_to(B).as_posix(),manifest_sha256=sha(A/'REVIEW-SHA256SUMS.txt'),apk_sha256=None,version_code=17,
 authorized_build_id='b56d0aac-7c74-48d1-83e5-f84b018ed41c',signed_artifact_acceptance='PENDING_VERIFICATION',physical_full_registration='NOT_TESTED')
v['backend_admin'].update(directory=W.relative_to(B).as_posix(),manifest_sha256=sha(W/'REVIEW-SHA256SUMS.txt'),payload_sha256=sha(W/'PRODUCTION-PAYLOAD.tar'),files=670,deployed=False)
v['new_registration_table']='registration_intake_manual_photos';v['photo_migration_review_sha256']=sha(W/'REVIEW-ONLY-REGISTRATION-MANUAL-PHOTOS.sql');write(R/'RELEASE-COMPONENTS.json',v)
write(R/'RUNTIME-BINDING-REVIEW.json',dict(status='INACTIVE_NOT_ACTIVATED',source_manifest_sha256=digest,source_members=669,
 previous_review=P.relative_to(B).as_posix(),previous_manifest_sha256=sha(P/'REVIEW-SHA256SUMS.txt'),backend_review=W.relative_to(B).as_posix(),
 institutional_approvals_added=False,new_native_acceptance_claimed=False,public_registration_enabled=False,sms_enabled=False,production_changed=False))
shutil.copyfile(B/'docs/REGISTRATION-OFFICIAL-DECISION-ONE-PAGE-20261211.txt',R/'OFFICIAL-DECISION-ONE-PAGE.txt')
shutil.copyfile(B/'docs/REGISTRATION-POLICY-RECOMMENDATIONS-20261211.txt',R/'POLICY-RECOMMENDATIONS.UNAPPROVED.txt')
(R/'README.txt').write_text('''REGISTRATION CODE17 - INACTIVE ACTIVATION REVIEW
Existing official application/API/Apache/database/accounts/keys remain unchanged.
This packet binds the reviewed670-file backend/admin payload and the one approved
code17 build. It contains no credentials and activates nothing. All actual policy
approvals, reviewer assignments, retention values and native acceptance remain
null/false. The proposed photo capability is intentionally disabled and invalid
until the controller's completed decision and real acceptance receipts exist.

Use OFFICIAL-DECISION-ONE-PAGE.txt for ONE consolidated six-group decision. The
ordinary photo is explicitly within ID/capture, notices and retention/access
groups; no automated biometric processing is authorized. Gmail OTP remains in
Review; staff decide approval/rejection and account activation. TextBee is held.

Apply no draft. Preserve existing administrators, accounts, sessions, protected
Gmail/TextBee references, evidence/key roots, R11 and every production record.
New photo DDL is additive/review-only. Exact native Apache and Android acceptance,
current encrypted backup/isolated restore and explicit cutover authorization
remain required. Roll back source/routes while retaining later rows, evidence,
keys, new tables and external erasure tombstones; never restore an old live DB.
Historical v16-only instructions retained in other copied notes are superseded
by this README, the new component/source bindings and the actual final receipts.
''',encoding='utf-8',newline='\n')
(R/'REVIEW-SHA256SUMS.txt').write_text(''.join(sha(p)+'  '+p.relative_to(R).as_posix()+'\n'for p in sorted(R.rglob('*'))if p.is_file()),encoding='ascii',newline='\n')
result=dict(status='CODE17_INACTIVE_REGISTRATION_ACTIVATION_PACKET_PREPARED',packet=R.relative_to(B).as_posix(),manifest_sha256=sha(R/'REVIEW-SHA256SUMS.txt'),source_members=669,
 institutional_approval_added=False,native_acceptance_added=False,public_registration_enabled=False,sms_enabled=False,production_changed=False)
write(B/'docs/verification/v17-registration-activation-preparation-20261211-r1.json',result);print(json.dumps(result))
