"""Small read-only Expo query using the same existing CLI session.
No Node CLI tree,login,project mutation,submission,cancel or credential download.
Never prints session data,raw responses or artifact URLs.
"""
from pathlib import Path
from datetime import datetime,timezone
import json,os,re,stat,urllib.request
B=Path(__file__).resolve().parents[2];R=B/'releases/android-final-v17-20261211-r3'
phase='PRIVATE_SESSION_ADMISSION'
def require(v,c):
 if not v:raise RuntimeError(c)
class NoRedirect(urllib.request.HTTPRedirectHandler):
 def redirect_request(self,*args,**kwargs):return None
def main():
 global phase
 require(not any(os.environ.get(k)for k in ['EXPO_TOKEN','EXPO_STAGING','EXPO_LOCAL']),'EXISTING_PRODUCTION_EXPO_SESSION_REQUIRED')
 submitted=json.loads((R/'BUILD-SUBMISSION.json').read_bytes());build=submitted['builds'][0]['id'];require(submitted['status']=='BUILD_SUBMITTED_NOT_YET_COMPLETED'and len(submitted['builds'])==1 and submitted['builds'][0]['version']=='17'and submitted['source_inventory_sha256']=='668a884cebbc875f9990339d94ae2195342172db191fc16f9dc7b2cebfa9b736','EXACT_AUTHORIZED_V17_BUILD_REQUIRED')
 require(submitted['exit_code']==0 and bool(re.fullmatch('[a-f0-9-]{36}',build)),'AUTHORIZED_SUBMISSION_REQUIRED')
 # eas-cli27.9.0 build/user/SessionManager.js and build/utils/paths.js were read:
 # getSessionSecret() reads auth.sessionSecret from this unchanged state file.
 state=Path('C:/Users/USER/.expo/state.json');s=state.lstat()
 require(state.resolve()==state and stat.S_ISREG(s.st_mode)and not state.is_symlink()and s.st_size<=65536,'PRIVATE_EXPO_SESSION_FILE_REQUIRED')
 auth=json.loads(state.read_bytes()).get('auth',{});secret=auth.get('sessionSecret')
 require(auth.get('username','').lower()=='ianjames123'and isinstance(secret,str)and len(secret)>0,'EXISTING_AUTHORIZED_EXPO_SESSION_REQUIRED')
 query='query OroV17LightStatus($id: ID!) { builds { byId(buildId:$id) { id status platform appIdentifier appBuildVersion buildProfile completedAt queuePosition estimatedWaitTimeLeftSeconds app { id slug ownerAccount { name } } error { errorCode } artifacts { applicationArchiveUrl buildUrl } } } }'
 require(query.startswith('query ')and'mutation'not in query,'READ_ONLY_GRAPHQL_QUERY_REQUIRED')
 phase='AUTHENTICATED_READ_ONLY_QUERY'
 request=urllib.request.Request('https://api.expo.dev/graphql',data=json.dumps({'query':query,'variables':{'id':build}}).encode(),headers={'content-type':'application/json','expo-session':secret,'User-Agent':'undici','Accept':'application/json'},method='POST')
 with urllib.request.build_opener(NoRedirect()).open(request,timeout=20)as response:
  raw=response.read(1048577);require(len(raw)<=1048576,'BOUNDED_METADATA_REQUIRED')
 phase='METADATA_IDENTITY_VALIDATION'
 result=json.loads(raw);require(not result.get('errors'),'BUILD_METADATA_QUERY_UNCONFIRMED');b=result['data']['builds']['byId']
 require(b['id']==build and b['platform']=='ANDROID'and b['appIdentifier']=='com.oroconnect.mobile'and b['appBuildVersion']=='17'and b['buildProfile']=='consolidated-release'and b['app']['id']=='611892ec-c705-455a-99dd-8983f07c95ae'and b['app']['ownerAccount']['name']=='ianjames123','BUILD_IDENTITY_MISMATCH')
 now=datetime.now(timezone.utc);suffix=now.strftime('%Y%m%dT%H%M%S%fZ')
 safe={'status':'EXISTING_APK_BUILD_READ_ONLY','observed_at':now.isoformat(),'build_id':build,'build_status':b['status'],'package':b['appIdentifier'],'version_code':'17','completed_at':b['completedAt'],'error_code':(b.get('error')or{}).get('errorCode'),'queue_position':b['queuePosition'],'estimated_wait_seconds':b['estimatedWaitTimeLeftSeconds'],'artifact_available':bool((b.get('artifacts')or{}).get('applicationArchiveUrl')or(b.get('artifacts')or{}).get('buildUrl')),'new_build_submitted':False,'credentials_changed':False,'production_changed':False,'automatic_retry':False}
 with(R/('BUILD-STATUS-LIGHT-'+suffix+'.json')).open('x',encoding='utf-8')as f:json.dump(safe,f,indent=2)
 if b['status']=='FINISHED':
  with(R/('BUILD-ARTIFACT-METADATA-LIGHT-'+suffix+'.json')).open('x',encoding='utf-8')as f:json.dump({'build_id':build,'artifacts':b['artifacts']},f,indent=2)
 print(json.dumps(safe))
if __name__=='__main__':
 try:main()
 except Exception as e:
  code=str(e)if isinstance(e,RuntimeError)and re.fullmatch('[A-Z_]+',str(e))else'BUILD_METADATA_READ_UNCONFIRMED'
  print(json.dumps({'status':'READ_ONLY_STOP_NO_BUILD_RETRY','code':code,'phase':phase,'error_class':type(e).__name__,'http_status':e.code if isinstance(getattr(e,'code',None),int)else None,'new_build_submitted':False,'production_changed':False}));raise SystemExit(1)
