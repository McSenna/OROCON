'use strict';
// Metadata query only. No source upload, build, credentials download or mutation.
const fs=require('node:fs'),path=require('node:path'),crypto=require('node:crypto');
const B=path.resolve(__dirname,'..'),CLI='C:/Users/USER/AppData/Local/npm-cache/_npx/6bc7bae5c2059953/node_modules/eas-cli';
const O=path.join(B,'docs/verification/android-runtime-crash-20261209/EAS-V10-V11-PROVENANCE.json');
const ids=['f61f832c-1db6-423b-9612-970c4abfc81e','71dc3096-8127-4a3e-bba1-c6ae71967c58'];
const query=`query OroConnectExistingBuildProvenance($old:ID!,$latest:ID!){
 meActor{__typename ... on User{username}}
 builds{old:byId(buildId:$old){id status platform appIdentifier sdkVersion appVersion appBuildVersion gitCommitHash createdAt completedAt app{id slug ownerAccount{name}}}
 latest:byId(buildId:$latest){id status platform appIdentifier sdkVersion appVersion appBuildVersion gitCommitHash createdAt completedAt app{id slug ownerAccount{name}}}}
}`;
function check(v,c){if(!v)throw Error(c);}
async function main(){
 check(!fs.existsSync(O),'PRESERVE_EXISTING_PROVENANCE');
 for(const [name,pin]of Object.entries({'bin/run':'800289097b1a764555ac185515e3dd4d53b0a7966fdfbe60c3699667c241c68f','package.json':'30ee6f454a8b665fff1f17c20b8dd3489d7ef5b6c514eabbe298eb9c236ff39f'}))
  check(crypto.createHash('sha256').update(fs.readFileSync(path.join(CLI,name))).digest('hex')===pin,'CLI_CUSTODY_REQUIRED');
 check(!process.env.EXPO_TOKEN,'EXISTING_SESSION_ONLY');
 const ast=require(path.join(CLI,'../graphql')).parse(query);
 check(ast.definitions.length===1&&ast.definitions[0].operation==='query','READ_ONLY_REQUIRED');
 const Session=require(path.join(CLI,'build/user/SessionManager')).default;
 const secret=new Session(null).getSessionSecret();check(typeof secret==='string'&&secret.length>0,'PRIVATE_SESSION_REQUIRED');
 const r=await fetch('https://api.expo.dev/graphql',{method:'POST',redirect:'error',signal:AbortSignal.timeout(15000),headers:{'Content-Type':'application/json','expo-session':secret},body:JSON.stringify({query,variables:{old:ids[0],latest:ids[1]}})});
 check(r.ok,'EAS_METADATA_HTTP_UNCONFIRMED');const body=await r.json();check(!body.errors&&body.data,'EAS_METADATA_QUERY_UNCONFIRMED');
 check(body.data.meActor?.username==='ianjames123','OWNER_MISMATCH');
 const builds=[body.data.builds?.old,body.data.builds?.latest];
 builds.forEach((v,i)=>check(v?.id===ids[i]&&v.status==='FINISHED'&&v.platform==='ANDROID'&&v.appIdentifier==='com.oroconnect.mobile'&&String(v.appBuildVersion)===String(i+10)&&v.app?.id==='611892ec-c705-455a-99dd-8983f07c95ae'&&v.app.ownerAccount.name==='ianjames123','BUILD_IDENTITY_MISMATCH'));
 const report={status:'EXISTING_APK_BUILD_PROVENANCE_READ_ONLY',builds,exact_source_archive_binding:'NOT_ESTABLISHED_BY_GIT_COMMIT_METADATA',source_uploads:0,builds_submitted:0,credential_downloads:0,automatic_retry:false};
 fs.writeFileSync(O,JSON.stringify(report,null,2)+'\n',{flag:'wx'});console.log(JSON.stringify(report));
}
main().catch(e=>{console.log(JSON.stringify({status:'PROVENANCE_STOP_NO_BUILD',code:/^[A-Z_]+$/.test(e.message)?e.message:'UNCONFIRMED_NO_PRIVATE_OUTPUT',automatic_retry:false}));process.exitCode=1;});
