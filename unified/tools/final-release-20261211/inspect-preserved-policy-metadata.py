"""Read selected policy flags only; never print private configuration values."""
from pathlib import Path
import hashlib,json,os,subprocess
B=Path(__file__).resolve().parents[2];O=B/'docs/verification/preserved-policy-metadata-20261211-r2.json'
assert not O.exists(),'PRESERVE_POLICY_INSPECTION'
identity=subprocess.run(['C:/Windows/System32/whoami.exe','/user','/fo','csv','/nh'],capture_output=True,check=True).stdout
assert b'S-1-5-21-525161491-3375695521-667585846-1001'in identity,'EXPECTED_OWNER_REQUIRED'
root=Path(os.environ['LOCALAPPDATA'])/'Temp'
rows=[]
for directory in root.glob('oroconnect*'):
    if not directory.is_dir() or directory.is_junction() or directory.is_symlink():continue
    # Fixed configuration filenames only; never walk inboxes, databases or accounts.
    for name in ('configuration.json','runtime.json','configuration.PRIVATE.json'):
        p=directory/name
        if not p.is_file() or p.is_symlink() or p.stat().st_size>32768:continue
        try:raw=p.read_bytes();c=json.loads(raw)
        except (ValueError,OSError):continue
        if not isinstance(c,dict):continue
        policy=c.get('document_service_policy');basic=c.get('basic_registration')
        rows.append({'configuration_sha256':hashlib.sha256(raw).hexdigest(),
                     'environment':c.get('environment') if c.get('environment')in ('isolated-development','genuine-development','official-release')else'OTHER',
                     'release_scope':c.get('release_scope') if c.get('release_scope')in ('basic-ocr-manual-registration','core-services-kyc-disabled')else'OTHER_OR_ABSENT',
                     'basic_artifact_references_present':isinstance(c.get('basic_registration_artifacts'),dict),
                     'basic_synthetic_only':basic.get('synthetic_only') if isinstance(basic,dict)else None,
                     'document_policy_present':isinstance(policy,dict),
                     'document_policy_synthetic_only':policy.get('synthetic_only') if isinstance(policy,dict)else None,
                     'document_policy_declared_approved':policy.get('approved')is True if isinstance(policy,dict)else False,
                     'production_approval_proven':False})
result={'status':'PRESERVED_POLICY_METADATA_READ_ONLY','configurations_inspected':len(rows),'results':rows,
        'active_vps_private_policy_read':'PENDING_OWNER_ROOT_READ','credentials_read_for_dispatch':False,
        'credentials_printed':False,'files_changed_except_this_receipt':False,'production_changed':False}
O.write_text(json.dumps(result,indent=2)+'\n');print(json.dumps(result))
