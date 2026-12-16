'use strict';
// Compile the existing official frontend, without any deployment or API calls.
const fs=require('node:fs'),path=require('node:path'),crypto=require('node:crypto'),{pathToFileURL}=require('node:url');
const B=path.resolve(__dirname,'../..'),root=path.join(B,'frontend'),out=path.join(B,'.build-private/manual-photo-official-admin-r1'),receipt=path.join(B,'docs/verification/manual-photo-official-admin-compile-20261211-r1.json');
const sha=b=>crypto.createHash('sha256').update(b).digest('hex'),need=(v,c)=>{if(!v)throw Error(c)};
async function main(){
 need(!fs.existsSync(out)&&!fs.existsSync(receipt),'PRESERVE_OFFICIAL_COMPILE');
 const inventory=[];function add(name){const p=path.join(root,name),s=fs.lstatSync(p);need(!s.isSymbolicLink(),'SOURCE_LINK_REFUSED');if(s.isDirectory())for(const n of fs.readdirSync(p).sort())add(name+'/'+n);else{need(s.isFile(),'REGULAR_SOURCE_REQUIRED');inventory.push({path:name,bytes:s.size,sha256:sha(fs.readFileSync(p))});}}
 for(const name of ['src','public','index.html','package.json','package-lock.json','vite.config.js','tailwind.config.js','postcss.config.js'])add(name);
 const binding=sha(JSON.stringify(inventory));fs.mkdirSync(out,{recursive:true});const envDir=path.join(out,'empty-build-env');fs.mkdirSync(envDir);
 const prior={};for(const k of Object.keys(process.env))if(k.startsWith('VITE_')){prior[k]=process.env[k];delete process.env[k];}
 Object.assign(process.env,{VITE_OFFICIAL_RELEASE:'1',VITE_RELEASE_SCOPE:'basic-ocr-manual-registration',VITE_RELEASE_APPROVAL_SHA256:binding,VITE_API_BASE_URL:'https://oroconnect.tech/api/index.php'});
 try{const{build}=await import(pathToFileURL(path.join(root,'node_modules/vite/dist/node/index.js')));await build({root,mode:'official-release',envDir,build:{outDir:out,emptyOutDir:false}});}
 finally{for(const k of Object.keys(process.env))if(k.startsWith('VITE_'))delete process.env[k];Object.assign(process.env,prior);}
 const files=[];function collect(p){for(const item of fs.readdirSync(p,{withFileTypes:true})){if(item.name==='empty-build-env')continue;const f=path.join(p,item.name);if(item.isDirectory())collect(f);else files.push({path:path.relative(out,f).replaceAll('\\','/'),bytes:fs.statSync(f).size,sha256:sha(fs.readFileSync(f))});}}collect(out);
 const js=files.filter(v=>v.path.endsWith('.js')).map(v=>fs.readFileSync(path.join(out,v.path),'utf8')).join('\n');
 need(js.includes('https://oroconnect.tech/api/index.php')&&js.includes('View authorized manual face photo'),'OFFICIAL_API_AND_REVIEW_UI_REQUIRED');
 need(!js.includes('http://127.0.0.1:33939/api/index.php')||js.includes('https://oroconnect.tech/api/index.php'),'NO_ENDPOINT_REPLACEMENT');
 for(const r of inventory)need(sha(fs.readFileSync(path.join(root,r.path)))===r.sha256,'SOURCE_CHANGED_DURING_BUILD');
 const value={status:'MANUAL_PHOTO_OFFICIAL_FRONTEND_COMPILE_PASS_NOT_DEPLOYED',source_inventory:inventory,source_binding_sha256:binding,public_binding_is_not_institutional_approval:true,output_directory:path.relative(B,out).replaceAll('\\','/'),files,production_changed:false,public_registration_enabled:false,sms_enabled:false};
 fs.writeFileSync(receipt,JSON.stringify(value,null,2)+'\n',{flag:'wx'});console.log(JSON.stringify({status:value.status,files:files.length,source_files:inventory.length,production_changed:false}));
}
main().catch(e=>{console.error(/^[A-Z0-9_]+$/.test(e.message)?e.message:'OFFICIAL_FRONTEND_COMPILE_STOP_PRESERVE');process.exitCode=1;});
