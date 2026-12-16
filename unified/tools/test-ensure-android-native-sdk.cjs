'use strict';
const assert=require('node:assert/strict');
const {ensureAndroidSdk}=require('./ensure-android-native-sdk.cjs');
const env={EAS_BUILD:'true',EAS_BUILD_PLATFORM:'android',EAS_BUILD_PROFILE:'consolidated-release',ANDROID_HOME:'/sdk',ANDROID_SDK_ROOT:'/sdk',ANDROID_NDK_HOME:'/sdk/ndk/27.1.12297006'};
let checks=0;
const all=['build-tools/36.0.0/aapt2','build-tools/36.0.0/apksigner','build-tools/36.0.0/source.properties','platforms/android-36/android.jar',
  'cmake/3.22.1/bin/cmake','cmake/3.22.1/bin/ninja','cmake/3.22.1/source.properties','ndk/27.1.12297006/source.properties',
  'ndk/27.1.12297006/toolchains/llvm/prebuilt/linux-x86_64/bin/clang','ndk/27.1.12297006/build/cmake/android.toolchain.cmake'];
function fixture(leaves=all){
  const files=new Set(leaves.map(p=>'/sdk/'+p));let installs=[];
  return {files,installs,deps:{env,platform:'linux',exists:p=>files.has(p),read:p=>'Pkg.Revision = '+(p.includes('/cmake/')?'3.22.1':p.includes('/ndk/')?'27.1.12297006':'36.0.0')+'\n',
    run:(program,args,options)=>{
      if(program.endsWith('sdkmanager')){installs.push(args);for(const leaf of all)files.add('/sdk/'+leaf);assert.equal(options.timeout,240000);assert.equal(options.stdio,'inherit');return {status:0};}
      assert.deepEqual(args,['--version']);assert.equal(options.timeout,10000);
      return {status:0,stdout:program.endsWith('/cmake')?'cmake version 3.22.1\n':'1.10.2\n'};
    }}};
}
function deny(overrides,code,base=fixture().deps){assert.throws(()=>ensureAndroidSdk({...base,...overrides}),new RegExp(code));checks++;}
deny({platform:'win32'},'EAS_RELEASE_ONLY');
deny({env:{...env,EAS_BUILD_PROFILE:'development'}},'EAS_RELEASE_ONLY');
deny({env:{...env,ANDROID_HOME:'/other'}},'ROOT_CONFLICT');
deny({env:{...env,ANDROID_HOME:'',ANDROID_SDK_ROOT:'relative'}},'ROOT_REQUIRED');
deny({env:{...env,ANDROID_HOME:'',ANDROID_SDK_ROOT:'/sdk\n'}},'ROOT_REQUIRED');
deny({env:{...env,ANDROID_NDK_HOME:'/sdk/ndk/other'}},'NDK_ROOT_CONFLICT');
deny({exists:()=>false},'SDKMANAGER_REQUIRED');
let f=fixture();let result=ensureAndroidSdk(f.deps);assert.equal(result.packages_installed,false);assert.deepEqual(f.installs,[]);assert.equal(result.reused_packages.length,4);checks++;
f=fixture(all.filter(p=>!p.startsWith('cmake/')));f.files.add('/sdk/cmdline-tools/tools/bin/sdkmanager');
result=ensureAndroidSdk(f.deps);assert.deepEqual(f.installs,[['--sdk_root=/sdk','cmake;3.22.1']]);assert.equal(result.reused_packages.length,3);checks++;
f=fixture([]);f.files.add('/sdk/cmdline-tools/latest/bin/sdkmanager');result=ensureAndroidSdk(f.deps);
assert.deepEqual(f.installs,[['--sdk_root=/sdk','build-tools;36.0.0','platforms;android-36','cmake;3.22.1','ndk;27.1.12297006']]);checks++;
for(const failure of [{status:1},{status:0,error:new Error('fixture')}]){
  f=fixture([]);f.files.add('/sdk/cmdline-tools/latest/bin/sdkmanager');deny({run:()=>failure},'INSTALL_UNCONFIRMED',f.deps);
}
f=fixture([]);f.files.add('/sdk/cmdline-tools/latest/bin/sdkmanager');deny({run:()=>({status:0})},'FILES_UNCONFIRMED',f.deps);
f=fixture();deny({read:()=> 'Pkg.Revision = WRONG\n',run:()=>({status:0})},'SDKMANAGER_REQUIRED',f.deps);
deny({run:()=>({status:0,stdout:'cmake version 3.31.0\n'})},'CMAKE_EXECUTION_UNCONFIRMED');
for(const banner of ['3.22.1-g37088a8','3.22.1-g37088a8-dirty']){
  f=fixture();const ordinary=f.deps.run;
  result=ensureAndroidSdk({...f.deps,run:(program,...args)=>program.endsWith('/cmake')
    ?{status:0,stdout:'cmake version '+banner+'\n\nCMake suite maintained and supported by Kitware.\n'}
    :ordinary(program,...args)});
  assert.equal(result.cmake_executable_verified,true);assert.equal(f.installs.length,0);checks++;
}
for(const banner of ['3.22.10','3.22.1-gOTHER','3.22.1-g37088a8-extra','3.22.1-rc1'])
  deny({run:()=>({status:0,stdout:'cmake version '+banner+'\n'})},'CMAKE_EXECUTION_UNCONFIRMED');
for(const failure of [{status:1,stdout:'cmake version 3.22.1-g37088a8\n'},
  {status:0,error:new Error('fixture execution failure'),stdout:'cmake version 3.22.1-g37088a8\n'}])
  deny({run:()=>failure},'CMAKE_EXECUTION_UNCONFIRMED');
f=fixture();const normal=f.deps.run;deny({run:(program,...args)=>program.endsWith('/ninja')?{status:1}:normal(program,...args)},'NINJA_EXECUTION_UNCONFIRMED',f.deps);
assert.equal(require('node:fs').readFileSync(require.resolve('./ensure-android-native-sdk.cjs'),'utf8').includes("['--sdk_root='+root,...missing]"),true);checks++;
console.log(JSON.stringify({status:'ANDROID_NATIVE_TOOLCHAIN_OFFLINE_REGRESSION_PASS',checks,real_sdk_packages_installed:false,build_submitted:false}));
