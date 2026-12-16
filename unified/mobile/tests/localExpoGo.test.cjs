const {test}=require('node:test'),assert=require('node:assert/strict');
const load=require('./helpers/loadTs.cjs')({}, {URL});
const {localExpoGoBase,PUBLIC_DEMO_API}=load('src/config/localExpoGo.ts');
const {expoGoProtection}=load('src/features/security/expoGoProtection.ts');
test('public demo transport is a release-only exact HTTPS endpoint and never the official API',()=>{
 assert.equal(localExpoGoBase(false,'public-demo',PUBLIC_DEMO_API),PUBLIC_DEMO_API);
 assert.equal(localExpoGoBase(true,'public-demo',PUBLIC_DEMO_API),null);
 for(const v of [undefined,'','https://oroconnect.tech/api/index.php',PUBLIC_DEMO_API+'?x=1',PUBLIC_DEMO_API.replace('https','http'),'https://other.hstgr.cloud/api/index.php'])assert.equal(localExpoGoBase(false,'public-demo',v),null);
 assert.equal(localExpoGoBase(false,'1',PUBLIC_DEMO_API),null);
});
test('Expo Go transport needs development flag and exact private LAN endpoint',()=>{
 const base='http://172.20.10.2:33939/api/index.php';assert.equal(localExpoGoBase(true,'1',base),base);
 assert.equal(localExpoGoBase(false,'1',base),null);assert.equal(localExpoGoBase(true,undefined,base),null);
 for(const v of ['https://oroconnect.tech/api/index.php','http://127.0.0.1:33939/api/index.php','http://8.8.8.8:33939/api/index.php',base+'?x=1',base+'/',base.replace(':33939',':3306'),base.replace('172.20.10.2','172.020.10.2')])assert.equal(localExpoGoBase(true,'1',v),null);
});
test('local screen protection retains other owners and does not permit failed acquisition',async()=>{
 let prevent=0,allow=0,n=0;const module={preventScreenCapture:async()=>{prevent++},allowScreenCapture:async()=>{allow++}};
 const adapter=expoGoProtection(module,()=>`00000000-0000-4000-8000-${(++n).toString().padStart(12,'0')}`);
 const [a,b]=await Promise.all([adapter.protectScreen(),adapter.protectScreen()]);assert.equal(prevent,2);
 await adapter.releaseScreen(a);assert.equal(allow,0);await adapter.releaseScreen(a);await adapter.releaseScreen(b);assert.equal(allow,1);
 const bad=expoGoProtection({preventScreenCapture:async()=>{throw Error('disabled')},allowScreenCapture:async()=>{}},()=>a);
 await assert.rejects(bad.protectScreen());
});
