"""Read fixed cloud build milestones;no raw logs,artifact links or mutation."""
from pathlib import Path
from datetime import datetime,timezone
from urllib.parse import urlsplit
import gzip,io,importlib.util,json,re,subprocess,urllib.request
B=Path(__file__).resolve().parents[1];R=B/'releases/android-v13-20261210-r2'
spec=importlib.util.spec_from_file_location('read_only_status_helpers',B/'tools/read-android-v13-r2-status-light.py');m=importlib.util.module_from_spec(spec);spec.loader.exec_module(m)
try:
 sub=json.loads((R/'BUILD-SUBMISSION.json').read_bytes());build=sub['builds'][0]['id'];m.require(sub['exit_code']==0 and build=='bc1ff2ce-1aff-4194-9fe3-70449a6fc263','AUTHORIZED_EXISTING_BUILD_REQUIRED')
 state=json.loads(Path('C:/Users/USER/.expo/state.json').read_bytes());auth=state['auth'];m.require(auth['username'].lower()=='ianjames123','EXISTING_PRIVATE_SESSION_REQUIRED')
 query='query OroV13Milestones($id:ID!){builds{byId(buildId:$id){id status appIdentifier appBuildVersion app{id} logFiles error{errorCode}}}}'
 req=urllib.request.Request('https://api.expo.dev/graphql',data=json.dumps({'query':query,'variables':{'id':build}}).encode(),headers={'content-type':'application/json','expo-session':auth['sessionSecret'],'User-Agent':'undici'},method='POST')
 opener=urllib.request.build_opener(m.NoRedirect())
 with opener.open(req,timeout=20)as response:data=response.read(1048577)
 m.require(len(data)<=1048576,'METADATA_BOUND_REQUIRED');value=json.loads(data);m.require(not value.get('errors'),'QUERY_UNCONFIRMED');b=value['data']['builds']['byId']
 m.require(b['id']==build and b['appIdentifier']=='com.oroconnect.mobile'and b['appBuildVersion']=='13'and b['app']['id']=='611892ec-c705-455a-99dd-8983f07c95ae','BUILD_IDENTITY_REQUIRED')
 logs=b['logFiles'];m.require(isinstance(logs,list)and len(logs)<=20,'LOG_LIST_BOUND_REQUIRED')
 tokens={'ANDROID_NATIVE_TOOLCHAIN_REQUIRED_PACKAGES_AVAILABLE':'ANDROID_SDK_HOOK_PASS','OROCONNECT_RELEASE_OKHTTP_ANDROID_COOKIE_ALIGNMENT_PASS':'CORRECTED_CLOUD_OKHTTP_ALIGNMENT_GUARD_PASS','> Task :oroconnect-kyc-native:compileReleaseKotlin':'CUSTOM_CAMERA_RELEASE_KOTLIN_STARTED','> Task :app:createBundleReleaseJsAndAssets':'RELEASE_BUNDLE_TASK_STARTED','BUILD SUCCESSFUL':'GRADLE_BUILD_SUCCESSFUL','BUILD FAILED':'GRADLE_BUILD_FAILED'}
 allowed={'SETUP_ENV','SPIN_UP_BUILD_ENVIRONMENT','PREPARE_PROJECT','INSTALL_DEPENDENCIES','EAS_BUILD_POST_INSTALL_HOOK','PREBUILD','RESTORE_CACHE','PREPARE_CREDENTIALS','CONFIGURE_ANDROID','RUN_GRADLEW','UPLOAD_ARTIFACTS','CLEAN_UP'}
 seen=set();phases=set();entries=0;size=0;formats=[]
 for location in logs:
  url=urlsplit(location);m.require(url.scheme=='https'and url.hostname in ['storage.googleapis.com','artifacts.eascdn.net','expo.dev']and not url.username and not url.password,'TRUSTED_BUILD_LOG_HOST_REQUIRED')
  req=urllib.request.Request(location,headers={'User-Agent':'undici'})
  with opener.open(req,timeout=25)as response:
   encoding=response.headers.get('Content-Encoding','');content_type=response.headers.get('Content-Type','');raw=response.read(12582913)
  if encoding=='gzip' or raw[:2]==b'\x1f\x8b':
   with gzip.GzipFile(fileobj=io.BytesIO(raw))as stream:raw=stream.read(12582913)
  elif encoding=='br':
   m.require(len(raw)<=12582912,'COMPRESSED_LOG_BOUND_REQUIRED')
   decoded=subprocess.run(['C:/Program Files/nodejs/node.exe','--max-old-space-size=64',str(B/'tools/decode-bounded-brotli.cjs')],input=raw,stdout=subprocess.PIPE,stderr=subprocess.DEVNULL,timeout=15,creationflags=subprocess.CREATE_NO_WINDOW)
   m.require(decoded.returncode==0,'BOUNDED_BROTLI_DECODE_REQUIRED');raw=decoded.stdout
  m.require(len(raw)<=12582912,'LOG_BYTES_BOUND_REQUIRED');size+=len(raw);m.require(size<=32*1024**2,'TOTAL_LOG_BOUND_REQUIRED')
  # Some Expo workers serve plain-text rather than NDJSON. Only fixed tokens
  # are inspected in either format; never expose a raw line or signed URL.
  text=raw.decode('utf-8',errors='replace')
  formats.append({'content_type':content_type[:100],'content_encoding':encoding[:30],'html_document':text.lstrip().lower().startswith(('<!doctype html','<html')),'utf16_bom':raw[:2]in [b'\xff\xfe',b'\xfe\xff']})
  for token,label in tokens.items():
   if token in text:seen.add(label)
  for line in raw.splitlines():
   try:e=json.loads(line)
   except ValueError:continue
   if not isinstance(e,dict):continue
   entries+=1;phase=e.get('phase',e.get('buildPhase'));msg=str(e.get('msg',e.get('message','')))
   if isinstance(phase,str)and phase in allowed:phases.add(phase)
   for token,label in tokens.items():
    if token in msg:seen.add(label)
 result={'status':'V13_CLOUD_MILESTONES_READ_ONLY'if entries or seen else'V13_CLOUD_LOG_FORMAT_UNCONFIRMED_NOT_MILESTONE_EVIDENCE','build_id':build,'build_status':b['status'],'error_code':(b.get('error')or{}).get('errorCode'),'milestones':sorted(seen),'phases':sorted(phases),'entries_inspected':entries,'bytes_inspected':size,'response_formats':formats,'raw_messages_printed':False,'signed_urls_printed':False,'new_builds':0,'production_changed':False}
 name='BUILD-MILESTONES-LIGHT-'+datetime.now(timezone.utc).strftime('%Y%m%dT%H%M%S%fZ')+'.json'
 with(R/name).open('x')as f:json.dump(result,f,indent=2)
 print(json.dumps(result))
except Exception as e:
 print(json.dumps({'status':'BUILD_MILESTONE_READ_UNCONFIRMED','code':str(e)if isinstance(e,RuntimeError)and re.fullmatch('[A-Z_]+',str(e))else'NO_RAW_ERROR_OUTPUT','new_builds':0,'production_changed':False}));raise SystemExit(1)
