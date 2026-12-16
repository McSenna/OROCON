"""Read-only metadata admission for the previously authorized private mailbox."""
from pathlib import Path
import importlib.util,json,re,sys
B=Path(__file__).resolve().parents[2]
phase='LOCAL_CONTEXT'
def main():
 global phase
 spec=importlib.util.spec_from_file_location('local_private',Path(__file__).with_name('local-test-access.py'));h=importlib.util.module_from_spec(spec);spec.loader.exec_module(h)
 root,accounts,state=h.context()
 phase='EXISTING_MAILBOX_SOURCE';source=(B/'tools/smtp-one-email-test.php').read_text()
 address=re.search(r"const ORO_SMTP_ADDRESS = '([^']+)';",source)
 assert address and '@'in address[1],'EXISTING_AUTHORIZED_MAILBOX_REQUIRED'
 private=Path('C:/Users/USER/AppData/Local/oroconnect-unified-registration-mail');password=private/'smtp-app-password.txt'
 phase='PRIVATE_CREDENTIAL_ACL';h.private_acl(private);h.private_acl(password)
 phase='PRIVATE_CREDENTIAL_METADATA';s=password.lstat();assert password.resolve()==password and not password.is_symlink()and not password.is_junction()and password.is_file()and s.st_nlink==1 and s.st_size==16,'EXACT_PRIVATE_CREDENTIAL_METADATA_REQUIRED'
 # File contents are intentionally never opened by this preflight.
 result={'status':'REGISTRATION_GMAIL_PRIVATE_METADATA_PASS','authorized_existing_mailbox_found':True,'credential_metadata_valid':True,'credentials_read':False,'smtp_requests':0,'production_changed':False}
 out=B/'docs/verification/v15-integration-20261210-r1/GMAIL-METADATA.json';assert not out.exists();out.write_text(json.dumps(result,indent=2)+'\n');print(json.dumps(result))
if __name__=='__main__':
 try:main()
 except Exception:print(json.dumps({'status':'REGISTRATION_GMAIL_PRIVATE_METADATA_STOP','phase':phase,'credentials_read':False,'smtp_requests':0}));sys.exit(1)
