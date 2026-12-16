const { test } = require('node:test'); const assert = require('node:assert/strict');
const loadTs = require('./helpers/loadTs.cjs');
const loader = () => loadTs({}, { __DEV__: true, URL, FormData, Blob, fetch: () => { throw Error('NO_NETWORK'); } });
const ok = data => new Response(JSON.stringify({ success: true, data }));
test('approved HTTPS trial is distinct from default loopback and blocks production', () => {
  const m = loader()('src/config/unifiedApi.ts');
  assert.equal(m.unifiedApiBase('1', 'https://registration-lab.school.edu.ph/api/index.php', '1'), 'https://registration-lab.school.edu.ph/api/index.php');
  for (const base of ['https://oroconnect.tech/api/index.php','https://foo.oroconnect.tech/api/index.php','http://registration-lab.school.edu.ph/api/index.php','https://x.invalid/api/index.php','https://u:p@registration-lab.school.edu.ph/api/index.php','https://registration-lab.school.edu.ph/api/index.php?x=1']) assert.equal(m.unifiedApiBase('1', base, '1'), null);
  assert.equal(m.unifiedApiBase('1',m.UNIFIED_LAB_API,'1'),null);
});
test('genuine intake needs explicit endpoint, review flag and private trial grant before requests', () => {
  const { IntegrationClient } = loader()('src/features/module01aIntegration/client.ts');let requests=0;const request=()=>{requests++;throw Error('NO_NETWORK');};
  for(const options of [{apiBase:'https://oroconnect.tech/api/index.php',genuineDevelopmentApproved:true,trialGrant:'a.'+'f'.repeat(64)},
    {apiBase:'https://registration-lab.school.edu.ph/api/index.php',genuineDevelopmentApproved:false,trialGrant:'a.'+'f'.repeat(64)},
    {apiBase:'https://registration-lab.school.edu.ph/api/index.php',genuineDevelopmentApproved:true,trialGrant:''}])assert.throws(()=>new IntegrationClient(true,request,options));
  assert.equal(requests,0);
});
test('genuine profile and side policy is server owned; mode mismatch cannot fall back to synthetic', async () => {
  const load=loader();const {IntegrationClient}=load('src/features/module01aIntegration/client.ts');const f=load('src/features/registrationIntake/review/syntheticReviewFixture.ts');
  const calls=[];let policy={synthetic_only:false,parser_version:'approved-profile-labels-v1',notices:f.SYNTHETIC_NOTICES,profiles:[{id_type:'postal_id',profile_id:'fictional-test-layout',required_sides:['front','back']}]};
  const request=async(url,init)=>{calls.push({url,init});if(url.endsWith('/csrf-token'))return ok({csrf_token:'a'.repeat(64)});if(url.endsWith('/intake-policy'))return ok(policy);if(url.endsWith('/intake'))return ok({intake_id:'a'.repeat(32),revision:1});throw Error('NO_NETWORK');};
  const options={apiBase:'https://registration-lab.school.edu.ph/api/index.php',genuineDevelopmentApproved:true,trialGrant:'a.'+'f'.repeat(64)};
  const c=new IntegrationClient(true,request,options);await c.policy();assert.equal(c.syntheticOnly,false);assert.deepEqual(Array.from(c.availableProfiles[0].required_sides),['front','back']);
  await assert.rejects(c.start('national_id',true));await c.start('postal_id',true,'fictional-test-layout');
  assert.equal(calls.at(-1).init.headers['X-OroConnect-Trial-Grant'],options.trialGrant);
  const before=calls.length;await assert.rejects(c.uploadAndExtract());await assert.rejects(c.uploadCaptures([{uri:'file:///cache/a.jpg',side:'front',source:'camera',bytes:100,width:200,height:100}],true,()=>true));assert.equal(calls.length,before);
  policy={...policy,synthetic_only:true};const mismatch=new IntegrationClient(true,request,options);await assert.rejects(mismatch.policy());
});
test('unapproved reverse capture stays blocked; explicit side profile admits only that side', () => {
  const load=loader();const state=load('src/features/registrationIntake/captureState.ts');const {PROFILES}=load('src/features/registrationIntake/captureProfiles.ts');
  const profiles={...PROFILES,national_id:{...PROFILES.national_id,key:'fictional-test-layout',sides:['front','back']}};
  let s=state.captureReducer(state.initialCaptureState(),{type:'select',idType:'national_id'},profiles,'back');s=state.captureReducer(s,{type:'start'},profiles,'back');
  const image={uri:'file:///cache/a.jpg',side:'back',source:'camera',bytes:100,width:200,height:100};
  const pass=state.captureReducer(s,{type:'image',generation:s.generation,image},profiles,'back');assert.equal(state.canReview(pass,profiles,'back'),true);
  assert.equal(state.canReview(pass),false);assert.equal(state.canReview(pass,profiles,'front'),false);
});
test('cross-side autofill preserves known uploaded provenance and rejects an unknown evidence ID', () => {
  const load=loader();const m=load('src/features/registrationIntake/review/reviewModel.ts');const f=load('src/features/registrationIntake/review/syntheticReviewFixture.ts');
  const value=JSON.parse(JSON.stringify(f.SYNTHETIC_AUTOFILL));value.parser_version='approved-profile-labels-v1';
  const first={evidence_id:value.evidence_id,side:'front',extraction_id:value.extraction_id},second={evidence_id:'e'.repeat(32),side:'back',extraction_id:'f'.repeat(32)};
  value.evidence_sources=[first,second];value.observations.address.source={...value.observations.address.source,evidence_id:second.evidence_id,side:'back'};
  const expected={intake_id:value.intake_id,revision:value.revision,evidence_id:value.evidence_id,extraction_id:value.extraction_id,result_sha256:value.result_sha256,idType:'national_id',parserVersion:'approved-profile-labels-v1',evidenceSources:[first,second]};
  assert.equal(m.parseAutofill(value,expected).observations.address.source.side,'back');
  value.observations.address.source.evidence_id='9'.repeat(32);assert.throws(()=>m.parseAutofill(value,expected));
});
test('pending status admits KYC reconciliation but never grants resident access or a new approval', () => {
  const m=loader()('src/utils/registrationStatus.ts');
  const base={registration_status:'pending',message:'Verification pending',updated_at:null,can_resubmit:false,requires_fresh_login:false};
  assert.equal(m.parseRegistrationStatus({...base,next_action:'continue_kyc'}).next_action,'continue_kyc');
  assert.equal(m.parseRegistrationStatus({...base,next_action:'approve'}),null);
  assert.equal(m.parseRegistrationStatus({...base,next_action:'fresh_login'}),null);
  assert.equal(m.parseRegistrationStatus({...base,registration_status:'verified',requires_fresh_login:true,next_action:'continue_kyc'}),null);
});
