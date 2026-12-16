'use strict';
// Anonymous public HTTPS inspection only. No API calls, credentials or mutations.
const fs = require('node:fs');
const path = require('node:path');
async function get(url, limit) {
  const response = await fetch(url,{redirect:'error',credentials:'omit',signal:AbortSignal.timeout(15000)});
  if (!response.ok) throw new Error('PUBLIC_HTTP_STATUS_'+response.status);
  const chunks=[];let bytes=0;
  for await(const chunk of response.body){bytes+=chunk.length;if(bytes>limit)throw new Error('PUBLIC_RESPONSE_SIZE_STOP');chunks.push(chunk);}
  return {text:Buffer.concat(chunks).toString('utf8'),status:response.status,type:response.headers.get('content-type')};
}
async function main(){
  const origin='https://oroconnect.tech';
  const page=await get(origin+'/',2*1024*1024);
  const scripts=[...page.text.matchAll(/<script\b[^>]*\bsrc=["']([^"']+)["']/gi)].map(m=>new URL(m[1],origin));
  const observations=[];
  function extract(text,source){
    const links=[...new Set([...text.matchAll(/(?:https:\/\/[^\s"'<>`\\]+|\/[A-Za-z0-9_./-]+)\.apk(?:\?[^\s"'<>`\\]*)?/g)].map(m=>m[0]))];
    observations.push({source,apk_links:links,has_download_text:/download/i.test(text)});
  }
  extract(page.text,'homepage');
  for(const script of scripts.slice(0,6)){
    if(script.origin!==origin||!script.pathname.startsWith('/assets/')||!script.pathname.endsWith('.js'))continue;
    const r=await get(script,8*1024*1024);extract(r.text,script.pathname);
  }
  const output={status:'PUBLIC_WEBSITE_DOWNLOAD_INSPECTION_READ_ONLY',observed_at:new Date().toISOString(),
    homepage_status:page.status,homepage_content_type:page.type,observations,
    existing_apk_binary_verified:false,website_changed:false,database_connections:0};
  const root=path.resolve(__dirname,'../docs/verification/official-local-integration-20261208-r1');
  fs.writeFileSync(path.join(root,`PUBLIC-APK-LINKS-${Date.now()}.json`),JSON.stringify(output,null,2)+'\n',{flag:'wx'});
  console.log(JSON.stringify(output));
}
main().catch(error=>{console.log(JSON.stringify({status:'PUBLIC_INSPECTION_UNCONFIRMED',
  code:/^[A-Z][A-Z0-9_]{1,95}$/.test(error?.message||'')?error.message:'HTTPS_REQUEST_FAILED',website_changed:false}));process.exitCode=1;});
