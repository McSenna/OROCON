/* global __dirname */
const fs = require('node:fs'), path = require('node:path'), crypto = require('node:crypto');
const assert = require('node:assert/strict');
const root = path.resolve(__dirname, '..'), mobile = path.join(root, 'mobile');
const inventory = JSON.parse(fs.readFileSync(path.join(root, 'docs/MOBILE-UPLOAD-SCOPE.json'), 'utf8'));
const ignore = require(path.join(mobile, 'node_modules/ignore'))().add(fs.readFileSync(path.join(mobile, '.easignore'), 'utf8'));
let checks = 0;
for (const [name, version] of Object.entries({ expo: '54.0.37', react: '19.1.0', 'react-native': '0.81.5', 'expo-file-system': '19.0.24' })) {
  const installed = JSON.parse(fs.readFileSync(path.join(mobile, 'node_modules', name, 'package.json'), 'utf8'));
  const lock = JSON.parse(fs.readFileSync(path.join(mobile, 'package-lock.json'), 'utf8'));
  assert.equal(installed.version, version, name); assert.equal(lock.packages['node_modules/' + name].version, version, name); checks++;
}
assert.doesNotMatch(fs.readFileSync(path.join(mobile, '.npmrc'), 'utf8'), /_auth|_password|token\s*=/i); checks++;
for (const item of inventory.inventory) {
  assert.equal(ignore.ignores(item.path), false, item.path);
  const bytes = fs.readFileSync(path.join(mobile, item.path));
  assert.equal(crypto.createHash('sha256').update(bytes).digest('hex'), item.sha256, item.path);
  checks++;
}
for (const name of ['.env', '.env.local', 'debug.keystore', 'credentials.json', 'node_modules/private.js', 'docs/private.txt',
  'src/private-token.txt', 'src/features/security/private-token.txt', 'modules/oroconnect-kyc/private-token.txt',
  'android/app/private-token.txt', 'android/app/src/main/private-token.txt', 'assets/private-photo.jpg', '.build-private/cache/file', 'tests/fixture.png']) {
  assert.equal(ignore.ignores(name), true, 'Unreviewed leaf admitted: ' + name); checks++;
}
console.log(JSON.stringify({ status: 'PASS', checks, files: inventory.files, upload_performed: false, archive_generated: false }));
