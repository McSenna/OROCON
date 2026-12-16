"""Bounded safe CLI failure fields only; never copies native log content."""
import json,re

def safe_cli_failure(body,label,exit_code):
    if not re.fullmatch(r'php-[a-f0-9]{12}',label)or type(exit_code)is not int or exit_code==0:
        raise RuntimeError('CLI_DIAGNOSTIC_BINDING_STOP')
    result={'step':label,'exit_code':exit_code,'response_kind':'unrecognized','safe_error':None}
    if not isinstance(body,bytes)or len(body)>8192:return result
    try:value=json.loads(body)
    except (ValueError,UnicodeError):return result
    if not isinstance(value,dict)or value.get('status')!='STOP_PRESERVE_STATE':return result
    code=value.get('safe_error')
    if not isinstance(code,str)or not re.fullmatch(r'(?:KYC|APPROVAL|INTAKE|NATIVE)_[A-Z0-9_]{1,96}',code):return result
    result.update(response_kind='safe_json',safe_error=code)
    if value.get('safe_phase')in ('RUNTIME_ADMISSION','KYC_COMPOSITION','KYC_OWNED_COMPONENTS','KYC_BEGIN','KYC_PROVIDER_START','KYC_ASSESSMENT','SCHEMA_CONSTRAINTS','RETENTION','SERVICES_SCHEMA','SERVICES_CONFIGURATION','SERVICES_DOCUMENTS','SERVICES_REVERSALS','SERVICES_APPOINTMENTS','SERVICES_COMPLAINTS','SERVICES_ANALYTICS'):
        result['safe_phase']=value['safe_phase']
    if value.get('error_class')in ('RuntimeException','LogicException','PDOException','Error','TypeError','ReflectionException','JsonException','InvalidArgumentException','ValueError','IdentityUploadException','RegistrationKycException','RegistrationIntakePersistenceException','DocumentWorkflowException','AppointmentWorkflowException','ComplaintWorkflowException','OTHER_THROWABLE'):
        result['error_class']=value['error_class']
    if type(value.get('http_status'))is int and 400<=value['http_status']<=599:
        result['http_status']=value['http_status']
    state=value.get('sqlstate')
    if isinstance(state,str)and re.fullmatch('[A-Z0-9]{5}',state):result['sqlstate']=state
    return result
