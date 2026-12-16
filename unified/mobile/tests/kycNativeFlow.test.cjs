const {test}=require('node:test');
const assert=require('node:assert/strict');
const loader=require('./helpers/loadTs.cjs');
function fixture(options={}){
  const events=[];let release;
  const session={attempt_id:'a'.repeat(32),session_id:'12345678-1234-1234-1234-123456789abc',region:'us-east-1',expires_at:Math.floor(Date.now()/1000)+120,
    credentials:{access_key_id:'ASIA_SYNTHETIC_NOT_VALID',secret_access_key:'x'.repeat(40),session_token:'SYNTHETIC-NOT-A-CREDENTIAL',expires_at:Math.floor(Date.now()/1000)+900}};
  const native={async capture(){events.push('native');if(options.wait)return new Promise(resolve=>{release=resolve;});if(options.nativeError)throw Error('PRIVATE');return{status:options.status??'capture_complete'};},async cancel(){events.push('native_cancel');}};
  const backend={async create(){events.push('create');if(options.createError)throw Error('PRIVATE');return options.session??session;},
    async assess(id){events.push('assess');assert.equal(id,session.attempt_id);if(options.assessError)throw Error('PRIVATE');return{attempt_id:options.wrongAttempt?'b'.repeat(32):id,registration_status:'pending',automatic_activation:options.approve??false};},
    async cancel(){events.push('server_cancel');}};
  const {NativeKycFlow}=loader({'expo-modules-core':{requireOptionalNativeModule:()=>options.missing?null:native}}, {__DEV__:options.development??true})('src/features/kycFoundation/nativeProvider.ts');
  return{flow:new NativeKycFlow(backend,options.approved??true),events,release:v=>release(v),session};
}
test('native SDK and explicit development opt-in are mandatory; no synthetic fallback',async()=>{
  for(const options of [{missing:true},{approved:false},{development:false}]){const h=fixture(options);await assert.rejects(h.flow.run(),/DISABLED|BUILD_REQUIRED/);assert.deepEqual(h.events,[]);}
});
test('native completion only invokes server assessment and never reports local PAD pass',async()=>{
  const h=fixture();const v=await h.flow.run();assert.deepEqual(h.events,['create','native','assess']);assert.equal(v.automatic_activation,false);
  await assert.rejects(h.flow.run(),/DISABLED/);assert.equal(h.events.length,3);
});
test('cancelled, interrupted, expired and failed SDK outcomes cannot invoke comparison',async()=>{
  for(const status of ['cancelled','interrupted','expired','provider_error']){const h=fixture({status});await assert.rejects(h.flow.run(),/RECONCILIATION/);
    assert.deepEqual(h.events,['create','native','server_cancel']);}
});
test('network and uncertain server outcomes remain pending without retry',async()=>{
  for(const options of [{createError:true},{nativeError:true},{assessError:true},{wrongAttempt:true},{approve:true}]){
    const h=fixture(options);await assert.rejects(h.flow.run(),/RECONCILIATION/);await assert.rejects(h.flow.run(),/DISABLED/);
    assert.equal(h.events.filter(e=>e==='create').length,1);
  }
});
test('expired and malformed server sessions stop before native capture',async()=>{
  const base=fixture().session;
  for(const field of ['session_id','region','expires_at','credentials']){const session={...base,[field]:field==='expires_at'?1:null};const h=fixture({session});
    await assert.rejects(h.flow.run(),/RECONCILIATION/);assert.equal(h.events.includes('native'),false);}
});
test('background/unmount cancellation cannot assess a late completed capture',async()=>{
  const h=fixture({wait:true});const pending=h.flow.run();await new Promise(resolve=>setImmediate(resolve));await h.flow.cancel();
  h.release({status:'capture_complete'});await assert.rejects(pending,/RECONCILIATION/);assert.equal(h.events.includes('assess'),false);assert.ok(h.events.includes('native_cancel'));
});

test('native Activity owns background handling only during the actual capture promise',async()=>{
  const h=fixture({wait:true});assert.equal(h.flow.nativeCaptureActive,false);
  const pending=h.flow.run();await new Promise(resolve=>setImmediate(resolve));assert.equal(h.flow.nativeCaptureActive,true);
  h.release({status:'capture_complete'});await pending;assert.equal(h.flow.nativeCaptureActive,false);
});

test('native capture exception clears Activity lifecycle ownership',async()=>{
  const h=fixture({nativeError:true});await assert.rejects(h.flow.run());assert.equal(h.flow.nativeCaptureActive,false);
});
test('cancellation before launch prevents a provider session from being created',async()=>{
  const h=fixture();await h.flow.cancel();await assert.rejects(h.flow.run(),/DISABLED/);
  assert.equal(h.events.includes('create'),false);
});
test('dev build identity cannot collide with production, staging or release profiles',()=>{
  const configPath=require.resolve('../app.config.js');const config={android:{package:'com.oroconnect.mobile'},owner:'ianjames123',slug:'oroconnect-mobile',extra:{eas:{projectId:'611892ec-c705-455a-99dd-8983f07c95ae'}}};
  const before={...process.env};try{
    process.env.OROCONNECT_KYC_DEVELOPMENT_BUILD='1';process.env.EAS_BUILD_PROFILE='module01b-development';
    delete process.env.OROCONNECT_RELEASE_BUILD;delete process.env.OROCONNECT_STAGING_BUILD;delete process.env.OROCONNECT_CLOUD_STAGING_BUILD;
    delete require.cache[configPath];const configure=require(configPath);const dev=configure({config});
    assert.equal(dev.android.package,'com.oroconnect.mobile.kycdev');assert.equal(dev.android.allowBackup,false);assert.equal(dev.extra.genuineBiometricCallsAuthorized,false);
    for(const p of ['production','preview','cloud-staging']){process.env.EAS_BUILD_PROFILE=p;assert.throws(()=>configure({config}),/ISOLATED_MODULE01B_PROFILE_REQUIRED/);}
  }finally{for(const key of Object.keys(process.env))if(!Object.hasOwn(before,key))delete process.env[key];Object.assign(process.env,before);}
});
