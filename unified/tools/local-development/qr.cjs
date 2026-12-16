'use strict';
const fs=require('node:fs'),path=require('node:path');
const B=path.resolve(__dirname,'../..');
const QRCode=require(path.join(B,'mobile/node_modules/qrcode-terminal/vendor/QRCode'));
const level=require(path.join(B,'mobile/node_modules/qrcode-terminal/vendor/QRCode/QRErrorCorrectLevel'));
const state=JSON.parse(fs.readFileSync(path.join(B,'docs/verification/local-development-20261210/LOCAL-SERVICES.json'),'utf8'));
const url=state.expo_url,parsed=new URL(url),parts=parsed.hostname.split('.').map(Number);
if(parsed.protocol!=='exp:'||parsed.port!=='8081'||parts.length!==4||parts.some(v=>!Number.isInteger(v)||v<0||v>255)
 ||!(parts[0]===10||(parts[0]===172&&parts[1]>=16&&parts[1]<=31)||(parts[0]===192&&parts[1]===168))
 ||parsed.pathname||parsed.search||parsed.hash||parsed.username||parsed.password)throw Error('EXPLICIT_PRIVATE_EXPO_URL_REQUIRED');
const replacing=process.argv.slice(2).join(' ')==='--preserved-network-rebind';
if(process.argv.length>2&&!replacing)throw Error('EXPLICIT_QR_MODE_REQUIRED');
if(replacing&&!fs.existsSync(path.join(state.network_attempt||'','before-qr.svg')))throw Error('PRESERVED_PREVIOUS_QR_REQUIRED');
const qr=new QRCode(-1,level.M);qr.addData(url);qr.make();
const n=qr.getModuleCount(),rects=[];
for(let y=0;y<n;y++)for(let x=0;x<n;x++)if(qr.isDark(y,x))rects.push(`<rect x="${x+4}" y="${y+4}" width="1" height="1"/>`);
const out=path.join(B,'docs/verification/local-development-20261210/EXPO-GO-QR.svg');
const destination=replacing?out+'.network-new':out;
fs.writeFileSync(destination,`<svg xmlns="http://www.w3.org/2000/svg" width="370" height="370" viewBox="0 0 ${n+8} ${n+8}" shape-rendering="crispEdges"><title>OroConnect fictional local Expo Go ${url}</title><rect width="100%" height="100%" fill="white"/><g fill="#122446">${rects.join('')}</g></svg>`,{flag:'wx'});
if(replacing)fs.renameSync(destination,out);
console.log(JSON.stringify({status:'LOCAL_EXPO_QR_GENERATED',url,file:out,phone_connectivity_verified:false}));
