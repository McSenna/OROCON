'use strict';
// Local inventory and AST inspection. Does not import the app or send requests.
const fs = require('node:fs'), path = require('node:path'), crypto = require('node:crypto');
const base = path.resolve(__dirname, '..'), mobile = path.join(base, 'mobile');
const parser = require(path.join(base, 'frontend/node_modules/@babel/parser'));
const packet = path.join(base, 'releases/android-20261209-r6');
const sha = b => crypto.createHash('sha256').update(b).digest('hex');
function visit(n, callback) {
  if (!n || typeof n !== 'object') return;
  if (n.type) callback(n);
  for (const [k, v] of Object.entries(n)) {
    if (['loc', 'start', 'end', 'comments', 'tokens'].includes(k)) continue;
    if (Array.isArray(v)) v.forEach(c => visit(c, callback));
    else if (v && typeof v === 'object') visit(v, callback);
  }
}
function files(dir) {
  return fs.readdirSync(dir, { withFileTypes: true }).flatMap(e => e.isDirectory()
    ? files(path.join(dir, e.name)) : [path.join(dir, e.name)]);
}
const inventory = JSON.parse(fs.readFileSync(path.join(packet, 'SOURCE-INVENTORY.json'))).inventory;
const frozenMismatch = inventory.filter(r => !fs.existsSync(path.join(packet, 'source', r.path))
  || sha(fs.readFileSync(path.join(packet, 'source', r.path))) !== r.sha256).map(r => r.path);
const comparison = inventory.filter(r => /^(?:src\/|assets\/|modules\/|App\.tsx$|index\.js$)/.test(r.path)).map(r => ({
  path: r.path, present_in_current: fs.existsSync(path.join(mobile, r.path)),
  matches_shipped: fs.existsSync(path.join(mobile, r.path)) && sha(fs.readFileSync(path.join(mobile, r.path))) === r.sha256,
}));
const modules = [];
for (const file of files(path.join(mobile, 'src')).filter(p => /\.(tsx?|jsx?)$/.test(p))) {
  const source = fs.readFileSync(file, 'utf8');
  const ast = parser.parse(source, { sourceType: 'module', plugins: ['typescript', 'jsx'] });
  const row = { file: path.relative(mobile, file).replaceAll('\\', '/'), routes: [], widgets: {}, api_calls: [] };
  visit(ast, n => {
    if (n.type === 'JSXOpeningElement') {
      const tag = n.name.type === 'JSXIdentifier' ? n.name.name : n.name.property?.name;
      if (['TextInput', 'Pressable', 'Button', 'Modal', 'Image', 'CameraView', 'ActivityIndicator', 'ScrollView', 'FlatList'].includes(tag)) row.widgets[tag] = (row.widgets[tag] || 0) + 1;
      if (tag === 'Screen') {
        const a = n.attributes.find(a => a.name?.name === 'name');
        if (a?.value?.type === 'StringLiteral') row.routes.push(a.value.value);
      }
    }
    if (n.type === 'CallExpression' && n.callee?.type === 'MemberExpression'
      && n.callee.object?.name === 'api' && ['get', 'post', 'put', 'patch', 'delete'].includes(n.callee.property?.name)) {
      const a = n.arguments[0];
      row.api_calls.push({ method: n.callee.property.name.toUpperCase(), line: n.loc.start.line,
        target: a?.type === 'StringLiteral' ? a.value : a?.type === 'TemplateLiteral' ? a.quasis.map(q => q.value.cooked).join('{dynamic}') : null });
    }
  });
  modules.push(row);
}
const routeText = fs.readFileSync(path.join(base, 'backend/routes/api.php'), 'utf8');
const known = {}; let method = '';
for (const line of routeText.split('\n')) {
  const h = line.match(/^\s*'(GET|POST|PUT|PATCH|DELETE)'\s*=>\s*\[/); if (h) { method = h[1]; known[method] ||= new Set(); }
  const r = line.match(/^\s*'([^']+)'\s*=>\s*\['[A-Za-z0-9_]+'/); if (r && method) known[method].add(r[1]);
}
const calls = modules.flatMap(m => m.api_calls.map(c => {
  const target = c.target?.replace(/^\//, '').split('?')[0];
  const literal = target && !target.includes('{dynamic}');
  return { source: m.file, ...c, route_declaration_match: literal ? !!known[c.method]?.has(target) : null,
    review_scope: literal ? 'Literal declaration only; not authenticated runtime acceptance' : 'Variable route requires tracing' };
}));
const dependencies = JSON.parse(fs.readFileSync(path.join(packet, 'source/package.json'))).dependencies;
const installedVersions = {};
for (const name of ['expo', 'react', 'react-native', '@react-navigation/native', '@react-navigation/native-stack', '@react-navigation/bottom-tabs', 'react-native-screens', 'react-native-reanimated', 'react-native-worklets', 'expo-camera']) {
  const p = path.join(mobile, 'node_modules', name, 'package.json');
  installedVersions[name] = fs.existsSync(p) ? JSON.parse(fs.readFileSync(p)).version : null;
}
const result = { status: 'MOBILE_RUNTIME_SOURCE_AUDIT_NOT_DEVICE_ACCEPTANCE',
  observed_at: new Date().toISOString(), shipped_inventory_files: inventory.length,
  frozen_packet_mismatches: frozenMismatch, runtime_source_comparison: comparison,
  changed_or_missing_runtime_files: comparison.filter(r => !r.matches_shipped),
  screen_and_navigation_inventory: modules.filter(m => m.routes.length || /screens\/|Screen\.tsx$/.test(m.file)),
  shared_api_calls: calls, literal_calls_needing_review: calls.filter(c => c.route_declaration_match === false),
  dynamic_calls_needing_review: calls.filter(c => c.route_declaration_match === null),
  shipped_dependency_ranges: dependencies, installed_local_versions: installedVersions,
  confirmed_compatibility_issue: 'native-stack 6 is outside react-native-screens 4 supported native-stack 7 configuration',
  compatibility_primary_source: 'https://github.com/software-mansion/react-native-screens#supported-react-navigation-versions',
  causal_crash_evidence: 'DEVICE_LOGCAT_PENDING; compatibility issue is not established as the crash cause',
  api_runtime_source: 'src/config/api.ts -> officialApplicationEnabled -> https://oroconnect.tech/api/index.php',
  physical_launch: 'OWNER_REPORTED_FAIL', all_mobile_functionality_accepted: false,
  production_requests: 0, model_requests: 0, records_written: 0, build_submitted: false };
const dir = path.join(base, 'docs/verification/android-runtime-crash-20261209'); fs.mkdirSync(dir, { recursive: true });
fs.writeFileSync(path.join(dir, 'MOBILE-RUNTIME-SOURCE-AUDIT.json'), JSON.stringify(result, null, 2) + '\n', { flag: 'wx' });
console.log(JSON.stringify({ status: result.status, frozen_packet_mismatches: frozenMismatch,
  compared_runtime_files: comparison.length, changed_or_missing_runtime_files: result.changed_or_missing_runtime_files,
  screens_and_navigation_files: result.screen_and_navigation_inventory.length, api_call_sites: calls.length,
  literal_calls_needing_review: result.literal_calls_needing_review, dynamic_calls_needing_review: result.dynamic_calls_needing_review,
  installed_local_versions: installedVersions, build_submitted: false }));
