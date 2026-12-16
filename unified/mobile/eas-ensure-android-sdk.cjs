'use strict';
// EAS-only native build tools. No app, project, signing or dependency-version changes.
const fs=require('node:fs'),path=require('node:path');
const {spawnSync}=require('node:child_process');
function requireThat(v,code){if(!v)throw new Error(code);}
function ensureAndroidSdk({env=process.env,platform=process.platform,exists=fs.existsSync,read=p=>fs.readFileSync(p,'utf8'),run=spawnSync}={}){
  requireThat(platform==='linux'&&env.EAS_BUILD==='true'&&env.EAS_BUILD_PLATFORM==='android'
    &&['consolidated-release','public-demo'].includes(env.EAS_BUILD_PROFILE),'ANDROID_SDK_EAS_RELEASE_ONLY');
  const root=env.ANDROID_SDK_ROOT||env.ANDROID_HOME;
  requireThat(typeof root==='string'&&path.posix.isAbsolute(root)&&!/[\x00-\x1f\x7f]/.test(root),'ANDROID_SDK_ROOT_REQUIRED');
  requireThat(!env.ANDROID_HOME||!env.ANDROID_SDK_ROOT||env.ANDROID_HOME===env.ANDROID_SDK_ROOT,'ANDROID_SDK_ROOT_CONFLICT');
  for(const key of ['ANDROID_NDK_HOME','ANDROID_NDK_ROOT'])if(env[key])
    requireThat(path.posix.normalize(env[key])===path.posix.normalize(root+'/ndk/27.1.12297006'),'ANDROID_NDK_ROOT_CONFLICT');
  const revision=(folder,version)=>exists(root+'/'+folder+'/source.properties')
    &&new RegExp('^Pkg\\.Revision\\s*=\\s*'+version.replaceAll('.','\\.')+'\\s*$','m').test(read(root+'/'+folder+'/source.properties'));
  const files=leaves=>leaves.every(leaf=>exists(root+'/'+leaf));
  const packages=[
    {id:'build-tools;36.0.0',ready:()=>files(['build-tools/36.0.0/aapt2','build-tools/36.0.0/apksigner'])&&revision('build-tools/36.0.0','36.0.0')},
    {id:'platforms;android-36',ready:()=>files(['platforms/android-36/android.jar'])},
    {id:'cmake;3.22.1',ready:()=>files(['cmake/3.22.1/bin/cmake','cmake/3.22.1/bin/ninja'])&&revision('cmake/3.22.1','3.22.1')},
    {id:'ndk;27.1.12297006',ready:()=>files(['ndk/27.1.12297006/toolchains/llvm/prebuilt/linux-x86_64/bin/clang','ndk/27.1.12297006/build/cmake/android.toolchain.cmake'])&&revision('ndk/27.1.12297006','27.1.12297006')},
  ];
  const missing=packages.filter(p=>!p.ready()).map(p=>p.id);
  if(missing.length){
    const manager=['cmdline-tools/latest/bin/sdkmanager','cmdline-tools/tools/bin/sdkmanager','cmdline-tools/bin/sdkmanager','tools/bin/sdkmanager'].map(p=>root+'/'+p).find(exists);
    requireThat(manager,'EXISTING_ANDROID_SDKMANAGER_REQUIRED');
    // Exact missing packages only; no updates, --licenses, automatic acceptance or paid service.
    const result=run(manager,['--sdk_root='+root,...missing],{stdio:'inherit',timeout:240000,env});
    requireThat(!result.error&&result.status===0,'ANDROID_NATIVE_SDK_INSTALL_UNCONFIRMED');
  }
  requireThat(packages.every(p=>p.ready()),'ANDROID_NATIVE_SDK_FILES_UNCONFIRMED');
  const cmake=run(root+'/cmake/3.22.1/bin/cmake',['--version'],{encoding:'utf8',timeout:10000,env});
  // Android's official 3.22.1 package reports its pinned upstream commit suffix.
  // Keep the exact SDK revision and successful execution checks; admit only the
  // observed Google package commit, rather than accepting arbitrary versions.
  requireThat(!cmake.error&&cmake.status===0&&/^cmake version 3\.22\.1(?:-g37088a8(?:-dirty)?)?\r?$/m.test(cmake.stdout||''),'ANDROID_CMAKE_EXECUTION_UNCONFIRMED');
  const ninja=run(root+'/cmake/3.22.1/bin/ninja',['--version'],{encoding:'utf8',timeout:10000,env});
  requireThat(!ninja.error&&ninja.status===0&&/^\d+\.\d+(?:\.\d+)?(?:\s|$)/.test(ninja.stdout||''),'ANDROID_NINJA_EXECUTION_UNCONFIRMED');
  return {status:'ANDROID_NATIVE_TOOLCHAIN_REQUIRED_PACKAGES_AVAILABLE',packages_installed:missing.length>0,
    installed_packages:missing,reused_packages:packages.filter(p=>!missing.includes(p.id)).map(p=>p.id),cmake_executable_verified:true,ninja_executable_verified:true};
}
module.exports={ensureAndroidSdk};
if(require.main===module){
  try{console.log(JSON.stringify(ensureAndroidSdk()));}
  catch(e){console.error(/^[A-Z0-9_]+$/.test(e.message)?e.message:'ANDROID_NATIVE_SDK_ADMISSION_STOP');process.exitCode=1;}
}
