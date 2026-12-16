'use strict';
// Local official-endpoint compilation; neither an approval nor a deployment.
const fs=require('node:fs'),path=require('node:path'),crypto=require('node:crypto');
const {pathToFileURL}=require('node:url');
const B=path.resolve(__dirname,'..'),root=path.join(B,'frontend');
const local=process.argv[2]==='--local-inspection';
const officialReview=process.argv[2]==='--v14-official-review';
const redesigned=process.argv[3]==='--operational-redesign-r2';
const layoutRevision=['--fictional-identity-r4','--fictional-identity-r7'].includes(process.argv[3]);
const latestLayout=process.argv[3]==='--fictional-identity-r7';
const fictional=process.argv[3]==='--fictional-identity-r3'||layoutRevision;
if((process.argv.length>2&&!local&&!officialReview)||process.argv.length>4||(process.argv[3]&&!redesigned&&!fictional)||fictional&&!local||officialReview&&process.argv.length!==3)throw Error('KNOWN_BUILD_PROFILE_REQUIRED');
const output=path.join(root,'.build-private/'+(local?'document-pdf-followup-20261210-'+(latestLayout?'r7':layoutRevision?'r4':fictional?'r3':redesigned?'r2':'r1'):officialReview?'document-pdf-official-review-20261210-r1':'consolidated-local-20261210-r1'));
const receipt=path.join(B,'docs/verification/local-baseline-20261209/'+(local?(latestLayout?'DOCUMENT-PDF-LOCAL-R2-COMPILE.json':layoutRevision?'LOCALHOST-INSPECTION-R4-COMPILE.json':fictional?'LOCALHOST-INSPECTION-R3-COMPILE.json':redesigned?'LOCALHOST-INSPECTION-R2-COMPILE.json':'LOCALHOST-INSPECTION-COMPILE.json'):officialReview?'DOCUMENT-PDF-OFFICIAL-R1-COMPILE.json':'CONSOLIDATED-WEBSITE-COMPILE.json'));
const api=local?'http://127.0.0.1:33939/api/index.php':'https://oroconnect.tech/api/index.php';
const sha=b=>crypto.createHash('sha256').update(b).digest('hex');
function requireThat(v,c){if(!v)throw Error(c)}
async function main(){
 requireThat(!fs.existsSync(output)&&!fs.existsSync(receipt),'PRESERVE_PREVIOUS_CONSOLIDATED_COMPILE');
 const entries=[];
 function add(name){
  const p=path.join(root,name),s=fs.lstatSync(p);requireThat(!s.isSymbolicLink(),'SOURCE_SYMLINK_STOP');
  if(s.isDirectory())for(const child of fs.readdirSync(p).sort())add(name+'/'+child);
  else {requireThat(s.isFile()&&!/\.(?:apk|jks|keystore|sql|env)$/i.test(name),'PUBLIC_SOURCE_SCOPE_REQUIRED');entries.push({path:name,bytes:s.size,sha256:sha(fs.readFileSync(p))});}
 }
 for(const name of ['src','public','index.html','package.json','package-lock.json','vite.config.js','postcss.config.js','tailwind.config.js'])add(name);
 const sourcePin=sha(JSON.stringify(entries));fs.mkdirSync(output,{recursive:true});
 const envDir=path.join(output,'empty-build-env');fs.mkdirSync(envDir);
 const prior={};for(const key of Object.keys(process.env))if(key.startsWith('VITE_')){prior[key]=process.env[key];delete process.env[key]}
 Object.assign(process.env,{VITE_RELEASE_SCOPE:fictional?'isolated-development':'core-services-kyc-disabled',VITE_OFFICIAL_RELEASE:'1',
  VITE_RELEASE_APPROVAL_SHA256:sourcePin,VITE_API_BASE_URL:api,...(local?{VITE_OFFICIAL_RELEASE:'0',VITE_LOCAL_FICTIONAL:'1'}:{})});
 try{
  const {build}=await import(pathToFileURL(path.join(root,'node_modules/vite/dist/node/index.js')));
  await build({root,mode:local?'unified':'official-release',envDir,build:{outDir:output,emptyOutDir:false}});
 }finally{
  for(const key of Object.keys(process.env))if(key.startsWith('VITE_'))delete process.env[key];Object.assign(process.env,prior);
 }
 const html=fs.readFileSync(path.join(output,'index.html'),'utf8');
 const refs=[...html.matchAll(/(?:src|href)="(\/assets\/[^"?]+\.(?:js|css))"/g)].map(v=>v[1]);
 requireThat(refs.some(v=>v.endsWith('.js'))&&refs.some(v=>v.endsWith('.css')),'BUILT_ASSETS_REQUIRED');
 const assets=refs.map(route=>{const p=path.join(output,route.slice(1));const raw=fs.readFileSync(p);return{route,bytes:raw.length,sha256:sha(raw)}});
 const js=refs.filter(v=>v.endsWith('.js')).map(route=>fs.readFileSync(path.join(output,route.slice(1)),'utf8')).join('\n');
 requireThat(js.includes(api),'EXPLICIT_PROFILE_API_REQUIRED');
 requireThat(js.includes('confirmed startup failure'),'FAILED_V11_NOTICE_MUST_REMAIN');
 requireThat(!js.includes('LOCAL FICTIONAL FIXTURE')&&!js.includes('DEMO Linked Accounts'),'TESTING_INTERFACE_MUST_NOT_BE_PUBLIC');
 for(const entry of entries)requireThat(sha(fs.readFileSync(path.join(root,entry.path)))===entry.sha256,'SOURCE_CHANGED_DURING_COMPILE');
 const result={status:'CONSOLIDATED_LOCAL_WEBSITE_COMPILE_PASS_NOT_DEPLOYED',source_files:entries.length,
  source_inventory_sha256:sourcePin,public_digest_is_not_approval:true,api,
  output_directory:path.relative(B,output).replaceAll('\\','/'),index_sha256:sha(Buffer.from(html)),assets,
  production_changed:false,apk_download_restored:false,backend_policy_activated:false,new_eas_builds:0,
  local_only_fictional_identity_interfaces:fictional,identity_interface_scope:fictional?'isolated-development':'core-services-kyc-disabled',
  remaining:'Compiled-asset visual acceptance and coherent reviewed release admission;Android runtime and policy activation gates remain separate.'};
 fs.writeFileSync(receipt,JSON.stringify(result,null,2)+'\n',{flag:'wx'});
 fs.writeFileSync(receipt.replace('-COMPILE.json','-SOURCE-INVENTORY.json'),JSON.stringify(entries,null,2)+'\n',{flag:'wx'});
 console.log(JSON.stringify(result));
}
main().catch(e=>{console.log(JSON.stringify({status:'CONSOLIDATED_LOCAL_COMPILE_STOP_PRESERVE',
 code:/^[A-Z][A-Z0-9_]+$/.test(e?.message||'')?e.message:'COMPILATION_UNCONFIRMED',production_changed:false}));process.exitCode=1});
