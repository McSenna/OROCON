'use strict';
// Read only the already submitted SDK-corrected build. Never submits, cancels or changes credentials.
const fs = require('node:fs');
const path = require('node:path');
const crypto = require('node:crypto');
const CLI = 'C:/Users/USER/AppData/Local/npm-cache/_npx/6bc7bae5c2059953/node_modules/eas-cli';
const ROOT = path.resolve(__dirname, '../releases/android-v12-20261210-r1');
const ID = JSON.parse(fs.readFileSync(path.join(ROOT,'BUILD-SUBMISSION.json'))).builds?.[0]?.id;
if(!/^[a-f0-9-]{36}$/.test(ID||''))throw Error('EXISTING_V12_BUILD_RECEIPT_REQUIRED');
const QUERY = `query OroFinalBuild($id: ID!) {
  builds { byId(buildId: $id) {
    id status platform appIdentifier appBuildVersion buildProfile completedAt
    queuePosition estimatedWaitTimeLeftSeconds
    app { id slug ownerAccount { name } }
    error { errorCode }
    artifacts { applicationArchiveUrl buildUrl }
  } }
}`;
function requireThat(value, code) { if (!value) throw new Error(code); }
async function main() {
  for (const [file, pin] of [
    ['bin/run', '800289097b1a764555ac185515e3dd4d53b0a7966fdfbe60c3699667c241c68f'],
    ['package.json', '30ee6f454a8b665fff1f17c20b8dd3489d7ef5b6c514eabbe298eb9c236ff39f'],
  ]) requireThat(crypto.createHash('sha256').update(fs.readFileSync(path.join(CLI,file))).digest('hex') === pin, 'PINNED_CLI_REQUIRED');
  const submitted = JSON.parse(fs.readFileSync(path.join(ROOT, 'BUILD-SUBMISSION.json')));
  requireThat(submitted.exit_code === 0 && submitted.builds?.length === 1 && submitted.builds[0].id === ID, 'EXISTING_BUILD_RECEIPT_REQUIRED');
  requireThat(!process.env.EXPO_TOKEN, 'EXISTING_PRIVATE_SESSION_REQUIRED');
  const {parse} = require(path.join(CLI, '../graphql'));
  const ast = parse(QUERY);
  requireThat(ast.definitions.length === 1 && ast.definitions[0].operation === 'query', 'READ_ONLY_QUERY_REQUIRED');
  const Session = require(path.join(CLI,'build/user/SessionManager')).default;
  const secret = new Session(null).getSessionSecret();
  requireThat(typeof secret === 'string' && secret.length > 0, 'PRIVATE_SESSION_UNAVAILABLE');
  const response = await fetch('https://api.expo.dev/graphql', {
    method: 'POST', redirect:'error', signal: AbortSignal.timeout(15000),
    headers: {'content-type':'application/json','expo-session':secret},
    body: JSON.stringify({query: QUERY,variables:{id:ID}}),
  });
  requireThat(response.ok, 'BUILD_METADATA_HTTP_UNCONFIRMED');
  const data = await response.json();
  requireThat(!data.errors, 'BUILD_METADATA_QUERY_UNCONFIRMED');
  const b = data.data?.builds?.byId;
  requireThat(b?.id === ID && b.platform === 'ANDROID' && b.appIdentifier === 'com.oroconnect.mobile'
    && b.appBuildVersion === '12' && b.buildProfile === 'consolidated-release'
    && b.app?.id === '611892ec-c705-455a-99dd-8983f07c95ae'
    && b.app.slug === 'oroconnect-mobile' && b.app.ownerAccount.name === 'ianjames123', 'BUILD_IDENTITY_MISMATCH');
  const safe = {status:'EXISTING_APK_BUILD_READ_ONLY', observed_at:new Date().toISOString(),
    build_id:ID, build_status:b.status, package:b.appIdentifier, version_code:b.appBuildVersion,
    completed_at:b.completedAt, error_code:b.error?.errorCode ?? null,
    queue_position:b.queuePosition, estimated_wait_seconds:b.estimatedWaitTimeLeftSeconds,
    artifact_available:!!(b.artifacts?.applicationArchiveUrl || b.artifacts?.buildUrl),
    new_build_submitted:false, credentials_changed:false, production_changed:false, automatic_retry:false};
  const filename = `BUILD-STATUS-${Date.now()}.json`;
  fs.writeFileSync(path.join(ROOT,filename), JSON.stringify(safe,null,2)+'\n', {flag:'wx',mode:0o600});
  // Keep signed artifact URLs private. This optional download never changes Expo state.
  if (b.status === 'FINISHED') {
    fs.writeFileSync(path.join(ROOT,`BUILD-ARTIFACT-METADATA-${Date.now()}.json`),
      JSON.stringify({build_id:ID,artifacts:b.artifacts},null,2)+'\n', {flag:'wx',mode:0o600});
  }
  if (process.argv.includes('--download-finished-artifact')) {
    requireThat(b.status === 'FINISHED', 'FINISHED_BUILD_REQUIRED_NO_DOWNLOAD');
    const target = path.join(ROOT, 'OroConnect-1.0.0-v12-arm64.apk');
    const partial = target + '.partial';
    requireThat(!fs.existsSync(target) && !fs.existsSync(partial), 'PRESERVE_EXISTING_APK_NO_REDOWNLOAD');
    let location = b.artifacts?.applicationArchiveUrl || b.artifacts?.buildUrl;
    let artifact;
    for (let redirects = 0; redirects <= 3; redirects++) {
      const u = new URL(location);
      requireThat(u.protocol === 'https:' && !u.username && !u.password
        && ['artifacts.eascdn.net', 'wf-artifacts.eascdn.net', 'expo.dev', 'api.expo.dev', 'exp.host', 'storage.googleapis.com'].includes(u.hostname), 'TRUSTED_EXPO_ARTIFACT_REQUIRED');
      artifact = await fetch(u, {redirect:'manual',signal:AbortSignal.timeout(120000)});
      if ([301,302,303,307,308].includes(artifact.status)) {
        location = new URL(artifact.headers.get('location'), u).href;
        await artifact.body?.cancel(); artifact = null; continue;
      }
      requireThat(artifact.ok && artifact.body, 'APK_DOWNLOAD_UNCONFIRMED'); break;
    }
    requireThat(artifact?.ok && artifact.body, 'APK_REDIRECT_LIMIT_STOP');
    const maximum = 512 * 1024 * 1024;
    requireThat(Number(artifact.headers.get('content-length') || 0) <= maximum, 'APK_SIZE_LIMIT_STOP');
    const fd = fs.openSync(partial, 'wx', 0o600);
    const sha = crypto.createHash('sha256'); let bytes = 0;
    try {
      for await (const chunk of artifact.body) {
        bytes += chunk.length; requireThat(bytes <= maximum, 'APK_SIZE_LIMIT_STOP');
        sha.update(chunk); fs.writeFileSync(fd,chunk);
      }
      requireThat(bytes > 1024, 'APK_DOWNLOAD_EMPTY_STOP'); fs.fsyncSync(fd);
    } finally { fs.closeSync(fd); }
    // Destination checked above; link gives an exclusive final name without overwriting.
    fs.linkSync(partial,target); fs.unlinkSync(partial);
    const receipt = {status:'APK_DOWNLOADED_NOT_YET_VERIFIED',build_id:ID,
      filename:path.basename(target),bytes,sha256:sha.digest('hex'),physical_device_tested:false};
    fs.writeFileSync(path.join(ROOT,'APK-DOWNLOAD.json'),JSON.stringify(receipt,null,2)+'\n',{flag:'wx',mode:0o600});
    safe.artifact_download=receipt;
  }
  console.log(JSON.stringify(safe));
}
main().catch(error => { console.log(JSON.stringify({status:'READ_ONLY_STOP_NO_RETRY',
  code:/^[A-Z][A-Z0-9_]{1,95}$/.test(error?.message || '') ? error.message : 'BUILD_METADATA_UNCONFIRMED',
  new_build_submitted:false, production_changed:false})); process.exitCode=1; });
