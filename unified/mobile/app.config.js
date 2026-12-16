const owner = 'ianjames123';
const projectId = '611892ec-c705-455a-99dd-8983f07c95ae';
module.exports = ({ config }) => {
  if (process.env.OROCONNECT_LOCAL_EXPO_GO === '1') {
    const endpoint = new URL(process.env.EXPO_PUBLIC_UNIFIED_API_BASE || '');
    const parts = endpoint.hostname.split('.');
    const valid = parts.length===4 && parts.every(p=>/^(0|[1-9][0-9]{0,2})$/.test(p)&&Number(p)<=255);
    const ip=parts.map(Number), privateIp=valid&&(ip[0]===10||(ip[0]===172&&ip[1]>=16&&ip[1]<=31)||(ip[0]===192&&ip[1]===168));
    if (process.env.EAS_BUILD || process.env.EAS_BUILD_PROFILE || ['OROCONNECT_OFFICIAL_RELEASE_BUILD','OROCONNECT_RELEASE_BUILD','OROCONNECT_STAGING_BUILD','OROCONNECT_CLOUD_STAGING_BUILD','OROCONNECT_GENUINE_DEVELOPMENT_BUILD','OROCONNECT_LOCAL_CAPTURE_BUILD','OROCONNECT_KYC_DEVELOPMENT_BUILD'].some(k=>process.env[k]==='1')
      || process.env.EXPO_PUBLIC_LOCAL_EXPO_GO!=='1' || !privateIp || endpoint.protocol!=='http:' || endpoint.port!=='33939'
      || endpoint.pathname!=='/api/index.php' || endpoint.search || endpoint.hash || endpoint.username || endpoint.password
      || endpoint.href!==process.env.EXPO_PUBLIC_UNIFIED_API_BASE || config.owner!==owner || config.slug!=='oroconnect-mobile'
      || config.extra?.eas?.projectId!==projectId) throw Error('LOCAL_EXPO_GO_FICTIONAL_PROFILE_REQUIRED');
    return {...config,name:'OroConnect Local Development',owner,slug:'oroconnect-mobile',updates:{enabled:false},
      extra:{eas:{projectId},apiBase:endpoint.href,localExpoGo:true,fictionalOnly:true,registrationDevelopmentMode:'synthetic-only',
        kycNativeDevelopment:false,genuineBiometricCallsAuthorized:false,localKycCaptureAuthorized:false}};
  }
  if (process.env.OROCONNECT_PUBLIC_DEMO_BUILD === '1') {
    const demoApi = 'https://srv2145834.hstgr.cloud/api/index.php';
    const version = Number(process.env.OROCONNECT_RELEASE_VERSION_CODE);
    if (process.env.EAS_BUILD_PROFILE !== 'public-demo' || process.env.EXPO_PUBLIC_LOCAL_EXPO_GO !== 'public-demo'
      || process.env.EXPO_PUBLIC_UNIFIED_API_BASE !== demoApi || !Number.isSafeInteger(version) || version <= 19
      || ['OROCONNECT_OFFICIAL_RELEASE_BUILD','OROCONNECT_KYC_DEVELOPMENT_BUILD','OROCONNECT_LOCAL_EXPO_GO','OROCONNECT_LOCAL_CAPTURE_BUILD','EXPO_PUBLIC_GENUINE_DEVELOPMENT','EXPO_PUBLIC_AUTOMATED_BIOMETRICS_AUTHORIZED'].some(k => process.env[k] === '1')
      || process.env.EXPO_PUBLIC_REGISTRATION_MODE || process.env.EXPO_PUBLIC_RELEASE_SCOPE
      || config.owner !== owner || config.slug !== 'oroconnect-mobile' || config.extra?.eas?.projectId !== projectId) throw Error('PUBLIC_DEMO_PROFILE_REQUIRED');
    return { ...config, name: 'OroConnect Demo', owner, slug: 'oroconnect-mobile', scheme: 'oroconnect', updates: { enabled: false },
      android: { ...config.android, package: 'com.oroconnect.mobile', versionCode: version, allowBackup: false },
      extra: { eas: { projectId }, apiBase: demoApi, publicDemo: true, fictionalOnly: true, registrationDevelopmentMode: 'synthetic-only',
        kycNativeDevelopment: false, genuineBiometricCallsAuthorized: false, localKycCaptureAuthorized: false } };
  }
  if (process.env.OROCONNECT_OFFICIAL_RELEASE_BUILD === '1') {
    const pin = process.env.EXPO_PUBLIC_RELEASE_APPROVAL_SHA256;
    const version = Number(process.env.OROCONNECT_RELEASE_VERSION_CODE);
    const local = process.env.OROCONNECT_LOCAL_CAPTURE_BUILD === '1';
    const localPin = process.env.OROCONNECT_LOCAL_CAPTURE_APPROVAL_SHA256;
    const scope = process.env.EXPO_PUBLIC_RELEASE_SCOPE;
    if (scope && !['core-services-kyc-disabled','full-registration','basic-ocr-manual-review'].includes(scope)) throw Error('RELEASE_SCOPE_REVIEW_REQUIRED');
    if (scope === 'core-services-kyc-disabled' && local) throw Error('KYC_POLICY_APPROVAL_REQUIRED');
    if (local && !/^[a-f0-9]{64}$/.test(localPin || '')) throw Error('LOCAL_CAPTURE_BUILD_REVIEW_REQUIRED');
    if (process.env.EAS_BUILD_PROFILE !== 'consolidated-release' || process.env.EXPO_PUBLIC_REGISTRATION_MODE !== 'official-release'
      || !/^[a-f0-9]{64}$/.test(pin || '') || process.env.EXPO_PUBLIC_UNIFIED_API_BASE !== 'https://oroconnect.tech/api/index.php'
      || !Number.isSafeInteger(version) || version <= 10 || config.owner !== owner || config.slug !== 'oroconnect-mobile' || config.extra?.eas?.projectId !== projectId
      || ['OROCONNECT_KYC_DEVELOPMENT_BUILD', 'EXPO_PUBLIC_UNIFIED_LAB', 'EXPO_PUBLIC_GENUINE_DEVELOPMENT'].some(k => process.env[k] === '1')) throw Error('OFFICIAL_CONSOLIDATED_RELEASE_APPROVAL_REQUIRED');
    return { ...config, name: 'OroConnect', owner, slug: 'oroconnect-mobile', scheme: 'oroconnect', updates: { enabled: false },
      android: { ...config.android, package: 'com.oroconnect.mobile', versionCode: version, allowBackup: false },
      extra: { eas: { projectId }, apiBase: 'https://oroconnect.tech/api/index.php', registrationMode: 'official-release', releaseApprovalSha256: pin,
        ...(scope ? { releaseScope: scope } : {}),
        ...(local ? { localKycCaptureAuthorized: true, localCaptureApprovalSha256: localPin, genuineBiometricCallsAuthorized: false } : {}) } };
  }
  if (process.env.OROCONNECT_KYC_DEVELOPMENT_BUILD !== '1'
    || (process.env.EAS_BUILD_PROFILE && process.env.EAS_BUILD_PROFILE !== 'module01b-development')
    || ['OROCONNECT_RELEASE_BUILD','OROCONNECT_STAGING_BUILD','OROCONNECT_CLOUD_STAGING_BUILD'].some(k => process.env[k] === '1'))
    throw Error('ISOLATED_MODULE01B_PROFILE_REQUIRED');
  if (config.owner !== owner || config.slug !== 'oroconnect-mobile' || config.extra?.eas?.projectId !== projectId)
    throw Error('EXISTING_EXPO_PROJECT_BINDING_CHANGED');
  const genuine = process.env.OROCONNECT_GENUINE_DEVELOPMENT_BUILD === '1';
  const local = process.env.OROCONNECT_LOCAL_CAPTURE_BUILD === '1';
  if (local && (genuine || !/^[a-f0-9]{64}$/.test(process.env.OROCONNECT_LOCAL_CAPTURE_APPROVAL_SHA256 || '')))
    throw Error('LOCAL_CAPTURE_BUILD_REVIEW_REQUIRED');
  let apiBase = 'http://127.0.0.1:33939/api/index.php';
  if (genuine) {
    if (!/^[a-f0-9]{64}$/.test(process.env.OROCONNECT_GENUINE_BUILD_APPROVAL_SHA256 || '') || process.env.EXPO_PUBLIC_GENUINE_DEVELOPMENT !== '1')
      throw Error('GENUINE_BUILD_REVIEW_REQUIRED');
    const endpoint = new URL(process.env.EXPO_PUBLIC_UNIFIED_API_BASE || '');
    if (endpoint.protocol !== 'https:' || endpoint.username || endpoint.password || endpoint.search || endpoint.hash || endpoint.port
      || endpoint.pathname !== '/api/index.php' || !/^(?:[a-z0-9-]+\.)+[a-z]{2,}$/.test(endpoint.hostname)
      || /(?:^|\.)(?:oroconnect\.tech|localhost|local|test|invalid|example)$/.test(endpoint.hostname)
      || /(?:^|\.)example\.(?:com|org|net)$/.test(endpoint.hostname)) throw Error('APPROVED_DEVELOPMENT_ENDPOINT_REQUIRED');
    apiBase = endpoint.href;
  } else if (process.env.EXPO_PUBLIC_GENUINE_DEVELOPMENT === '1') throw Error('GENUINE_BUILD_REVIEW_REQUIRED');
  return { ...config, owner, slug: 'oroconnect-mobile', scheme: 'oroconnect-kycdev',
    name: 'OroConnect KYC Development', updates: { enabled: false },
    android: { ...config.android, package: 'com.oroconnect.mobile.kycdev', allowBackup: false },
    extra: { eas: { projectId }, apiBase, ...(genuine ? { kycDevelopmentApiBase: apiBase + '/registration/kyc/' } : {}),
      kycNativeDevelopment: true, genuineBiometricCallsAuthorized: genuine, localKycCaptureAuthorized: local,
      registrationDevelopmentMode: genuine ? 'genuine-development' : 'synthetic-only', trustedBackendBound: genuine } };
};
