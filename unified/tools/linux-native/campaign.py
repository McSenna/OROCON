"""Same existing synthetic campaign, extracted at preparation time.
No services start on import. Test semantics retained from the Windows driver.
Original launcher SHA256: 6e810e67388edf4fded7a612654236b8e83eec4c547cbfb36b474ffa5dcbc8cb
"""
import json

def run(php,race,scenario,lab,report):
    initial=json.loads(php('counts'));scenario.check(initial['users']==3 and initial['registration_intakes']==0,'native zero-intake/three-seed checkpoint')
    scenario.php=php
    intake=scenario.workflow('national',71);attempt=json.loads(php('prepare-attempt',intake))
    codes=race(intake,attempt,['race-approve','race-approve'])
    scenario.check(0 in codes,'at least one native approval commits')
    counts=json.loads(php('counts'));scenario.check(counts['users']==4 and counts['approval_receipts']==1,'one account and one immutable activation receipt after native race')
    login=scenario.Client();login.bootstrap();login.post('login',{'email':'workflow-71@fixture.invalid','password':'synthetic-password-only'});login.bootstrap()
    status,body,_=login.call('me');scenario.check(status==200 and body['data']['user']['verification_status']=='verified','fresh normal resident login after automatic activation')
    status,body,_=login.call('registration/approval-outcome');scenario.check(status==200 and body['data']['mode']=='synthetic' and body['data']['automatic_activation']and not body['data']['genuine_identity_verified'],'owned fictional approval receipt, never genuine claim')
    # A second owned synthetic case exercises D06, not a new lab/session.
    corrected=scenario.workflow('driver',72);old_attempt=json.loads(php('prepare-attempt',corrected))
    prior=json.loads(php('counts'));scenario.correction_workflow(corrected);after=json.loads(php('counts'))
    scenario.check(after['users']==prior['users']and after['residents']==prior['residents'],'D06 resubmission creates no duplicate user or resident')
    php('reject-old-attempt',corrected,old_attempt['attempt_id']);new_attempt=json.loads(php('prepare-attempt',corrected))
    scenario.check(new_attempt['revision']==2 and new_attempt['attempt_id']!=old_attempt['attempt_id'],'replaced evidence requires distinct fresh KYC attempt')
    corrected_codes=race(corrected,new_attempt,['race-approve','race-correct']);case=json.loads(php('case-proof',corrected))
    scenario.check(0 in corrected_codes and ((case['status']=='verified'and case['approval_receipts']==1)or(case['status']=='pending'and case['approval_receipts']==0)),'concurrent correction/approval has exactly one consistent terminal decision')
    php('schema-constraints',intake);php('retention',intake);php('rollback')
    services=json.loads(php('services'));scenario.check(services['status']=='PASS','native shared document/payment workflow')
    account=json.loads((lab/'accounts.json').read_text())['resident'];service_client=scenario.Client();service_client.bootstrap()
    service_client.post('login',{'email':account['email'],'password':account['password']});service_client.bootstrap()
    paid_records=[r for r in services['records']if r['receipt_id']is not None]
    status,body,_=service_client.call('services/receipts');scenario.check(status==200 and len(body['data']['receipts'])==len(paid_records)==4,'native HTTP four actual payment records; free document needs no receipt')
    expected_states={r['receipt_id']:r.get('status','issued')for r in paid_records}
    scenario.check({r['id']:r['status']for r in body['data']['receipts']}==expected_states,'native HTTP exact retained refund/void states')
    status,body,_=service_client.call('services/fees');scenario.check(status==200 and len(body['data']['services'])==3,'native HTTP canonical three-service fee catalog')
    record=paid_records[0]
    status,body,_=service_client.call('services/request-summary?request_id='+str(record['request_id']));scenario.check(status==200 and body['data']['receipt']['id']==record['receipt_id'],'native HTTP exact owned receipt binding')
    status,body,_=service_client.call('documents/types');scenario.check(status==200 and len(body['data']['document_types'])==3 and all(t['policy']['configured']and t['fee']['id']for t in body['data']['document_types']),'native HTTP real catalogue PDO plus policy/fee contracts')
    status,body,_=service_client.call('services/document-review?request_id='+str(record['request_id']));scenario.check(status==200 and set(body['data']['latest_checks'])=={'pickup'},'native HTTP automatic processing retains separate mandatory pickup proof')
    status,body,_=service_client.call('services/document-review?request_id='+str(services['eligibility_request_id']));scenario.check(status==200 and len(body['data']['eligibility_history'])==1 and body['data']['eligibility_history'][0]['outcome']=='eligible','native HTTP owns the exact stored-facts automatic document-eligibility decision')
    status,body,headers=service_client.call('services/receipt-pdf?receipt_id='+record['receipt_id']);scenario.check(status==200 and headers.get('Content-Type')=='application/pdf'and body.startswith(b'%PDF-'),'native HTTP actual owned TCPDF payment download')
    unauthenticated=scenario.Client();status,body,_=unauthenticated.call('services/receipt-pdf?receipt_id='+record['receipt_id']);scenario.check(status==401,'native HTTP unauthenticated PDF denied')
    status,body,_=service_client.call('admin/services/analytics?from=2026-12-03&through=2026-12-03');scenario.check(status==403,'native HTTP resident denied admin analytics')
    scenario.unified_service_workflows(service_client,services)
    counts=json.loads(php('counts'))
    report.update({'status':'PASS','initial_counts':initial,'final_counts':counts,'http_checks':scenario.CHECKS,'native_service_checks':services,'native_approval_worker_exit_codes':codes,'correction_approval_worker_exit_codes':corrected_codes,'genuine_acceptance':'NOT TESTED'})
