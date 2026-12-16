const { test } = require('node:test');
const assert = require('node:assert/strict');
const s = require('./helpers/loadTs.cjs')()('src/features/registrationIntake/captureState.ts');
const image = () => ({ uri: 'file:///cache/b1.jpg', source: 'gallery', side: 'front', bytes: 3, width: 100, height: 80 });
function started() { return s.captureReducer(s.captureReducer(s.initialCaptureState(),{type:'select',idType:'national_id'}),{type:'start'}); }
test('B07 review rejects missing, extra, wrong-side and privileged image shapes', () => {
  let state = started(); assert.equal(s.canReview(state), false);
  for (const invalid of [null,{...image(),side:'back'},{...image(),extra_side:'back'},{...image(),confidence:1}]) {
    const next=s.captureReducer(state,{type:'image',generation:state.generation,image:invalid});
    assert.equal(s.canReview(next),false);
  }
  state=s.captureReducer(state,{type:'image',generation:state.generation,image:image()});
  assert.equal(s.canReview(state),true); assert.equal(state.confirmed,false);
  state=s.captureReducer(state,{type:'confirm',clear:true}); assert.equal(state.confirmed,true);
});
test('B08 retake, type change and late completions invalidate confirmation and generation', () => {
  let state=started();const token=state.generation;
  state=s.captureReducer(state,{type:'invalidate'});
  assert.equal(s.captureReducer(state,{type:'image',generation:token,image:image()}),state);
  state=s.captureReducer(state,{type:'select',idType:'drivers_license'});
  assert.equal(state.image,null); assert.equal(state.confirmed,false);
  state=s.captureReducer(state,{type:'select',idType:'postal_id'});
  assert.equal(state.idType,null); assert.equal(s.canReview(state),false);
});
test('B09 local state has no server identity, mutable image alias or activation status', () => {
  let state=started();const input=image();
  state=s.captureReducer(state,{type:'image',generation:state.generation,image:input});
  input.bytes=999;
  assert.equal(state.image.bytes,3);
  assert.equal(Object.isFrozen(state.image),true);
  assert.doesNotMatch(JSON.stringify(state),/intake_id|evidence_id|liveness|approved|verified|password|otp/);
});
test('B10 duplicate start and stale failure do not create a second job', () => {
  const state=started();
  assert.equal(s.captureReducer(state,{type:'start'}),state);
  assert.equal(s.captureReducer(state,{type:'error',generation:state.generation-1,message:'old'}),state);
});
test('B11 reset/process restart never restores old evidence', () => {
  let state=started();state=s.captureReducer(state,{type:'image',generation:state.generation,image:image()});
  const reset=s.captureReducer(state,{type:'reset'});
  assert.equal(reset.image,null); assert.equal(reset.idType,null);assert.equal(reset.confirmed,false);
  assert.equal(s.initialCaptureState().image,null);
});
