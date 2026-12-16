"""Read current local readiness and living review hashes; no mutations or secrets."""
from pathlib import Path
import ast,hashlib,http.client,json,sys,urllib.parse
B=Path(__file__).resolve().parents[2]
manifest=B/'docs/PRODUCTION-DEPLOYMENT-REVIEW-SHA256SUMS.txt';bad=[];count=0
for line in manifest.read_text().splitlines():
 if not line:continue
 pin,path=line.split('  ',1);p=B/path;count+=1
 if not p.is_file()or hashlib.sha256(p.read_bytes()).hexdigest()!=pin:bad.append(path)
for p in Path(__file__).parent.glob('*.py'):ast.parse(p.read_text(encoding='utf-8'),filename=str(p))
state=json.loads((B/'docs/verification/local-development-20261210/LOCAL-SERVICES.json').read_text());checks=[]
lan=urllib.parse.urlsplit(state['api_url']).hostname
for host,port,path in [('127.0.0.1',33940,'/'),(lan,8081,'/status'),('127.0.0.1',33939,'/api/index.php/csrf-token'),(lan,33939,'/api/index.php/csrf-token')]:
 try:
  c=http.client.HTTPConnection(host,port,timeout=10);c.request('GET',path);r=c.getresponse();raw=r.read(2097152);c.close()
  ready=r.status==200 and (raw==b'packager-status:running'if port==8081 else json.loads(raw).get('success')is True if port==33939 else b'<html'in raw.lower())
  checks.append(dict(port=port,http_status=r.status,ready=ready))
 except Exception as e:checks.append(dict(port=port,ready=False,error_class=type(e).__name__))
report=dict(review_files_checked=count,review_mismatches=bad,local_services=state['status'],live_local_readiness=checks,new_eas_builds=0,production_changed=False)
print(json.dumps(report));sys.exit(0 if not bad and all(c['ready']for c in checks)else 1)
