'use strict';
// Read-only release admission. No mutations, keystore downloads, source uploads or builds.
const fs = require('node:fs');
const path = require('node:path');
const crypto = require('node:crypto');
const CLI = 'C:/Users/USER/AppData/Local/npm-cache/_npx/6bc7bae5c2059953/node_modules/eas-cli';
const PROJECT = '611892ec-c705-455a-99dd-8983f07c95ae';
const SIGNER = 'f5c37a86f8ffcecaea4395f8d5c22bcaa36335e836dad3f7a39562f576bae28b';
let phase = 'LOCAL_CLI_AND_PROJECT';
const QUERY = `query OroConnectReleaseMetadata($id: String!) {
  meActor { __typename ... on User { username } }
  app { byId(appId: $id) {
    id fullName slug internalDistributionBuildPrivacy
    latestAppVersionByPlatformAndApplicationIdentifier(platform: ANDROID, applicationIdentifier: "com.oroconnect.mobile") { storeVersion buildVersion }
    builds(limit: 5, offset: 0, platform: ANDROID) { id status appIdentifier appBuildVersion buildProfile }
    ownerAccount { id name }
    androidAppCredentials(filter: {applicationIdentifier: "com.oroconnect.mobile"}) {
      applicationIdentifier
      androidAppBuildCredentialsList {
        isDefault
        androidKeystore { sha256CertificateFingerprint }
      }
    }
  } }
}`;
const USAGE = `query OroConnectBuildAllowance($id: String!, $date: DateTime!) {
  account { byId(accountId: $id) {
    name subscription { name }
    billingPeriod(date: $date) { start end }
    usageMetrics { EAS_BUILD: byBillingPeriod(date: $date, service: BUILDS) {
      planMetrics { serviceMetric metricType value limit
        platformBreakdown { android { value limit } }
      }
    } }
  } }
}`;
function check(value, code) { if (!value) throw new Error(code); }
function pinned(file, sha) {
  check(crypto.createHash('sha256').update(fs.readFileSync(path.join(CLI, file))).digest('hex') === sha, 'EXISTING_CLI_PIN_REQUIRED');
}
async function main() {
  pinned('bin/run', '800289097b1a764555ac185515e3dd4d53b0a7966fdfbe60c3699667c241c68f');
  pinned('package.json', '30ee6f454a8b665fff1f17c20b8dd3489d7ef5b6c514eabbe298eb9c236ff39f');
  check(JSON.parse(fs.readFileSync(path.join(CLI, 'package.json'))).version === '27.9.0', 'PINNED_CLI_VERSION_REQUIRED');
  check(!process.env.EXPO_TOKEN, 'PRIVATE_SESSION_LOGIN_REQUIRED_NO_TOKEN_OVERRIDE');
  const {parse} = require(path.join(CLI, '../graphql'));
  for (const query of [QUERY, USAGE]) {
    const ast = parse(query);
    check(ast.definitions.length === 1 && ast.definitions[0].operation === 'query', 'READ_ONLY_QUERY_REQUIRED');
  }
  const local = JSON.parse(fs.readFileSync(path.join(__dirname, '../mobile/app.json'))).expo;
  check(local.owner === 'ianjames123' && local.slug === 'oroconnect-mobile'
    && local.extra.eas.projectId === PROJECT && local.android.package === 'com.oroconnect.mobile', 'LOCAL_PROJECT_IDENTITY_REQUIRED');
  const Session = require(path.join(CLI, 'build/user/SessionManager')).default;
  phase = 'PRIVATE_SESSION_LOOKUP';
  const secret = new Session(null).getSessionSecret();
  check(typeof secret === 'string' && secret.length > 0, 'EXISTING_PRIVATE_EXPO_SESSION_REQUIRED');
  async function query(text, variables) {
    const response = await fetch('https://api.expo.dev/graphql', {
      method: 'POST', redirect: 'error', signal: AbortSignal.timeout(15000),
      headers: {'content-type': 'application/json', 'expo-session': secret},
      body: JSON.stringify({query: text, variables}),
    });
    check(response.ok, 'EXPO_READ_ONLY_HTTP_FAILED');
    const result = await response.json();
    check(!result.errors && result.data, 'EXPO_READ_ONLY_QUERY_UNCONFIRMED');
    return result.data;
  }
  phase = 'REMOTE_READ_ONLY_METADATA';
  const result = await query(QUERY, {id: PROJECT});
  const app = result.app?.byId;
  check(result.meActor?.username === 'ianjames123', 'EXPO_ACCOUNT_IDENTITY_MISMATCH');
  check(app?.id === PROJECT && app.fullName === '@ianjames123/oroconnect-mobile'
    && app.slug === 'oroconnect-mobile' && app.ownerAccount.name === 'ianjames123', 'REMOTE_PROJECT_IDENTITY_MISMATCH');
  const credentials = app.androidAppCredentials;
  check(Array.isArray(credentials) && credentials.length === 1
    && credentials[0].applicationIdentifier === 'com.oroconnect.mobile', 'EXISTING_ANDROID_CREDENTIAL_BINDING_REQUIRED');
  const defaults = credentials[0].androidAppBuildCredentialsList.filter(x => x.isDefault);
  check(defaults.length === 1, 'ONE_EXISTING_DEFAULT_ANDROID_SIGNER_REQUIRED');
  const fingerprint = defaults[0].androidKeystore?.sha256CertificateFingerprint?.replace(/:/g, '').toLowerCase();
  check(fingerprint === SIGNER, 'EXISTING_ANDROID_SIGNER_MISMATCH_NO_CHANGE');
  const safe = {status: 'EXPO_PROJECT_AND_SIGNER_METADATA_PASS_NO_BUILD', account: 'ianjames123',
    project_id: PROJECT, full_name: app.fullName, android_package: 'com.oroconnect.mobile',
    default_signer_sha256: fingerprint, signer_matches_preserved_apk: true,
    internal_distribution_privacy: app.internalDistributionBuildPrivacy,
    latest_official_version: app.latestAppVersionByPlatformAndApplicationIdentifier,
    recent_android_builds: app.builds,
    source_uploaded: false, keystore_downloaded: false, credentials_changed: false,
    project_created: false, build_started: false, subscription_changed: false, automatic_retry: false};
  try {
    const data = await query(USAGE, {id: app.ownerAccount.id, date: new Date().toISOString()});
    const account = data.account?.byId;
    check(account?.name === 'ianjames123', 'BUILD_ALLOWANCE_ACCOUNT_REQUIRED');
    safe.build_allowance = {status: 'OBSERVED_NOT_BUILD_AUTHORIZATION', subscription: account.subscription?.name ?? null,
      billing_period: account.billingPeriod, plan_metrics: account.usageMetrics?.EAS_BUILD?.planMetrics ?? []};
  } catch (_) { safe.build_allowance = {status: 'UNVERIFIED_BUILD_MUST_REMAIN_BLOCKED'}; }
  console.log(JSON.stringify(safe));
}
if (require.main === module) main().catch(error => {
  const code = /^[A-Z][A-Z0-9_]{1,95}$/.test(error?.message || '') ? error.message : 'EXPO_METADATA_READ_UNCONFIRMED_NO_RETRY';
  const dependency_code = /^[A-Z][A-Z0-9_]{1,45}$/.test(error?.code || '') ? error.code : null;
  console.log(JSON.stringify({status: 'STOP_NO_BUILD_NO_CREDENTIAL_CHANGE', code, phase, dependency_code, automatic_retry: false}));
  process.exitCode = 1;
});
