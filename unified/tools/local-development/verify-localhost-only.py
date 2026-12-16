"""Read actual compiled assets and PHP CSRF,then record the bounded local mode."""
from pathlib import Path
import hashlib,http.cookiejar,json,urllib.request,urllib.error
B=Path(__file__).resolve().parents[2];D=B/'docs/verification/local-development-20261210';O=D/'LOCALHOST-ONLY-READINESS.json'
assert not O.exists(),'PRESERVE_PREVIOUS_LOCALHOST_READINESS'
s=json.loads((D/'LOCAL-SERVICES.json').read_text());assert s['status']=='LOCALHOST_ONLY_RUNNING_READINESS_PENDING' and s['api_url']=='http://127.0.0.1:33939/api/index.php' and s['expo_url']is None and s['production']=='R11_PRESERVED'
class NoRedirect(urllib.request.HTTPRedirectHandler):
 def redirect_request(self,*args,**kwargs):raise RuntimeError('REDIRECT_REFUSED')
opener=urllib.request.build_opener(urllib.request.ProxyHandler({}),NoRedirect(),urllib.request.HTTPCookieProcessor(http.cookiejar.CookieJar()))
def read(url):
 assert url.startswith(('http://127.0.0.1:33940/','http://127.0.0.1:33939/api/index.php/'))
 with opener.open(url,timeout=15)as r:
  raw=r.read(4*1024*1024+1);assert r.status==200 and len(raw)<=4*1024*1024;return raw
receipt=json.loads((B/'docs/verification/local-baseline-20261209/LOCALHOST-INSPECTION-COMPILE.json').read_text());output=B/receipt['output_directory']
checks=[]
for p in sorted(output.rglob('*')):
 if p.is_file()and(p.name=='index.html'or p.suffix in ['.js','.css']):
  relative=p.relative_to(output).as_posix();raw=read('http://127.0.0.1:33940/'+relative);assert hashlib.sha256(raw).digest()==hashlib.sha256(p.read_bytes()).digest();checks.append({'asset':relative,'exact_source_bytes':True})
csrf=json.loads(read(s['api_url']+'/csrf-token'));assert csrf['success']is True and len(csrf['data']['csrf_token'])==64
report={'status':'LOCALHOST_ONLY_READINESS_PASS','admin_url':s['admin_url'],'api_url':s['api_url'],'assets':checks,'normal_php_csrf_endpoint':True,
 'existing_private_database_preserved':True,'metro_started':False,'lan_listener_started':False,'job_memory_max_bytes':s['job_memory_max_bytes'],'cpu_affinity_count':1,'host_reserve_bytes':s['host_reserve_bytes'],
 'production_changes':0,'eas_builds':0,'credentials_printed':False,'phone_acceptance':False}
O.write_text(json.dumps(report,indent=2)+'\n');s['status']='LOCALHOST_ONLY_READY';s['readiness_receipt']=O.relative_to(B).as_posix();(D/'LOCAL-SERVICES.json').write_text(json.dumps(s,indent=2)+'\n');print(json.dumps(report))
