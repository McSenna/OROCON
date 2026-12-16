"""Record sanitized observed evidence; never reads a credential or calls a provider."""
from pathlib import Path
import hashlib,json
B=Path(__file__).resolve().parents[1]
O=B/'docs/verification/textbee-integration-20261211/live-acceptance-r1'
O.mkdir(exist_ok=False)
evidence={
 'status':'PASS_CONTROLLED_SMS_PROVIDER_AND_PHYSICAL_DELIVERY',
 'plan_sha256':'d19ea98b52dcb45d2aa07a6f3193c7934061997752dd16825c5bd8f2c1451821',
 'binding_sha256':'4a8f3ec9e2bfe146c2906bdfaf497ae8c79476a57436c0b7a50d0766c8c9d2b3',
 'reference':'ORO-SMS-TEST-20261211-01','recipient_last_four':'5838',
 'provider_batch_id':'6b1b2e82fe7f17dbc84665b3','provider_accepted':True,
 'provider_state':'delivered','carrier_delivery_reported':True,
 'physical_recipient_confirmation':'PASS_OWNER_CONFIRMED_IN_CHAT',
 'total_sms_post_attempts':1,'accepted_continuation_preflight_gets':2,
 'exact_batch_receipt_gets':1,'receipt_exit_code':0,
 'original_preflight':{'post_attempts':0,'get_requests':1,'code':'FRESH_PHONE_HEARTBEAT_REQUIRED','preserved':True},
 'continuation':'Separately owner-directed after manual Send heartbeat; original zero-POST stop preserved.',
 'diagnosis':{'observed_old_provider_clock_heartbeat_age_minutes':328.2,
   'windows_clock_ahead_seconds_approximately':442,
   'correction':'Controlled tool evaluates heartbeat against HTTPS provider Date; owner manually refreshed gateway heartbeat.',
   'earlier_legacy_missing_message':'UNCONFIRMED_SEPARATE_ATTEMPT_NOT_PROVEN_BY_THIS_TEST'},
 'limits':['This controlled fixed-message test proves current key/device/recipient/HTTP path and physical SMS delivery.',
   'It does not prove native backend private factory, service-specific automatic dispatch, reminders, or production worker acceptance.',
   'No additional send or resend is authorized or required for this same delivery check.'],
 'live_tool_sha256':'41993f5b2be7ed80d707e58c98935c7eb88af39d0f6844516ea5b628b9639adb',
 'credentials_printed':False,'api_keys_regenerated_or_revoked':False,'device_registration_changed':False,
 'automatic_retry':False,'production_changed':False,'production_sms_dispatch_enabled':False,
 'v14_preserved':True,'frozen_v15_changed':False,'new_eas_builds':0}
(O/'RESULT.json').write_text(json.dumps(evidence,indent=2)+'\n',encoding='utf-8')
clock=B/'docs/verification/textbee-integration-20261211/clock-r1'
report={'status':'PASS_CONFIRMED_QUOTA_CLOCK_BOUNDARY_DEFECT_CORRECTED',
 'reproduction':'BEFORE-FIX.log preserves native-clock failure TEXTBEE_FRESH_USAGE_REQUIRED before correction.',
 'correction':'Refresh native wall-clock after the quota GET; preserve explicit fixture clocks and future/stale rejection.',
 'checks':{'native_clock_boundary':3,'durable_ledger':33,'committed_outbox_handoff':25,'supplemental_outbox':12},
 'source_sha256':{p:hashlib.sha256((B/p).read_bytes()).hexdigest() for p in [
   'backend/services/TextBeeCommittedDelivery.php','backend/services/TextBeeServerTransport.php',
   'backend/services/ServiceSmsOutbox.php','backend/tests/TextBeeUsageClockTest.php']},
 'test_transport':'INERT_PROVIDER_NO_SOCKETS','sms_sent':0,'production_changed':False}
(clock/'RESULT.json').write_text(json.dumps(report,indent=2)+'\n',encoding='utf-8')
for name in ['FINAL-RELEASE-COMPOSITION.json','FINAL-MODULE-ACCEPTANCE.json','PRODUCTION-ISSUE-TRACKER.json']:
 p=B/'docs'/name;v=json.loads(p.read_bytes())
 if name=='FINAL-RELEASE-COMPOSITION.json':
  v['textbee']='CONTROLLED_PHYSICAL_SMS_DELIVERY_PASS_SERVICE_RUNTIME_ACCEPTANCE_HELD'
  v['textbee_live_acceptance']='docs/verification/textbee-integration-20261211/live-acceptance-r1/RESULT.json'
 elif name=='FINAL-MODULE-ACCEPTANCE.json':
  v['current_textbee']='CONTROLLED_PROVIDER_AND_PHYSICAL_DELIVERY_PASS'
  v['textbee_status']='PHYSICAL_SINGLE_SMS_PASS_PRODUCTION_DISPATCH_NOT_ENABLED'
  v['current_textbee_followup'].update(controlled_live_delivery='PASS_PROVIDER_DELIVERED_OWNER_RECEIVED',
    live_acceptance='docs/verification/textbee-integration-20261211/live-acceptance-r1/RESULT.json',
    service_transport='LOCAL_AFFECTED_CHECKS_PASS_NATIVE_PRIVATE_COMPOSITION_NOT_TESTED',production_enabled=False)
 else:
  def update(node):
   if isinstance(node,dict):
    if node.get('id')=='TEXTBEE-CURRENT-REDMI':
     node.update(status='CONTROLLED_PHYSICAL_SMS_DELIVERY_PASS_PRODUCTION_DISPATCH_HELD',
       remaining='Native/private server composition and committed service-scope acceptance; separately reviewed production activation. No additional generic test SMS needed.',
       evidence='docs/verification/textbee-integration-20261211/live-acceptance-r1/RESULT.json')
    for child in node.values():update(child)
   elif isinstance(node,list):
    for child in node:update(child)
  update(v)
 p.write_text(json.dumps(v,ensure_ascii=False,indent=2)+'\n',encoding='utf-8')
p=B/'docs/CURRENT-INTEGRATION-ACCEPTANCE-20261211.txt';s=p.read_text(encoding='utf-8');start=s.index('TEXTBEE - ');end=s.index('BASIC REGISTRATION',start)
s=s[:start]+'''TEXTBEE - CONTROLLED PHYSICAL SMS DELIVERY PASS; PRODUCTION DISPATCH HELD
Exactly one provider POST was accepted and its exact batch receipt reports
delivered. The owner physically confirmed receipt of reference
ORO-SMS-TEST-20261211-01. Evidence: verification/textbee-integration-20261211/
live-acceptance-r1/RESULT.json. Existing key/device remain unchanged. The original
zero-POST stale-heartbeat stop is preserved;the owner refreshed heartbeat before
the separately directed continuation. No resend or extra test is required.
Committed-ID handoff,durable quota/idempotency ledger and document/manual-approval
outboxes remain local held source. A reproduced quota-read clock-boundary defect
is corrected;3 native-clock,33 ledger,25 handoff and12 outbox checks pass with
inert provider transport. Native private composition,service dispatcher/reminder
acceptance and production authorization remain. No worker is enabled;Gmail OTP
and in-app notification paths remain independent.

'''+s[end:];p.write_text(s,encoding='utf-8')
print(json.dumps({'status':'SANITIZED_PHYSICAL_SMS_ACCEPTANCE_RECORDED','sms_sent_by_recorder':0,'network_requests':0,'production_changed':False}))
