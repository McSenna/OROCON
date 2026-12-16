"""Root read-only lstat metadata. Never opens private configuration contents."""
from pathlib import Path
import json,os,re,stat
assert os.geteuid()==0 and os.uname().nodename.split('.')[0]=='srv2145834','EXPECTED_ROOT_HOST_REQUIRED'
vhost=Path('/etc/apache2/sites-available/oroconnect-ssl.conf')
def metadata(p,label):
    s=p.lstat()
    return {'role':label,'regular_file':stat.S_ISREG(s.st_mode),'symlink':stat.S_ISLNK(s.st_mode),
            'resolves_to_same_path':p.resolve()==p,'uid':s.st_uid,'gid':s.st_gid,'mode':oct(stat.S_IMODE(s.st_mode)),
            'hard_links':s.st_nlink,'bytes':s.st_size,'group_or_world_writable':bool(s.st_mode&0o022)}
rows=[metadata(vhost,'apache_ssl_vhost')]
assert rows[0]['regular_file'] and not rows[0]['symlink'] and rows[0]['uid']==0 and not rows[0]['group_or_world_writable'],'VHOST_CUSTODY_STOP'
raw=vhost.read_bytes();matches=re.findall(rb'^\s*SetEnv\s+OROCONNECT_UNIFIED_CONFIG\s+"?([^"\s]+)"?\s*$',raw,re.M)
assert len(matches)==1,'EXACT_ACTIVE_CONFIG_REFERENCE_REQUIRED'
p=Path(matches[0].decode('utf-8'));assert str(p).startswith('/etc/oroconnect/') and p.suffix=='.json','PRIVATE_CONFIGURATION_PATH_REQUIRED'
rows.append(metadata(p,'active_private_configuration'))
for parent in (p.parent,p.parent.parent):
    s=parent.lstat();rows.append({'role':'private_parent','directory':stat.S_ISDIR(s.st_mode),'symlink':stat.S_ISLNK(s.st_mode),'uid':s.st_uid,'gid':s.st_gid,'mode':oct(stat.S_IMODE(s.st_mode)),'group_or_world_writable':bool(s.st_mode&0o022)})
print(json.dumps({'status':'POLICY_CUSTODY_METADATA_ONLY','files':rows,'private_file_contents_read':False,'database_connections':0,'files_changed':0,'sms_sent':0,'credentials_printed':False}))
