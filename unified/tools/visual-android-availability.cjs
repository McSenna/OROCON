'use strict';
// Built application, original public layout, fixed failure metadata; no production calls.
const fs=require('node:fs'),path=require('node:path'),http=require('node:http'),{spawn}=require('node:child_process');
const base=path.resolve(__dirname,'..'),root=path.join(base,'frontend/.build-private/android-availability-compile-20261209-r1');
const out=path.join(base,'docs/verification/android-availability-20261209-r1');
const profile=path.join(base,'frontend/.build-private/android-availability-browser-20261209-r1');
const metadata=require('../docs/verification/admin-complete-visual-20261209/PUBLIC-R10-EXACT-READBACK.json').apk_public_metadata;
const check=(v,c)=>{if(!v)throw Error(c)},wait=ms=>new Promise(r=>setTimeout(r,ms));
async function main(){
 check(!fs.existsSync(out)&&!fs.existsSync(profile),'PRESERVE_EXISTING_AVAILABILITY_VISUAL');fs.mkdirSync(out);fs.mkdirSync(profile);
 let server,browser,ws,next=0;const pending=new Map(),errors=[];let external=0,writes=0;
 try{
  server=http.createServer((req,res)=>{
   const url=new URL(req.url,'http://127.0.0.1'),relative=decodeURIComponent(url.pathname);
   if(req.method!=='GET'){writes++;res.writeHead(405);res.end();return;}
   if(relative==='/downloads/android-release.json'){res.setHeader('Content-Type','application/json');res.end(JSON.stringify(metadata));return;}
   const file=relative==='/'||relative==='/download'?path.join(root,'index.html'):path.resolve(root,'.'+relative);
   if(!file.startsWith(root+path.sep)||!fs.existsSync(file)||!fs.statSync(file).isFile()){res.writeHead(404);res.end();return;}
   res.setHeader('Content-Type',({'.html':'text/html','.js':'application/javascript','.css':'text/css','.png':'image/png','.svg':'image/svg+xml'})[path.extname(file)]||'application/octet-stream');fs.createReadStream(file).pipe(res);
  });
  await new Promise((ok,bad)=>{server.once('error',bad);server.listen(33940,'127.0.0.1',ok)});
  browser=spawn('C:/Program Files (x86)/Microsoft/Edge/Application/msedge.exe',['--headless=new','--no-first-run','--disable-background-networking','--disable-extensions','--disable-sync','--disable-component-update','--remote-debugging-address=127.0.0.1','--remote-debugging-port=0','--user-data-dir='+profile,'about:blank'],{windowsHide:true,stdio:'ignore'});
  const active=path.join(profile,'DevToolsActivePort');for(let n=0;n<120&&!fs.existsSync(active);n++)await wait(200);check(fs.existsSync(active),'OWNED_BROWSER_REQUIRED');
  const port=Number(fs.readFileSync(active,'utf8').split('\n')[0]);let targets;
  for(let n=0;n<100;n++){try{targets=await(await fetch('http://127.0.0.1:'+port+'/json',{signal:AbortSignal.timeout(1000)})).json();if(targets.some(t=>t.type==='page'))break;}catch{}await wait(200);}
  check(targets?.some(t=>t.type==='page'),'OWNED_DEBUG_PAGE_REQUIRED');ws=new WebSocket(targets.find(t=>t.type==='page').webSocketDebuggerUrl);await new Promise((ok,bad)=>{ws.onopen=ok;ws.onerror=bad});
  const call=(method,params={})=>new Promise((resolve,reject)=>{const id=++next,timer=setTimeout(()=>{pending.delete(id);reject(Error('BROWSER_COMMAND_TIMEOUT'))},30000);pending.set(id,{resolve,reject,timer});ws.send(JSON.stringify({id,method,params}));});
  ws.onmessage=e=>{const m=JSON.parse(e.data);if(m.id){const p=pending.get(m.id);if(p){clearTimeout(p.timer);pending.delete(m.id);m.error?p.reject(Error('BROWSER_PROTOCOL_STOP')):p.resolve(m.result);}}
   else if(m.method==='Runtime.exceptionThrown')errors.push('PUBLIC_RENDER_EXCEPTION');
   else if(m.method==='Fetch.requestPaused'){const q=m.params,u=new URL(q.request.url);let method,params;
    if(q.request.method!=='GET'){writes++;method='Fetch.failRequest';params={requestId:q.requestId,errorReason:'BlockedByClient'};}
    else if(u.origin==='http://127.0.0.1:33940'){method='Fetch.continueRequest';params={requestId:q.requestId};}
    else if(u.href==='https://oroconnect.tech/api/index.php/announcements'){method='Fetch.fulfillRequest';params={requestId:q.requestId,responseCode:200,responseHeaders:[{name:'Content-Type',value:'application/json'},{name:'Access-Control-Allow-Origin',value:'http://127.0.0.1:33940'},{name:'Access-Control-Allow-Credentials',value:'true'}],body:Buffer.from(JSON.stringify({success:true,data:{announcements:[]}})).toString('base64')};}
    else{external++;method='Fetch.failRequest';params={requestId:q.requestId,errorReason:'BlockedByClient'};}
    void call(method,params).catch(()=>{});
   }};
  await call('Runtime.enable');await call('Page.enable');await call('Fetch.enable',{patterns:[{urlPattern:'http://*'},{urlPattern:'https://*'}]});
  const results=[];
  for(const width of [1440,390])for(const route of ['/','/download']){
   await call('Emulation.setDeviceMetricsOverride',{width,height:1000,deviceScaleFactor:1,mobile:width<600});await call('Page.navigate',{url:'http://127.0.0.1:33940'+route});
   let ready=false;for(let n=0;n<100;n++){await wait(150);const r=await call('Runtime.evaluate',{returnByValue:true,expression:"document.body.textContent.includes('confirmed startup failure')"});if(r.result?.value){ready=true;break;}}
   await wait(300);const r=await call('Runtime.evaluate',{returnByValue:true,expression:"JSON.stringify({notice_present:document.body.textContent.includes('confirmed startup failure'),download_links:document.querySelectorAll('a[download=\"OroConnect.apk\"]').length,horizontal_page_overflow:document.documentElement.scrollWidth>innerWidth,original_layout_present:!!document.querySelector('.public-download-card,.public-hero'),images_loaded:[...document.images].filter(i=>i.getBoundingClientRect().height>0).every(i=>i.complete&&i.naturalWidth>0)})"});
   const row={width,route,...JSON.parse(r.result.value)};check(ready&&row.notice_present&&row.download_links===0&&!row.horizontal_page_overflow&&row.original_layout_present,'ACCURATE_PUBLIC_AVAILABILITY_REQUIRED');
   const shot=await call('Page.captureScreenshot',{format:'png'});fs.writeFileSync(path.join(out,(route==='/'?'home':'download')+'-'+width+'.png'),Buffer.from(shot.data,'base64'),{flag:'wx'});results.push(row);console.log(JSON.stringify(row));
  }
  check(errors.length===0&&writes===0,'READ_ONLY_RENDER_REQUIRED');
  fs.writeFileSync(path.join(out,'RESULT.json'),JSON.stringify({status:'LOCAL_BUILT_AVAILABILITY_VISUAL_PASS',results,render_errors:errors,write_requests:writes,external_requests_sent:0,blocked_external_requests:external,production_changed:false,apk_changed:false},null,2)+'\n',{flag:'wx'});
  void call('Browser.close').catch(()=>{});await wait(500);
 }finally{for(const p of pending.values())clearTimeout(p.timer);pending.clear();if(ws)ws.close();if(server){server.closeAllConnections();await new Promise(ok=>server.close(ok));}if(browser&&browser.exitCode===null)browser.kill();}
}
main().catch(e=>{console.error('AVAILABILITY_VISUAL_STOP '+e.message);process.exitCode=1});
