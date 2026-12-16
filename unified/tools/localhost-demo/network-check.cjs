'use strict';
const fs=require('node:fs'),path=require('node:path'),os=require('node:os');
const root=require('./local-root.cjs'),c=JSON.parse(fs.readFileSync(path.join(root,'configuration.json'))),host=c.lan_development.host,checks=[];
async function main(){
 const api=await fetch(`http://${host}:33939/api/index.php/csrf-token`,{signal:AbortSignal.timeout(10000)});const json=await api.json();checks.push({name:'API responds at LAN IP',pass:api.status===200&&/^[a-f0-9]{64}$/.test(json.data?.csrf_token)});
 const status=await fetch(`http://${host}:8082/status`,{signal:AbortSignal.timeout(15000)});checks.push({name:'Metro listening on LAN',pass:status.status===200&&(await status.text()).includes('packager-status:running')});
 const r=await fetch(`http://${host}:8082/`,{headers:{'expo-platform':'android','expo-protocol-version':'1','accept':'application/expo+json,application/json'},signal:AbortSignal.timeout(30000)});const raw=await r.text();let manifest;try{manifest=JSON.parse(raw);}catch{throw Error('Expo Android manifest is not JSON');}
 const extra=manifest.extra?.expoClient?.extra??manifest.extra;
 checks.push({name:'Expo Android development manifest',pass:r.status===200});
 checks.push({name:'Expo points to local API',pass:extra?.apiBase===`http://${host}:33939/api/index.php`});
 checks.push({name:'Expo uses fictional mode with biometrics disabled',pass:extra?.fictionalOnly===true&&extra?.genuineBiometricCallsAuthorized===false});
 return {manifest:{status:r.status,apiBase:extra?.apiBase,launchAsset:manifest.launchAsset?.url},host};
}
main().then(meta=>finish(null,meta)).catch(e=>finish(e));function finish(error,meta){const report={status:!error&&checks.every(c=>c.pass)?'PASS':'FAIL',checks,...meta,error:error?.message||null,physical_android_tested:false,firewall_or_phone_connectivity_confirmed:false,production_requests:0};fs.writeFileSync(path.join(__dirname,'results/network.json'),JSON.stringify(report,null,2));console.log(JSON.stringify(report));if(report.status!=='PASS')process.exitCode=1;}
