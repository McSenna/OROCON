'use strict';
// EAS-only build dependency admission. No credentials, project, SDK-version or signer changes.
const fs = require('node:fs');
const path = require('node:path');
const {spawnSync} = require('node:child_process');
function requireThat(value, code) { if (!value) throw new Error(code); }
function ensureAndroidSdk({env=process.env,platform=process.platform,exists=fs.existsSync,read=p=>fs.readFileSync(p,'utf8'),run=spawnSync}={}) {
  requireThat(platform === 'linux' && env.EAS_BUILD === 'true' && env.EAS_BUILD_PLATFORM === 'android'
    && env.EAS_BUILD_PROFILE === 'consolidated-release', 'ANDROID_SDK_EAS_RELEASE_ONLY');
  const root=env.ANDROID_SDK_ROOT || env.ANDROID_HOME;
  requireThat(typeof root === 'string' && path.posix.isAbsolute(root) && !root.includes('\n'), 'ANDROID_SDK_ROOT_REQUIRED');
  requireThat(!env.ANDROID_HOME || !env.ANDROID_SDK_ROOT || env.ANDROID_HOME === env.ANDROID_SDK_ROOT,'ANDROID_SDK_ROOT_CONFLICT');
  const complete=()=>exists(root+'/build-tools/36.0.0/aapt2') && exists(root+'/build-tools/36.0.0/apksigner')
    && exists(root+'/build-tools/36.0.0/source.properties') && /^Pkg.Revision\s*=\s*36\.0\.0\s*$/m.test(read(root+'/build-tools/36.0.0/source.properties'))
    && exists(root+'/platforms/android-36/android.jar');
  if (complete()) return {status:'ANDROID_SDK36_ALREADY_AVAILABLE',packages_installed:false};
  const manager=[root+'/cmdline-tools/latest/bin/sdkmanager',root+'/cmdline-tools/bin/sdkmanager',root+'/tools/bin/sdkmanager'].find(exists);
  requireThat(manager, 'EXISTING_ANDROID_SDKMANAGER_REQUIRED');
  // Uses only already accepted SDK licenses. Never runs --licenses or pipes "yes".
  const result=run(manager,['--sdk_root='+root,'build-tools;36.0.0','platforms;android-36'],{stdio:'inherit',timeout:240000,env});
  requireThat(!result.error && result.status === 0,'ANDROID_SDK36_INSTALL_UNCONFIRMED');
  requireThat(complete(),'ANDROID_SDK36_FILES_UNCONFIRMED');
  return {status:'ANDROID_SDK36_REQUIRED_PACKAGES_AVAILABLE',packages_installed:true};
}
module.exports={ensureAndroidSdk};
if(require.main === module) {
  try { console.log(JSON.stringify(ensureAndroidSdk())); }
  catch(e) { console.error(/^[A-Z0-9_]+$/.test(e.message)?e.message:'ANDROID_SDK_ADMISSION_STOP'); process.exitCode=1; }
}
