'use strict';
// Fresh empty-account emulator only. The APK is never rebuilt or re-signed.
const fs = require('node:fs'), path = require('node:path'), { spawnSync } = require('node:child_process');
const { packageCrashes } = require('./collect-android-crash.cjs');
const base = path.resolve(__dirname, '..'), dir = path.join(base, 'docs/verification/android-runtime-crash-20261209');
const admission = JSON.parse(fs.readFileSync(path.join(dir, 'EMULATOR-NATIVE-BRIDGE-WORKAROUND.json')));
if (admission.all_guest_library_hashes_match_original_signed_apk !== true || admission.signed_apk_changed !== false) throw Error('VERIFIED_EMULATOR_LIBRARY_ADMISSION_REQUIRED');
const adb = path.join(process.env.LOCALAPPDATA, 'Android/Sdk/platform-tools/adb.exe');
const env = { ...process.env, ANDROID_USER_HOME: path.join(base, '.build-private/android-diagnostics') };
function device(args, required = true) {
  const p = spawnSync(adb, ['-s', 'emulator-5580', ...args], { encoding: 'utf8', env, timeout: 45000, maxBuffer: 4 * 1024 * 1024, windowsHide: true });
  if (p.error || (required && p.status !== 0)) throw Error('EMULATOR_OPERATION_UNCONFIRMED');
  return p.stdout.trim();
}
async function main() {
  if (device(['shell', 'getprop', 'ro.kernel.qemu']) !== '1' || device(['shell', 'getprop', 'sys.boot_completed']) !== '1') throw Error('OWNED_BOOTED_EMULATOR_REQUIRED');
  const before = packageCrashes(device(['logcat', '-b', 'crash', '-d', '-v', 'threadtime']));
  const activity = device(['shell', 'cmd', 'package', 'resolve-activity', '--brief', 'com.oroconnect.mobile']).split(/\r?\n/).pop();
  if (!/^com\.oroconnect\.mobile\/[\w.$]+$/.test(activity)) throw Error('ORIGINAL_LAUNCH_ACTIVITY_REQUIRED');
  device(['shell', 'am', 'start', '-n', activity]);
  await new Promise(r => setTimeout(r, 20000));
  const after = packageCrashes(device(['logcat', '-b', 'crash', '-d', '-v', 'threadtime']));
  const old = new Set(before.map(c => c.raw_text_sha256));
  const fresh = after.filter(c => !old.has(c.raw_text_sha256));
  const running = /^\d+(?:\s+\d+)*$/.test(device(['shell', 'pidof', 'com.oroconnect.mobile'], false));
  let ui = null;
  if (running) {
    device(['shell', 'uiautomator', 'dump', '/data/local/tmp/oroconnect-runtime-window.xml'], false);
    const tree = device(['exec-out', 'cat', '/data/local/tmp/oroconnect-runtime-window.xml'], false);
    ui = { oro_brand_present: /OroConnect/.test(tree), welcome_present: /Welcome|Get Started|Get started/.test(tree),
      login_present: /Sign In|Sign in|Login/.test(tree), android_crash_dialog_present: /keeps stopping|has stopped|Close app/.test(tree), raw_tree_printed: false };
  }
  const result = { status: fresh.length ? 'EXISTING_SIGNED_APK_EMULATOR_CRASH_REPRODUCED' : running ? 'EMULATOR_PROCESS_ALIVE_NOT_PHYSICAL_ACCEPTANCE' : 'EMULATOR_LAUNCH_UNCONFIRMED',
    observed_at: new Date().toISOString(), package: 'com.oroconnect.mobile', version_code: 11,
    original_apk_unchanged: true, emulator_only_library_workaround_applied: true,
    new_crashes: fresh, application_process_alive: running, public_guest_ui: ui,
    launch_attempts: 1, login_attempts: 0, records_written: 0, eas_builds: 0,
    physical_device_crash_cause_established: false, production_changed: false };
  fs.writeFileSync(path.join(dir, 'EMULATOR-POST-LIBRARY-LAUNCH.json'), JSON.stringify(result, null, 2) + '\n', { flag: 'wx' });
  console.log(JSON.stringify(result));
}
main().catch(e => { console.log(JSON.stringify({ status: 'EMULATOR_RUNTIME_CHECK_STOP', code: /^[A-Z_]+$/.test(e.message) ? e.message : 'UNCONFIRMED', automatic_retry: false })); process.exitCode = 1; });
