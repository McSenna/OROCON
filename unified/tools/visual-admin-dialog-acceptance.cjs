'use strict';
// Actual components, local fictional fixtures, isolated browser, external requests blocked.
const crypto=require('node:crypto'),fs=require('node:fs'),path=require('node:path'),http=require('node:http'),{spawn}=require('node:child_process'),{pathToFileURL}=require('node:url');
const base=path.resolve(__dirname,'..'),root=path.join(base,'frontend');
const attempt=process.argv[2];if(!/^r[1-9][0-9]*$/.test(attempt||''))throw Error('NAMED_PRESERVED_ATTEMPT_REQUIRED');
const names=['dashboard','documents','types','residents','appointments','settings','appointmentAnnouncements','officials','announcements','complaints','notifications','ocr','verification','queue','intake','scheduled','activity','finance','reports'];
const selected=process.argv[3]?process.argv[3].split(','):names;if(selected.some(v=>!names.includes(v)))throw Error('KNOWN_ADMIN_VIEWS_REQUIRED');
const mobileOnly=process.argv[6]==='--mobile-only';if(process.argv[6]&&!mobileOnly)throw Error('KNOWN_VIEWPORT_SCOPE_REQUIRED');
const fixturePort=33942,fixtureOrigin='http://127.0.0.1:'+fixturePort,origin='http://127.0.0.1:33940';
const reuse=/^--reuse-r(?:13|19)$/.test(process.argv[5]||'');if(process.argv[5]&&!reuse)throw Error('KNOWN_REUSE_PROFILE_REQUIRED');
const bundleAttempt=reuse?process.argv[5].slice(8):attempt;
const emailEnabled=process.argv[4]==='email-enabled',printReport=process.argv[4]==='print-report',coherent=process.argv[4]==='coherent-review',emptyReport=process.argv[4]==='empty-report',dialogReview=process.argv[4]==='dialog-review';if(process.argv[4]&&!emailEnabled&&!printReport&&!coherent&&!emptyReport&&!dialogReview)throw Error('KNOWN_VISUAL_MODE_REQUIRED');
if(emailEnabled&&(selected.length!==1||selected[0]!=='scheduled'))throw Error('EMAIL_VISUAL_MODE_SCOPE_REQUIRED');
if(printReport&&selected.some(v=>!['dashboard','reports'].includes(v)))throw Error('PRINT_VISUAL_MODE_SCOPE_REQUIRED');
const wait=ms=>new Promise(r=>setTimeout(r,ms));const requireValue=(v,c)=>{if(!v)throw Error(c)};
async function main(){
 const out=path.join(base,'docs/verification/admin-complete-visual-20261209',attempt),priv=path.join(root,'.build-private/admin-complete-'+attempt);
 requireValue(!fs.existsSync(out)&&!fs.existsSync(priv),'PRESERVE_PREVIOUS_VISUAL_ATTEMPT');fs.mkdirSync(out,{recursive:true});fs.mkdirSync(priv,{recursive:true});
 fs.copyFileSync(path.join(__dirname,'admin-full-audit.fixture.jsx'),path.join(priv,'fixture.jsx'));
 fs.writeFileSync(path.join(priv,'index.html'),'<meta name="viewport" content="width=device-width,initial-scale=1"><div id="root"></div><script type="module" src="./fixture.jsx"></script>');
 for(const k of Object.keys(process.env))if(k.startsWith('VITE_'))delete process.env[k];
 Object.assign(process.env,{VITE_API_BASE_URL:'http://127.0.0.1:33939/api/index.php',VITE_RELEASE_SCOPE:'core-services-kyc-disabled'});
 let server,browser,ws,next=0;const pending=new Map(),errors=[],warnings=[];
 try{
  const staticRoot=reuse?path.join(root,'.build-private/admin-complete-'+bundleAttempt+'/static'):path.join(priv,'static');
  if(reuse){const pins=JSON.parse(fs.readFileSync(path.join(base,'docs/verification/admin-complete-visual-20261209/'+bundleAttempt+'-BOUNDED-RESULT.json'))).source_pins;for(const [name,pin]of Object.entries(pins))requireValue(crypto.createHash('sha256').update(fs.readFileSync(path.join(base,name))).digest('hex')===pin,'REUSED_VISUAL_SOURCE_CHANGED');requireValue(fs.existsSync(path.join(staticRoot,'.build-private/admin-complete-'+bundleAttempt+'/index.html')),'PRESERVED_COMPONENT_BUNDLE_REQUIRED');}
  // Bundle first, then close the compiler before launching the browser on a 4 GiB host.
  if(!reuse){const{build}=await import(pathToFileURL(path.join(root,'node_modules/vite/dist/node/index.js')));await build({root,mode:'unified',envDir:priv,base:'/',build:{outDir:staticRoot,emptyOutDir:false,rollupOptions:{input:path.join(priv,'index.html')}}});}console.log('LOCAL_FICTIONAL_COMPONENT_BUNDLE_READY');
  server=http.createServer((req,res)=>{try{const pathname=decodeURIComponent(new URL(req.url,'http://127.0.0.1').pathname),file=path.resolve(staticRoot,'.'+pathname);if(!file.startsWith(staticRoot+path.sep)||!fs.existsSync(file)||!fs.statSync(file).isFile()){res.writeHead(404);res.end();return;}const mime={'.html':'text/html','.js':'application/javascript','.css':'text/css','.png':'image/png','.svg':'image/svg+xml'};res.setHeader('Content-Type',mime[path.extname(file)]||'application/octet-stream');res.setHeader('Cache-Control','no-store');fs.createReadStream(file).pipe(res);}catch{res.writeHead(400);res.end();}});
  await new Promise((ok,bad)=>{server.once('error',bad);server.listen(fixturePort,'127.0.0.1',ok)});
  requireValue((await fetch(fixtureOrigin+'/.build-private/admin-complete-'+bundleAttempt+'/index.html')).status===200,'LOCAL_FIXTURE_HTML_REQUIRED');console.log('LOCAL_FIXTURE_SERVER_READY');
  const profile=path.join(priv,'edge-private-profile');
  browser=spawn('C:/Program Files (x86)/Microsoft/Edge/Application/msedge.exe',['--headless=new','--no-first-run','--disable-gpu','--renderer-process-limit=1','--js-flags=--max-old-space-size=128','--disable-background-networking','--disable-extensions','--disable-sync','--disable-component-update','--remote-debugging-address=127.0.0.1','--remote-debugging-port=0','--user-data-dir='+profile,'about:blank'],{windowsHide:true,stdio:'ignore'});
  const active=path.join(profile,'DevToolsActivePort');for(let n=0;n<225&&!fs.existsSync(active)&&browser.exitCode===null;n++)await wait(200);requireValue(fs.existsSync(active),'OWNED_BROWSER_REQUIRED_EXIT_'+String(browser.exitCode));
  let port;
  for(let n=0;n<100;n++){try{port=Number(fs.readFileSync(active,'utf8').split('\n')[0]);if(Number.isInteger(port)&&port>0&&port<65536)break;}catch(error){if(!['EBUSY','ENOENT'].includes(error.code))throw error;}await wait(200);}
  requireValue(Number.isInteger(port)&&port>0&&port<65536,'OWNED_BROWSER_PORT_FILE_NOT_READY');let targets;
  for(let n=0;n<100;n++){try{targets=await(await fetch('http://127.0.0.1:'+port+'/json',{signal:AbortSignal.timeout(1000)})).json();if(targets.some(t=>t.type==='page'))break;}catch{}await wait(200);}
  requireValue(targets?.some(t=>t.type==='page'),'OWNED_BROWSER_DEBUG_PORT_NOT_READY');console.log('OWNED_BROWSER_DEBUG_READY');
  ws=new WebSocket(targets.find(t=>t.type==='page').webSocketDebuggerUrl);await new Promise((ok,bad)=>{ws.onopen=ok;ws.onerror=bad});
  function call(method,params={}){return new Promise((resolve,reject)=>{const id=++next,timer=setTimeout(()=>{pending.delete(id);reject(Error('BROWSER_TIMEOUT_'+method))},method==='Page.navigate'?120000:30000);pending.set(id,{resolve,reject,timer});ws.send(JSON.stringify({id,method,params}))})}
  ws.onmessage=e=>{const m=JSON.parse(e.data);if(m.id){const p=pending.get(m.id);if(p){clearTimeout(p.timer);pending.delete(m.id);m.error?p.reject(Error('BROWSER_PROTOCOL_ERROR')):p.resolve(m.result)}}else if(m.method==='Fetch.requestPaused'){const q=m.params,local=q.request.url.startsWith(origin+'/');void(async()=>{if(!local||q.request.method!=='GET'||new URL(q.request.url).pathname.startsWith('/api/'))return call('Fetch.failRequest',{requestId:q.requestId,errorReason:'BlockedByClient'});const url=new URL(q.request.url);url.port=String(fixturePort);const response=await fetch(url,{signal:AbortSignal.timeout(15000),redirect:'error'});const raw=Buffer.from(await response.arrayBuffer());return call('Fetch.fulfillRequest',{requestId:q.requestId,responseCode:response.status,responseHeaders:[{name:'Content-Type',value:response.headers.get('content-type')||'application/octet-stream'},{name:'Cache-Control',value:'no-store'}],body:raw.toString('base64')});})().catch(()=>{void call('Fetch.failRequest',{requestId:q.requestId,errorReason:'Failed'}).catch(()=>{})});}else if(m.method==='Runtime.exceptionThrown'){errors.push(m.params.exceptionDetails.exception?.description||m.params.exceptionDetails.text);}else if(m.method==='Runtime.consoleAPICalled'&&['warning','error'].includes(m.params.type)){warnings.push(m.params.args.map(a=>a.value||a.description||'').join(' ').slice(0,1000));}};
  await call('Page.enable');await call('Runtime.enable');await call('Fetch.enable',{patterns:[{urlPattern:'http://*'},{urlPattern:'https://*'}]});
  const results=[];
  for(const view of selected)for(const width of (mobileOnly?[390]:[1440,390])){
   const start=errors.length,warnStart=warnings.length;await call('Emulation.setDeviceMetricsOverride',{width,height:1000,deviceScaleFactor:1,mobile:width<600});
   console.log('LOCAL_VISUAL_START '+view+' '+width);await call('Page.navigate',{url:origin+'/.build-private/admin-complete-'+bundleAttempt+'/index.html?view='+view+(emailEnabled?'&emailQueue=enabled':'')+(coherent&&view==='finance'?'&financeAccess=verified':'')+(emptyReport?'&empty=1':'')});
   for(let n=0;n<60;n++){await wait(150);const r=await call('Runtime.evaluate',{expression:'!!document.querySelector("main h1,main h2,main h3")',returnByValue:true});if(r.result?.value||errors.length>start)break;}
   await wait(1000);

   const opener=await call('Runtime.evaluate',{returnByValue:true,expression:`(()=>{
    const button=[...document.querySelectorAll('main button')].find(e=>
      ${JSON.stringify(view)}==='residents'?e.textContent.trim()==='Add Resident':
      ${JSON.stringify(view)}==='announcements'?(e.getAttribute('aria-label')||'').startsWith('View announcement '):
      (e.getAttribute('aria-label')||'').startsWith('View complaint '));
    if(!button||button.disabled)return false;
    button.focus();window.__localDialogOpener=button;button.click();return true;
   })()`});requireValue(opener.result.value===true,'ACTUAL_DIALOG_OPENER_REQUIRED');await wait(300);
   const visible=await call('Runtime.evaluate',{returnByValue:true,expression:`(()=>{
    const d=document.querySelector('[role="dialog"]');if(!d)return false;
    const panel=d.querySelector('div[tabindex="-1"]');if(!panel)return false;
    const r=panel.getBoundingClientRect(),title=document.getElementById(d.getAttribute('aria-labelledby'));
    const fields=[...d.querySelectorAll('input:not([type="hidden"]),select,textarea')];
    window.__localDialogMetrics={present:true,aria_modal:d.getAttribute('aria-modal')==='true',title_present:!!title&&title.textContent.trim().length>0,
      focus_inside:panel.contains(document.activeElement),positive_panel:r.width>100&&r.height>50,
      panel_within_viewport:r.left>=0&&r.right<=innerWidth&&r.top>=0&&r.bottom<=innerHeight,
      fields_styled:fields.every(e=>parseFloat(getComputedStyle(e).borderTopWidth)>0&&parseFloat(getComputedStyle(e).borderRadius)>0),field_count:fields.length};
    const controls=[...panel.querySelectorAll('button,a[href],input,select,textarea,[tabindex]')].filter(e=>e.tabIndex>=0&&!e.matches(':disabled,[type="hidden"]')&&!e.closest('[hidden],[inert],[aria-hidden="true"]'));
    window.__localDialogControls=controls;if(controls.length)controls.at(-1).focus();return controls.length>1;
   })()`});requireValue(visible.result.value===true,'REAL_DIALOG_AND_KEYBOARD_CONTROLS_REQUIRED');
   await call('Input.dispatchKeyEvent',{type:'keyDown',key:'Tab',code:'Tab',windowsVirtualKeyCode:9});await call('Input.dispatchKeyEvent',{type:'keyUp',key:'Tab',code:'Tab',windowsVirtualKeyCode:9});
   const forward=await call('Runtime.evaluate',{returnByValue:true,expression:'document.activeElement===window.__localDialogControls[0]'});
   requireValue(forward.result.value===true,'FORWARD_MODAL_FOCUS_CYCLE_REQUIRED');
   await call('Input.dispatchKeyEvent',{type:'keyDown',key:'Tab',code:'Tab',windowsVirtualKeyCode:9,modifiers:8});await call('Input.dispatchKeyEvent',{type:'keyUp',key:'Tab',code:'Tab',windowsVirtualKeyCode:9,modifiers:8});
   const backward=await call('Runtime.evaluate',{returnByValue:true,expression:'document.activeElement===window.__localDialogControls.at(-1)'});
   requireValue(backward.result.value===true,'BACKWARD_MODAL_FOCUS_CYCLE_REQUIRED');

   const metrics=await call('Runtime.evaluate',{returnByValue:true,expression:`JSON.stringify({headings:[...document.querySelectorAll('main h1,main h2,main h3')].map(e=>e.textContent),main_present:!!document.querySelector('main'),horizontal_page_overflow:document.documentElement.scrollWidth>innerWidth,overflow_candidates:[...document.querySelectorAll('main *')].filter(e=>{const r=e.getBoundingClientRect();return r.width>0&&(r.right>innerWidth+2||r.left< -2)&&getComputedStyle(e).position!=='fixed'}).slice(0,12).map(e=>({tag:e.tagName,classes:String(e.className).slice(0,180),width:Math.round(e.getBoundingClientRect().width)})),unstyled_controls:[...document.querySelectorAll('main button,main input:not([type=checkbox]),main select,main textarea')].filter(e=>{const s=getComputedStyle(e);return s.borderTopWidth==='0px'&&s.backgroundColor==='rgba(0, 0, 0, 0)'&&e.getBoundingClientRect().width>0}).map(e=>({tag:e.tagName,type:e.type,text:e.textContent.slice(0,60),classes:e.className})).slice(0,12),demo_navigation_visible:[...document.querySelectorAll('nav a')].some(e=>e.textContent.includes('DEMO Linked Accounts')),identity_requests:(window.__visualRequests||[]).filter(r=>/ocr|face|registration|verification/.test(r.route)).length,writes:(window.__visualRequests||[]).filter(r=>r.method!=='get').length,unexpected_routes:window.__unexpectedVisualRoutes||[],analytics_error:document.body.textContent.includes('Report unavailable.'),summary_cards:document.querySelectorAll('.oc-summary-card').length,summary_values:[...document.querySelectorAll('.oc-summary-card strong')].map(e=>e.textContent),summary_before_filters:!document.querySelector('.oc-summary-grid')||!!(document.querySelector('.oc-summary-grid').compareDocumentPosition(document.querySelector('.oc-report-filters'))&Node.DOCUMENT_POSITION_FOLLOWING),request_count:(window.__visualRequests||[]).filter(r=>r.route==='/admin/services/analytics').length,total_fixture_reads:(window.__visualRequests||[]).length,charts:[...document.querySelectorAll('.recharts-responsive-container')].map(e=>{const r=e.getBoundingClientRect();return{width:r.width,height:r.height}}),locked:!!document.querySelector('fieldset[disabled]')})`});
   const dialogMetrics=await call('Runtime.evaluate',{returnByValue:true,expression:'window.__localDialogMetrics'});
   const data=JSON.parse(metrics.result.value),shot=await call('Page.captureScreenshot',{format:'png',captureBeyondViewport:false});
   fs.writeFileSync(path.join(out,view+'-'+width+'.png'),Buffer.from(shot.data,'base64'));
   if(emailEnabled){await call('Runtime.evaluate',{expression:'document.querySelector(\'[aria-labelledby="scheduled-email-heading"] table\').scrollIntoView({block:"center"})'});const tableShot=await call('Page.captureScreenshot',{format:'png',captureBeyondViewport:false});fs.writeFileSync(path.join(out,view+'-queue-'+width+'.png'),Buffer.from(tableShot.data,'base64'));}
   if(printReport){
    const prepared=await call('Runtime.evaluate',{returnByValue:true,expression:`(()=>{window.print=()=>{window.__fixturePrintCalled=true};const button=[...document.querySelectorAll('button')].find(e=>e.textContent==='Print selected report');if(!button||button.disabled)return false;button.click();const target=document.querySelector('[data-oc-selected-report]');if(!target)return false;const mark=document.createElement('p');mark.textContent='FICTIONAL LOCAL ACCEPTANCE REPORT â€” NOT PRODUCTION';mark.setAttribute('data-local-print-fixture','');target.prepend(mark);return window.__fixturePrintCalled===true})()`});
    requireValue(prepared.result.value===true,'ACTUAL_REPORT_PRINT_HANDLER_REQUIRED');await call('Emulation.setEmulatedMedia',{media:'print'});await wait(500);
    const printMetrics=await call('Runtime.evaluate',{returnByValue:true,expression:`JSON.stringify({scope_present:document.body.hasAttribute('data-oc-print-report'),all_outside_subtrees_hidden:[...document.querySelectorAll('[data-oc-print-suppressed]')].every(e=>getComputedStyle(e).display==='none'),filters_hidden:getComputedStyle(document.querySelector('.oc-report-filters')).display==='none',selected_report_visible:document.querySelector('[data-oc-selected-report]').getBoundingClientRect().height>0,chart_appendices_open:[...document.querySelectorAll('[data-oc-selected-report] details[data-oc-print-expand]')].every(e=>e.open),page_horizontal_overflow:document.documentElement.scrollWidth>innerWidth})`});
    data.print_acceptance=JSON.parse(printMetrics.result.value);
    const printed=await call('Page.captureScreenshot',{format:'png',captureBeyondViewport:false});fs.writeFileSync(path.join(out,view+'-print-'+width+'.png'),Buffer.from(printed.data,'base64'));
    if(width===1440){const pdf=await call('Page.printToPDF',{printBackground:true,preferCSSPageSize:true});fs.writeFileSync(path.join(out,view+'-FICTIONAL-print.pdf'),Buffer.from(pdf.data,'base64'));}
    await call('Runtime.evaluate',{expression:`(()=>{document.querySelector('[data-local-print-fixture]')?.remove();window.dispatchEvent(new Event('afterprint'));return !document.body.hasAttribute('data-oc-print-report')})()`});await call('Emulation.setEmulatedMedia',{media:''});
   }

   await call('Input.dispatchKeyEvent',{type:'keyDown',key:'Escape',code:'Escape',windowsVirtualKeyCode:27});await call('Input.dispatchKeyEvent',{type:'keyUp',key:'Escape',code:'Escape',windowsVirtualKeyCode:27});await wait(100);
   const closed=await call('Runtime.evaluate',{returnByValue:true,expression:'!document.querySelector("[role=dialog]")&&document.activeElement===window.__localDialogOpener'});
   data.dialog_acceptance={...dialogMetrics.result.value,forward_tab_cycle:forward.result.value,backward_tab_cycle:backward.result.value,escape_closes_and_restores_focus:closed.result.value};
   requireValue(Object.entries(data.dialog_acceptance).every(([key,value])=>key==='field_count'||value===true),'DIALOG_VISUAL_KEYBOARD_ACCEPTANCE_REQUIRED');

   const row={view,width,...data,render_errors:errors.slice(start),console_warnings:warnings.slice(warnStart)};results.push(row);
   fs.writeFileSync(path.join(out,view+'-'+width+'.json'),JSON.stringify(row,null,2)+'\n');
   console.log(JSON.stringify({view,width,render_errors:row.render_errors.length,overflow:data.horizontal_page_overflow,unexpected_routes:data.unexpected_routes,unstyled:data.unstyled_controls.length}));
  }
  requireValue(results.every(r=>r.writes===0&&r.identity_requests===0&&!r.demo_navigation_visible),'READ_ONLY_POLICY_SCOPE_REQUIRED');
  requireValue(results.every(r=>r.render_errors.length===0&&!r.horizontal_page_overflow&&!r.analytics_error&&r.unexpected_routes.length===0&&(['ocr','verification','queue','intake'].includes(r.view)?r.locked:r.total_fixture_reads>0)&&(!['dashboard','reports'].includes(r.view)||r.summary_cards===8&&r.request_count===1)),'ACTUAL_FIXTURE_RENDER_AND_READ_CONTRACT_REQUIRED');
  fs.writeFileSync(path.join(out,'RESULT.json'),JSON.stringify({status:'LOCAL_FICTIONAL_DIALOG_VISUAL_AND_KEYBOARD_ACCEPTANCE_PASS',results,external_requests_blocked:true,production_session_used:false,production_changed:false,not_live_functional_acceptance:true},null,2)+'\n');
  void call('Browser.close').catch(()=>{});await wait(500);
 }finally{for(const p of pending.values())clearTimeout(p.timer);pending.clear();if(ws)ws.close();if(server){server.closeAllConnections();await new Promise(ok=>server.close(ok));}if(browser&&browser.exitCode===null)browser.kill();}
}
main().catch(e=>{console.error('COMPLETE_VISUAL_AUDIT_STOP '+e.message);process.exitCode=1});
