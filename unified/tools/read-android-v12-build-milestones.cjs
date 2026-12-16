'use strict';
// Read fixed milestones from this build's logs;never print raw logs or signed URLs.
const fs=require('node:fs'),path=require('node:path'),crypto=require('node:crypto');
const B=path.resolve(__dirname,'..'),R=path.join(B,'releases/android-v12-20261210-r1');
const CLI='C:/Users/USER/AppData/Local/npm-cache/_npx/6bc7bae5c2059953/node_modules/eas-cli';
const check=(v,c)=>{if(!v)throw Error(c);};
async function main(){
 check(crypto.createHash('sha256').update(fs.readFileSync(path.join(CLI,'bin/run'))).digest('hex')==='800289097b1a764555ac185515e3dd4d53b0a7966fdfbe60c3699667c241c68f','PINNED_CLI_REQUIRED');
 const submitted=JSON.parse(fs.readFileSync(path.join(R,'BUILD-SUBMISSION.json'))),id=submitted.builds?.[0]?.id;
 check(submitted.exit_code===0&&id==='1d425e4d-2500-44ae-9b5d-7a38e3f43d48','AUTHORIZED_BUILD_REQUIRED');
 check(!process.env.EXPO_TOKEN,'EXISTING_PRIVATE_SESSION_REQUIRED');
 const Session=require(path.join(CLI,'build/user/SessionManager')).default,secret=new Session(null).getSessionSecret();check(typeof secret==='string'&&secret.length>0,'PRIVATE_SESSION_REQUIRED');
 const query='query OroV12Milestones($id: ID!) { builds { byId(buildId:$id) { id status appIdentifier appBuildVersion app { id } logFiles error { errorCode } } } }';
 const res=await fetch('https://api.expo.dev/graphql',{method:'POST',redirect:'error',signal:AbortSignal.timeout(15000),headers:{'content-type':'application/json','expo-session':secret},body:JSON.stringify({query,variables:{id}})});
 check(res.ok,'BUILD_QUERY_FAILED');const result=await res.json(),b=result.data?.builds?.byId;
 check(!result.errors&&b?.id===id&&b.appIdentifier==='com.oroconnect.mobile'&&b.appBuildVersion==='12'&&b.app?.id==='611892ec-c705-455a-99dd-8983f07c95ae','BUILD_IDENTITY_REQUIRED');
 check(Array.isArray(b.logFiles)&&b.logFiles.length<=20,'BOUNDED_LOG_LIST_REQUIRED');
 const milestones=new Set(),phases=new Set();let bytes=0,entries=0;
 const allowed=new Set(['SETUP_ENV','SPIN_UP_BUILD_ENVIRONMENT','PREPARE_PROJECT','INSTALL_DEPENDENCIES','EAS_BUILD_POST_INSTALL_HOOK','PREBUILD','RESTORE_CACHE','PREPARE_CREDENTIALS','CONFIGURE_ANDROID','RUN_GRADLEW','UPLOAD_ARTIFACTS','CLEAN_UP']);
 for(const location of b.logFiles){
  const url=new URL(location);check(url.protocol==='https:'&&!url.username&&!url.password&&['storage.googleapis.com','artifacts.eascdn.net','expo.dev'].includes(url.hostname),'TRUSTED_LOG_HOST_REQUIRED');
  const response=await fetch(url,{redirect:'error',signal:AbortSignal.timeout(30000)});check(response.ok&&response.body,'LOG_READ_REQUIRED');
  const chunks=[];let length=0;for await(const chunk of response.body){length+=chunk.length;check(length<=12*1024**2,'BOUNDED_LOG_BYTES_REQUIRED');chunks.push(chunk);}bytes+=length;
  for(const line of Buffer.concat(chunks).toString('utf8').split('\n')){
   let e;try{e=JSON.parse(line);}catch{continue;}entries++;
   const phase=e.phase??e.buildPhase;if(allowed.has(phase))phases.add(phase);
   const msg=String(e.msg??e.message??'');
   if(msg.includes('ANDROID_NATIVE_TOOLCHAIN_REQUIRED_PACKAGES_AVAILABLE'))milestones.add('EXACT_ANDROID_SDK_HOOK_PASS');
   if(/^> Task :app:createBundleReleaseJsAndAssets(?:\s|$)/.test(msg))milestones.add('RELEASE_JS_BUNDLE_TASK_STARTED');
   if(/^> Task :oroconnect-kyc-native:compileReleaseKotlin(?:\s|$)/.test(msg))milestones.add('CUSTOM_CAMERA_RELEASE_KOTLIN_TASK_STARTED');
   if(msg.includes('BUILD SUCCESSFUL'))milestones.add('GRADLE_BUILD_SUCCESSFUL');
   if(msg.includes('BUILD FAILED'))milestones.add('GRADLE_BUILD_FAILED');
  }
 }
 const receipt={status:'EXISTING_V12_BUILD_MILESTONES_READ_ONLY',build_id:id,build_status:b.status,error_code:b.error?.errorCode??null,phases_seen:[...phases],milestones_seen:[...milestones],log_bytes_inspected:bytes,log_entries_inspected:entries,raw_messages_printed:false,signed_urls_printed:false,builds_submitted:0,production_changed:false};
 fs.writeFileSync(path.join(R,'BUILD-MILESTONES-'+Date.now()+'.json'),JSON.stringify(receipt,null,2)+'\n',{flag:'wx'});console.log(JSON.stringify(receipt));
}
main().catch(e=>{console.log(JSON.stringify({status:'BUILD_MILESTONES_READ_ONLY_STOP',code:/^[A-Z_]+$/.test(e.message)?e.message:'LOG_READ_UNCONFIRMED',builds_submitted:0,production_changed:false}));process.exitCode=1;});
