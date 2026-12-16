'use strict';
// Restrict this owned Expo server to the selected RFC1918 subnet; no tunnel.
const net=require('node:net'),http=require('node:http');
const host=process.env.ORO_LOCAL_LAN_HOST,prefix=Number(process.env.ORO_LOCAL_LAN_PREFIX);
if(!/^\d+\.\d+\.\d+\.\d+$/.test(host||'')||prefix<24||prefix>30)throw Error('LOCAL_METRO_LAN_SCOPE_REQUIRED');
const integer=ip=>ip.split('.').reduce((n,v)=>(n*256+Number(v))>>>0,0),mask=(0xffffffff<<(32-prefix))>>>0;
const allowed=raw=>{const ip=String(raw||'').replace(/^::ffff:/,'');return ip==='127.0.0.1'||ip==='::1'||(/^\d+\.\d+\.\d+\.\d+$/.test(ip)&&((integer(ip)&mask)>>>0)===((integer(host)&mask)>>>0))};
const listen=net.Server.prototype.listen;
net.Server.prototype.listen=function(...args){
 if(typeof args[0]==='object'&&args[0]!==null&&!args[0].path){args[0]={...args[0],host};}
 else if(typeof args[0]==='number'||/^\d+$/.test(String(args[0]))){if(typeof args[1]==='string')args[1]=host;else args.splice(1,0,host);}
 return listen.apply(this,args);
};
const emit=http.Server.prototype.emit;
http.Server.prototype.emit=function(event,...args){
 if((event==='request'||event==='upgrade')&&!allowed(args[0]?.socket?.remoteAddress)){
  if(event==='request'){args[1].writeHead(403);args[1].end('Local development network only.');}
  else args[1].destroy();return true;
 }
 return emit.call(this,event,...args);
};
