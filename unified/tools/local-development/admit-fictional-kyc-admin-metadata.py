"""Add only explicit non-provider fictional admin metadata admission locally."""
from pathlib import Path
import hashlib,json,os
B=Path(__file__).resolve().parents[2];D=B/'docs/verification/local-development-20261210';O=D/'FICTIONAL-KYC-ADMIN-METADATA-ADMISSION.json';assert not O.exists()
s=json.loads((D/'LOCAL-SERVICES.json').read_bytes());root=Path(s['private_root']);assert root.parent==Path(os.environ['TEMP'])and root.name=='oroconnect-unified-local-7e54f43fd73875f0'and root.resolve()==root and not root.is_junction()
p=root/'configuration.json';before=p.read_bytes();c=json.loads(before)
assert c['environment']=='isolated-development'and c['production_enabled']is False and c['provider_dispatch_enabled']is False and c['mail_transport']=='fake'and c['db_port']==33975
assert c['synthetic_approval']['enabled']is False and not c.get('local_application',{}).get('enabled')and not c.get('synthetic_admin_review')
assert isinstance(c['synthetic_reviewer_ids'],list)and c['synthetic_reviewer_ids']and all(isinstance(v,int)and v>0 for v in c['synthetic_reviewer_ids'])
manifest=root/'fixtures/manifest.json';assert not manifest.is_symlink()and manifest.is_file();raw=manifest.read_bytes();fixtures=json.loads(raw);assert isinstance(fixtures,(list,dict))and fixtures
rows=fixtures.values()if isinstance(fixtures,dict)else fixtures
assert all(isinstance(v,dict)and isinstance(v.get('sha256'),str)and len(v['sha256'])==64 for v in rows)
backup=root/'before-fictional-kyc-admin-metadata';backup.mkdir(exist_ok=False);(backup/'configuration.PRIVATE.json').write_bytes(before)
c['synthetic_admin_review']={'enabled':True,'provider_enabled':False,'account_activation_enabled':False,'fixture_manifest_sha256':hashlib.sha256(raw).hexdigest()}
updated=(json.dumps(c,indent=2)+'\n').encode();check=json.loads(updated);new=check.pop('synthetic_admin_review');assert check==json.loads(before)and new['provider_enabled']is False
temp=root/'configuration.kyc-admin-metadata-stage.PRIVATE.json'
with temp.open('xb')as f:f.write(updated);f.flush();os.fsync(f.fileno())
assert p.read_bytes()==before;os.replace(temp,p)
result={'status':'LOCAL_FICTIONAL_KYC_ADMIN_METADATA_EXPLICITLY_ADMITTED','configuration_before_sha256':hashlib.sha256(before).hexdigest(),'configuration_after_sha256':hashlib.sha256(updated).hexdigest(),'only_added_field':'synthetic_admin_review','original_private_configuration_preserved':True,'synthetic_approval_remains_disabled':True,'provider_dispatch_remains_disabled':True,'account_activation_enabled':False,'existing_reviewer_allowlist_unchanged':True,'database_writes':0,'model_or_biometric_calls':0,'production_changed':False,'private_configuration_printed':False}
O.write_text(json.dumps(result,indent=2)+'\n');print(json.dumps(result))
