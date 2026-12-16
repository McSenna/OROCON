'use strict';
// Actual existing local administrator and real API. One exact fictional rejection.
const fs=require('node:fs'),path=require('node:path'),{spawn}=require('node:child_process');
const root=process.argv[2],B=path.resolve(__dirname,'../..'),d=path.join(root,'manual-photo-local');
const revision=process.argv[3]||'r1';if(!['r1','r2','r3'].includes(revision))throw Error('NAMED_BROWSER_CORRECTION_REQUIRED');
const auth=JSON.parse(fs.readFileSync(path.join(d,'BROWSER-AUTH.PRIVATE.json'))),O=path.join(B,'docs/verification/manual-photo-admin-browser-20261211-'+revision);
const need=(v,c)=>{if(!v)throw Error(c)},delay=ms=>new Promise(r=>setTimeout(r,ms));
need(auth.fictional_only===true&&auth.email.startsWith('manual-reject-')&&auth.email.endsWith('@fixture.invalid')&&/^[a-f0-9]{32}$/.test(auth.intake),'EXACT_FICTIONAL_REJECTION_REQUIRED');
need(!fs.existsSync(O),'PRESERVE_BROWSER_RESULT');fs.mkdirSync(O);
let browser,ws,number=0,posts=0,phase='START';const pending=new Map(),errors=[],results=[];
const reason='FICTIONAL ACCEPTANCE: manual document and face-photo review rejected this synthetic test application.';
async function main(){
 const profile=path.join(d,'photo-browser-profile-'+revision);need(!fs.existsSync(profile),'PRESERVE_BROWSER_PROFILE');phase='OWNED_BROWSER_START';
 browser=spawn(revision==='r3'?'C:/Program Files/Google/Chrome/Application/chrome.exe':'C:/Program Files (x86)/Microsoft/Edge/Application/msedge.exe',['--headless=new','--no-first-run','--disable-gpu','--renderer-process-limit=1','--js-flags=--max-old-space-size=128','--disable-background-networking','--disable-extensions','--disable-sync','--disable-component-update','--remote-debugging-address=127.0.0.1','--remote-debugging-port=0','--user-data-dir='+profile,'about:blank'],{windowsHide:true,stdio:'ignore'});
 let port;
 for(let n=0;n<120;n++){try{port=Number(fs.readFileSync(path.join(profile,'DevToolsActivePort'),'utf8').split('\n')[0]);if(port>0)break;}catch{}await delay(150);}
 need(port>0,'OWNED_BROWSER_REQUIRED');let targets;phase='DEVTOOLS_READINESS';
 for(let n=0;n<60;n++){try{targets=await(await fetch('http://127.0.0.1:'+port+'/json',{signal:AbortSignal.timeout(1000)})).json();if(targets.some(v=>v.type==='page'&&v.webSocketDebuggerUrl))break;}catch{}await delay(150);}
 need(targets?.some(v=>v.type==='page'&&v.webSocketDebuggerUrl),'OWNED_PAGE_TARGET_REQUIRED');phase='DEVTOOLS_SOCKET';
 ws=new WebSocket(targets.find(v=>v.type==='page').webSocketDebuggerUrl);await new Promise((resolve,reject)=>{ws.onopen=resolve;ws.onerror=reject});
 const call=(method,params={})=>new Promise((resolve,reject)=>{const id=++number,timer=setTimeout(()=>{pending.delete(id);reject(Error('BROWSER_PROTOCOL_TIMEOUT_'+method.toUpperCase().replace(/[^A-Z]/g,'_')))},30000);pending.set(id,{resolve,reject,timer});ws.send(JSON.stringify({id,method,params}));});
 ws.onmessage=event=>{
  const m=JSON.parse(event.data);
  if(m.id){const p=pending.get(m.id);if(p){clearTimeout(p.timer);pending.delete(m.id);m.error?p.reject(Error('BROWSER_PROTOCOL_ERROR')):p.resolve(m.result);}return;}
  if(m.method==='Runtime.exceptionThrown')errors.push('RENDER_EXCEPTION');
  if(m.method==='Fetch.requestPaused'){
   const r=m.params,u=new URL(r.request.url);let allowed=u.origin==='http://127.0.0.1:33940'&&r.request.method==='GET';
   if(u.origin==='http://127.0.0.1:33939'&&['GET','OPTIONS'].includes(r.request.method)){
    allowed=true;
    if(/basic-(?:evidence|manual-photo)$/.test(u.pathname))allowed=u.searchParams.get('intake_id')===auth.intake
      &&(u.searchParams.get('evidence_id')===auth.evidence_id||u.searchParams.get('photo_id')===auth.photo_id);
   }
   if(u.origin==='http://127.0.0.1:33939'&&u.pathname==='/api/index.php/admin/registration-intake/basic-decision'&&r.request.method==='POST'&&posts===0){
    try{const body=JSON.parse(r.request.postData);allowed=body.intake_id===auth.intake&&body.revision===1&&body.decision==='reject'&&body.reason===reason&&body.resident_id===null&&body.manual_photo_reviewed===false;
     if(allowed)posts++;
    }catch{allowed=false;}
   }
   void call(allowed?'Fetch.continueRequest':'Fetch.failRequest',allowed?{requestId:r.requestId}:{requestId:r.requestId,errorReason:'BlockedByClient'}).catch(()=>{});
  }
 };
 phase='BROWSER_PROTOCOL';await call('Network.enable');await call('Runtime.enable');await call('Page.enable');
 await call('Fetch.enable',{patterns:[{urlPattern:'http://*'},{urlPattern:'https://*'}]});await call('Network.setCookies',{cookies:auth.cookies});
 await call('Emulation.setDeviceMetricsOverride',{width:1440,height:1100,deviceScaleFactor:1,mobile:false});
 const evaluate=async expression=>(await call('Runtime.evaluate',{expression,returnByValue:true,awaitPromise:true})).result.value;
 async function until(expression,code){for(let n=0;n<100;n++){if(await evaluate(expression))return;await delay(100);}throw Error(code);}
 phase='EXISTING_ADMIN_RENDER';await call('Page.navigate',{url:'http://127.0.0.1:33940/registration-intake'});
 await until(`(()=>{const b=[...document.querySelectorAll('main button')].find(e=>e.textContent.trim()===${JSON.stringify('Review intake '+auth.intake)});if(!b)return false;b.click();return true})()`,'EXACT_PENDING_APPLICATION_REQUIRED');
 await until(`!!document.querySelector('[aria-label="Basic manual registration review"]')?.textContent.includes('Masterlist check:')`,'ACTUAL_MANUAL_CONTEXT_REQUIRED');
 phase='PROTECTED_PHOTO_VIEWS';for(const label of ['View authorized front evidence','View authorized manual face photo']){
  need(await evaluate(`(()=>{const b=[...document.querySelectorAll('button')].find(e=>e.textContent===${JSON.stringify(label)});if(!b||b.disabled)return false;b.click();return true})()`),'PHOTO_VIEW_CONTROL_REQUIRED');
  await until(`(()=>{const image=[...document.querySelectorAll('img')].find(e=>e.alt===${JSON.stringify(label.includes('front')?'Authorized front identity evidence':'Authorized face photo for manual visual review')});return !!image&&image.complete&&image.naturalWidth>0})()`,'ACTUAL_AUTHORIZED_IMAGE_REQUIRED');
 }
 phase='RESPONSIVE_PHOTO_LAYOUT';for(const width of [1440,390]){
  await call('Emulation.setDeviceMetricsOverride',{width,height:1100,deviceScaleFactor:1,mobile:width<600});await delay(250);
  const row=await evaluate(`(()=>{const s=document.querySelector('[aria-label="Basic manual registration review"]');const imgs=[...s.querySelectorAll('img')];return{width:innerWidth,both_authorized_photos_loaded:imgs.length===2&&imgs.every(e=>e.complete&&e.naturalWidth>0),horizontal_overflow:document.documentElement.scrollWidth>innerWidth,photo_attestation_visible:s.querySelectorAll('input[type=checkbox]').length===4,unattested_approval_disabled:[...s.querySelectorAll('button')].find(e=>e.textContent==='Approve basic registration')?.disabled===true}})()`);
  need(row.both_authorized_photos_loaded&&!row.horizontal_overflow&&row.photo_attestation_visible&&row.unattested_approval_disabled,'PHOTO_LAYOUT_ACCEPTANCE_REQUIRED');results.push(row);
  const picture=await call('Page.captureScreenshot',{format:'png'});fs.writeFileSync(path.join(O,'admin-'+width+'.png'),Buffer.from(picture.data,'base64'));
 }
 phase='ONE_FICTIONAL_MANUAL_REJECTION';await evaluate(`(()=>{const s=document.querySelector('[aria-label="Basic manual registration review"]'),t=s.querySelector('textarea');Object.getOwnPropertyDescriptor(HTMLTextAreaElement.prototype,'value').set.call(t,${JSON.stringify(reason)});t.dispatchEvent(new Event('input',{bubbles:true}));})()`);
 await until(`(()=>{const b=[...document.querySelectorAll('button')].find(e=>e.textContent==='Reject registration');return !!b&&!b.disabled})()`,'REASONED_REJECTION_REQUIRED');
 need(await evaluate(`(()=>{const b=[...document.querySelectorAll('button')].find(e=>e.textContent==='Reject registration');if(!b||b.disabled)return false;b.click();return true})()`),'ONE_REJECTION_CLICK_REQUIRED');
 await until(`document.body.textContent.includes('Manual rejection recorded. Account access remains restricted.')`,'PERSISTED_REJECTION_RESPONSE_REQUIRED');
 need(posts===1&&errors.length===0,'ONE_MUTATION_NO_RENDER_EXCEPTION_REQUIRED');
 return {status:'ACTUAL_LOCAL_ADMIN_PHOTO_BROWSER_PASS',results,actual_api:true,one_fictional_rejection_post:posts,render_exceptions:errors.length,native_android_tested:false,production_changed:false,sms_sent:0};
}
main().then(result=>{fs.writeFileSync(path.join(O,'RESULT.json'),JSON.stringify(result,null,2));console.log(JSON.stringify(result));}).catch(error=>{
 const result={status:'STOP_PRESERVE_NO_RETRY',phase,error_type:error.name,safe_stop:/^[A-Z0-9_]+$/.test(error.message)?error.message:'BROWSER_STOP',one_fictional_rejection_posts:posts,results,production_changed:false};
 fs.writeFileSync(path.join(O,'RESULT.json'),JSON.stringify(result,null,2));console.log(JSON.stringify(result));process.exitCode=1;
}).finally(async()=>{if(ws?.readyState===1)try{ws.send(JSON.stringify({id:++number,method:'Browser.close'}));}catch{}for(const p of pending.values())clearTimeout(p.timer);ws?.close();if(browser)await delay(500);});
