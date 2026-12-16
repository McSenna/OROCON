'use strict';
// Stop only the just-created candidate build. Never deletes/revokes credentials.
const fs=require('node:fs'),path=require('node:path'),crypto=require('node:crypto');
const cli='C:/Users/USER/AppData/Local/npm-cache/_npx/6bc7bae5c2059953/node_modules/eas-cli';
const root=path.resolve(__dirname,'../releases/android-20261208-r1');
const PROJECT='611892ec-c705-455a-99dd-8983f07c95ae',BUILD='e021d1fd-d533-4b87-a895-708cb2a62ca0';
const SIGNER='f5c37a86f8ffcecaea4395f8d5c22bcaa36335e836dad3f7a39562f576bae28b';
function check(v,code){if(!v)throw new Error(code);}
function save(name,v){fs.writeFileSync(path.join(root,name),JSON.stringify(v,null,2)+'\n',{flag:'wx',mode:0o600});}
async function main(){
  check(!fs.existsSync(path.join(root,'SIGNING-SCOPE-CLOSURE.json')),'PRESERVE_EXISTING_INCIDENT_CLOSURE');
  check(crypto.createHash('sha256').update(fs.readFileSync(path.join(cli,'bin/run'))).digest('hex')==='800289097b1a764555ac185515e3dd4d53b0a7966fdfbe60c3699667c241c68f','PINNED_CLI_REQUIRED');
  const submission=JSON.parse(fs.readFileSync(path.join(root,'BUILD-SUBMISSION.json')));
  check(submission.builds.length===1&&submission.builds[0].id===BUILD,'OWNED_CANDIDATE_BUILD_REQUIRED');
  const Session=require(path.join(cli,'build/user/SessionManager')).default;
  check(!process.env.EXPO_TOKEN,'PRIVATE_SESSION_REQUIRED');
  const secret=new Session(null).getSessionSecret();check(typeof secret==='string'&&secret.length>0,'PRIVATE_SESSION_REQUIRED');
  const query=`query CandidateIncident($id: ID!, $app: String!) {
    meActor { ... on User { username } }
    builds { byId(buildId: $id) { id status appIdentifier app { id } error { errorCode buildPhase } } }
    app { byId(appId: $app) { id androidAppCredentials { applicationIdentifier androidAppBuildCredentialsList { isDefault androidKeystore { sha256CertificateFingerprint } } } } }
  }`;
  async function request(query,variables){
    const response=await fetch('https://api.expo.dev/graphql',{method:'POST',redirect:'error',signal:AbortSignal.timeout(15000),
      headers:{'content-type':'application/json','expo-session':secret},body:JSON.stringify({query,variables})});
    check(response.ok,'EXPO_INCIDENT_READ_UNCONFIRMED');const v=await response.json();
    check(!v.errors&&v.data,'EXPO_INCIDENT_OPERATION_UNCONFIRMED');return v.data;
  }
  const before=await request(query,{id:BUILD,app:PROJECT});
  check(before.meActor?.username==='ianjames123'&&before.builds?.byId?.id===BUILD&&before.builds.byId.app.id===PROJECT&&before.app?.byId?.id===PROJECT,'OWNED_PROJECT_AND_BUILD_REQUIRED');
  const bindings=before.app.byId.androidAppCredentials.map(x=>({application_identifier:x.applicationIdentifier,defaults:x.androidAppBuildCredentialsList.filter(y=>y.isDefault).map(y=>y.androidKeystore?.sha256CertificateFingerprint?.replace(/:/g,'').toLowerCase()||null)}));
  const original=bindings.filter(x=>x.application_identifier==='com.oroconnect.mobile');
  check(original.length===1&&original[0].defaults.length===1&&original[0].defaults[0]===SIGNER,'ORIGINAL_SIGNER_REQUIRES_RECONCILIATION');
  save('SIGNING-SCOPE-INCIDENT.json',{status:'UNEXPECTED_CANDIDATE_SIGNING_SETUP',build_id:BUILD,build_before:before.builds.byId,
    public_credential_bindings:bindings,original_default_signer_unchanged:true,keystores_downloaded:false,credentials_deleted_or_revoked:false,
    cause:'EAS parsed conditional Gradle applicationId/version expressions as literal metadata; CLI log reports keystore creation despite freeze-credentials.',automatic_retry:false});
  let cancel=null;
  if(['NEW','IN_QUEUE','IN_PROGRESS'].includes(before.builds.byId.status)){
    const data=await request('mutation CancelOwnedCandidate($id: ID!) { build { cancelBuild(buildId: $id) { id status } } }',{id:BUILD});
    check(data.build?.cancelBuild?.id===BUILD,'OWNED_BUILD_CANCELLATION_UNCONFIRMED');cancel=data.build.cancelBuild;
  }
  const after=await request(query,{id:BUILD,app:PROJECT});
  const safe={status:'CANDIDATE_HELD_NOT_FOR_INSTALLATION',build_id:BUILD,build_status:after.builds.byId.status,cancel_result:cancel,
    original_default_signer_unchanged:true,credentials_deleted_or_revoked:false,production_changed:false,automatic_retry:false,
    artifact_identity_verified:false,artifact_release_authorized:false};
  save('SIGNING-SCOPE-CLOSURE.json',safe);console.log(JSON.stringify(safe));
}
main().catch(error=>{const code=/^[A-Z][A-Z0-9_]{1,100}$/.test(error?.message||'')?error.message:'INCIDENT_OPERATION_UNCONFIRMED_PRESERVE';
  console.log(JSON.stringify({status:'STOP_PRESERVE_NO_AUTOMATIC_RETRY',code}));process.exitCode=1;});
