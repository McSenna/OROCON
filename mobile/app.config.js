const STAGING_API_BASE = 'https://oroconnect-staging.test:8443/index.php';

function releaseApiBase() {
  const selected = process.env.EXPO_PUBLIC_API_BASE_URL?.trim() || '';
  const override = process.env.EXPO_PUBLIC_API_BASE?.trim();
  const invalid = () => new Error('Production release requires an explicit public HTTPS API URL ending in /index.php, without credentials, query or fragment; API overrides must agree.');
  let parsed;
  try { parsed = new URL(selected); } catch { throw invalid(); }
  const hostname = parsed.hostname.toLowerCase();
  // Release hosts are owner-supplied public DNS names, never local/test hosts or IP literals.
  const publicHostname = hostname.includes('.')
    && hostname.split('.').every((label) => /^[a-z0-9](?:[a-z0-9-]*[a-z0-9])?$/.test(label))
    && !/^[\d.]+$/.test(hostname)
    && !/(?:^|\.)(?:localhost|local|localdomain|lan|home|internal|test|invalid|example)$/.test(hostname)
    && !/(?:^|\.)example\.(?:com|org|net)$/.test(hostname);
  if (parsed.protocol !== 'https:' || !publicHostname || parsed.username || parsed.password
    || parsed.search || parsed.hash || !parsed.pathname.endsWith('/index.php')
    || (override && override !== selected)) throw invalid();
  return selected;
}

module.exports = ({ config }) => {
  if (process.env.OROCONNECT_KYC_DEVELOPMENT_BUILD === '1') {
    if (['production', 'preview', 'cloud-staging'].includes(process.env.EAS_BUILD_PROFILE)
      || process.env.OROCONNECT_RELEASE_BUILD === '1' || process.env.OROCONNECT_STAGING_BUILD === '1'
      || process.env.OROCONNECT_CLOUD_STAGING_BUILD === '1') throw new Error('KYC native development cannot share a release/staging build');
    return { ...config, name: 'OroConnect KYC Development', slug: 'oroconnect-kyc-development', scheme: 'oroconnect-kycdev',
      android: { ...config.android, package: 'com.oroconnect.mobile.kycdev', allowBackup: false },
      extra: { ...config.extra, kycNativeDevelopment: true, genuineBiometricCallsAuthorized: false } };
  }
  if (process.env.OROCONNECT_CLOUD_STAGING_BUILD === '1' || process.env.EAS_BUILD_PROFILE === 'cloud-staging') {
    const cloud = require('./cloud-staging.cjs');
    const planned = cloud.plannedConfig(config, process.env);
    const evidence = cloud.requireVerifiedRuntime();
    return { ...planned, extra: { ...planned.extra, stagingBuild: {
      sourceSha256: evidence.source_sha256, serverManifestSha256: evidence.server_manifest_sha256, runId: evidence.run_id,
    } } };
  }
  const release = process.env.OROCONNECT_RELEASE_BUILD === '1'
    || ['production', 'preview'].includes(process.env.EAS_BUILD_PROFILE);
  if (release) {
    if (process.env.OROCONNECT_STAGING_BUILD === '1' || config.extra?.stagingProfile
      || (config.plugins || []).includes('./plugins/withStagingNetworkSecurity')) {
      throw new Error('Production release cannot include staging configuration.');
    }
    return { ...config, extra: { ...config.extra, apiBase: releaseApiBase() } };
  }
  if (process.env.OROCONNECT_STAGING_BUILD !== '1') return config;
  if (process.env.EXPO_PUBLIC_API_BASE_URL !== STAGING_API_BASE) {
    throw new Error('Staging build requires the exact HTTPS staging API URL.');
  }
  return {
    ...config,
    name: 'OroConnect Staging',
    slug: 'oroconnect-mobile-staging',
    android: { ...config.android, package: 'com.oroconnect.mobile.staging' },
    plugins: [...(config.plugins || []), './plugins/withStagingNetworkSecurity'],
    extra: { ...config.extra, apiBase: STAGING_API_BASE, stagingProfile: 'staging-v1' },
  };
};
