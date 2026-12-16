/* global __dirname */
const { test } = require('node:test'), assert = require('node:assert/strict');
const fs = require('node:fs'), path = require('node:path'), vm = require('node:vm');
const parent = path.resolve(__dirname, '../../.codex-tmp');
const source = fs.readFileSync(path.resolve(__dirname, '../metro.config.js'), 'utf8');
function fixture() { return fs.mkdtempSync(path.join(parent, 'metro-unit-')); }
function load(root, filesystem = fs) {
  const module = { exports: {} };
  vm.runInNewContext(source, { module, __dirname: root, require(name) {
    if (name === 'node:path') return path;
    if (name === 'node:fs') return filesystem;
    if (name === 'expo/metro-config') return { getDefaultConfig: () => ({}) };
    if (name === 'metro-cache') return { FileStore: class { constructor(options) { this.root = options.root; } } };
    throw Error('Unexpected dependency');
  } }); return module.exports;
}
function cleanup(root) {
  assert.equal(path.dirname(fs.realpathSync(root)), fs.realpathSync(parent));
  assert.match(path.basename(root), /^metro-unit-/);
  const probe = path.join(root, '.build-private/metro/transform/synthetic-probe');
  if (fs.existsSync(probe)) { assert.equal(fs.readFileSync(probe, 'utf8'), 'SYNTHETIC'); fs.unlinkSync(probe); }
  for (const suffix of ['.build-private/metro/file-map', '.build-private/metro/transform', '.build-private/metro', '.build-private']) {
    const p = path.join(root, suffix); if (!fs.existsSync(p)) continue;
    if (fs.statSync(p).isFile()) { assert.equal(fs.readFileSync(p, 'utf8'), 'SYNTHETIC'); fs.unlinkSync(p); } else fs.rmdirSync(p);
  } fs.rmdirSync(root);
}
test('private transformer cache is writable and unsupported file-map override is absent', () => {
  const root = fixture(); try { const config = load(root); assert.equal(config.maxWorkers, 1); assert.equal(config.resetCache, false);
    assert.equal(fs.statSync(config.cacheStores[0].root).isDirectory(), true);
    assert.equal(Object.hasOwn(config, 'fileMapCacheDirectory'), false);
    fs.writeFileSync(path.join(config.cacheStores[0].root, 'synthetic-probe'), 'SYNTHETIC', { flag: 'wx' });
  } finally { cleanup(root); }
});
test('an unexpected existing file cannot become a cache directory', () => {
  const root = fixture(); try { fs.writeFileSync(path.join(root, '.build-private'), 'SYNTHETIC', { flag: 'wx' }); assert.throws(() => load(root), /PRIVATE_METRO_CACHE_REQUIRED/); } finally { cleanup(root); }
});
test('cache alias is rejected before configuring a store', () => {
  const root = fixture(); try { const fake = Object.create(fs); fake.lstatSync = () => ({ isSymbolicLink: () => true, isDirectory: () => true }); assert.throws(() => load(root, fake), /PRIVATE_METRO_CACHE_REQUIRED/); } finally { cleanup(root); }
});
test('local dependency junction is indexed without allowing a second navigation resolution tree', () => {
  const root=fixture(), shared=fixture(), target=path.join(shared,'node_modules');
  fs.mkdirSync(target); fs.writeFileSync(path.join(root,'package.json'),JSON.stringify({dependencies:{}}));
  fs.symlinkSync(target,path.join(root,'node_modules'),'junction');
  try {
    const config=load(root);
    assert.deepEqual(Array.from(config.watchFolders),[fs.realpathSync(target)]);
    assert.deepEqual(Array.from(config.resolver.nodeModulesPaths),[fs.realpathSync(target)]);
    assert.equal(config.resolver.disableHierarchicalLookup,false);
    const requests=[];
    const context={disableHierarchicalLookup:false,resolveRequest:(...args)=>{requests.push(args);return {type:'sourceFile',filePath:'synthetic'};}};
    config.resolver.resolveRequest(context,'@react-navigation/core','android');
    assert.equal(requests[0][0].disableHierarchicalLookup,true);
    assert.deepEqual(Array.from(requests[0][0].nodeModulesPaths),[fs.realpathSync(target)]);
    config.resolver.resolveRequest(context,'semver/functions/satisfies','android');
    assert.equal(requests[1][0],context);
    config.resolver.resolveRequest(context,'metro:runtime/modules/empty-module','android');
    assert.equal(requests[2][0],context);
  } finally {
    assert.equal(fs.realpathSync(path.join(root,'node_modules')),fs.realpathSync(target));
    fs.rmdirSync(path.join(root,'node_modules'));fs.unlinkSync(path.join(root,'package.json'));
    fs.rmdirSync(target);cleanup(root);cleanup(shared);
  }
});
