/* global __dirname */
const { test } = require('node:test');
const assert = require('node:assert/strict');
const factory=require('./helpers/loadTs.cjs');
function lab(options={}) {
  const data=new Map(); const deleted=[]; let seq=0;
  const storage={root:'file:///cache/oroconnect-b1-synthetic',cache:'file:///cache',
    initialize(){ if(options.initializeFail) throw new Error('PRIVATE path'); },
    list:()=>[...data.keys()].filter(p=>p.startsWith(storage.root+'/')),
    exists:p=>data.has(p),size:p=>options.sizeMismatch?4:data.get(p),
    copy(from,to){data.set(to,data.get(from));if(options.copyFail)throw new Error('PRIVATE');},
    remove(p){if(options.removeFail)throw new Error('PRIVATE'); deleted.push(p);data.delete(p);}};
  const encode=async(uri,edge,quality,generated)=>{
    if(options.decodeFail)throw new Error('PRIVATE uri');
    const out=options.unsafeOutput?uri:'file:///cache/ImageManipulator/generated'+(++seq)+'.jpg';
    data.set(out,3);generated(out);return {uri:out,base64:'/9j/',width:100,height:80};
  };
  const mod=factory({'expo-file-system':{},'expo-image-manipulator':{}})('src/features/registrationIntake/captureFiles.ts');
  const files=new mod.CaptureFiles(storage,encode);
  return {files,storage,data,deleted,mod};
}
test('B12 prepared copies and exact generated outputs cleaned, gallery originals untouched',async()=>{
  const h=lab();h.data.set('content://gallery/1',3);h.files.initialize();
  const image=await h.files.prepare('content://gallery/1','gallery');
  assert.equal(image.bytes,3);assert.equal(h.data.has(image.uri),true);
  assert.equal(h.data.has('file:///cache/ImageManipulator/generated1.jpg'),false);
  h.files.clear();assert.equal(h.data.has(image.uri),false);assert.equal(h.data.has('content://gallery/1'),true);
  assert.equal(h.deleted.includes('content://gallery/1'),false);
});
test('B12 startup cleanup only recognized B1 files, unknown entries stop without deletion',()=>{
  const h=lab();const orphan=h.storage.root+'/b1_'+'a'.repeat(24)+'_1.jpg';
  h.data.set(orphan,3);h.files.initialize();assert.equal(h.data.has(orphan),false);
  h.data.set(h.storage.root+'/other.jpg',3);
  assert.throws(()=>h.files.initialize(),/cleanup failed/);
  assert.equal(h.data.has(h.storage.root+'/other.jpg'),true);
});
test('B05 decode/copy/size failure keeps only safe errors and removes partial copies',async()=>{
  for(const options of [{decodeFail:true},{copyFail:true},{sizeMismatch:true}]) {
    const h=lab(options);h.files.initialize();
    await assert.rejects(h.files.prepare('content://gallery/1','gallery'),error=>{
      assert.doesNotMatch(error.message,/PRIVATE|content:|file:/);return true;
    });
    assert.equal([...h.data.keys()].filter(p=>p.startsWith(h.storage.root+'/')).length,0);
  }
});
test('B12 unsafe output cannot authorize erasing the original gallery path',async()=>{
  const h=lab({unsafeOutput:true});h.files.initialize();
  await assert.rejects(h.files.prepare('content://gallery/1','gallery'));
  assert.equal(h.deleted.includes('content://gallery/1'),false);
});
test('B12 cleanup failure blocks subsequent reuse and never deletes arbitrary URI',async()=>{
  const h=lab();h.files.initialize();const image=await h.files.prepare('content://gallery/1','gallery');
  h.storage.remove=()=>{throw new Error('PRIVATE');};
  assert.throws(()=>h.files.clear(),/cleanup failed/);assert.equal(h.files.failed,true);
  await assert.rejects(h.files.prepare('content://gallery/2','gallery'));
  const h2=lab();assert.throws(()=>h2.files.discard('content://gallery/1'),/Unsafe/);
  assert.equal(h2.deleted.length,0);assert.ok(image.uri);
});
test('B10 two preparations use exclusive distinct owned destinations',async()=>{
  const h=lab();h.files.initialize();
  const [a,b]=await Promise.all([h.files.prepare('content://gallery/1','gallery'),h.files.prepare('content://gallery/2','gallery')]);
  assert.notEqual(a.uri,b.uri);h.files.clear();assert.equal(h.storage.list().length,0);
});
test('B12 stale-result discard failure marks the file manager unusable',async()=>{
  const h=lab();h.files.initialize();const image=await h.files.prepare('content://gallery/1','gallery');
  h.storage.remove=()=>{throw Error('PRIVATE native error');};
  assert.throws(()=>h.files.discard(image.uri),/cleanup failed/);
  assert.equal(h.files.failed,true);
  await assert.rejects(h.files.prepare('content://gallery/2','gallery'));
});
test('B10 native image references all release even when one release fails',async()=>{
  let bitmapReleases=0,contextReleases=0;
  const bitmap={width:100,height:80,saveAsync:async()=>({uri:'file:///cache/ImageManipulator/a.jpg',base64:'/9j/',width:100,height:80}),
    release(){bitmapReleases++;throw Error('PRIVATE');}};
  const native={SaveFormat:{JPEG:'jpeg'},ImageManipulator:{manipulate:()=>({
    renderAsync:async()=>bitmap,release(){contextReleases++;}})}};
  const mod=factory({'expo-file-system':{},'expo-image-manipulator':native})('src/features/registrationIntake/captureFiles.ts');
  await assert.rejects(mod.nativeEncoder('content://gallery/1',2400,.88,()=>{}),/release failed/);
  assert.equal(bitmapReleases,1);assert.equal(contextReleases,1);
});
test('B13/B14 feature import graph has no network, persistence or identity mutation module',()=>{
  const fs=require('node:fs'),path=require('node:path');const dir=path.resolve(__dirname,'../src/features/registrationIntake');
  // Group D adds a review subdirectory: retain this guard over ALL feature sources.
  const sources=fs.readdirSync(dir,{recursive:true}).map(p=>path.join(dir,p))
    .filter(p=>fs.statSync(p).isFile()).map(p=>fs.readFileSync(p,'utf8')).join('\n');
  assert.doesNotMatch(sources,/\b(?:fetch|XMLHttpRequest|FormData|AsyncStorage|console)\b|from ['"][^'"]*(?:services\/api|identityUpload|RegistrationContext)/);
  assert.doesNotMatch(sources,/liveness_passed|verification_status|postIdentityMultipart/);
});
