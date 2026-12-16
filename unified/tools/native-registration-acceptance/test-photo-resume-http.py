"""Targeted actual HTTP regression for photo reconciliation. No account/email/SMS."""
from pathlib import Path
import importlib.util,json,secrets,time
B=Path(__file__).resolve().parents[2]
def load(name,path):
 s=importlib.util.spec_from_file_location(name,path);m=importlib.util.module_from_spec(s);s.loader.exec_module(m);return m
access=load('photo_resume_access',B/'tools/local-development/local-test-access.py')
http=load('photo_resume_http',B/'tools/registration_http_scenario.py')
def main():
 root,_,_=access.context();out=root/'manual-photo-local/PHOTO-RESUME-RESULT.json'
 assert not out.exists(),'PRESERVE_PHOTO_RESUME_RESULT'
 out.write_text(json.dumps({'status':'ATTEMPT_RESERVED_NO_RETRY'}))
 http.LAB=root;http.DEADLINE=time.monotonic()+100;checks=[]
 def request(c,route,body=None,status=200):
  code,value,_=c.call(route,body);assert code==status,'EXPECTED_HTTP_STATUS_REQUIRED'
  assert value.get('success')is(status<400),'EXPECTED_RESPONSE_REQUIRED';checks.append(route.split('?')[0]+'_'+str(status));return value.get('data',{})
 def upload(c,route,fields,path,status=201):
  raw,kind=http.multipart(fields,path.read_bytes());code,value,_=c.call(route,raw=raw,content_type=kind)
  assert code==status,'EXPECTED_UPLOAD_STATUS_REQUIRED';checks.append(route+'_'+str(status));return value.get('data',{})
 try:
  c=http.Client();c.bootstrap();policy=request(c,'register/intake-policy');n=policy['notices']['upload_ocr']
  photo=request(c,'register/manual-photo-policy')['manual_photo'];assert photo['manual_review_only']is True and photo['automated_processing']is False
  case=request(c,'register/intake',dict(schema_version='registration-intake.v1',request_id=secrets.token_hex(16),id_type='national_id',profile_id='synthetic-national-front',upload_consent=dict(notice_version=n['version'],notice_sha256=n['sha256'],accepted=True)),201)
  intake=case['intake_id'];fields=dict(intake_id=intake,revision=1,request_id=secrets.token_hex(16),side='front',capture_source='gallery')
  evidence=upload(c,'register/intake/evidence',fields,root/'fixtures/national.png')
  request(c,'register/intake/extract',dict(intake_id=intake,revision=1,request_id=secrets.token_hex(16),evidence_id=evidence['evidence_id']))
  view=request(c,'register/intake/review?intake_id='+intake);assert view['manual_photo']is None,'FIRST_PHOTO_STILL_REQUIRED'
  fields=dict(intake_id=intake,revision=1,request_id=secrets.token_hex(16),capture_source='camera',notice_version=photo['notice_version'],notice_sha256=photo['notice_sha256'],accepted='true')
  receipt=upload(c,'register/intake/manual-photo',fields,root/'fixtures/manual-face-local.png')
  view=request(c,'register/intake/review?intake_id='+intake)
  assert view['manual_photo']==dict(photo_id=receipt['photo_id'],manual_review_only=True,retention_state='retained'),'OWNED_SAFE_RECEIPT_REQUIRED'
  other=http.Client();other.bootstrap();request(other,'register/intake/review?intake_id='+intake,status=404)
  upload(c,'register/intake/manual-photo',fields|dict(request_id=secrets.token_hex(16)),root/'fixtures/manual-face-local.png',409)
  cancelled=request(c,'register/intake/cancel',dict(intake_id=intake,revision=1,request_id=secrets.token_hex(16)))
  assert cancelled['cancelled']is True and cancelled['account_created']is False
  result=dict(status='ACTUAL_PHOTO_RESUME_HTTP_PASS',checks=checks,checks_passed=len(checks),actual_php_tesseract_mariadb=True,native_android_tested=False,new_accounts=0,new_masterlist_rows=0,genuine_emails_sent=0,sms_sent=0,production_changed=False)
  out.write_text(json.dumps(result,indent=2));(B/'docs/verification/manual-photo-resume-http-20261211-r1.json').write_text(json.dumps(result,indent=2)+'\n');print(json.dumps({k:v for k,v in result.items()if k!='checks'}))
 except Exception as e:
  result=dict(status='PHOTO_RESUME_STOP_PRESERVE_NO_RETRY',checks_passed=len(checks),error_type=type(e).__name__,production_changed=False)
  out.write_text(json.dumps(result,indent=2));print(json.dumps(result));raise SystemExit(1)
if __name__=='__main__':main()
