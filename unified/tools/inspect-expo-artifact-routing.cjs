'use strict';
// Diagnose only the saved Expo artifact redirect; never download APK bytes.
const fs=require('node:fs'),path=require('node:path');
const root=path.resolve(__dirname,'../releases/android-20261209-r6');
async function main(){
  const files=fs.readdirSync(root).filter(n=>/^BUILD-ARTIFACT-METADATA-\d+\.json$/.test(n)).sort();
  const saved=JSON.parse(fs.readFileSync(path.join(root,files.at(-1))));
  if(saved.build_id!=='71dc3096-8127-4a3e-bba1-c6ae71967c58')throw Error('BUILD_IDENTITY_REQUIRED');
  let url=new URL(saved.artifacts.applicationArchiveUrl);
  if(url.protocol!=='https:'||url.hostname!=='expo.dev'||url.username||url.password)throw Error('EXPO_SOURCE_REQUIRED');
  const hops=[];
  for(let n=0;n<4;n++){
    if(!['expo.dev','api.expo.dev','artifacts.eascdn.net','wf-artifacts.eascdn.net','storage.googleapis.com','exp.host'].includes(url.hostname)||url.protocol!=='https:'||url.username||url.password)break;
    const r=await fetch(url,{method:'HEAD',redirect:'manual',signal:AbortSignal.timeout(20000)});
    const dest=r.headers.get('location'),next=dest?new URL(dest,url):null;
    hops.push({source_hostname:url.hostname,http_status:r.status,destination_hostname:next?.hostname??null,destination_scheme:next?.protocol??null,destination_has_userinfo:!!(next?.username||next?.password)});
    if(!next)break;url=next;
  }
  const result={status:'SAVED_EXPO_ARTIFACT_REDIRECT_CHAIN_METADATA_ONLY',hops,artifact_downloaded:false,production_changed:false};
  fs.writeFileSync(path.join(root,'ARTIFACT-REDIRECT-CHAIN-'+Date.now()+'.json'),JSON.stringify(result,null,2)+'\n',{flag:'wx'});
  console.log(JSON.stringify(result));
}
main().catch(()=>{console.log('ARTIFACT_REDIRECT_DIAGNOSTIC_UNCONFIRMED_NO_URL_PRINTED');process.exitCode=1});
