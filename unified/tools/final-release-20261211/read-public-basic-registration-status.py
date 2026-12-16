"""One public capability GET;no session,identity data,OCR,mail,SMS or writes."""
from pathlib import Path
from datetime import datetime,timezone
import json,urllib.request
from urllib.error import HTTPError
B=Path(__file__).resolve().parents[2]
class NoRedirect(urllib.request.HTTPRedirectHandler):
    def redirect_request(self,*args,**kwargs):return None
def main():
    request=urllib.request.Request('https://oroconnect.tech/api/index.php/register/basic-capabilities',headers={'Accept':'application/json','User-Agent':'OroConnect-readonly-acceptance'},method='GET')
    try:response=urllib.request.build_opener(NoRedirect()).open(request,timeout=15)
    except HTTPError as error:response=error
    with response:
        raw=response.read(65537);assert len(raw)<=65536,'BOUNDED_PUBLIC_RESPONSE_REQUIRED'
        status=response.status
    try:value=json.loads(raw)
    except (ValueError,UnicodeError):value=None
    data=value.get('data')if isinstance(value,dict)else None
    cap=data.get('capabilities')if isinstance(data,dict)else None
    enabled=isinstance(cap,dict)and all(cap.get(k)is True for k in ['registration','email_otp','masterlist_matching','identity_document_capture','tesseract_ocr','manual_review'])
    result={'status':'PUBLIC_BASIC_CAPABILITY_READ_ONLY','observed_at':datetime.now(timezone.utc).isoformat(),'http_status':status,'json_response':isinstance(value,dict),
      'success':value.get('success')is True if isinstance(value,dict)else False,'expected_basic_schema':isinstance(data,dict)and data.get('schema')=='oroconnect.basic-registration.v1',
      'basic_capabilities_enabled':enabled,'facial_not_required':isinstance(data,dict)and data.get('selfie_required')is False and data.get('facial_comparison_required')is False,
      'identity_rows_read':0,'get_requests':1,'cookies_sent':False,'database_writes':0,'sms_sent':0,'production_changed':False,'raw_response_printed':False}
    out=B/'docs/verification'/('public-basic-registration-'+datetime.now(timezone.utc).strftime('%Y%m%dT%H%M%S%fZ')+'.json');out.write_text(json.dumps(result,indent=2)+'\n');print(json.dumps(result))
if __name__=='__main__':
    try:main()
    except Exception as error:
        print(json.dumps({'status':'PUBLIC_BASIC_CAPABILITY_UNCONFIRMED','error_class':type(error).__name__,'raw_response_printed':False,'production_changed':False}));raise SystemExit(1)
