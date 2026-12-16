'use strict';
const fs=require('node:fs'),path=require('node:path'),os=require('node:os'),crypto=require('node:crypto'),{spawn,spawnSync}=require('node:child_process');
// OROCONNECT_LOCAL_DB=oroconnect_db uses a fresh import of backend/sql/oroconnect_complete_schema.sql
// (private configuration.oroconnect_db.json); the default is the setup.php database oroconnect_local_demo.
const target=process.env.OROCONNECT_LOCAL_DB||'oroconnect_local_demo';
if(!['oroconnect_local_demo','oroconnect_db'].includes(target))throw Error('OROCONNECT_LOCAL_DB must be oroconnect_local_demo or oroconnect_db.');
const base=path.resolve(__dirname,'../..'),root=require('./local-root.cjs'),file=path.join(root,target==='oroconnect_local_demo'?'configuration.json':`configuration.${target}.json`);
const service=process.argv[2]||'backend',config=JSON.parse(fs.readFileSync(file,'utf8'));
if(config.localhost_demo!==true||config.db_name!==target||config.db_host!=='127.0.0.1'||config.db_port!==3306||config.production_enabled!==false)throw Error('Explicit localhost demo required.');
// OROCONNECT_DEMO_LAN=off keeps the API on 127.0.0.1 (laptop-only testing; Expo Go on a phone needs LAN).
const lan=process.env.OROCONNECT_DEMO_LAN==='off'?null:process.env.OROCONNECT_DEMO_LAN_IP||Object.values(os.networkInterfaces()).flat().find(i=>i.family==='IPv4'&&!i.internal&&/^(10\.|192\.168\.|172\.(1[6-9]|2\d|3[01])\.)/.test(i.address))?.address;
const env={...process.env};
for(const k of Object.keys(env))if(k.startsWith('EXPO_PUBLIC_')||k.startsWith('OROCONNECT_')||k.startsWith('VITE_')||k==='EAS_BUILD'||k==='EAS_BUILD_PROFILE')delete env[k];
env.OROCONNECT_UNIFIED_CONFIG=file;
// Windows: XAMPP PHP. Elsewhere: OROCONNECT_LOCAL_PHP, else XAMPP's /opt/lampp PHP (all extensions built in), else PATH php.
const php=process.platform==='win32'?'C:/xampp/php/php.exe':process.env.OROCONNECT_LOCAL_PHP||(fs.existsSync('/opt/lampp/bin/php')?'/opt/lampp/bin/php':'php');
const phpIni=path.join(__dirname,process.platform==='win32'?'php.ini':'php.linux.ini');
let executable=php,args=[],cwd=base;
switch(service){
 case 'backend':
  if(process.platform==='win32'){
   const principals=[...new Set([os.userInfo().username,process.env.USERNAME].filter(Boolean))];
   const acl=spawnSync('icacls.exe',[root,'/inheritance:r','/grant:r',...principals.map(name=>`${process.env.COMPUTERNAME}\\${name}:(OI)(CI)F`),'SYSTEM:(OI)(CI)F'],{encoding:'utf8',windowsHide:true});
   if(acl.status!==0)throw Error('Private local storage ACL could not be set.');
  }
  if(lan){config.lan_development={enabled:true,fictional_only:true,host:lan,prefix:28,api_port:33939,expires_at:Math.floor(Date.now()/1000)+43200};fs.writeFileSync(file,JSON.stringify(config,null,2));env.OROCONNECT_LOCAL_LAN_ENABLED='1';}
  args=['-c',phpIni,'-d',`session.save_path=${path.join(root,'sessions')}`,'-S',lan?'0.0.0.0:33939':'127.0.0.1:33939','backend/unified-router.php'];break;
 case 'frontend':
  env.VITE_API_BASE_URL='http://127.0.0.1:33939/api/index.php';cwd=path.join(base,'frontend');executable=process.execPath;args=['node_modules/vite/bin/vite.js','--host','127.0.0.1','--port','33940','--strictPort','--mode','unified'];break;
 case 'mobile':
  if(!lan)throw Error('No private LAN address. Set OROCONNECT_DEMO_LAN_IP.');
  env.OROCONNECT_LOCAL_EXPO_GO='1';env.EXPO_PUBLIC_LOCAL_EXPO_GO='1';env.EXPO_PUBLIC_UNIFIED_LAB='1';env.EXPO_PUBLIC_UNIFIED_API_BASE=`http://${lan}:33939/api/index.php`;env.REACT_NATIVE_PACKAGER_HOSTNAME=lan;env.EXPO_OFFLINE='1';
  cwd=path.join(base,'mobile');executable=process.execPath;args=['node_modules/expo/bin/cli','start','--go','--lan','--port','8082'];break;
 case 'accounts':console.log(fs.readFileSync(path.join(root,'LOCAL-ACCOUNTS.PRIVATE.txt'),'utf8'));process.exit(0);
 case 'otp':{
  const email=process.argv[3];if(!email)throw Error('Pass the local account email.');
  const inbox=path.join(root,'inbox'),messages=fs.readdirSync(inbox).filter(n=>n.endsWith('.json')).map(n=>({file:n,time:fs.statSync(path.join(inbox,n)).mtimeMs})).sort((a,b)=>b.time-a.time);
  for(const m of messages){const v=JSON.parse(fs.readFileSync(path.join(inbox,m.file)));if(v.email===email){console.log(v.code);process.exit(0);}}throw Error('No captured OTP for that email.');
 }
 default:throw Error('Use backend, frontend, mobile, accounts, or otp.');
}
env.OROCONNECT_UNIFIED_CONFIG_SHA256=crypto.createHash('sha256').update(fs.readFileSync(file)).digest('hex');
const child=spawn(executable,args,{cwd,env,stdio:'inherit',windowsHide:true});
child.on('error',e=>{console.error(e.message);process.exitCode=1;});child.on('exit',code=>{process.exitCode=code??1;});
for(const signal of ['SIGINT','SIGTERM'])process.on(signal,()=>child.kill(signal));
