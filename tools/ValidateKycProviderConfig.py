"""Offline metadata lint ONLY. No credential discovery, SDK, network or activation.
Approval claims in this file are not independently verified authorization.
"""
import argparse,json,math,re,sys
from decimal import Decimal
from pathlib import Path
REGIONS={'us-east-1','us-west-2','eu-west-1','ap-south-1','ap-northeast-1','sa-east-1','ap-southeast-5','ap-southeast-7'}
VERSIONS=['policy_version','privacy_version','retention_version','trial_authorization_id','credential_reference']
DIGESTS=['profile_registry_sha256','calibration_sha256']
APPROVALS=['provider_processing_approved','privacy_policy_approved','retention_policy_approved','document_profiles_approved','calibration_approved']
KEYS={'schema_version','provider','mode','region','sdk_version','credential_source','start_role_arn','max_authorized_trials','spend_cap_usd','automatic_approval','liveness_threshold','face_threshold',*VERSIONS,*DIGESTS,*APPROVALS}
def validate(c):
    errors=[]
    if type(c) is not dict:return result(['CONFIGURATION_OBJECT_REQUIRED'])
    if set(c)!=KEYS:errors.append('CONFIGURATION_KEYS_INVALID')
    if c.get('schema_version')!=1 or type(c.get('schema_version')) is not int:errors.append('SCHEMA_VERSION_INVALID')
    if c.get('provider')!='aws_rekognition' or c.get('sdk_version')!='3.409.1':errors.append('PROVIDER_OR_SDK_NOT_PINNED')
    if c.get('mode')!='genuine_development':errors.append('GENUINE_DEVELOPMENT_NOT_SELECTED')
    if type(c.get('region')) is not str or c['region'] not in REGIONS:errors.append('LIVENESS_REGION_NOT_APPROVED_OR_SUPPORTED')
    if c.get('credential_source')!='sdk_default_chain':errors.append('SERVER_CREDENTIAL_SOURCE_UNSPECIFIED')
    arn=c.get('start_role_arn')
    if type(arn) is not str or not re.fullmatch(r'arn:aws:iam::[0-9]{12}:role/[A-Za-z0-9_/+=,.@-]{1,128}',arn):errors.append('START_ROLE_REFERENCE_INVALID')
    for key in VERSIONS:
        if type(c.get(key)) is not str or not re.fullmatch(r'[a-zA-Z0-9._-]{1,64}',c[key]):errors.append(key.upper()+'_REQUIRED')
    for key in DIGESTS:
        if type(c.get(key)) is not str or not re.fullmatch(r'[a-f0-9]{64}',c[key]):errors.append(key.upper()+'_REQUIRED')
    for key in APPROVALS:
        if c.get(key) is not True:errors.append(key.upper()+'_REQUIRED')
    for key in ['liveness_threshold','face_threshold']:
        n=c.get(key)
        if type(n) not in (int,float) or not 0<n<=100 or type(n) is float and not math.isfinite(n):errors.append(key.upper()+'_NOT_CALIBRATED')
    n=c.get('max_authorized_trials')
    if type(n) is not int or not 1<=n<=2147483647:errors.append('AUTHORIZED_TRIAL_LIMIT_REQUIRED')
    cap=c.get('spend_cap_usd')
    if type(cap) is not str or not re.fullmatch(r'[0-9]{1,9}(?:\.[0-9]{1,2})?',cap) or Decimal(cap)<=0:errors.append('EXPLICIT_SPEND_CAP_REQUIRED')
    if c.get('automatic_approval') is not False:errors.append('AUTOMATIC_APPROVAL_MUST_REMAIN_OFF')
    if any(type(v) in (dict,list) for v in c.values()):errors.append('CONFIGURATION_MUST_BE_FLAT_METADATA')
    return result(errors)
def result(errors):
    return {'offline_metadata_complete_for_separate_review':not errors,'errors':errors,'credentials_discovered':False,'credential_validity':'NOT TESTED','iam_effectiveness':'NOT TESTED','approval_claims_independently_verified':False,'genuine_processing_authorized':False,'network_calls':0,'automatic_approval':False,'production':'NO-GO'}
def decode(body):
    if len(body)>16384:raise ValueError('CONFIGURATION_TOO_LARGE')
    def pairs(items):
        out={}
        for k,v in items:
            if k in out:raise ValueError('DUPLICATE_CONFIGURATION_KEY')
            out[k]=v
        return out
    def reject(_):raise ValueError('NONFINITE_CONFIGURATION_NUMBER')
    # Size bounded first; supported schema is a flat object. Deep/nested input
    # is refused, never used as credential/provider configuration.
    c=json.loads(body.decode('utf-8'),object_pairs_hook=pairs,parse_constant=reject)
    return c
def main():
    parser=argparse.ArgumentParser();parser.add_argument('--config',required=True);args=parser.parse_args()
    try:
        with Path(args.config).open('rb') as f:body=f.read(16385)
        r=validate(decode(body))
    except Exception:r=result(['CONFIGURATION_UNREADABLE_OR_INVALID'])
    print(json.dumps(r,sort_keys=True));return 0 if r['offline_metadata_complete_for_separate_review'] else 2
if __name__=='__main__':raise SystemExit(main())
