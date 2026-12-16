'use strict';
// Inspect only the consumed R4 build. Never submit a build or read signing records.
const fs = require('node:fs');
const path = require('node:path');
const crypto = require('node:crypto');
const CLI = 'C:/Users/USER/AppData/Local/npm-cache/_npx/6bc7bae5c2059953/node_modules/eas-cli';
const ID = '82bfd6f0-a84e-42f3-868c-ebed91bab816';
const ROOT = path.resolve(__dirname, '../releases/android-20261209-r4');
const OUT = path.resolve(__dirname, '../docs/verification/official-local-integration-20261208-r1/android-r4-failure');
function check(v,c) { if (!v) throw new Error(c); }
async function main() {
  check(!fs.existsSync(OUT), 'PRESERVE_EXISTING_FAILURE_READBACK');
  for (const [name,pin] of [['bin/run','800289097b1a764555ac185515e3dd4d53b0a7966fdfbe60c3699667c241c68f'],['package.json','30ee6f454a8b665fff1f17c20b8dd3489d7ef5b6c514eabbe298eb9c236ff39f']])
    check(crypto.createHash('sha256').update(fs.readFileSync(path.join(CLI,name))).digest('hex') === pin,'PINNED_CLI_REQUIRED');
  const submitted = JSON.parse(fs.readFileSync(path.join(ROOT,'CONTINUATION-BUILD-SUBMISSION.json')));
  check(submitted.exit_code === 0 && submitted.builds?.[0]?.id === ID, 'EXISTING_SUBMISSION_REQUIRED');
  check(!process.env.EXPO_TOKEN, 'EXISTING_PRIVATE_SESSION_REQUIRED');
  const Session = require(path.join(CLI,'build/user/SessionManager')).default;
  const secret = new Session(null).getSessionSecret();
  check(typeof secret === 'string' && secret.length > 0, 'PRIVATE_SESSION_REQUIRED');
  const query = 'query OroConsumedBuild($id: ID!) { builds { byId(buildId:$id) { id status appIdentifier appBuildVersion app { id } logFiles error { errorCode } } } }';
  const response = await fetch('https://api.expo.dev/graphql',{method:'POST',redirect:'error',signal:AbortSignal.timeout(15000),headers:{'content-type':'application/json','expo-session':secret},body:JSON.stringify({query,variables:{id:ID}})});
  check(response.ok, 'BUILD_QUERY_FAILED');
  const result = await response.json(); const b = result.data?.builds?.byId;
  check(!result.errors && b?.id === ID && b.status === 'ERRORED' && b.appIdentifier === 'com.oroconnect.mobile' && b.appBuildVersion === '11' && b.app?.id === '611892ec-c705-455a-99dd-8983f07c95ae', 'CONSUMED_BUILD_IDENTITY_REQUIRED');
  check(Array.isArray(b.logFiles) && b.logFiles.length > 0 && b.logFiles.length <= 20, 'LOG_LOCATIONS_REQUIRED');
  fs.mkdirSync(OUT,{recursive:true});
  const findings=[]; const files=[];
  for (const [index,location] of b.logFiles.entries()) {
    const url = new URL(location);
    check(url.protocol === 'https:' && !url.username && !url.password && ['storage.googleapis.com','artifacts.eascdn.net','expo.dev'].includes(url.hostname), 'TRUSTED_LOG_HOST_REQUIRED');
    const logResponse = await fetch(url,{redirect:'error',signal:AbortSignal.timeout(30000)});
    check(logResponse.ok && logResponse.body, 'LOG_READ_FAILED');
    const chunks=[]; let length=0;
    for await (const chunk of logResponse.body) { length += chunk.length; check(length <= 20*1024*1024,'LOG_SIZE_LIMIT'); chunks.push(chunk); }
    const raw=Buffer.concat(chunks); const name=`remote-log-${index}.jsonl`;
    fs.writeFileSync(path.join(OUT,name),raw,{flag:'wx',mode:0o600});
    files.push({name,bytes:raw.length,sha256:crypto.createHash('sha256').update(raw).digest('hex')});
    for (const line of raw.toString('utf8').split('\n')) {
      let entry; try { entry=JSON.parse(line); } catch { continue; }
      const message=String(entry.msg ?? entry.message ?? '');
      if (!/FAILURE:|What went wrong|Execution failed for task|^e: |^error: |^> |^\* Where:|^Build file |^Script |Could not (?:compile|resolve|find)|Exception|Error:/.test(message)) continue;
      if (/password|secret|token|keystorePassword|storePassword|keyPassword|https?:\/\//i.test(message)) continue;
      findings.push({phase:entry.phase ?? entry.buildPhase ?? null,message:message.replace(/\x1b\[[0-9;]*m/g,'').slice(0,1200)});
    }
  }
  const receipt={status:'CONSUMED_APK_FAILURE_LOGS_READ_ONLY',build_id:ID,error_code:b.error?.errorCode,files,findings:findings.slice(-60),raw_logs_printed:false,new_build_submitted:false,credentials_changed:false,production_changed:false};
  fs.writeFileSync(path.join(OUT,'SANITIZED-RESULT.json'),JSON.stringify(receipt,null,2)+'\n',{flag:'wx',mode:0o600});
  console.log(JSON.stringify(receipt));
}
main().catch(e=>{console.log(JSON.stringify({status:'FAILURE_READBACK_STOP',code:/^[A-Z_]{3,90}$/.test(e.message)?e.message:'LOG_READ_UNCONFIRMED',new_build_submitted:false}));process.exitCode=1;});
