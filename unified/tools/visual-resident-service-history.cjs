'use strict';
const fs=require('node:fs'),path=require('node:path'),{spawn}=require('node:child_process'),WebSocket=require('../mobile/node_modules/ws');
const B=path.resolve(__dirname,'..'),O=path.join(B,'docs/verification/resident-service-history-20261211/compiled-browser-r1');
const file=process.argv[2],auth=JSON.parse(fs.readFileSync(file));if(auth.fictional_only!==true||auth.fixtures.length!==2)throw Error('FIXED_FICTIONAL_SCOPE_REQUIRED');
const wait=ms=>new Promise(r=>setTimeout(r,ms)),need=(v,c)=>{if(!v)throw Error(c)};
async function main(){
 need(!fs.existsSync(O),'PRESERVE_EXISTING_BROWSER_ACCEPTANCE');fs.mkdirSync(O);let browser,ws,next=0;const pending=new Map(),errors=[],blocked=[];let getCount=0;
 const profile=path.join(path.dirname(file),'browser-profile');
 try{
  browser=spawn('C:/Program Files/Google/Chrome/Application/chrome.exe',['--headless=new','--no-first-run','--disable-gpu','--disable-software-rasterizer','--disable-gpu-compositing','--renderer-process-limit=1','--js-flags=--max-old-space-size=128','--disable-background-networking','--disable-extensions','--disable-sync','--disable-component-update','--remote-debugging-address=127.0.0.1','--remote-debugging-port=0','--user-data-dir='+profile,'about:blank'],{windowsHide:true,stdio:['ignore','ignore',fs.openSync(path.join(path.dirname(file),'STARTUP.PRIVATE.log'),'wx')]});
  const portfile=path.join(profile,'DevToolsActivePort');let port;
  for(let n=0;n<120;n++){try{port=Number(fs.readFileSync(portfile,'utf8').split('\n')[0]);if(port>0&&port<65536)break;}catch{}await wait(150);}need(port>0&&port<65536,'OWNED_BROWSER_START_REQUIRED');
  const targets=await(await fetch('http://127.0.0.1:'+port+'/json',{signal:AbortSignal.timeout(3000)})).json();const target=targets.find(t=>t.type==='page');need(target,'OWNED_PAGE_REQUIRED');
  ws=new WebSocket(target.webSocketDebuggerUrl);await new Promise((ok,bad)=>{ws.onopen=ok;ws.onerror=bad});
  function call(method,params={}){return new Promise((resolve,reject)=>{const id=++next,timer=setTimeout(()=>{pending.delete(id);reject(Error('BROWSER_PROTOCOL_TIMEOUT'))},20000);pending.set(id,{resolve,reject,timer});ws.send(JSON.stringify({id,method,params}));});}
  ws.onmessage=e=>{const m=JSON.parse(e.data);if(m.id){const p=pending.get(m.id);if(p){clearTimeout(p.timer);pending.delete(m.id);m.error?p.reject(Error('BROWSER_PROTOCOL_ERROR')):p.resolve(m.result);}}else if(m.method==='Runtime.exceptionThrown')errors.push('RENDER_EXCEPTION');else if(m.method==='Fetch.requestPaused'){
   const q=m.params,u=new URL(q.request.url);const allowed=u.protocol==='http:'&&u.hostname==='127.0.0.1'&&['33939','33940'].includes(u.port)&&['GET','OPTIONS'].includes(q.request.method)&&!/(?:evidence|\/image|assistant)/i.test(u.pathname);
   if(allowed){getCount++;void call('Fetch.continueRequest',{requestId:q.requestId}).catch(()=>{});}else{blocked.push({method:q.request.method,local:u.hostname==='127.0.0.1'});void call('Fetch.failRequest',{requestId:q.requestId,errorReason:'BlockedByClient'}).catch(()=>{});}
  }};
  await call('Page.enable');await call('Runtime.enable');await call('Fetch.enable',{patterns:[{urlPattern:'http://*'},{urlPattern:'https://*'}]});await call('Storage.setCookies',{cookies:auth.cookies});
  const evaluate=async expression=>{const r=await call('Runtime.evaluate',{expression,returnByValue:true,awaitPromise:true,userGesture:true});need(!r.exceptionDetails,'DOM_EVALUATION_REQUIRED');return r.result.value;};
  const until=async(expression,code)=>{for(let n=0;n<100;n++){if(await evaluate(expression))return;await wait(120);}throw Error(code);};
  const click=async(name,scope='document')=>{const ok=await evaluate(`(()=>{const root=${scope};const b=[...root.querySelectorAll('button')].find(e=>e.textContent.trim()===${JSON.stringify(name)}&&!e.disabled);if(!b)return false;b.click();return true})()`);need(ok,'ENABLED_CONTROL_REQUIRED');};
  const scope=`document.querySelector('[aria-label="Resident service usage"]')`;
  const results=[];
  for(const fixture of auth.fixtures){
   await call('Emulation.setDeviceMetricsOverride',{width:1440,height:1100,deviceScaleFactor:1,mobile:false});await call('Page.navigate',{url:'http://127.0.0.1:33940/residents'});
   await until(`!!document.querySelector('input[aria-label="Search residents"]')`,'RESIDENT_LIST_REQUIRED');
   await evaluate(`(()=>{const e=document.querySelector('input[aria-label="Search residents"]');Object.getOwnPropertyDescriptor(HTMLInputElement.prototype,'value').set.call(e,${JSON.stringify(fixture.display_name)});e.dispatchEvent(new Event('input',{bubbles:true}))})()`);
   await until(`(()=>{const b=[...document.querySelectorAll('button')].find(e=>e.getAttribute('aria-label')===${JSON.stringify('View resident '+fixture.display_name)});if(!b)return false;b.click();return true})()`,'FIXED_FICTIONAL_RESIDENT_REQUIRED');
   await until(`!!${scope}`,'RESIDENT_HISTORY_SECTION_REQUIRED');await click('Load service history',scope);
   await until(`!!${scope}?.querySelector('tbody tr')`,'ACTUAL_HISTORY_ROWS_REQUIRED');
   const summary=await evaluate(`(()=>{const root=${scope};return {total:root.textContent.includes('All recorded service transactions: '+${fixture.summary.total_transactions}),cards:[...root.querySelectorAll('h3')].map(h=>({name:h.textContent,total:Number(h.parentElement.querySelector('.text-2xl').textContent)})),snapshot:root.textContent.includes('Lifetime totals use current saved statuses.')}})()`);
   need(summary.total&&summary.snapshot,'ACTUAL_LIFETIME_TOTAL_REQUIRED');for(const [kind,name]of Object.entries({appointments:'Appointments',documents:'Document requests',complaints:'Complaints'}))need(summary.cards.find(c=>c.name===name)?.total===fixture.summary.services[kind].total,'DATABASE_SERVICE_CARDS_MATCH_REQUIRED');
   for(const width of [1440,390]){
    await call('Emulation.setDeviceMetricsOverride',{width,height:1100,deviceScaleFactor:1,mobile:width<600});await evaluate(`${scope}.scrollIntoView({block:'start'})`);await wait(180);
    const metrics=await evaluate(`(()=>{const root=${scope},r=root.getBoundingClientRect();return {page_overflow:document.documentElement.scrollWidth>innerWidth,section_fits:r.left>=0&&r.right<=innerWidth,filters:root.querySelectorAll('select,input').length}})()`);need(!metrics.page_overflow&&metrics.section_fits&&metrics.filters===6,'RESPONSIVE_HISTORY_REQUIRED');
    const shot=await call('Page.captureScreenshot',{format:'png',captureBeyondViewport:false});fs.writeFileSync(path.join(O,`fixture-${fixture.resident_id}-${width}.png`),Buffer.from(shot.data,'base64'));
   }
   // Filters are actual compiled controls and perform normal authenticated GETs.
   await evaluate(`(()=>{const root=${scope};const e=root.querySelector('select');Object.getOwnPropertyDescriptor(HTMLSelectElement.prototype,'value').set.call(e,'documents');e.dispatchEvent(new Event('change',{bubbles:true}))})()`);
   if(fixture.summary.services.documents.total>0){
    await until(`(()=>{const root=${scope};return !root.textContent.includes('Loading resident service history')&&!!root.querySelector('tbody tr')&&[...root.querySelectorAll('tbody tr')].every(r=>r.querySelector('td').textContent.startsWith('DOC-'))})()`,'SERVICE_FILTER_DATABASE_ROWS_REQUIRED');
    const reference=await evaluate(`${scope}.querySelector('tbody tr td').textContent`);await click('View '+reference,scope);
    await until(`!![...document.querySelectorAll('[role="dialog"]')].find(d=>d.textContent.includes(${JSON.stringify('Transaction ')}+${JSON.stringify(reference)}))`,'INDIVIDUAL_SUMMARY_REQUIRED');
    const dialogs=await evaluate(`document.querySelectorAll('[role="dialog"]').length`);need(dialogs===2,'SCOPED_NESTED_SUMMARY_REQUIRED');
   }
   results.push({resident_id:fixture.resident_id,lifetime_cards_match_actual_database:true,service_filter_pass:true,responsive_widths:[1440,390],individual_summary_opened:fixture.summary.services.documents.total>0});
  }
  need(errors.length===0&&!blocked.some(r=>r.local&&!['GET','OPTIONS'].includes(r.method)),'NO_RENDER_EXCEPTION_OR_UNEXPECTED_WRITE_REQUIRED');
  const result={status:'ACTUAL_COMPILED_RESIDENT_USAGE_MARIADB_PASS',results,render_exceptions:errors.length,normal_authorized_gets:getCount,browser_write_requests:0,external_requests_blocked:true,fixture_only:true,production_changed:false};
  fs.writeFileSync(path.join(O,'RESULT.json'),JSON.stringify(result,null,2)+'\n');console.log(JSON.stringify(result));void call('Browser.close').catch(()=>{});await wait(250);
 }finally{for(const p of pending.values())clearTimeout(p.timer);if(ws)ws.close();if(browser&&browser.exitCode===null)browser.kill();}
}
main().catch(e=>{console.log(JSON.stringify({status:'RESIDENT_HISTORY_BROWSER_STOP_PRESERVE',code:/^[A-Z_]+$/.test(e.message)?e.message:'UNCONFIRMED',production_changed:false}));process.exitCode=1});
