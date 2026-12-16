"""Exact public inventory only; preserve deny-by-default and frozen v15 bytes."""
from pathlib import Path,PurePosixPath
import hashlib,json
B=Path(__file__).resolve().parents[2];M=B/'mobile';R=B/'releases/android-final-v15-20261211-r3'
assert hashlib.sha256((R/'REVIEW-SHA256SUMS.txt').read_bytes()).hexdigest()=='c9b7121e0557dd48eddf9cae3487a2d727889cca8e70d85d5ddaeacce3985150'
names={row['path']for row in json.loads((R/'SOURCE-INVENTORY.json').read_bytes())['inventory']}
names.update('src/features/registrationIntake/original/'+name for name in ['RegistrationAccountScreen.tsx','RegistrationFrame.tsx','accountDraft.ts','registrationStyles.ts'])
assert len(names)==244
parents=set()
for name in names:
 rel=PurePosixPath(name);assert not rel.is_absolute()and '..'not in rel.parts and (M/name).is_file()
 parents.update(str(p)for p in rel.parents if str(p)!='.')
rules=['**']
for directory in sorted(parents,key=lambda v:(v.count('/'),v)):rules.extend(['!'+directory,'!'+directory+'/'])
rules.extend('!'+name for name in sorted(names))
file=M/'.easignore';before=file.read_bytes()
prior=B/'docs/verification/source-allowlist-before-complete-sync-20261211.txt';assert not prior.exists();prior.write_bytes(before)
file.write_text('\n'.join(rules)+'\n',encoding='utf-8',newline='\n')
result={'status':'MAINTAINED_EAS_ALLOWLIST_SYNCHRONIZED_WITH_ALL_VERIFIED_V15_PUBLIC_FILES_AND_FOUR_RESTORED_FILES','explicit_source_files':244,'default_deny':True,'broad_wildcard_grants_added':False,'prior_easignore_sha256':hashlib.sha256(before).hexdigest(),'easignore_sha256':hashlib.sha256(file.read_bytes()).hexdigest(),'frozen_v15_changed':False,'builds_started':0,'production_changed':False}
out=B/'docs/verification/restored-registration-complete-source-allowlist-20261211.json';assert not out.exists();out.write_text(json.dumps(result,indent=2)+'\n',encoding='utf-8');print(json.dumps(result))
