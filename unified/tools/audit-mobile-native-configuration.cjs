'use strict';
const fs = require('node:fs'), path = require('node:path'), vm = require('node:vm');
const base = path.resolve(__dirname, '..'), mobile = path.join(base, 'mobile');
const read = rel => fs.readFileSync(path.join(mobile, rel), 'utf8');
const raw = JSON.parse(read('app.json')).expo;
const profile = JSON.parse(read('eas.json')).build['consolidated-release'];
const oldEnv = { ...profile.env, EXPO_PUBLIC_RELEASE_APPROVAL_SHA256: 'a'.repeat(64) };
const moduleObject = { exports: {} };
vm.runInNewContext(read('app.config.js'), { module: moduleObject,
  process: { env: { ...oldEnv, EAS_BUILD_PROFILE: 'consolidated-release' } }, URL });
const resolved = moduleObject.exports({ config: structuredClone(raw) });
const checks = [];
const check = (name, value) => checks.push({ name, passed: !!value });
for (const [name, rel] of [['icon', resolved.icon], ['adaptive_foreground', resolved.android.adaptiveIcon.foregroundImage], ['splash', resolved.splash.image]]) {
  const bytes = fs.readFileSync(path.resolve(mobile, rel));
  check(name + '_png_reference_present', bytes.subarray(0, 8).equals(Buffer.from('89504e470d0a1a0a', 'hex')));
  if (name !== 'splash') check(name + '_square_1024', bytes.readUInt32BE(16) === 1024 && bytes.readUInt32BE(20) === 1024);
}
const manifest = read('android/app/src/main/AndroidManifest.xml'), gradle = read('android/app/build.gradle');
const main = read('android/app/src/main/java/com/oroconnect/mobile/kycdev/MainApplication.kt');
const activity = read('android/app/src/main/java/com/oroconnect/mobile/kycdev/MainActivity.kt');
const properties = read('android/gradle.properties'), colors = read('android/app/src/main/res/values/colors.xml');
check('declared_and_native_light_theme_match_existing_react_palette', resolved.userInterfaceStyle === 'light'
  && read('android/app/src/main/res/values/styles.xml').includes('Theme.AppCompat.Light.NoActionBar')
  && read('src/theme/colors.ts').includes('OroConnect light service-app palette'));
check('original_expo_project', resolved.extra.eas.projectId === '611892ec-c705-455a-99dd-8983f07c95ae');
check('official_package', resolved.android.package === 'com.oroconnect.mobile' && gradle.includes("applicationId oroOfficialRelease ? 'com.oroconnect.mobile'"));
check('version_code_from_same_release_environment', resolved.android.versionCode === Number(profile.env.OROCONNECT_RELEASE_VERSION_CODE) && gradle.includes("System.getenv('OROCONNECT_RELEASE_VERSION_CODE')"));
check('official_api_in_static_and_resolved_config', raw.extra.apiBase === 'https://oroconnect.tech/api/index.php' && resolved.extra.apiBase === raw.extra.apiBase && profile.env.EXPO_PUBLIC_UNIFIED_API_BASE === raw.extra.apiBase);
check('scheme_profile_matches_manifest_placeholder', resolved.scheme === 'oroconnect' && manifest.includes('android:scheme="${oroApplicationScheme}"') && gradle.includes("manifestPlaceholders.oroApplicationScheme = oroOfficialRelease ? 'oroconnect' : 'oroconnect-kycdev'"));
check('release_label_placeholder', manifest.includes('android:label="${oroApplicationLabel}"') && gradle.includes("manifestPlaceholders.oroApplicationLabel = oroOfficialRelease ? 'OroConnect'"));
check('portrait_orientation', resolved.orientation === 'portrait' && manifest.includes('android:screenOrientation="portrait"'));
check('backup_disabled', resolved.android.allowBackup === false && manifest.includes('android:allowBackup="false"'));
check('ota_disabled', resolved.updates.enabled === false && manifest.includes('android:name="expo.modules.updates.ENABLED" android:value="false"'));
check('camera_declared_audio_removed', manifest.includes('android.permission.CAMERA') && manifest.includes('android.permission.RECORD_AUDIO" tools:node="remove"'));
check('native_secure_window_before_react_and_resume', (activity.match(/window.addFlags\(WindowManager.LayoutParams.FLAG_SECURE\)/g) || []).length === 2);
check('native_entrypoint_and_lifecycle', activity.includes('getMainComponentName(): String = "main"') && main.includes('loadReactNative(this)') && main.includes('ApplicationLifecycleDispatcher.onApplicationCreate(this)') && main.includes('PackageList(this).packages'));
check('native_new_arch_and_hermes', properties.includes('newArchEnabled=true') && properties.includes('hermesEnabled=true'));
check('splash_and_adaptive_colors', colors.includes(resolved.splash.backgroundColor) && colors.includes(resolved.android.adaptiveIcon.backgroundColor));
check('custom_module_autolink_registration', JSON.parse(read('modules/oroconnect-kyc/expo-module.config.json')).android.modules.includes('expo.modules.oroconnectkyc.OroConnectKycModule'));
check('camera_mlkit_guava_dependencies_retained', ['camera-camera2:1.4.2', 'camera-lifecycle:1.4.2', 'camera-view:1.4.2', 'face-detection:16.1.7', 'guava:33.3.1-android'].every(v => read('modules/oroconnect-kyc/android/build.gradle').includes(v)));
check('original_signer_guard_retained', gradle.includes('f5c37a86f8ffcecaea4395f8d5c22bcaa36335e836dad3f7a39562f576bae28b'));
const result = { status: checks.every(c => c.passed) ? 'LOCAL_NATIVE_CONFIGURATION_CHECKS_PASS_RUNTIME_NOT_ACCEPTED' : 'NATIVE_CONFIGURATION_REVIEW_REQUIRED',
  checks, native_workflow: 'MAINTAINED_NATIVE_ANDROID_PROJECT; NOT AUTOMATIC_CNG',
  native_folder_deleted_or_excluded: false, doctor_native_sync_warning: 'INTENTIONAL_MAINTAINED_NATIVE_PROJECT; NOT_SUPPRESSED; CHECKS_ARE_SOURCE_INSPECTION_NOT_COMPILED_ACCEPTANCE',
  remaining_configuration_review: ['Physical rendered acceptance remains pending', 'Version12 candidate may proceed to an explicitly authorized build under the owner revised compatibility-testing gate; no crash resolution is inferred'],
  physical_launch: 'FAIL_OWNER_REPORT', crash_cause: 'NATIVE_TRACE_PENDING',
  key_material_read: false, build_submitted: false, production_changed: false };
const dir = path.join(base, 'docs/verification/android-runtime-crash-20261209');
fs.writeFileSync(path.join(dir, 'NATIVE-CONFIGURATION-AUDIT-' + Date.now() + '.json'), JSON.stringify(result, null, 2) + '\n', { flag: 'wx' });
console.log(JSON.stringify({ status: result.status, passed: checks.filter(v => v.passed).length, failed: checks.filter(v => !v.passed), build_submitted: false }));
