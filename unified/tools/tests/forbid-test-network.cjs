'use strict';
// Owned regression processes only. VM fixtures may supply inert adapters, but
// an accidental actual HTTP/TCP request is refused before DNS/socket creation.
const fs=require('node:fs'),path=require('node:path');
let blocked=0;
const deny=()=>{blocked++;throw Error('REAL_TEST_NETWORK_FORBIDDEN')};
for(const name of ['node:http','node:https']){const module=require(name);module.request=deny;module.get=deny;}
const net=require('node:net'),original=net.Socket.prototype.connect;
net.Socket.prototype.connect=function(...args){const v=args[0];const ipc=typeof v==='string'&&v.startsWith('\\\\.\\pipe\\')||v&&typeof v==='object'&&typeof v.path==='string'&&!v.port;if(ipc)return original.apply(this,args);return deny()};
net.connect=net.createConnection=deny;
globalThis.fetch=async()=>deny();
process.once('exit',()=>{
 const target=process.env.ORO_TEST_NETWORK_AUDIT_FILE;if(!target)return;
 const parent=path.resolve(__dirname,'../../docs/verification/local-baseline-20261209');
 const resolved=path.resolve(target);
 if(!resolved.startsWith(parent+path.sep)||path.basename(resolved)!=='network-audit.jsonl')return;
 if(fs.existsSync(resolved)&&fs.lstatSync(resolved).isSymbolicLink())return;
 fs.appendFileSync(resolved,JSON.stringify({pid:process.pid,blocked_network_attempts:blocked})+'\n');
});
