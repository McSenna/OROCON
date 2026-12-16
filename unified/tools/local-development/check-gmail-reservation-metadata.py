"""Read saved nonsecret reservation fields only. Never invoke any delivery path."""
from pathlib import Path
import importlib.util,json
B=Path(__file__).resolve().parents[2];T=Path(__file__).parent
spec=importlib.util.spec_from_file_location('private_local',T/'local-test-access.py');h=importlib.util.module_from_spec(spec);spec.loader.exec_module(h);root,_,_=h.context();directory=root/'genuine-registration-mail-r1'
read=lambda n:json.loads(h.file_bytes(directory/n,16384))
policy=read('POLICY.PRIVATE.json');reserved=read('DISPATCH-RESERVED.json');attempt=read('ATTEMPT.json');smtp=read('SMTP-RESULT.json')
assert policy['max_messages']==1 and policy['automatic_retry']is False
assert all(v['reference']==policy['reference']for v in [reserved,attempt,smtp]);assert attempt['max_messages']==1 and attempt['automatic_retry']is False
assert smtp['status']=='REGISTRATION_GMAIL_SMTP_ACCEPTED_INBOX_PENDING'and smtp['message_attempts']==1
assert not(directory/'DISPATCH-INPUT.PRIVATE.json').exists()and not(directory/'OWNER-INBOX-CODE.PRIVATE.txt').exists()
result={'status':'GMAIL_RESERVATION_AND_CLEANUP_METADATA_PASS','recorded_message_attempts':1,'parent_and_child_one_attempt_reservations_present':True,'temporary_codes_removed':True,'delivery_method_invoked':False,'new_smtp_requests':0,'credentials_read':False,'database_connections':0,'active_second_dispatch_test':'NOT_RUN_AUTOMATIC_REVIEW_REJECTED'}
out=B/'docs/verification/v15-integration-20261210-r1/GMAIL-RESERVATION-METADATA.json';assert not out.exists();out.write_text(json.dumps(result,indent=2)+'\n');print(json.dumps(result))
