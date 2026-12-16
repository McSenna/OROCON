'use strict';
// Empty-tab protocol diagnosis only: no credentials, application URL or writes.
const fs=require('node:fs'),path=require('node:path'),{spawn}=require('node:child_process');
const B=path.resolve(__dirname,'../..'),WS=require(path.join(B,'mobile/node_modules/ws'));
const root=process.argv[2],dir=path.join(root,'manual-photo-local'),profile=path.join(dir,'protocol-only-ws-profile');
const out=path.join(B,'docs/verification/manual-photo-browser-protocol-20261211-r1.json');
if(fs.existsSync(out)||fs.existsSync(profile))throw Error('PRESERVE_PROTOCOL_DIAGNOSTIC');
let browser,socket,id=0;const pending=new Map(),checks=[];const delay=ms=>new Promise(r=>setTimeout(r,ms));
async function main(){
 browser=spawn('C:/Program Files/Google/Chrome/Application/chrome.exe',['--headless=new','--no-first-run','--disable-gpu','--disable-background-networking','--disable-extensions','--disable-sync','--disable-component-update','--renderer-process-limit=1','--js-flags=--max-old-space-size=128','--remote-debugging-address=127.0.0.1','--remote-debugging-port=0','--user-data-dir='+profile,'about:blank'],{windowsHide:true,stdio:'ignore'});
 let port;for(let n=0;n<100;n++){try{port=Number(fs.readFileSync(path.join(profile,'DevToolsActivePort'),'utf8').split('\n')[0]);if(port)break;}catch{}await delay(100);}
 if(!port)throw Error('OWNED_BROWSER_START_TIMEOUT');
 const targets=await(await fetch('http://127.0.0.1:'+port+'/json',{signal:AbortSignal.timeout(5000)})).json();
 const page=targets.find(v=>v.type==='page'&&v.url==='about:blank');if(!page)throw Error('EMPTY_OWNED_TARGET_REQUIRED');
 socket=new WS(page.webSocketDebuggerUrl,{perMessageDeflate:false});
 socket.on('message',raw=>{const m=JSON.parse(raw.toString());if(!m.id)return;const p=pending.get(m.id);if(!p)return;clearTimeout(p.timer);pending.delete(m.id);m.error?p.reject(Error('PROTOCOL_ERROR')):p.resolve(m.result);});
 await new Promise((resolve,reject)=>{socket.once('open',resolve);socket.once('error',reject);});
 const call=(method,params={})=>new Promise((resolve,reject)=>{const current=++id;const timer=setTimeout(()=>{pending.delete(current);reject(Error('TIMEOUT_'+method.replace(/[^A-Za-z]/g,'_').toUpperCase()));},10000);pending.set(current,{resolve,reject,timer});socket.send(JSON.stringify({id:current,method,params}));});
 const result=await call('Runtime.evaluate',{expression:'1+1',returnByValue:true});if(result.result.value!==2)throw Error('EVALUATION_REQUIRED');checks.push('empty_tab_evaluation');
 await call('Page.enable');checks.push('page_protocol');
 await call('Network.enable',{maxTotalBufferSize:1048576,maxResourceBufferSize:65536});checks.push('bounded_network_protocol');
 return {status:'EMPTY_TAB_WS_PROTOCOL_PASS',checks,application_tested:false,credentials_read:false,application_requests:0,production_changed:false};
}
main().then(value=>{fs.writeFileSync(out,JSON.stringify(value,null,2)+'\n',{flag:'wx'});console.log(JSON.stringify(value));}).catch(e=>{const value={status:'PROTOCOL_STOP_PRESERVE',checks,safe_stop:/^[A-Z_]+$/.test(e.message)?e.message:e.name,application_tested:false,credentials_read:false,production_changed:false};fs.writeFileSync(out,JSON.stringify(value,null,2)+'\n',{flag:'wx'});console.log(JSON.stringify(value));process.exitCode=1;}).finally(async()=>{if(socket?.readyState===WS.OPEN)socket.send(JSON.stringify({id:++id,method:'Browser.close'}));for(const p of pending.values())clearTimeout(p.timer);await delay(300);socket?.terminate();});
