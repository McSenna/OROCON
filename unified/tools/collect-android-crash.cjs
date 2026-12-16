'use strict';
// Native crash diagnostics only. Never clears logs/data, installs, or authenticates.
const fs = require('node:fs');
const path = require('node:path');
const crypto = require('node:crypto');
const { spawnSync } = require('node:child_process');
const PACKAGE = 'com.oroconnect.mobile';
const EXPECTED_APK = 'a9dce84d651dea51d81b531f7b4c2ef4ccb1fe49e46faf302e911a8418e98925';
const sha = value => crypto.createHash('sha256').update(value).digest('hex');

function summarize(text) {
  // Only structural identifiers and fixed classifications leave this function.
  // Arbitrary exception messages can contain account data and are never returned.
  const unique = values => [...new Set(values)];
  const exceptions = unique([...text.matchAll(/\b([A-Za-z_$][\w.$]*(?:Exception|Error))\b/g)].map(m => m[1])).slice(0, 20);
  const frames = unique([...text.matchAll(/\bat ([A-Za-z_$][\w.$<>]*)\(([^()\s]*\.(?:java|kt):\d+|Native Method|Unknown Source)\)/g)]
    .map(m => `${m[1]}(${m[2]})`)).slice(0, 70);
  const referenceProperties = unique([...text.matchAll(/ReferenceError: (?:Property ['"]([A-Za-z_$][\w.$]*)['"] doesn't exist|([A-Za-z_$][\w.$]*) is not defined)/g)].map(m => m[1] || m[2]));
  const missingLibraries = unique([...text.matchAll(/\b(lib[A-Za-z0-9_.+-]+\.so)\b/g)].map(m => m[1])).slice(0, 15);
  const indicators = [];
  for (const [code, pattern] of [
    ['STRING_TO_BOOLEAN_CAST', /java\.lang\.String cannot be cast to java\.lang\.Boolean/],
    ['BOOLEAN_PROP_RECEIVED_STRING', /expected dynamic type ['"]?boolean['"]?.*?(?:had|got).*?string/i],
    ['WORKLETS_VERSION_MISMATCH', /(?:Worklets|Reanimated).*?(?:mismatch|different version)/is],
    ['NATIVE_LIBRARY_LOAD_FAILURE', /UnsatisfiedLinkError|dlopen failed/],
    ['NATIVE_MODULE_MISSING', /Cannot find native module|TurboModuleRegistry.*?could not be found/is],
    ['JS_RUNTIME_NOT_READY', /runtime not ready/],
    ['NATIVE_SCREEN_STACK', /com\.swmansion\.rnscreens/],
    ['CAMERA_NATIVE_STACK', /androidx\.camera|com\.google\.mlkit/],
    ['SECURITY_EXCEPTION', /java\.lang\.SecurityException/],
    ['JS_EXCEPTION', /com\.facebook\.react\.common\.JavascriptException/],
    ['NATIVE_FATAL_SIGNAL', /Fatal signal|signal \d+ \(SIG(?:ABRT|SEGV|ILL|BUS|FPE)\)/],
    ['CLASS_NOT_FOUND', /ClassNotFoundException|NoClassDefFoundError/],
  ]) if (pattern.test(text)) indicators.push(code);
  const nativeFrames = unique([...text.matchAll(/#\d+\s+pc\s+[a-f0-9]+\s+\S*\/(lib[A-Za-z0-9_.+-]+\.so)/g)].map(m => m[1]));
  return { exceptions, stack_frames: frames, reference_properties: referenceProperties,
    native_libraries: missingLibraries, native_backtrace_libraries: nativeFrames,
    indicators, raw_messages_printed: false, raw_text_sha256: sha(text) };
}

function packageCrashes(text, packageName = PACKAGE) {
  if (![PACKAGE, PACKAGE + '.kycdev'].includes(packageName)) throw Error('KNOWN_ANDROID_PACKAGE_REQUIRED');
  const escaped = packageName.replace(/\./g, '\\.');
  const javaProcess = new RegExp('\\bProcess: ' + escaped + ', PID: \\d+\\b');
  const nativeProcess = new RegExp('>>> ' + escaped + ' <<<|\\bCmdline: ' + escaped + '\\s');
  // A standard AndroidRuntime fatal block includes Process: package, PID: ... .
  // Other applications' blocks are inspected only in memory and discarded.
  const blocks = text.split(/(?=^.*(?:\bFATAL EXCEPTION:|\*\*\* \*\*\* \*\*\*))/m);
  return blocks.filter(block => (/\bFATAL EXCEPTION:/.test(block)
    && javaProcess.test(block)) || nativeProcess.test(block))
    .slice(-3).map(summarize);
}

function main() {
  if (process.argv.length > 3 || (process.argv[2] && process.argv[2] !== '--launch-once')) throw Error('SUPPORTED_MODE_REQUIRED');
  const base = path.resolve(__dirname, '..');
  const adb = path.join(process.env.LOCALAPPDATA || '', 'Android', 'Sdk', 'platform-tools', 'adb.exe');
  if (!fs.existsSync(adb)) throw Error('EXISTING_ANDROID_PLATFORM_TOOLS_REQUIRED');
  const taskHome = path.join(base, '.build-private', 'android-diagnostics');
  fs.mkdirSync(taskHome, { recursive: true });
  const env = { ...process.env, ANDROID_USER_HOME: taskHome };
  function run(args, timeout = 30000) {
    const p = spawnSync(adb, args, { env, encoding: 'utf8', timeout, windowsHide: true, maxBuffer: 4 * 1024 * 1024 });
    if (p.error || p.status !== 0) {
      const phase = args.includes('dumpsys') ? 'PACKAGE_METADATA' : args.includes('sha256sum') ? 'APK_HASH'
        : args.includes('logcat') ? 'CRASH_BUFFER' : args.includes('start') ? 'ACTIVITY_LAUNCH'
          : args.includes('resolve-activity') ? 'ACTIVITY_RESOLUTION' : 'DEVICE_ADMISSION';
      throw Error('ADB_' + phase + (p.error?.code === 'ETIMEDOUT' ? '_TIMEOUT' : '_UNCONFIRMED'));
    }
    return p.stdout;
  }
  const list = run(['devices']).split(/\r?\n/).map(s => s.match(/^(\S+)\s+(device|unauthorized|offline)\s*$/)).filter(Boolean);
  if (list.length !== 1 || list[0][2] !== 'device') throw Error(list.length === 0 ? 'CONNECT_USB_PHONE_AND_AUTHORIZE_DEBUGGING' : 'ONE_AUTHORIZED_ANDROID_DEVICE_REQUIRED');
  const serial = list[0][1]; // Used only as a subprocess argument; never persisted/printed.
  const device = (args, timeout) => run(['-s', serial, ...args], timeout);
  const pkg = device(['shell', 'dumpsys', 'package', PACKAGE]);
  const version = Number(pkg.match(/\bversionCode=(\d+)/)?.[1]);
  if (version !== 11) throw Error('INSTALLED_OFFICIAL_VERSION_11_REQUIRED');
  const paths = device(['shell', 'pm', 'path', PACKAGE]).trim().split(/\r?\n/);
  if (paths.length !== 1 || !/^package:\/data\/app\/[A-Za-z0-9_~+./=-]+\/base\.apk$/.test(paths[0])) throw Error('ONE_INSTALLED_BASE_APK_REQUIRED');
  const installedSha = device(['shell', 'sha256sum', paths[0].slice(8)], 120000).match(/^[a-f0-9]{64}/)?.[0];
  if (installedSha !== EXPECTED_APK) throw Error('INSTALLED_APK_DOES_NOT_MATCH_PUBLISHED_V11');
  const before = device(['logcat', '-b', 'crash', '-d', '-v', 'threadtime']);
  let launchAttempted = false;
  if (process.argv[2] === '--launch-once') {
    const resolved = device(['shell', 'cmd', 'package', 'resolve-activity', '--brief', PACKAGE]).trim().split(/\r?\n/).pop();
    if (!/^com\.oroconnect\.mobile\/(?:\.?[A-Za-z_$][\w.$]*)$/.test(resolved || '')) throw Error('OFFICIAL_LAUNCH_ACTIVITY_REQUIRED');
    device(['shell', 'am', 'start', '-W', '-n', resolved], 45000);
    launchAttempted = true;
    device(['shell', 'sleep', '6']);
  }
  const after = launchAttempted ? device(['logcat', '-b', 'crash', '-d', '-v', 'threadtime']) : before;
  const crashes = packageCrashes(after);
  const oldCrashHashes = new Set(packageCrashes(before).map(c => c.raw_text_sha256));
  const newCrashes = crashes.filter(c => !oldCrashHashes.has(c.raw_text_sha256));
  const status = launchAttempted ? (newCrashes.length ? 'OFFICIAL_V11_NEW_CRASH_EVIDENCE_CAPTURED' : 'NO_NEW_CRASH_OBSERVED_NOT_FULL_RUNTIME_ACCEPTANCE')
    : (crashes.length ? 'OFFICIAL_V11_EXISTING_CRASH_EVIDENCE_CAPTURED' : 'NO_MATCHING_CRASH_BUFFER_RECORD');
  const report = { status,
    observed_at: new Date().toISOString(), package: PACKAGE, version_code: version,
    installed_apk_sha256: installedSha,
    android_sdk: Number(device(['shell', 'getprop', 'ro.build.version.sdk']).trim()),
    cpu_abi: device(['shell', 'getprop', 'ro.product.cpu.abi']).trim().replace(/[^a-zA-Z0-9_-]/g, '').slice(0, 40),
    package_crashes: crashes, new_package_crashes: newCrashes, launch_attempts: launchAttempted ? 1 : 0,
    crash_buffer_changed: sha(before) !== sha(after), serial_printed: false,
    raw_logs_saved: false, credentials_or_application_data_read: false,
    logs_cleared: false, app_data_cleared: false, apk_installed_or_rebuilt: false,
    production_records_written: false, automatic_retry: false };
  const dir = path.join(base, 'docs', 'verification', 'android-runtime-crash-20261209');
  fs.mkdirSync(dir, { recursive: true });
  const out = path.join(dir, `DEVICE-CRASH-${Date.now()}.json`);
  fs.writeFileSync(out, JSON.stringify(report, null, 2) + '\n', { flag: 'wx' });
  console.log(JSON.stringify(report));
}

module.exports = { summarize, packageCrashes };
if (require.main === module) {
  try { main(); } catch (error) {
    console.log(JSON.stringify({ status: 'ANDROID_CRASH_DIAGNOSTIC_STOP',
      code: /^[A-Z0-9_]+$/.test(error.message) ? error.message : 'DIAGNOSTIC_UNCONFIRMED',
      raw_logs_printed: false, automatic_retry: false }));
    process.exitCode = 1;
  }
}
