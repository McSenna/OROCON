/* global __dirname, Buffer */
// Owner-selected target, not evidence that DNS, TLS or isolation is operational.
const API = 'https://staging.oroconnect.tech/api/index.php';
const PROFILE = 'cloud-ocr-v1';
const fs = require('node:fs');
const path = require('node:path');
const crypto = require('node:crypto');
const PACKAGE = 'com.oroconnect.mobile.staging';
const CHECKS = ['dns_ownership','trusted_https','database_identity','private_storage','capture_isolation','process_egress_denied','recovery_verified'];

function sourceDigest() {
  const hash=crypto.createHash('sha256');
  function add(relative) {
    const full=path.join(__dirname,relative);
    if (fs.lstatSync(full).isSymbolicLink()) throw Error('Staging build source alias refused.');
    if (fs.statSync(full).isDirectory()) for (const name of fs.readdirSync(full).sort()) add(relative+'/'+name);
    else { hash.update(relative+'\0');hash.update(fs.readFileSync(full));hash.update('\0'); }
  }
  for (const relative of ['app.config.js','app.json','cloud-staging.cjs','eas.json','package.json','package-lock.json','src']) add(relative);
  return hash.digest('hex');
}

// Verifies owner-controlled public evidence; never issues authorization.
function verifyEvidence(envelope, publicKey, digest, now=Date.now()) {
  const fail=()=>{throw Error('Cloud staging APK build blocked: independent signed runtime evidence is missing, expired or mismatched.');};
  try {
    if (!envelope || Object.keys(envelope).sort().join()!=='payload,signature' || typeof envelope.payload!=='string'
      || typeof envelope.signature!=='string' || !/^[A-Za-z0-9+/]+={0,2}$/.test(envelope.signature)) fail();
    const key=crypto.createPublicKey(publicKey);
    if (key.asymmetricKeyType!=='ed25519' || !crypto.verify(null,Buffer.from(envelope.payload),key,Buffer.from(envelope.signature,'base64'))) fail();
    const value=JSON.parse(envelope.payload);
    if (value.api!==API || value.package!==PACKAGE || value.database!=='oro_staging' || value.source_sha256!==digest
      || !/^[a-f0-9]{32}$/.test(value.run_id) || !/^[a-f0-9]{64}$/.test(value.server_manifest_sha256)
      || !Number.isSafeInteger(value.issued_at) || !Number.isSafeInteger(value.expires_at)
      || value.issued_at>now || value.expires_at<=now || value.expires_at-value.issued_at>3600000
      || CHECKS.some(check=>value.checks?.[check]!==true)) fail();
    return value;
  } catch { fail(); }
}

function plannedConfig(config, env) {
  if (env.EXPO_PUBLIC_API_BASE_URL !== API || env.EXPO_PUBLIC_API_BASE !== API
    || env.OROCONNECT_RELEASE_BUILD === '1' || env.OROCONNECT_STAGING_BUILD === '1'
    || config.extra?.stagingProfile
    || (config.plugins || []).some((plugin) => (Array.isArray(plugin) ? plugin[0] : plugin) === './plugins/withStagingNetworkSecurity')) {
    throw new Error('Cloud staging requires its exact isolated HTTPS API and system certificate trust.');
  }
  return {
    ...config,
    name: 'OroConnect Cloud Staging',
    scheme: 'oroconnect-cloud-staging',
    android: { ...config.android, package: PACKAGE },
    updates: { ...config.updates, enabled: false },
    extra: { ...config.extra, apiBase: API, stagingProfile: PROFILE },
  };
}

function requireVerifiedRuntime() {
  // No environment variable can replace this reviewed public-key location.
  // Owner/verifier must pin this PUBLIC key in a separately reviewed change.
  // This implementation does not generate keys, tokens or approvals.
  try {
    const keyPath=path.join(__dirname,'staging-verifier-public.pem');
    const receipt=path.join(__dirname,'staging-verification.json');
    if (fs.lstatSync(keyPath).isSymbolicLink() || fs.lstatSync(receipt).isSymbolicLink()) throw Error();
    return verifyEvidence(JSON.parse(fs.readFileSync(receipt,'utf8')),fs.readFileSync(keyPath),sourceDigest());
  } catch { throw Error('Cloud staging APK build blocked: independently pinned verifier public key and valid signed runtime evidence required.'); }
}

module.exports = { API, PROFILE, PACKAGE, CHECKS, sourceDigest, verifyEvidence, plannedConfig, requireVerifiedRuntime };
