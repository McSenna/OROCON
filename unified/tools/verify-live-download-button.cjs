'use strict';
// Fresh anonymous browser, actual official page. No login, account, APK install or write.
const fs=require('node:fs'),path=require('node:path'),{spawn}=require('node:child_process');
const r8=process.argv.length===3&&process.argv[2]==='--release=r8';
if(process.argv.length!==2&&!r8)throw Error('EXPLICIT_SUPPORTED_RELEASE_REQUIRED');
const suffix=r8?'-R8':'',base=path.resolve(__dirname,'..'),out=path.join(base,'docs/verification/official-local-integration-20261208-r1/APK-PUBLIC-BUTTON-ACCEPTANCE'+suffix);
const wait=ms=>new Promise(r=>setTimeout(r,ms));function check(v,c){if(!v)throw Error(c)}
async function main(){
  check(!fs.existsSync(out),'PRESERVE_EXISTING_PUBLIC_BUTTON_ACCEPTANCE');fs.mkdirSync(out);
  const profile=path.join(base,'frontend/.build-private/anonymous-apk-button-20261209-r1'+suffix);check(!fs.existsSync(profile),'FRESH_ANONYMOUS_PROFILE_REQUIRED');fs.mkdirSync(profile);
  let browser,ws;const pending=new Map();let next=0;const errors=[];let blockedWrites=0;
  try{
    browser=spawn('C:/Program Files (x86)/Microsoft/Edge/Application/msedge.exe',['--headless=new','--no-first-run','--disable-background-networking','--disable-extensions','--disable-sync','--disable-component-update','--remote-debugging-address=127.0.0.1','--remote-debugging-port=0','--user-data-dir='+profile,'about:blank'],{windowsHide:true,stdio:'ignore'});
    const active=path.join(profile,'DevToolsActivePort');for(let n=0;n<100&&!fs.existsSync(active);n++)await wait(200);check(fs.existsSync(active),'OWNED_BROWSER_REQUIRED');
    const port=Number(fs.readFileSync(active,'utf8').split('\n')[0]);const pages=await(await fetch('http://127.0.0.1:'+port+'/json')).json();const page=pages.find(p=>p.type==='page');check(page,'OWNED_PAGE_REQUIRED');
    ws=new WebSocket(page.webSocketDebuggerUrl);await new Promise((ok,bad)=>{ws.onopen=ok;ws.onerror=bad});
    function call(method,params={}){return new Promise((resolve,reject)=>{const id=++next,timer=setTimeout(()=>{pending.delete(id);reject(Error('BROWSER_COMMAND_DEADLINE'))},30000);pending.set(id,{resolve,reject,timer});ws.send(JSON.stringify({id,method,params}))})}
    ws.onmessage=e=>{const m=JSON.parse(e.data);if(m.id){const p=pending.get(m.id);if(p){clearTimeout(p.timer);pending.delete(m.id);m.error?p.reject(Error('BROWSER_PROTOCOL_STOP')):p.resolve(m.result)}}else if(m.method==='Fetch.requestPaused'){const q=m.params,u=new URL(q.request.url);const allowed=u.origin==='https://oroconnect.tech'&&['GET','HEAD'].includes(q.request.method);if(!['GET','HEAD'].includes(q.request.method))blockedWrites++;void call(allowed?'Fetch.continueRequest':'Fetch.failRequest',allowed?{requestId:q.requestId}:{requestId:q.requestId,errorReason:'BlockedByClient'});}else if(m.method==='Runtime.exceptionThrown')errors.push('PUBLIC_RENDER_EXCEPTION');};
    await call('Page.enable');await call('Runtime.enable');await call('Fetch.enable',{patterns:[{urlPattern:'https://*'},{urlPattern:'http://*'}]});
    await call('Emulation.setDeviceMetricsOverride',{width:390,height:844,deviceScaleFactor:1,mobile:true});
    await call('Page.navigate',{url:'https://oroconnect.tech/download'});
    for(let n=0;n<100;n++){await wait(200);const r=await call('Runtime.evaluate',{expression:'!!document.querySelector(\'a[download="OroConnect.apk"]\')',returnByValue:true});if(r.result?.value)break;}
    const r=await call('Runtime.evaluate',{returnByValue:true,expression:`JSON.stringify({origin:location.origin,path:location.pathname,download_links:[...document.querySelectorAll('a[download="OroConnect.apk"]')].map(a=>({href:a.href,label:a.textContent.trim(),download:a.download})),version_visible:/Version 1\\.0\\.0/.test(document.body.textContent),build11_visible:/build 11/.test(document.body.textContent),size_visible:/72\\.7 MB/.test(document.body.textContent),no_expo_signin_requested:!document.body.textContent.includes('Log in to Expo'),horizontal_page_overflow:document.documentElement.scrollWidth>innerWidth})`});
    const data=JSON.parse(r.result.value);check(data.origin==='https://oroconnect.tech'&&data.path==='/download'&&data.download_links.length>0&&data.download_links.every(a=>a.href==='https://oroconnect.tech/downloads/OroConnect.apk'&&a.download==='OroConnect.apk')&&data.version_visible&&data.build11_visible&&data.size_visible&&!data.horizontal_page_overflow&&blockedWrites===0&&errors.length===0,'ACTUAL_PUBLIC_DOWNLOAD_BUTTON_REQUIRED');
    if(r8){const current=await call('Runtime.evaluate',{expression:"[...document.scripts].some(s=>s.src==='https://oroconnect.tech/assets/index-Vh_HyP2s.js')",returnByValue:true});check(current.result?.value===true,'R8_FRONTEND_REQUIRED');data.r8_frontend_verified=true;}
    await call('Runtime.evaluate',{expression:'document.querySelector(\'a[download="OroConnect.apk"]\').scrollIntoView({block:"center"})'});await wait(200);
    const screenshot=await call('Page.captureScreenshot',{format:'png'});fs.writeFileSync(path.join(out,'official-download-390.png'),Buffer.from(screenshot.data,'base64'),{flag:'wx'});
    const result={status:'ACTUAL_OFFICIAL_DOWNLOAD_BUTTON_ANONYMOUS_BROWSER_PASS',...data,fresh_anonymous_browser:true,expo_account_used:false,write_requests:0,apk_installed:false,physical_device_tested:false};
    fs.writeFileSync(path.join(out,'RESULT.json'),JSON.stringify(result,null,2)+'\n',{flag:'wx'});console.log(JSON.stringify(result));await call('Browser.close');
  }finally{for(const p of pending.values())clearTimeout(p.timer);if(ws?.readyState===1)ws.close();if(browser&&browser.exitCode===null)browser.kill();}
}
main().catch(e=>{console.log(JSON.stringify({status:'PUBLIC_BUTTON_ACCEPTANCE_STOP',code:/^[A-Z_]+$/.test(e.message)?e.message:'PUBLIC_RENDER_UNCONFIRMED',production_changed:false}));process.exitCode=1});
