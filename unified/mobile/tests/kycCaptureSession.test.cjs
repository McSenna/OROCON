const { test } = require('node:test');
const assert = require('node:assert/strict');
const createLoader = require('./helpers/loadTs.cjs');
const mod = createLoader()('src/features/kycFoundation/captureSession.ts');
function fixture(options={}) {
  let now=1000,clears=0,initializes=0;const owned=new Set(),released=[];
  const files={initialize(){initializes++;if(options.initializeFail)throw Error('PRIVATE');},
    clear(){clears++;if(options.cleanupFail)throw Error('PRIVATE');owned.clear();},
    discard(uri){owned.delete(uri);},async prepare(){
      if(options.prepare)await options.prepare();if(options.prepareFail)throw Error('PRIVATE');
      const image={uri:'file:///cache/owned.jpg',source:'camera',side:'front',bytes:3,width:100,height:100};owned.add(image.uri);return image;
    }};
  const session=new mod.SyntheticKycCaptureSession(files,uri=>{
    released.push(uri);if(options.releaseFail)throw Error('PRIVATE');
  },()=>now);
  return {session,owned,released,now:value=>{now=value;},counts:()=>({clears,initializes})};
}
function ready(h){h.session.start(true,true);for(let i=0;i<4;i++)h.session.acknowledge();}
test('capture requires explicit synthetic boundary and camera permission',()=>{
  const h=fixture();for(const [synthetic,permission] of [[false,true],[true,false],[false,false]])
    assert.throws(()=>h.session.start(synthetic,permission),/NOT_AUTHORIZED/);
  assert.equal(h.counts().initializes,0);
});
test('all guidance exists and only explicit ordered acknowledgments advance',async()=>{
  const h=fixture();h.session.start(true,true);assert.deepEqual(Array.from(mod.GUIDANCE),['face_front','look_left','look_right','blink']);
  await assert.rejects(h.session.capture(async()=>null),/NOT_READY/);
  for(let i=0;i<4;i++){assert.equal(h.session.view().step,i);h.session.acknowledge();}
  assert.throws(()=>h.session.acknowledge(),/UNAVAILABLE/);assert.equal(h.session.view().livenessAssessed,false);
});
test('front capture preview and confirmation do not set biometric assurance',async()=>{
  const h=fixture();ready(h);await h.session.capture(async()=>'file:///cache/Camera/a.jpg');h.session.confirm();
  assert.equal(h.session.view().completed,true);assert.equal(h.session.view().faceMatchAssessed,false);
  assert.equal(h.session.view().livenessAssessed,false);assert.deepEqual(h.released,['file:///cache/Camera/a.jpg']);
  await assert.rejects(h.session.capture(async()=>null),/NOT_READY/);
  h.session.invalidate();assert.equal(h.owned.size,0);assert.equal(h.session.view().image,null);
});
test('camera cancellation retains no image',async()=>{
  const h=fixture();ready(h);await h.session.capture(async()=>null);assert.equal(h.session.view().image,null);assert.equal(h.released.length,0);
});
test('background during native capture cleans late output and cannot reenter',async()=>{
  const h=fixture();ready(h);let release;
  const pending=h.session.capture(()=>new Promise(resolve=>{release=resolve;}));
  h.session.invalidate();assert.throws(()=>h.session.start(true,true),/NOT_AUTHORIZED/);
  release('file:///cache/Camera/late.jpg');await pending;
  assert.equal(h.session.view().image,null);assert.equal(h.owned.size,0);assert.equal(h.released.length,1);
});
test('background during image preparation discards late owned copy',async()=>{
  let release,entered;const prepared=new Promise(resolve=>{entered=resolve;});
  const h=fixture({prepare:()=>new Promise(resolve=>{release=resolve;entered();})});ready(h);
  const pending=h.session.capture(async()=>'file:///cache/Camera/a.jpg');await prepared;
  h.session.invalidate();release();await pending;assert.equal(h.owned.size,0);assert.equal(h.session.view().image,null);
});
test('unmount during capture rejects late image and cannot restart disposed session',async()=>{
  const h=fixture();ready(h);let release;const pending=h.session.capture(()=>new Promise(resolve=>{release=resolve;}));
  h.session.dispose();release('file:///cache/Camera/a.jpg');await pending;
  assert.equal(h.session.view().image,null);assert.throws(()=>h.session.start(true,true),/NOT_AUTHORIZED/);
});
test('double capture cannot race or create another image',async()=>{
  const h=fixture();ready(h);let release;const pending=h.session.capture(()=>new Promise(resolve=>{release=resolve;}));
  await assert.rejects(h.session.capture(async()=>null),/NOT_READY/);release(null);await pending;
});
test('fixed expiry and backwards clock discard capture without extension',()=>{
  for(const now of [181000,999,NaN]){const h=fixture();ready(h);h.now(now);h.session.tick();
    assert.equal(h.session.view().active,false);assert.throws(()=>h.session.confirm(),/NOT_READY/);}
});
test('decode and native cleanup failures remain safe and fail closed',async()=>{
  for(const option of ['prepareFail','releaseFail','cleanupFail']){
    const h=fixture({[option]:true});ready(h);await h.session.capture(async()=>'file:///cache/Camera/a.jpg');
    if(option==='cleanupFail')h.session.invalidate();
    assert.equal(h.session.view().active,false);assert.equal(h.session.view().image,null);
    assert.doesNotMatch(h.session.view().error,/PRIVATE|file:/);
    if(option!=='prepareFail')assert.throws(()=>h.session.start(true,true),/NOT_AUTHORIZED/);
  }
});
test('camera ownership rejects traversal, remote/gallery and shared-root deletion',()=>{
  assert.equal(mod.ownedCameraOutput('file:///cache/Camera/abc-123.jpg','file:///cache/'),true);
  for(const uri of ['file:///cache/Camera/../private.jpg','file:///cache/Camera/%2e.jpg','file:///cache/Camera/a.jpg?token=x',
    'file:///cache/other.jpg','content://gallery/a.jpg','https://example.invalid/a.jpg','file:///cache/Camera/'])
    assert.equal(mod.ownedCameraOutput(uri,'file:///cache'),false,uri);
});
