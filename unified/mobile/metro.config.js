const path = require('node:path');
const fs = require('node:fs');
const { getDefaultConfig } = require('expo/metro-config');
const { FileStore } = require('metro-cache');
const scope = fs.realpathSync(__dirname);
let root = scope;
for (const part of ['.build-private','metro']) {
  root = path.join(root, part);
  if (!fs.existsSync(root)) fs.mkdirSync(root);
  const s = fs.lstatSync(root);
  if (s.isSymbolicLink() || !s.isDirectory() || fs.realpathSync(root) !== root) throw Error('PRIVATE_METRO_CACHE_REQUIRED');
}
const config = getDefaultConfig(__dirname);
// Local dependency reuse uses directory junctions. Metro must index the canonical
// package roots, and resolve one navigation tree before the preserved baseline.
// Clean EAS installs have a physical node_modules and keep Expo's defaults.
const modulesPath = path.join(scope, 'node_modules');
if (fs.existsSync(modulesPath) && fs.realpathSync(modulesPath) !== modulesPath) {
  const packageRoots = new Set([fs.realpathSync(modulesPath)]);
  const manifest = JSON.parse(fs.readFileSync(path.join(scope, 'package.json'), 'utf8'));
  for (const name of Object.keys({ ...manifest.dependencies, ...manifest.devDependencies })) {
    const leaf = path.join(modulesPath, name);
    if (!fs.existsSync(leaf)) continue;
    let canonical = fs.realpathSync(leaf);
    for (const _part of name.split('/')) canonical = path.dirname(canonical);
    if (path.basename(canonical) !== 'node_modules') throw Error('CANONICAL_NODE_MODULES_ROOT_REQUIRED');
    packageRoots.add(canonical);
  }
  const roots = [...packageRoots];
  config.watchFolders = [...new Set([...(config.watchFolders || []), ...roots])];
  const inheritedResolver = config.resolver?.resolveRequest;
  config.resolver = { ...config.resolver, nodeModulesPaths: roots, disableHierarchicalLookup: false,
    resolveRequest(context, moduleName, platform) {
      // Navigation must come from the corrected graph. Other packages retain
      // their own nested dependencies (for example Reanimated's semver v7).
      const selected = moduleName.startsWith('@react-navigation/')
        ? { ...context, disableHierarchicalLookup: true, nodeModulesPaths: roots }
        : context;
      return inheritedResolver
        ? inheritedResolver(selected, moduleName, platform)
        : context.resolveRequest(selected, moduleName, platform);
    },
  };
}
for (const name of ['transform']) {
  const leaf = path.join(root, name);
  if (!fs.existsSync(leaf)) fs.mkdirSync(leaf);
  const s = fs.lstatSync(leaf);
  if (s.isSymbolicLink() || !s.isDirectory() || fs.realpathSync(leaf) !== leaf) throw Error('PRIVATE_METRO_CACHE_REQUIRED');
}
config.cacheStores = [new FileStore({ root: path.join(root, 'transform') })];
// SDK54's Metro config validator does not accept fileMapCacheDirectory, even
// though its file-map implementation reads it. Use Metro's standard per-process
// temporary file-map cache; retain the checked private transformer cache.
config.resetCache = false;
config.maxWorkers = 1;
module.exports = config;
