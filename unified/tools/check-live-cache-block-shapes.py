"""Read only fixed cache-block counts/hashes; no configuration values printed."""
from pathlib import Path
import base64,json,subprocess
B=Path(__file__).resolve().parents[1];block=(B/'releases/android-publication-v11-direct/DOWNLOAD-BLOCK.txt').read_bytes()
source=r'''from pathlib import Path
import base64,hashlib,json
block=base64.b64decode(__DOWNLOAD_BLOCK_B64__)
html=b'<Files "index.html">\nHeader always set Cache-Control "no-cache, must-revalidate"\n</Files>\n'
out=[]
for name in ('oroconnect.conf','oroconnect-ssl.conf'):
 raw=(Path('/etc/apache2/sites-available')/name).read_bytes()
 out.append({'name':name,'sha256':hashlib.sha256(raw).hexdigest(),'html_cache_blocks':raw.count(html),'exact_download_blocks':raw.count(block),'total_matching_cache_headers':raw.count(b'Header always set Cache-Control "no-cache, must-revalidate"'),'old_runtime_path_lines':raw.count(b'SetEnv OROCONNECT_UNIFIED_CONFIG /etc/oroconnect/release-20261209-r1/runtime.json'),'runtime_sha_lines':raw.count(b'SetEnv OROCONNECT_UNIFIED_CONFIG_SHA256 ')})
print(json.dumps({'status':'LIVE_CACHE_BLOCK_SHAPES_READ_ONLY','vhosts':out,'values_printed':False,'configuration_changed':False}))
'''.replace('__DOWNLOAD_BLOCK_B64__',repr(base64.b64encode(block).decode()))
# Replace only the standalone token above, not error labels or output names.
compile(source,'cache_block_metadata','exec')
args=['C:/Windows/System32/OpenSSH/ssh.exe','-T','-F','NUL','-i','C:/Users/USER/.ssh/id_ed25519','-o','UserKnownHostsFile=C:/Users/USER/.ssh/known_hosts','-o','IdentitiesOnly=yes','-o','BatchMode=yes','-o','StrictHostKeyChecking=yes','-o','UpdateHostKeys=no','-o','ConnectTimeout=10','-o','ConnectionAttempts=1','-o','ClearAllForwardings=yes','-o','ForwardAgent=no','oroconnect@76.13.183.204','/usr/bin/timeout 8s /usr/bin/python3 -I -S -B -']
p=subprocess.run(args,input=source.encode(),capture_output=True,timeout=20);assert p.returncode==0,'CACHE_BLOCK_READ_UNCONFIRMED'
d=json.loads(p.stdout);assert all(v['html_cache_blocks']==v['exact_download_blocks']==v['old_runtime_path_lines']==v['runtime_sha_lines']==1 and v['total_matching_cache_headers']==2 for v in d['vhosts']),'ACTUAL_CACHE_SHAPE_UNCONFIRMED'
target=B/'docs/verification/official-local-integration-20261208-r1/SCOPED-CACHE-SHAPE-LIVE-PASS.json'
with target.open('x',encoding='utf-8')as f:json.dump(d,f,indent=2);f.write('\n')
print(json.dumps(d))
