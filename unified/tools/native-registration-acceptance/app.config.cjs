/** Disposable Expo Go configuration. It cannot be used to produce a release. */
module.exports = ({config}) => {
  if (process.env.EAS_BUILD || process.env.EAS_BUILD_PROFILE
    || Object.entries(process.env).some(([k,v]) => /^OROCONNECT_.*BUILD$/.test(k) && v === '1')
    || process.env.EXPO_PUBLIC_NATIVE_REGISTRATION_ACCEPTANCE !== '1'
    || process.env.EXPO_PUBLIC_LOCAL_EXPO_GO !== '1'
    || process.env.EXPO_PUBLIC_UNIFIED_API_BASE !== 'http://127.0.0.1:33939/api/index.php')
    throw Error('LOOPBACK_EXPO_GO_ACCEPTANCE_ONLY_NO_BUILD');
  return {...config, name:'OroConnect Local Acceptance', updates:{enabled:false},
    extra:{nativeRegistrationAcceptance:true,fictionalOnly:true,
      apiBase:'http://127.0.0.1:33939/api/index.php',registrationDevelopmentMode:'synthetic-only',
      genuineBiometricCallsAuthorized:false,localKycCaptureAuthorized:false}};
};
