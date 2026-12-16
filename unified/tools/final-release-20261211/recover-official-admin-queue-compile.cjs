'use strict';
// Recover only metadata for completed Vite output. No compiler/provider is run.
const fs=require('node:fs'),path=require('node:path'),crypto=require('node:crypto');
const B=path.resolve(__dirname,'../..'),root=path.join(B,'frontend'),output=path.join(root,'.build-private/final-official-basic-20261211-r3');
const dest=path.join(B,'docs/verification/final-official-basic-20261211-r3'),resource=JSON.parse(fs.readFileSync(path.join(B,'docs/verification/local-development-20261210/FINAL-OFFICIAL-BASIC-COMPILE-RESOURCE-r3.json')));
const sha=b=>crypto.createHash('sha256').update(b).digest('hex'),need=(v,c)=>{if(!v)throw Error(c)};
need(resource.status==='STOP_PRESERVE'&&resource.exit_code===1&&!fs.existsSync(dest),'PRESERVE_EXISTING_COMPILE_EVIDENCE');
const log=fs.readFileSync(path.join(B,'docs/verification/local-development-20261210/FINAL-OFFICIAL-BASIC-COMPILE-r3.log'),'utf8');
need(log.includes('built in ')&&log.includes('index-CIN6c-EH.js'),'COMPLETED_VITE_OUTPUT_REQUIRED');
const entries=[];
function add(name){
 const p=path.join(root,name),s=fs.lstatSync(p);need(!s.isSymbolicLink(),'SOURCE_SYMLINK_STOP');
 if(s.isDirectory())for(const child of fs.readdirSync(p).sort())add(name+'/'+child);
 else{need(s.isFile()&&!/\.(?:apk|jks|keystore|sql|env)$/i.test(name),'PUBLIC_SOURCE_SCOPE_REQUIRED');entries.push({path:name,bytes:s.size,sha256:sha(fs.readFileSync(p))})}
}
for(const n of ['src','public','index.html','package.json','package-lock.json','vite.config.js','postcss.config.js','tailwind.config.js'])add(n);
const sourcePin=sha(JSON.stringify(entries)),html=fs.readFileSync(path.join(output,'index.html'),'utf8');
const refs=[...html.matchAll(/(?:src|href)="(\/assets\/[^"?]+\.(?:js|css))"/g)].map(v=>v[1]);
need(refs.some(n=>n.endsWith('.js'))&&refs.some(n=>n.endsWith('.css')),'ASSETS_REQUIRED');
const assets=refs.map(route=>{const raw=fs.readFileSync(path.join(output,route.slice(1)));return{route,bytes:raw.length,sha256:sha(raw)}});
const js=refs.filter(n=>n.endsWith('.js')).map(n=>fs.readFileSync(path.join(output,n.slice(1)),'utf8')).join('\n');
need(js.includes(sourcePin),'EMBEDDED_BUILD_TIME_SOURCE_PIN_MUST_MATCH_CURRENT_EXACT_SOURCE');
need(js.includes('https://oroconnect.tech/api/index.php')&&js.includes('No registration submissions are available for this review queue.'),'OFFICIAL_QUEUE_ASSETS_REQUIRED');
need(js.includes('confirmed startup failure')&&!js.includes('LOCAL FICTIONAL FIXTURE')&&!js.includes('DEMO Linked Accounts'),'EXISTING_PUBLIC_PROFILE_REQUIRED');
fs.mkdirSync(dest);
const result={status:'FINAL_OFFICIAL_BASIC_ASSETS_COMPILE_PASS_NOT_DEPLOYED',source_files:entries.length,source_inventory_sha256:sourcePin,public_digest_is_not_approval:true,api:'https://oroconnect.tech/api/index.php',output_directory:path.relative(B,output).replaceAll('\\','/'),index_sha256:sha(Buffer.from(html)),assets,production_changed:false,apk_download_restored:false,backend_policy_activated:false,new_eas_builds:0,local_only_fictional_identity_interfaces:false,identity_interface_scope:'basic-ocr-manual-registration',metadata_recovery_only:true,original_driver_exit_code:1,completed_build_time_source_pin_reverified:true,missing_receipt_parent_observed:true,new_compile_invocations:0,remaining:'Affected compiled browser queue-state acceptance;native runtime and policy activation remain separate.'};
fs.writeFileSync(path.join(dest,'COMPILE.json'),JSON.stringify(result,null,2)+'\n',{flag:'wx'});
fs.writeFileSync(path.join(dest,'SOURCE-INVENTORY.json'),JSON.stringify(entries,null,2)+'\n',{flag:'wx'});
console.log(JSON.stringify(result));
