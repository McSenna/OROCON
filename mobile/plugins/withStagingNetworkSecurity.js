const fs = require('node:fs');
const path = require('node:path');
const { withAndroidManifest, withDangerousMod } = require('expo/config-plugins');

module.exports = function withStagingNetworkSecurity(config) {
  config = withAndroidManifest(config, (modConfig) => {
    const application = modConfig.modResults.manifest.application?.[0];
    if (!application) throw new Error('Staging Android application manifest unavailable.');
    application.$ = application.$ || {};
    application.$['android:networkSecurityConfig'] = '@xml/oroconnect_staging_network_security';
    return modConfig;
  });
  return withDangerousMod(config, ['android', async (modConfig) => {
    const resourceDirectory = path.join(modConfig.modRequest.platformProjectRoot, 'app', 'src', 'main', 'res', 'xml');
    fs.mkdirSync(resourceDirectory, { recursive: true });
    const source = path.join(modConfig.modRequest.projectRoot, 'staging-network-security-config.xml');
    const target = path.join(resourceDirectory, 'oroconnect_staging_network_security.xml');
    fs.copyFileSync(source, target);
    return modConfig;
  }]);
};
