'use strict';
// Actual compiled localhost forms; normal captured-OTP session; fictional requests only.
const WebSocket=require('../mobile/node_modules/ws');
const fs=require('node:fs'),path=require('node:path'),crypto=require('node:crypto'),{spawn}=require('node:child_process');
const B=path.resolve(__dirname,'..'), O=path.join(B,'docs/verification/document-pdf-20261210-r1/compiled-browser-r10');
const file=process.argv[2],auth=JSON.parse(fs.readFileSync(file));if(auth.fictional_only!==true||auth.request_ids.length!==3||!auth.request_ids.every(Number.isSafeInteger))throw Error('OWNED_FICTIONAL_REQUESTS_REQUIRED');
const wait=ms=>new Promise(r=>setTimeout(r,ms)),need=(v,c)=>{if(!v)throw Error(c)};
async function main(){need(!fs.existsSync(O),'PRESERVE_BROWSER_ACCEPTANCE');fs.mkdirSync(O);
 const profile=path.join(path.dirname(file),'edge-profile');let browser,ws,next=0;const pending=new Map(),errors=[],requests=[],blocked=[];let decisionPosts=0; const responses=new Map(), pdfBodies=[];
 try{
  browser=spawn('C:/Program Files/Google/Chrome/Application/chrome.exe',['--headless=new','--no-first-run','--disable-gpu','--disable-software-rasterizer','--disable-gpu-compositing','--renderer-process-limit=1','--js-flags=--max-old-space-size=128','--disable-background-networking','--disable-extensions','--disable-sync','--disable-component-update','--remote-debugging-address=127.0.0.1','--remote-debugging-port=0','--user-data-dir='+profile,'about:blank'],{windowsHide:true,stdio:['ignore','ignore',fs.openSync(path.join(path.dirname(file),'CHROME-STARTUP.PRIVATE.log'),'wx')]});
  const portfile=path.join(profile,'DevToolsActivePort');let port;
  for(let n=0;n<200;n++){try{port=Number(fs.readFileSync(portfile,'utf8').split('\n')[0]);if(port>0&&port<65536)break;}catch{}await wait(150);}
  need(port>0&&port<65536,'OWNED_BROWSER_REQUIRED');let targets;
  for(let n=0;n<60;n++){try{targets=await(await fetch('http://127.0.0.1:'+port+'/json',{signal:AbortSignal.timeout(1000)})).json();if(targets.some(t=>t.type==='page'))break;}catch{}await wait(150);}
  ws=new WebSocket(targets.find(t=>t.type==='page').webSocketDebuggerUrl);await new Promise((ok,bad)=>{ws.onopen=ok;ws.onerror=bad});
  function call(method,params={}){return new Promise((resolve,reject)=>{const id=++next,timer=setTimeout(()=>{pending.delete(id);reject(Error('BROWSER_PROTOCOL_TIMEOUT_'+method.replaceAll('.','_').toUpperCase()))},30000);pending.set(id,{resolve,reject,timer});console.log('CDP_SEND_'+method.replaceAll('.','_'));ws.send(JSON.stringify({id,method,params}));});}
  ws.onmessage=e=>{const m=JSON.parse(e.data);if(next<4)console.log(JSON.stringify({diagnostic:'CDP_FRAME',id:m.id||null,method:m.method||null,error_code:m.error?.code||null}));if(m.id){const p=pending.get(m.id);if(p){clearTimeout(p.timer);pending.delete(m.id);m.error?p.reject(Error('BROWSER_PROTOCOL_ERROR')):p.resolve(m.result);}}else if(m.method==='Runtime.exceptionThrown')errors.push('RENDER_EXCEPTION');else if(m.method==='Network.responseReceived'){const r=m.params.response;if(r.url.includes('/admin/documents/pdf-file')||r.url.includes('/admin/documents/pdf-output'))responses.set(m.params.requestId,{url:r.url,status:r.status,headers:r.headers});}else if(m.method==='Network.loadingFinished'&&responses.has(m.params.requestId)){const v=responses.get(m.params.requestId);void call('Network.getResponseBody',{requestId:m.params.requestId}).then(r=>{pdfBodies.push({...v,bytes:Buffer.from(r.body,r.base64Encoded?'base64':'utf8')});}).catch(()=>{});}else if(m.method==='Fetch.requestPaused'){
   const q=m.params,u=new URL(q.request.url);let allowed=false;
   if(q.responseStatusCode){void call('Fetch.getResponseBody',{requestId:q.requestId}).then(r=>{pdfBodies.push({url:q.request.url,status:q.responseStatusCode,headers:q.responseHeaders,bytes:Buffer.from(r.body,r.base64Encoded?'base64':'utf8')});return call('Fetch.continueRequest',{requestId:q.requestId});}).catch(()=>{void call('Fetch.failRequest',{requestId:q.requestId,errorReason:'BlockedByClient'}).catch(()=>{});});return;}

   if(u.protocol==='http:'&&u.hostname==='127.0.0.1'&&['33939','33940'].includes(u.port)){
    allowed=['GET','OPTIONS'].includes(q.request.method)&&!/(?:evidence|image)/i.test(u.pathname);
    if(q.request.method==='POST'&&u.port==='33939'&&['/api/index.php/admin/documents/pdf-decision','/api/index.php/admin/documents/pdf-output'].includes(u.pathname)){
     try{const v=JSON.parse(q.request.postData);allowed=auth.request_ids.includes(v.request_id)&&/^[a-f0-9]{32}$/.test(v.artifact_id)&&/^[a-f0-9]{64}$/.test(v.pdf_sha256)&&(/pdf-output$/.test(u.pathname)?['print','download'].includes(v.kind):(v.decision==='approve'&&v.reason==='FICTIONAL PDF CONTENT REVIEW ONLY'));}catch{}
     if(allowed)decisionPosts++;
    }
   }
   if(allowed){requests.push({method:q.request.method,path:u.pathname});void call('Fetch.continueRequest',{requestId:q.requestId}).catch(()=>{});}else{blocked.push({method:q.request.method,local:u.hostname==='127.0.0.1'});void call('Fetch.failRequest',{requestId:q.requestId,errorReason:'BlockedByClient'}).catch(()=>{});}

  }};
  console.log('BROWSER_READY_LOCAL_ONLY');
  for(const method of ['Page.enable','Runtime.enable']){await call(method);console.log('DIAGNOSTIC_'+method.replaceAll('.','_').toUpperCase());}
  await call('Fetch.enable',{patterns:[{urlPattern:'http://*'},{urlPattern:'https://*'},{urlPattern:'*admin/documents/pdf-file*',requestStage:'Response'},{urlPattern:'*admin/documents/pdf-output',requestStage:'Response'}]});console.log('DIAGNOSTIC_FETCH_ENABLED');await call('Storage.setCookies',{cookies:auth.cookies});console.log('DIAGNOSTIC_SESSION_BOUND');
  fs.mkdirSync(path.join(O,'approved-downloads'));await call('Page.setDownloadBehavior',{behavior:'allow',downloadPath:path.join(O,'approved-downloads')});console.log('DIAGNOSTIC_DOWNLOAD_BEHAVIOR_SET');
  const evaluate=async expression=>{const r=await call('Runtime.evaluate',{expression,returnByValue:true,awaitPromise:true,userGesture:true});need(!r.exceptionDetails,'COMPILED_DOM_EVALUATION_REQUIRED');return r.result.value;};
  const until=async(expression,code)=>{for(let n=0;n<120;n++){if(await evaluate(expression))return;await wait(100);}throw Error(code);};
  const click=async name=>{await until(`(()=>{const s=[...document.querySelectorAll('[role="dialog"]')].at(-1)||document;return !![...s.querySelectorAll('button')].find(e=>e.textContent.trim()===${JSON.stringify(name)}&&!e.disabled)})()`,'PDF_ACTION_MUST_FINISH_LOADING');const ok=await evaluate(`(()=>{const s=[...document.querySelectorAll('[role="dialog"]')].at(-1)||document;const b=[...s.querySelectorAll('button')].find(e=>e.textContent.trim()===${JSON.stringify(name)});if(!b||b.disabled)return false;b.click();return true})()`);need(ok,'AVAILABLE_PDF_ACTION_REQUIRED');};
  console.log('BROWSER_SESSION_CONFIGURED');
  const results=[];
  for(const id of auth.request_ids){
   await call('Emulation.setDeviceMetricsOverride',{width:1440,height:1100,deviceScaleFactor:1,mobile:false});
   console.log('OPEN_FICTIONAL_DOCUMENT_QUEUE');
   await call('Page.navigate',{url:'http://127.0.0.1:33940/documents'});
   await until(`(()=>{const r=[...document.querySelectorAll('tbody tr')].find(r=>r.querySelector('td')?.textContent.trim()===${JSON.stringify(String(id))});const b=r&&[...r.querySelectorAll('button')].find(e=>e.textContent.trim()==='View');if(!b)return false;b.click();return true})()`,'ACTUAL_MOBILE_REQUEST_IN_COMPILED_QUEUE_REQUIRED');
   await until(`!![...document.querySelectorAll('button')].find(e=>e.textContent.trim()==='Review populated PDF')`,'RETAINED_WORKFLOW_BUTTON_REQUIRED');await click('Review populated PDF');
   await until(`!!document.querySelector('[aria-label="Populated document information"]')`,'AUTOMATIC_POPULATED_INFORMATION_REQUIRED');
   const before=await evaluate(`(()=>{const s=[...document.querySelectorAll('[role="dialog"]')].at(-1);return {approved:!![...s.querySelectorAll('button')].find(e=>e.textContent==='Print approved PDF'),draft:s.textContent.includes('draft'),fields:s.querySelectorAll('dl dt').length,approval_disabled:[...s.querySelectorAll('button')].find(e=>e.textContent==='Approve PDF content')?.disabled===true,has_identity_editor:!!s.querySelector('input[type="text"]')}})()`);
   need((before.draft||before.approved)&&before.fields>5&&(before.approved||before.approval_disabled)&&!before.has_identity_editor,'DRAFT_REVIEW_BOUNDARY_REQUIRED');await click('Review actual PDF');
   await until(`!!document.querySelector('object[aria-label="Actual retained document PDF"]')`,'ACTUAL_DRAFT_PDF_OBJECT_REQUIRED');
   for(const width of [1440,390]){
    await call('Emulation.setDeviceMetricsOverride',{width,height:1100,deviceScaleFactor:1,mobile:width<600});await wait(200);
    const metrics=await evaluate(`(()=>{const s=[...document.querySelectorAll('[role="dialog"]')].at(-1),r=s.getBoundingClientRect(),o=s.querySelector('object').getBoundingClientRect();return {page_overflow:document.documentElement.scrollWidth>innerWidth,dialog_visible:r.left>=0&&r.right<=innerWidth,pdf_positive_dimensions:o.width>50&&o.height>50}})()`);
    need(!metrics.page_overflow&&metrics.dialog_visible&&metrics.pdf_positive_dimensions,'RESPONSIVE_PDF_REVIEW_REQUIRED');
    const shot=await call('Page.captureScreenshot',{format:'png',captureBeyondViewport:false});fs.writeFileSync(path.join(O,`fictional-request-${id}-draft-${width}.png`),Buffer.from(shot.data,'base64'));
   }
   if(!before.approved){
   await evaluate(`(()=>{const s=[...document.querySelectorAll('[role="dialog"]')].at(-1);const t=s.querySelector('textarea');Object.getOwnPropertyDescriptor(HTMLTextAreaElement.prototype,'value').set.call(t,'FICTIONAL PDF CONTENT REVIEW ONLY');t.dispatchEvent(new Event('input',{bubbles:true}));[...s.querySelectorAll('input[type="checkbox"]')].at(-1).click()})()`);await wait(150);await click('Approve PDF content');
   await until(`!![...document.querySelectorAll('button')].find(e=>e.textContent==='Print approved PDF'&&!e.disabled)`,'ACTUAL_MANUAL_CONTENT_APPROVAL_REQUIRED');
   }
   await click('Review actual PDF');await until(`!!document.querySelector('object[aria-label="Actual retained document PDF"]')`,'APPROVED_PREVIEW_REQUIRED');
   await click('Download approved PDF');await until(`!![...document.querySelectorAll('button')].find(e=>e.textContent==='Download approved PDF'&&!e.disabled)`,'APPROVED_DOWNLOAD_COMPLETE_REQUIRED');await wait(200);
   await click('Print approved PDF');await until(`!![...document.querySelectorAll('button')].find(e=>e.textContent==='Print approved PDF'&&!e.disabled)`,'APPROVED_PRINT_VIEWER_COMPLETE_REQUIRED');await wait(350);
   let openTargets=[];for(let n=0;n<50;n++){openTargets=await(await fetch('http://127.0.0.1:'+port+'/json')).json();if(openTargets.some(t=>t.type==='page'&&t.url.startsWith('blob:http://127.0.0.1:33940/')))break;await wait(100);}need(openTargets.some(t=>t.type==='page'&&t.url.startsWith('blob:http://127.0.0.1:33940/')),'PRINT_OPENS_APPROVED_PDF_NOT_DASHBOARD');
   const actual=pdfBodies.filter(p=>p.url.includes('/pdf-file?')&&new URL(p.url).searchParams.get('request_id')===String(id));if(!before.approved)need(actual.some(p=>p.status===200&&p.bytes.includes(Buffer.from('DRAFT - NOT FOR ISSUANCE'))),'REAL_DRAFT_BYTES_REQUIRED');
   const approved=actual.find(p=>p.status===200&&!p.bytes.includes(Buffer.from('DRAFT - NOT FOR ISSUANCE')));need(approved,'REAL_APPROVED_PREVIEW_BYTES_REQUIRED');
   const outputs=pdfBodies.filter(p=>p.url.endsWith('/pdf-output')&&p.bytes.equals(approved.bytes));need(outputs.length===2,'PREVIEW_PRINT_DOWNLOAD_EXACT_BYTES_REQUIRED');
   const saved=path.join(O,'approved-downloads',`DOC-${String(id).padStart(8,'0')}.pdf`);for(let n=0;n<50&&!fs.existsSync(saved);n++)await wait(100);need(fs.existsSync(saved)&&fs.readFileSync(saved).equals(approved.bytes),'ACTUAL_SAVED_DOWNLOAD_MATCH_REQUIRED');fs.writeFileSync(path.join(O,`fictional-request-${id}-approved.pdf`),approved.bytes);
   results.push({request_id:id,automatic_fields:before.fields,draft_preview:!before.approved,manual_content_approval:true,prior_content_approval_reused:before.approved,actual_saved_download_verified:true,approved_preview_print_download_identical:true,approved_sha256:crypto.createHash('sha256').update(approved.bytes).digest('hex'),print_window_is_pdf:true,physical_printed:false});
   for(const t of openTargets.filter(t=>t.type==='page'&&t.url.startsWith('blob:')))await fetch('http://127.0.0.1:'+port+'/json/close/'+t.id).catch(()=>{});
  }
  need(errors.length===0&&decisionPosts===8,'EXACT_OWNED_ADMIN_WRITES_AND_NO_RENDER_EXCEPTION_REQUIRED');
  need(!blocked.some(v=>v.local&&!['GET','OPTIONS'].includes(v.method)),'NO_UNEXPECTED_LOCAL_WRITE_REQUIRED');
  const result={status:'ACTUAL_COMPILED_DOCUMENT_PDF_REVIEW_APPROVAL_OUTPUT_PASS',results,normal_admin_captured_otp:true,actual_php_mariadb:true,render_exceptions:errors.length,browser_posts:decisionPosts,external_requests_blocked:true,fictional_only:true,physical_printed:false,physical_android_document_submission_tested:false,production_changed:false};
  fs.writeFileSync(path.join(O,'RESULT.json'),JSON.stringify(result,null,2)+'\n');console.log(JSON.stringify(result));void call('Browser.close').catch(()=>{});await wait(300);
 }finally{for(const p of pending.values())clearTimeout(p.timer);if(ws)ws.close();if(browser&&browser.exitCode===null)browser.kill();}
}
main().catch(e=>{console.log(JSON.stringify({status:'DOCUMENT_PDF_BROWSER_STOP_PRESERVE',code:/^[A-Z_]+$/.test(e.message)?e.message:'BROWSER_CHECK_UNCONFIRMED',production_changed:false}));process.exitCode=1});
