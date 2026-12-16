"""Read the existing failed build; output compiler diagnostics only, never raw logs."""
from pathlib import Path
from datetime import datetime,timezone
from urllib.parse import urlsplit
import gzip,importlib.util,json,re,subprocess,urllib.request
B=Path(__file__).resolve().parents[1];R=B/'releases/android-v13-20261210-r2'
spec=importlib.util.spec_from_file_location('status_helpers',B/'tools/read-android-v13-r2-status-light.py');m=importlib.util.module_from_spec(spec);spec.loader.exec_module(m)
def safe(s):
 s=re.sub(r'https?://\S+','[URL REDACTED]',s)
 s=re.sub(r'(?i)(token|password|secret|authorization|cookie)\s*[:=]\s*\S+',r'\1=[REDACTED]',s)
 return s[:1200]
try:
 build='bc1ff2ce-1aff-4194-9fe3-70449a6fc263'
 assert json.loads((R/'BUILD-SUBMISSION.json').read_bytes())['builds'][0]['id']==build
 auth=json.loads(Path('C:/Users/USER/.expo/state.json').read_bytes())['auth'];assert auth['username'].lower()=='ianjames123'
 query='query Failure($id:ID!){builds{byId(buildId:$id){id status appIdentifier appBuildVersion app{id} logFiles error{errorCode}}}}'
 opener=urllib.request.build_opener(m.NoRedirect())
 req=urllib.request.Request('https://api.expo.dev/graphql',data=json.dumps({'query':query,'variables':{'id':build}}).encode(),headers={'content-type':'application/json','expo-session':auth['sessionSecret'],'User-Agent':'undici'},method='POST')
 with opener.open(req,timeout=20)as r:body=r.read(1048577)
 assert len(body)<=1048576
 b=json.loads(body)['data']['builds']['byId'];assert b['id']==build and b['status']=='ERRORED' and b['appIdentifier']=='com.oroconnect.mobile'and b['appBuildVersion']=='13'and b['app']['id']=='611892ec-c705-455a-99dd-8983f07c95ae'
 diagnostics=[];formats=[];total=0
 for location in b['logFiles']:
  u=urlsplit(location);assert u.scheme=='https'and u.hostname in ['storage.googleapis.com','artifacts.eascdn.net','expo.dev']and not u.username
  with opener.open(urllib.request.Request(location,headers={'User-Agent':'undici','Accept-Encoding':'identity'}),timeout=25)as response:
   encoding=response.headers.get('Content-Encoding','');raw=response.read(12582913)
  assert len(raw)<=12582912
  if raw[:2]==b'\x1f\x8b':raw=gzip.decompress(raw)
  elif encoding=='br'and not raw.lstrip().startswith((b'{',b'[')):
   p=subprocess.run(['C:/Program Files/nodejs/node.exe','--max-old-space-size=96',str(B/'tools/decode-v13-gradle-diagnostics.cjs')],input=raw,stdout=subprocess.PIPE,stderr=subprocess.PIPE,timeout=30,creationflags=subprocess.CREATE_NO_WINDOW)
   formats.append({'encoding':encoding,'decode_exit':p.returncode,'compressed_bytes':len(raw)})
   if p.returncode!=0:
    print(json.dumps({'status':'LOG_ENCODING_DIAGNOSTIC','return_code':p.returncode,'encoding':encoding,'bytes':len(raw),'prefix_hex':raw[:8].hex(),'decoder_code':p.stderr.decode('ascii',errors='replace')[:160]}))
    raise RuntimeError('BOUNDED_DECODE_FAILED')
   streamed=json.loads(p.stdout);diagnostics.extend(streamed['diagnostics']);total+=streamed['bytes'];formats[-1].update(uncompressed_bytes=streamed['bytes'],entries=streamed['entries']);continue
  assert len(raw)<=12582912;total+=len(raw);assert total<=33554432
  for line in raw.decode('utf-8',errors='replace').splitlines():
   try:e=json.loads(line)
   except ValueError:continue
   if not isinstance(e,dict):continue
   msg=str(e.get('msg',e.get('message','')))
   for s in msg.splitlines():
    if (re.search(r'^(e: |error:|Execution failed for task|> Task .*FAILED|\* What went wrong:|> Compilation error|FAILURE: Build failed|BUILD FAILED|Caused by:)',s)or re.search(r'Unresolved reference|Cannot access class|Could not resolve|Could not find|Conflicting overloads|incompatible version|Duplicate class',s)):
     if len(diagnostics)<100:diagnostics.append(safe(s))
 result={'status':'FAILED_V13_COMPILER_DIAGNOSTIC_READ_ONLY','build_id':build,'build_status':b['status'],'error_code':b['error']['errorCode'],'diagnostics':list(dict.fromkeys(diagnostics)),'formats':formats,'bytes_inspected':total,'new_builds':0,'production_changed':False,'automatic_retry':False}
 with(R/('BUILD-FAILURE-DIAGNOSTIC-'+datetime.now(timezone.utc).strftime('%Y%m%dT%H%M%SZ')+'.json')).open('x',encoding='utf-8')as f:json.dump(result,f,indent=2)
 print(json.dumps(result))
except Exception as e:
 print(json.dumps({'status':'FAILED_BUILD_READ_STOP','code':str(e)if re.fullmatch('[A-Z_]+',str(e))else type(e).__name__,'new_builds':0}));raise SystemExit(1)
