const {test}=require('node:test');const assert=require('node:assert/strict');
const loadTs=require('./helpers/loadTs.cjs');
const make=()=>loadTs({}, {__DEV__:true,URL,FormData,Blob,fetch:()=>{throw Error('NO_NETWORK');}});
const ok=data=>new Response(JSON.stringify({success:true,data}));
test('saved review resumes owned revision without upload or inherited consent',async()=>{
 const load=make(),{IntegrationClient}=load('src/features/module01aIntegration/client.ts');
 const fixture=load('src/features/registrationIntake/review/syntheticReviewFixture.ts');
 const a=JSON.parse(JSON.stringify(fixture.SYNTHETIC_AUTOFILL));
 const details={...load('src/features/registrationIntake/review/reviewModel.ts').initialReview().details,...a.suggested_values,first_name:'ANNA'};
 const calls=[];const owned={intake_id:a.intake_id,revision:a.revision,parent_revision:null,profile_id:'synthetic-national-front',id_type:'national_id',workflow_state:'draft',review_available:true,correction_request_id:null,correction:null};
 const request=async(url,init)=>{calls.push({url,init});if(url.endsWith('/csrf-token'))return ok({csrf_token:'a'.repeat(64)});
  if(url.endsWith('/intake-policy'))return ok({synthetic_only:true,notices:fixture.SYNTHETIC_NOTICES,profiles:[{id_type:'national_id',profile_id:owned.profile_id,required_sides:['front']}],owned_case:owned});
  if(url.includes('/review?'))return ok({autofill:a,previous_review_id:'b'.repeat(32),reviewed_details:details,reviewed_corrections:{first_name:{reason:'ocr_reading_error'}}});throw Error('UNEXPECTED_REQUEST');};
 const c=new IntegrationClient(true,request);await c.policy();const state=await c.resumeReview();
 assert.equal(state.details.first_name,'ANNA');assert.equal(state.source.suggested_values.first_name,a.suggested_values.first_name);
 assert.equal(state.reasons.first_name,'ocr_reading_error');assert.equal(state.finalAccepted,false);assert.equal(state.uploadAccepted,false);assert.equal(state.informationConfirmed,false);
 assert.equal(calls.every(x=>x.init.method==='GET'),true);await assert.rejects(c.resumeReview());
 c.reset();assert.equal(c.ownedRegistration,null);
});
test('official runtime needs non-debug build, exact endpoint and reviewed pin; client flags grant no server authority',()=>{
 const config={EXPO_PUBLIC_REGISTRATION_MODE:'official-release',EXPO_PUBLIC_RELEASE_APPROVAL_SHA256:'a'.repeat(64),EXPO_PUBLIC_UNIFIED_API_BASE:'https://oroconnect.tech/api/index.php'};
 const load=vars=>loadTs({}, {__DEV__:false,process:{env:vars}})('src/config/registrationRelease.ts');
 assert.equal(load(config).officialRegistrationEnabled(),true);
 assert.equal(load({...config,EXPO_PUBLIC_RELEASE_APPROVAL_SHA256:'UNAPPROVED'}).officialRegistrationEnabled(),false);
 assert.equal(load({...config,EXPO_PUBLIC_UNIFIED_API_BASE:'http://oroconnect.tech/api/index.php'}).officialRegistrationEnabled(),false);
});
test('pending corrections are scoped recovery, never an activation capability',()=>{
 const m=make()('src/utils/registrationStatus.ts'),base={registration_status:'pending',message:'Corrections required',updated_at:null,can_resubmit:true,requires_fresh_login:false,next_action:'resume_corrections'};
 assert.equal(m.parseRegistrationStatus(base).next_action,'resume_corrections');
 assert.equal(m.parseRegistrationStatus({...base,can_resubmit:false}),null);
 assert.equal(m.parseRegistrationStatus({...base,registration_status:'verified'}),null);
});
