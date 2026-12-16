'use strict';
// Frozen-source, actual Expo config/EAS parser/autolinking/archive checks. No build.
const fs=require('node:fs'),path=require('node:path'),crypto=require('node:crypto'),assert=require('node:assert/strict');
const {spawnSync}=require('node:child_process');
const B=path.resolve(__dirname,'..'),R=path.join(B,'releases/android-final-v16-20261211-r1'),S=path.join(R,'source');
const CLI='C:/Users/USER/AppData/Local/npm-cache/_npx/6bc7bae5c2059953/node_modules/eas-cli';
const sha=b=>crypto.createHash('sha256').update(b).digest('hex');
const read=n=>JSON.parse(fs.readFileSync(path.join(R,n)));
const checks=[];function check(name,value){assert.ok(value,name);checks.push({name,pass:true});}
function save(n,v){fs.writeFileSync(path.join(R,n),JSON.stringify(v,null,2)+'\n',{flag:'wx'});}
async function main(){
 const inventory=read('SOURCE-INVENTORY.json'),scope=read('BUILD-SCOPE.json');
 check('binding_matches_scope',sha(fs.readFileSync(path.join(R,'BUILD-SCOPE.json')))===inventory.public_build_binding_sha256);
 for(const v of inventory.inventory)check('source:'+v.path,sha(fs.readFileSync(path.join(S,v.path)))===v.sha256);
 const profile=JSON.parse(fs.readFileSync(path.join(S,'eas.json'))).build['consolidated-release'];
 check('official_profile',profile.credentialsSource==='remote'&&profile.developmentClient===false&&profile.autoIncrement===false&&profile.android.resourceClass==='medium');
 Object.assign(process.env,profile.env,{EAS_BUILD_PROFILE:'consolidated-release',EAS_PROJECT_ROOT:S,EAS_NO_VCS:'1',EXPO_OFFLINE:'1',EXPO_NO_DOTENV:'1',EXPO_NO_TELEMETRY:'1'});
 for(const key of ['OROCONNECT_KYC_DEVELOPMENT_BUILD','EXPO_PUBLIC_UNIFIED_LAB','EXPO_PUBLIC_GENUINE_DEVELOPMENT','OROCONNECT_LOCAL_CAPTURE_BUILD','OROCONNECT_LOCAL_EXPO_GO','EXPO_PUBLIC_LOCAL_EXPO_GO'])delete process.env[key];
 const cfg=spawnSync(process.execPath,['--max-old-space-size=192',path.join(S,'node_modules/expo/bin/cli'),'config','--type','public','--json'],{cwd:S,env:process.env,encoding:'utf8',timeout:45000,maxBuffer:2097152,windowsHide:true});
 fs.writeFileSync(path.join(R,'EXPO-CONFIG-STDERR-'+(process.env.ORO_V16_CHECK_LABEL||'initial')+'.log'),cfg.stderr||'',{flag:'wx'});
 check('full_expo_plugin_configuration',cfg.status===0);const resolved=JSON.parse(cfg.stdout);
 check('official_package_code_project_api',resolved.android.package==='com.oroconnect.mobile'&&resolved.android.versionCode===16&&resolved.extra.eas.projectId===scope.project_id&&resolved.extra.apiBase===scope.api);
 check('identity_policy_scope_retained',resolved.extra.releaseScope==='basic-ocr-manual-review'&&resolved.updates.enabled===false&&resolved.android.allowBackup===false);
 for(const [name,n]of [['icon',resolved.icon],['adaptive_icon',resolved.android.adaptiveIcon.foregroundImage]]){
  const bytes=fs.readFileSync(path.join(S,n));check(name+'_square_1024',bytes.readUInt32BE(16)===1024&&bytes.readUInt32BE(20)===1024);
 }
 check('splash_file_exists',fs.existsSync(path.join(S,resolved.splash.image)));
 const G=require(path.join(CLI,'build/project/android/gradleUtils')),A=require(path.join(CLI,'build/project/android/applicationId'));
 const parsed=await G.getAppBuildGradleAsync(S),context=G.parseGradleCommand(profile.android.gradleCommand,parsed);
 check('actual_eas_bare_native_parser',await A.getApplicationIdFromBareAsync(S,context)==='com.oroconnect.mobile'&&String(G.resolveConfigValue(parsed,'versionCode',context.flavor))==='16');
 const packageJson=JSON.parse(fs.readFileSync(path.join(S,'package.json'))),lock=JSON.parse(fs.readFileSync(path.join(S,'package-lock.json')));
 check('lock_root_dependencies_match',require('node:util').isDeepStrictEqual(packageJson.dependencies,lock.packages[''].dependencies)&&require('node:util').isDeepStrictEqual(packageJson.devDependencies,lock.packages[''].devDependencies));
 const semver=require(path.join(S,'node_modules/semver'));
 const peers=[];for(const [name,range]of Object.entries(packageJson.dependencies)){
  const p=require.resolve(name+'/package.json',{paths:[S]});const installed=JSON.parse(fs.readFileSync(p));
  check('installed:'+name,semver.satisfies(installed.version,range));
  check('lock:'+name,lock.packages['node_modules/'+name]?.version===installed.version);
  for(const [peer,expected]of Object.entries(installed.peerDependencies||{})){
   let actual;try{actual=JSON.parse(fs.readFileSync(require.resolve(peer+'/package.json',{paths:[path.dirname(p)]}))).version;}catch(e){if(installed.peerDependenciesMeta?.[peer]?.optional)continue;throw e;}
   check('peer:'+name+'->'+peer,semver.satisfies(actual,expected,{includePrerelease:true}));peers.push({name,peer,expected,actual});
  }
 }
 check('screens4_native_stack7',packageJson.dependencies['react-native-screens']==='4.16.0'&&packageJson.dependencies['@react-navigation/native-stack'].startsWith('7.'));
 const native=fs.readFileSync(path.join(S,'modules/oroconnect-kyc/android/build.gradle'),'utf8');
 check('camera_mlkit_guava_retained',['camera-camera2:1.4.2','camera-lifecycle:1.4.2','camera-view:1.4.2','face-detection:16.1.7','guava:33.3.1-android'].every(v=>native.includes(v)));
 const oldRoot=path.join(B,'releases/android-20261209-r6');
 const compile=JSON.parse(fs.readFileSync(path.join(oldRoot,'NATIVE-FOCUSED-ONLINE-COMPILE-RESULT.json')));
 check('previous_real_custom_module_compile',compile.status==='PASS'&&compile.exit_code===0);
 const oldInventory=JSON.parse(fs.readFileSync(path.join(oldRoot,'SOURCE-INVENTORY.json'))).inventory;
 const cameraLeaves=inventory.inventory.filter(v=>v.path.startsWith('modules/oroconnect-kyc/'));
 check('compiled_custom_native_sources_byte_identical',cameraLeaves.every(v=>oldInventory.find(x=>x.path===v.path)?.sha256===v.sha256));
 const main=fs.readFileSync(path.join(S,'android/app/src/main/java/com/oroconnect/mobile/kycdev/MainApplication.kt'),'utf8');
 const activity=fs.readFileSync(path.join(S,'android/app/src/main/java/com/oroconnect/mobile/kycdev/MainActivity.kt'),'utf8');
 check('expo_rn_lifecycle_initialized',main.includes('loadReactNative(this)')&&main.includes('ApplicationLifecycleDispatcher.onApplicationCreate(this)')&&main.includes('PackageList(this).packages'));
 check('activity_name_and_secure_baseline',activity.includes('getMainComponentName(): String = "main"')&&activity.includes('super.onCreate(null)')&&(activity.match(/window.addFlags\(WindowManager.LayoutParams.FLAG_SECURE\)/g)||[]).length===2);
 const gradle=fs.readFileSync(path.join(S,'android/app/build.gradle'),'utf8');
 check('exact_osgi_metadata_exclusion',gradle.includes("excludes += 'META-INF/versions/9/OSGI-INF/MANIFEST.MF'"));
 check('okhttp_aligned_bom',gradle.includes("implementation(enforcedPlatform('com.squareup.okhttp3:okhttp-bom:5.4.0'))")&&gradle.includes("implementation('com.squareup.okhttp3:okhttp-urlconnection:5.4.0')"));
 check('prebuild_native_cookie_guard',gradle.includes("tasks.named('preBuild').configure { dependsOn(oroNetworkRuntimeCheck) }")&&gradle.includes("names.contains('okhttp-jvm')"));
 check('original_signer_and_no_debug_release',gradle.includes(scope.signer_sha256)&&gradle.includes('signingConfig signingConfigs.release')&&!/release\s*\{\s*signingConfig signingConfigs.debug/.test(gradle));
 check('sdk_hook_retained',sha(fs.readFileSync(path.join(S,'eas-ensure-android-sdk.cjs')))===sha(fs.readFileSync(path.join(B,'tools/ensure-android-native-sdk.cjs')))&&packageJson.scripts['eas-build-post-install']==='node eas-ensure-android-sdk.cjs');
 const auto=spawnSync(process.execPath,['--max-old-space-size=192',path.join(S,'node_modules/expo-modules-autolinking/bin/expo-modules-autolinking'),'resolve','--platform','android','--json'],{cwd:S,encoding:'utf8',timeout:45000,maxBuffer:2097152,windowsHide:true});
 check('actual_expo_autolinking',auto.status===0);const autolink=JSON.parse(auto.stdout);save('EXPO-AUTOLINKING-'+process.env.ORO_V16_CHECK_LABEL+'.json',autolink);
 check('custom_module_registered',auto.stdout.includes('expo.modules.oroconnectkyc.OroConnectKycModule'));
 const Client=require(path.join(CLI,'build/vcs/clients/noVcs')).default;
 const output=path.join(R,'archive-inspection-candidate-root');check('archive_new',!fs.existsSync(output));await new Client({cwdOverride:S}).makeShallowCopyAsync(output);
 const actual=new Map();function walk(p){for(const d of fs.readdirSync(p,{withFileTypes:true})){const leaf=path.join(p,d.name);check('archive_regular:'+path.relative(output,leaf),!fs.lstatSync(leaf).isSymbolicLink());if(d.isDirectory())walk(leaf);else actual.set(path.relative(output,leaf).replaceAll('\\','/'),sha(fs.readFileSync(leaf)));}}walk(output);
 check('exact_archive_count',actual.size===inventory.files);check('exact_archive_inventory',inventory.inventory.every(v=>actual.get(v.path)===v.sha256));
 save('ARCHIVE-INSPECTION.json',{status:'PASS',actual_files:actual.size,missing:[],unexpected:[],changed:[],node_modules_included:false,source_uploaded:false,build_started:false});
 save('PREBUILD-SOURCE-CHECKS.json',{status:'PASS',checks,peers,original_custom_module_compilation_reused:true,full_signed_native_compile:'PENDING_AUTHORIZED_EAS_BUILD',runtime_crash_cause:'CONFIRMED_OKHTTP_COOKIE_ABI_MISMATCH',physical_launch:'PENDING',production_changed:false});
 console.log(JSON.stringify({status:'FROZEN_V16_SOURCE_CONFIG_NATIVE_PARSER_PEERS_AUTOLINK_ARCHIVE_PASS',checks:checks.length,files:actual.size,build_submitted:false}));
}
main().catch(e=>{console.log(JSON.stringify({status:'V16_PREFLIGHT_STOP_PRESERVE',message:e.message,checks_passed:checks.length}));process.exitCode=1;});
