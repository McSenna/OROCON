'use strict';
// Local compilation only. The public source digest is not live deployment approval.
const fs = require('node:fs');
const path = require('node:path');
const crypto = require('node:crypto');
const {pathToFileURL} = require('node:url');
const root = path.resolve(__dirname,'../frontend');
const output = path.join(root,'.build-private/admin-complete-correction-compile-20261209-r1');
const receipt = path.resolve(__dirname,'../docs/verification/official-local-integration-20261208-r1/ADMIN-COMPLETE-CORRECTION-R1-WEBSITE-COMPILE.json');
function requireThat(v,code){if(!v)throw new Error(code);}
async function main(){
  requireThat(!fs.existsSync(output)&&!fs.existsSync(receipt),'PRESERVE_EXISTING_WEBSITE_COMPILE');
  const entries=[];
  function add(name){
    const file=path.join(root,name); const s=fs.lstatSync(file);
    requireThat(!s.isSymbolicLink(),'SOURCE_SYMLINK_STOP');
    if(s.isDirectory())for(const leaf of fs.readdirSync(file).sort())add(name+'/'+leaf);
    else {
      requireThat(s.isFile()&&!/\.(?:apk|jks|keystore|sql|env)$/i.test(name),'PUBLIC_SOURCE_SCOPE_STOP');
      entries.push({path:name,bytes:s.size,sha256:crypto.createHash('sha256').update(fs.readFileSync(file)).digest('hex')});
    }
  }
  for(const name of ['src','public','index.html','package.json','package-lock.json','vite.config.js','postcss.config.js','tailwind.config.js'])add(name);
  const inventory=JSON.stringify(entries);
  const sourcePin=crypto.createHash('sha256').update(inventory).digest('hex');
  fs.mkdirSync(output,{recursive:true});
  const envDir=path.join(output,'empty-build-env');fs.mkdirSync(envDir);
  const prior={};for(const key of Object.keys(process.env))if(key.startsWith('VITE_')){prior[key]=process.env[key];delete process.env[key];}
  Object.assign(process.env,{VITE_RELEASE_SCOPE:'core-services-kyc-disabled',VITE_OFFICIAL_RELEASE:'1',VITE_RELEASE_APPROVAL_SHA256:sourcePin,VITE_API_BASE_URL:'https://oroconnect.tech/api/index.php'});
  try {
    const {build}=await import(pathToFileURL(path.join(root,'node_modules/vite/dist/node/index.js')));
    await build({root,mode:'official-release',envDir,build:{outDir:output,emptyOutDir:false}});
  } finally {
    for(const key of Object.keys(process.env))if(key.startsWith('VITE_'))delete process.env[key];
    Object.assign(process.env,prior);
  }
  const result={status:'ADMIN_COMPLETE_CORRECTION_WEBSITE_COMPILE_PASS_NOT_DEPLOYED',source_files:entries.length,
    source_inventory_sha256:sourcePin,build_time_pin_purpose:'PUBLIC_SOURCE_DIGEST_NOT_INSTITUTIONAL_OR_PRODUCTION_APPROVAL',
    api_base_url:'https://oroconnect.tech/api/index.php',output_directory:path.relative(root,output).replaceAll('\\','/'),
    stable_download_url:'https://oroconnect.tech/downloads/OroConnect.apk',
    public_release_metadata_bundled:false,apk_published:false,existing_live_link_changed:false,
    production_deployed:false,network_requests:0};
  fs.writeFileSync(receipt,JSON.stringify(result,null,2)+'\n',{flag:'wx'});
  fs.writeFileSync(receipt.replace('-COMPILE.json','-SOURCE-INVENTORY.json'),inventory+'\n',{flag:'wx'});
  console.log(JSON.stringify(result));
}
main().catch(e=>{console.log(JSON.stringify({status:'WEBSITE_COMPILE_STOP_PRESERVE',
  code:/^[A-Z][A-Z0-9_]{1,95}$/.test(e?.message||'')?e.message:'LOCAL_COMPILATION_UNCONFIRMED',production_changed:false}));process.exitCode=1;});
