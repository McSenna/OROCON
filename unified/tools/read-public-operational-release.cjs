'use strict';
// Public static HTTPS only. No authentication, database query or model request.
const fs=require('node:fs'),path=require('node:path'),crypto=require('node:crypto');
const base=path.resolve(__dirname,'..'),sha=b=>crypto.createHash('sha256').update(b).digest('hex');
async function main(){
  const r9=process.argv.length===3&&process.argv[2]==='--release=r9';
  if(process.argv.length!==2&&!r9)throw Error('SUPPORTED_PUBLIC_RELEASE_REQUIRED');
  const origin='https://oroconnect.tech';
  const r=await fetch(origin+'/',{credentials:'omit',redirect:'error',cache:'no-store',signal:AbortSignal.timeout(20000)});
  if(r.status!==200)throw Error('PUBLIC_HOMEPAGE_200_REQUIRED');
  const raw=Buffer.from(await r.arrayBuffer());if(raw.length>1048576)throw Error('PUBLIC_HTML_BOUND');
  const html=raw.toString(),names=[...html.matchAll(/(?:src|href)="(\/assets\/[^" ]+\.(?:js|css))"/g)].map(m=>m[1]);
  const observed=[];
  for(const name of names){
    const q=await fetch(origin+name,{credentials:'omit',redirect:'error',cache:'no-store',signal:AbortSignal.timeout(20000)});
    if(!q.ok)throw Error('PUBLIC_ASSET_200_REQUIRED');
    const bytes=Buffer.from(await q.arrayBuffer());if(bytes.length>4194304)throw Error('PUBLIC_ASSET_BOUND');
    observed.push({path:name,bytes:bytes.length,sha256:sha(bytes)});
  }
  const packet=path.join(base,'releases',r9?'production-chart-schedule-20261209-r1':'production-operational-ui-20261209-r1');
  const expected=new Map(JSON.parse(fs.readFileSync(path.join(packet,'BASE-SOURCE-INVENTORY.json'))).map(v=>[v.path,v]));
  for(const item of JSON.parse(fs.readFileSync(path.join(packet,'PATCH-INVENTORY.json'))))expected.set(item.path,item);
  const candidate=[...expected.values()];
  const candidate_matches=sha(raw)===candidate.find(v=>v.path==='public/index.html').sha256&&observed.every(v=>candidate.some(p=>p.path==='public'+v.path&&p.sha256===v.sha256));
  const result={status:'OFFICIAL_PUBLIC_STATIC_READBACK',observed_at:new Date().toISOString(),homepage_status:r.status,homepage_sha256:sha(raw),observed_assets:observed,[r9?'chart_schedule_r9_candidate_matches':'operational_ui_r8_candidate_matches']:candidate_matches,credentials_used:false,protected_endpoints_requested:0,model_requests:0,production_changed:false};
  const out=path.join(base,'docs/verification/official-local-integration-20261208-r1/PUBLIC-OPERATIONAL-READBACK-'+Date.now()+'.json');fs.writeFileSync(out,JSON.stringify(result,null,2)+'\n',{flag:'wx'});console.log(JSON.stringify(result));
}
main().catch(e=>{console.log(JSON.stringify({status:'PUBLIC_STATIC_READBACK_UNCONFIRMED',code:/^[A-Z_0-9]+$/.test(e.message)?e.message:'HTTPS_UNCONFIRMED'}));process.exitCode=1});
