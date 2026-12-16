'use strict';
// Offline release-mode presentation check. Neither this fixture nor this test
// authorizes institutional processing. No HTTP, DB, email, SMS or Android calls.
const fs=require('node:fs'),path=require('node:path'),assert=require('node:assert/strict'),crypto=require('node:crypto'),cp=require('node:child_process');
const B=path.resolve(__dirname,'../..'),M=path.join(B,'mobile'),R=path.join(B,'releases/android-final-v16-20261211-r2');
const O=path.join(B,'docs/verification/v16-registration-admission-contract-20261211-r3.json');
assert.ok(!fs.existsSync(O),'PRESERVE_PREVIOUS_ADMISSION_CHECK');
const apk=JSON.parse(fs.readFileSync(path.join(R,'OWNER-PHONE-TEST-DOWNLOAD.json')));
assert.equal(apk.version_code,16);assert.equal(apk.build_id,'49fb0b64-597b-469f-b6ca-e5d67d39f6c2');
const files=['src/config/registrationRelease.ts','src/navigation/AppNavigator.tsx',
 'src/features/module01aIntegration/BasicRegistrationEntry.tsx','src/features/module01aIntegration/basicCapabilities.ts',
 'src/features/module01aIntegration/CapturedRegistrationScreen.tsx','src/features/module01aIntegration/IntegrationScreen.tsx',
 'src/features/module01aIntegration/client.ts','src/features/registrationIntake/original/RegistrationAccountScreen.tsx',
 'src/features/registrationIntake/original/RegistrationFrame.tsx','src/features/registrationIntake/original/accountDraft.ts',
 'src/features/registrationIntake/original/registrationStyles.ts'];
const sourceSha256={};for(const name of files){const a=fs.readFileSync(path.join(R,'source',name));assert.ok(a.equals(fs.readFileSync(path.join(M,name))),'SIGNED_CANDIDATE_SOURCE_IDENTITY');sourceSha256[name]=crypto.createHash('sha256').update(a).digest('hex');}
const React=require(path.join(M,'node_modules/react')),renderer=require(path.join(M,'node_modules/react-test-renderer'));
global.IS_REACT_ACT_ENVIRONMENT=true;
const checks=[],record=(name,value)=>{assert.ok(value,name);checks.push({check:name,pass:true});};
const build=JSON.parse(fs.readFileSync(path.join(R,'source/eas.json'))).build['consolidated-release'].env;
const native=Object.fromEntries(['ActivityIndicator','Text','View','TextInput','Pressable','ScrollView','Image','ImageBackground','Modal','KeyboardAvoidingView','Button'].map(k=>[k,k]));
native.StyleSheet={create:x=>x,absoluteFillObject:{}};native.Platform={OS:'android',select:x=>x.android??x.default};native.useWindowDimensions=()=>({width:360,height:720,fontScale:1});
native.AppState={addEventListener(){return{remove(){}};}};
let reply,gets=0,continued=false;
const load=require(path.join(M,'tests/helpers/loadTs.cjs'))({
 'react-native':native,'@expo/vector-icons':{Ionicons:'Icon'},'react-native-safe-area-context':{SafeAreaView:'SafeAreaView'},'expo-status-bar':{StatusBar:'StatusBar'},
 '../../../../assets/oro-site-logo-transparent.png':'preserved-original-logo','../../../../assets/welcome-hero-mayon.png':'preserved-original-hero',
 '@/src/services/api':{__esModule:true,default:{get(route){assert.equal(route,'/register/basic-capabilities');gets++;return new Promise(resolve=>{reply=resolve;});}}},
 '@/src/components/PrimaryButton':{PrimaryButton:p=>React.createElement('Button',p)},
 '@/src/components/services/IdentityPolicyNotice':{IdentityPolicyNotice:()=>React.createElement('PolicyNotice')},
},{__DEV__:false,process:{env:build},fetch(){throw Error('NETWORK_FORBIDDEN');}});
const mode=load('src/config/registrationRelease.ts');
record('signed_v16_release_configuration_selects_basic_registration',mode.officialRegistrationEnabled()&&mode.basicRegistrationBuildEnabled());
record('signed_v16_basic_mode_does_not_require_enhanced_facial_flow',mode.enhancedFacialRegistrationRestricted());
// Exercise the actual PHP public projection in an inert subprocess, without a
// configuration file, provider, DB extension or approval loader.
const php=`require '${path.join(B,'backend/services/BasicRegistrationCapabilities.php').replaceAll('\\','/')}';
$p=['schema'=>'oroconnect.basic-registration.v1','mode'=>'ocr-assisted-manual','synthetic_only'=>false,'approved'=>true,'expires_at'=>time()+60,'version'=>'OFFLINE-CONTRACT-ONLY','approval_reference'=>'OFFLINE-NOT-INSTITUTIONAL-AUTHORIZATION','approval_sha256'=>str_repeat('a',64),'reviewer_ids'=>[1],'accepted_id_types'=>['national_id'],'capabilities'=>array_fill_keys(BasicRegistrationCapabilities::KEYS,true)];
$p['capabilities']['enhanced_facial_comparison']=false;echo json_encode((new BasicRegistrationCapabilities($p,false))->publicView());`;
const projected=cp.spawnSync('C:/xampp/php/php.exe',['-n','-r',php],{encoding:'utf8',windowsHide:true,timeout:10000,maxBuffer:16384});
assert.equal(projected.status,0,'PHP_PUBLIC_PROJECTION');const capability=JSON.parse(projected.stdout);
const Gate=load('src/features/module01aIntegration/BasicRegistrationEntry.tsx').BasicRegistrationEntry;
const Account=load('src/features/registrationIntake/original/RegistrationAccountScreen.tsx').RegistrationAccountScreen;
let tree;
async function flush(){for(let i=0;i<8;i++)await Promise.resolve();}
async function main(){
 await renderer.act(async()=>{tree=renderer.create(React.createElement(Gate,null,React.createElement(Account,{onContinue(){continued=true;}})));});
 record('no_account_or_capture_before_current_server_admission',tree.root.findAllByType('TextInput').length===0);
 await renderer.act(async()=>{reply({data:{success:false,data:{code:'KYC_POLICY_APPROVAL_REQUIRED'}}});await flush();});
 record('r11_denial_shows_restriction_without_starting_registration',tree.root.findAllByType('PolicyNotice').length===1&&tree.root.findAllByType('TextInput').length===0);
 await renderer.act(async()=>{tree.root.findByType('Button').props.onPress();});
 await renderer.act(async()=>{reply({data:{success:true,data:{...capability,synthetic_only:true}}});await flush();});
 record('release_build_rejects_fictional_environment_capabilities',tree.root.findAllByType('TextInput').length===0&&tree.root.findAllByType('PolicyNotice').length===1);
 await renderer.act(async()=>{tree.root.findByType('Button').props.onPress();});
 await renderer.act(async()=>{reply({data:{success:true,data:capability}});await flush();});
 const text=JSON.stringify(tree.toJSON());
 record('same_v16_component_reveals_original_account_form_after_valid_server_contract',tree.root.findAllByType('TextInput').length===13&&text.includes('Create Account')&&text.includes('Account Setup'));
 record('original_four_stage_frame_and_review_otp_instruction_present',text.includes('Gmail OTP verification takes place in Review')&&tree.root.findAllByType('View').some(n=>n.props.accessibilityRole==='progressbar'&&n.props.accessibilityValue.max===4));
 record('account_stage_does_not_issue_otp_or_submit_intake',gets===3&&!continued);
 await renderer.act(async()=>tree.unmount());tree=null;
 return{status:'V16_RELEASE_MODE_REGISTRATION_ADMISSION_CONTRACT_PASS',checks,source_sha256:sourceSha256,apk_sha256:apk.sha256,
   signed_mobile_changes_required_for_existing_flow:false,php_public_projection_executed:true,capability_response_substituted:true,
   institutional_approval_claimed:false,native_widgets_substituted:true,native_camera_tested:false,actual_http_requests:0,
   database_connections:0,emails_sent:0,sms_sent:0,production_changed:false,physical_full_registration_tested:false};
}
main().then(result=>{fs.writeFileSync(O,JSON.stringify(result,null,2)+'\n',{flag:'wx'});console.log(JSON.stringify({status:result.status,checks_passed:checks.length,mobile_changes_required:false,native_camera_tested:false,production_changed:false,sms_sent:0}));}).catch(async error=>{
 if(tree)await renderer.act(async()=>tree.unmount());const message=String(error.message).slice(0,200);fs.writeFileSync(O,JSON.stringify({status:'V16_ADMISSION_CHECK_STOP_PRESERVE',checks,error_class:error.name,offline_fixture_error:message,production_changed:false,emails_sent:0,sms_sent:0},null,2)+'\n',{flag:'wx'});console.error(JSON.stringify({status:'V16_ADMISSION_CHECK_STOP_PRESERVE',offline_fixture_error:message}));process.exitCode=1;
});
