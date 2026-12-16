'use strict';
// Anonymous official HTTPS readback. Never installs, signs in, submits or changes a file remotely.
const fs=require('node:fs'),path=require('node:path'),crypto=require('node:crypto');
const base=path.resolve(__dirname,'..'),root=path.join(base,'releases/android-20261209-r6');
function check(v,c){if(!v)throw Error(c)}
async function main(){
  const v=JSON.parse(fs.readFileSync(path.join(root,'APK-VERIFICATION.json')));
  check(v.signature_cryptographically_verified&&v.preserved_signer_matches&&v.backend_configuration_static_verified,'VERIFIED_LOCAL_APK_REQUIRED');
  const receipt=path.join(base,'docs/verification/official-local-integration-20261208-r1/APK-ANONYMOUS-PUBLIC-READBACK.json');
  check(!fs.existsSync(receipt),'PRESERVE_EXISTING_PUBLIC_ACCEPTANCE');
  const origin='https://oroconnect.tech';
  const m=await fetch(origin+'/downloads/android-release.json',{credentials:'omit',redirect:'error',cache:'no-store',signal:AbortSignal.timeout(20000)});
  check(m.ok,'PUBLIC_METADATA_HTTP_REQUIRED');
  const raw=await m.text();check(raw.length<16384,'PUBLIC_METADATA_BOUND');const d=JSON.parse(raw);
  check(d.package===v.package&&d.version_code===11&&d.sha256===v.sha256&&d.bytes===v.bytes&&d.signer_sha256===v.signer_sha256&&d.api_base_url===v.api_base_url&&d.download_url==='/downloads/OroConnect.apk','PUBLIC_METADATA_MATCH_REQUIRED');
  const response=await fetch(origin+d.download_url,{credentials:'omit',redirect:'error',cache:'no-store',signal:AbortSignal.timeout(240000)});
  check(response.status===200&&response.body,'ANONYMOUS_APK_200_REQUIRED');
  check(response.headers.get('content-type')?.includes('application/vnd.android.package-archive'),'APK_MIME_REQUIRED');
  check(Number(response.headers.get('content-length'))===v.bytes,'APK_LENGTH_REQUIRED');
  const hash=crypto.createHash('sha256');let bytes=0;
  for await(const chunk of response.body){bytes+=chunk.length;check(bytes<=v.bytes,'APK_SIZE_BOUND');hash.update(chunk);}
  const digest=hash.digest('hex');check(bytes===v.bytes&&digest===v.sha256,'PUBLIC_APK_BYTES_AND_CHECKSUM_REQUIRED');
  const result={status:'VERIFIED_APK_ANONYMOUS_OFFICIAL_HTTPS_FULL_READBACK_PASS',build_id:v.build_id,package:v.package,version_code:11,bytes,sha256:digest,
    original_signature_verified_on_identical_local_bytes:true,api_base_url:v.api_base_url,stable_url:origin+d.download_url,expo_account_used:false,credentials_sent:false,redirects_allowed:false,
    physical_android_tested:false,website_button_dom_acceptance:'PENDING',production_changed:false};
  fs.writeFileSync(receipt,JSON.stringify(result,null,2)+'\n',{flag:'wx'});console.log(JSON.stringify(result));
}
main().catch(e=>{console.log(JSON.stringify({status:'PUBLIC_APK_ACCEPTANCE_STOP_PRESERVE',code:/^[A-Z_0-9]+$/.test(e.message)?e.message:'PUBLIC_HTTPS_UNCONFIRMED',production_changed:false}));process.exitCode=1});
