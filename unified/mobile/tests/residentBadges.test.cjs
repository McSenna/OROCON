/* global __dirname */
const { test } = require('node:test');
const assert = require('node:assert/strict');
const fs = require('node:fs');
const path = require('node:path');
const vm = require('node:vm');
const ts = require('typescript');
const themeLoader = require('./helpers/loadTs.cjs')();

// Execute the production navigator and hooks with synthetic auth, transport and
// React lifecycle callbacks. No React Native runtime, API or database is used.
function harness() {
  let user = { id: 101, verification_status: 'verified' };
  let sessionEpoch = 1;
  let cursor = 0;
  const slots = [];
  const effects = [];
  let focused = true;
  let transport = async (url) => ({ data: { success: true, data: url.startsWith('/document') ? { requests: [] } : { complaints: [] } } });
  const equal = (a, b) => a && b && a.length === b.length && a.every((value, index) => Object.is(value, b[index]));
  const effect = (callback, deps) => {
    const index = cursor++;
    if (!slots[index] || !equal(slots[index].deps, deps)) {
      const previous = slots[index];
      slots[index] = { deps, cleanup: previous?.cleanup, effect: callback };
      effects.push(() => { slots[index].cleanup?.(); slots[index].cleanup = callback(); });
    }
  };
  const react = {
    useState(initial) {
      const index = cursor++;
      if (!slots[index]) slots[index] = { value: typeof initial === 'function' ? initial() : initial };
      return [slots[index].value, value => { slots[index].value = typeof value === 'function' ? value(slots[index].value) : value; }];
    },
    useRef(initial) { const index = cursor++; return slots[index] ??= { current: initial }; },
    useMemo(callback, deps) {
      const index = cursor++;
      if (!slots[index] || !equal(slots[index].deps, deps)) slots[index] = { value: callback(), deps };
      return slots[index].value;
    },
    useCallback(callback, deps) { return react.useMemo(() => callback, deps); },
    useEffect: effect,
    createContext(value) { const context = { value }; context.Provider = { context }; return context; },
    useContext(context) { return context.value; },
  };
  const cache = {};
  function load(file) {
    const absolute = path.resolve(__dirname, '../src', file);
    if (cache[absolute]) return cache[absolute].exports;
    const module = { exports: {} };
    cache[absolute] = module;
    const requireMock = name => {
      if (name === 'react') return react;
      if (name === 'react/jsx-runtime') return { jsx: (type, props) => ({ type, props }), jsxs: (type, props) => ({ type, props }) };
      if (name === '@react-navigation/native') return { getFocusedRouteNameFromRoute: () => '', useFocusEffect: callback => effect(() => focused ? callback() : undefined, [callback, focused]) };
      if (name.includes('bottom-tabs')) return { createBottomTabNavigator: () => ({ Navigator: 'Tabs', Screen: 'Screen' }) };
      if (name.includes('native-stack')) return { createNativeStackNavigator: () => ({ Navigator: 'Stack', Screen: 'Screen' }) };
      if (name === 'react-native') return { Text: 'Text', useWindowDimensions: () => ({ width: 360, height: 800, fontScale: 1 }), Platform: { OS: 'android' }, StyleSheet: { create: value => value } };
      if (name === 'react-native-safe-area-context') return { useSafeAreaInsets: () => ({ bottom: 0, top: 0, left: 0, right: 0 }) };
      if (name === '@expo/vector-icons') return { Ionicons: 'Icon' };
      if (name.endsWith('/AuthContext')) return { useAuth: () => ({ user, sessionEpoch }) };
      if (name.endsWith('/services/api')) return { default: { get: url => transport(url) } };
      if (name === './layout') return load('navigation/layout.ts');
      if (name === './OperationalTabBar') return { OperationalTabBar: 'OperationalTabBar' };
      if (name.includes('/theme/')) return themeLoader('src/' + name.slice(6) + '.ts');
      if (name.includes('/screens/')) return {};
      if (name.startsWith('@/src/')) return load(name.slice('@/src/'.length) + '.ts');
      throw new Error(`Unexpected import ${name}`);
    };
    vm.runInNewContext(ts.transpileModule(fs.readFileSync(absolute, 'utf8'), { compilerOptions: { module: ts.ModuleKind.CommonJS, target: ts.ScriptTarget.ES2020, jsx: ts.JsxEmit.ReactJSX } }).outputText, { module, exports: module.exports, require: requireMock });
    return module.exports;
  }
  const Navigator = load('navigation/ResidentTabNavigator.tsx').default;
  function render() {
    cursor = 0;
    const element = Navigator();
    if (element.type.context) element.type.context.value = element.props.value;
    while (effects.length) effects.shift()();
    return element;
  }
  function tabs(element) { return element.type === 'Tabs' ? element : tabs(element.props.children); }
  const badge = () => tabs(render()).props.children.find(child => child.props.name === 'RequestsTab').props.options.tabBarBadge;
  return {
    render, badge,
    setTransport(value) { transport = value; },
    switchAccount(id, epoch = sessionEpoch + 1) { user = id ? { id, verification_status: 'verified' } : null; sessionEpoch = epoch; },
    setFocus(value) { focused = value; render(); },
    unmount() { for (const slot of slots) slot?.cleanup?.(); },
    replayEffects() {
      for (const slot of slots) if (slot?.effect) slot.cleanup?.();
      for (const slot of slots) if (slot?.effect) slot.cleanup = slot.effect();
    },
    emitState(tabName) {
      const element = tabs(render());
      const navigator = tabName ? element.props.children.find(child => child.props.name === tabName).props.component() : element;
      navigator.props.screenListeners.state();
    },
    badgeState() { return slots.find(slot => slot?.value?.badges)?.value.badges; },
  };
}
const flush = () => new Promise(resolve => setImmediate(resolve));
const response = (url, count = 1) => ({ data: { success: true, data: url.startsWith('/document') ? { requests: Array.from({ length: count }, () => ({ status: 'pending' })) } : { complaints: [] } } });

test('four visible tabs retain nested transaction routes, scalable labels and keyboard dismissal', () => {
  const app = harness();
  const tree = app.render().props.children;
  const screens = tree.props.children;
  const visible = screens.filter(screen => ['DashboardTab', 'ServicesTab', 'RequestsTab', 'ProfileTab'].includes(screen.props.name));
  assert.equal(visible.length, 4);
  assert.equal(screens.length, 7);
  const labels = visible.map(screen => {
    const options = typeof screen.props.options === 'function' ? screen.props.options({ route: {} }) : screen.props.options;
    const label = options.tabBarLabel({ color: '#000000' });
    assert.equal(label.props.numberOfLines, undefined);
    assert.ok(options.tabBarAccessibilityLabel);
    return label.props.children;
  });
  assert.equal(labels.join('|'), 'Home|Services|Requests|Profile');
  assert.equal(tree.props.screenOptions.tabBarHideOnKeyboard, true);
  assert.equal(tree.props.screenOptions.tabBarAllowFontScaling, true);
  assert.ok(tree.props.screenOptions.tabBarItemStyle.minHeight >= 48);
  for (const screen of screens.filter(screen => ['DocumentsTab', 'AppointmentsTab', 'ComplaintsTab'].includes(screen.props.name))) {
    assert.equal(screen.props.options({ route: {} }).tabBarButton(), null);
  }
  app.unmount();
});

test('request badge counts canonical pending/in_progress and excludes retired/terminal document statuses', async () => {
  const app = harness();
  app.setTransport(async url => url.startsWith('/document') ? { data: { success: true, data: { requests: ['pending', 'in_progress', 'in_progress', 'processing', 'approved', 'rejected', 'released'].map(status => ({ status })) } } } : response(url));
  app.render(); await flush();
  assert.equal(app.badge(), 3);
});

test('failed refresh clears previously displayed badge counts', async () => {
  const app = harness();
  app.setTransport(async url => response(url));
  app.render(); await flush(); assert.equal(app.badge(), 1);
  app.setFocus(false);
  app.setTransport(async () => { throw new Error('Synthetic timeout'); });
  app.setFocus(true); await flush();
  assert.equal(app.badge(), undefined);
});

test('account or same-account session replacement immediately hides previous badges', async () => {
  for (const nextAccount of [202, 101, null]) {
    const app = harness();
    app.setTransport(async url => response(url));
    app.render(); await flush(); assert.equal(app.badge(), 1);
    app.setTransport(() => new Promise(() => {}));
    app.switchAccount(nextAccount);
    assert.equal(app.badge(), undefined);
  }
});

test('blur invalidates a pending refresh and refocus can start a fresh request', async () => {
  const app = harness();
  const pending = [];
  app.setTransport(url => new Promise(resolve => pending.push(() => resolve(response(url, 8)))));
  app.render(); app.setFocus(false);
  app.setTransport(async url => response(url, 2));
  app.setFocus(true); await flush();
  assert.equal(app.badge(), 2);
  pending.forEach(resolve => resolve()); await flush();
  assert.equal(app.badge(), 2);
});

test('resolved and rejected replies preserve existing update counts alongside in_progress replies', async () => {
  const app = harness();
  app.setTransport(async url => url.startsWith('/document') ? response(url, 0) : {
    data: { success: true, data: { complaints: [
      { status: 'pending', response: null },
      { status: 'in_progress', response: 'Synthetic active reply' },
      { status: 'in_progress', response: null },
      { status: 'resolved', response: 'Synthetic resolved reply' },
      { status: 'resolved', response: null },
      { status: 'rejected', response: 'Synthetic rejected reply' },
      { status: 'rejected', response: '' },
    ] } },
  });
  app.render(); await flush();
  assert.equal(app.badgeState().complaintsUpdates, 3);
  assert.equal(app.badge(), undefined);
});

test('401, 403, 500 and malformed badge refreshes all clear previous counts', async () => {
  for (const failure of [401, 403, 500, 'invalid', 'unsuccessful']) {
    const app = harness();
    app.setTransport(async url => response(url, 4));
    app.render(); await flush(); assert.equal(app.badge(), 4);
    app.setTransport(async () => {
      if (typeof failure === 'number') throw { response: { status: failure } };
      return { data: { success: failure === 'invalid', data: { requests: [{ status: 'pending' }] } } };
    });
    app.emitState(); await flush();
    assert.equal(app.badge(), undefined);
    assert.equal(app.badgeState().complaintsUpdates, 0);
  }
});

test('new account data wins over a late response from the previous account', async () => {
  const app = harness();
  const pending = [];
  app.setTransport(url => new Promise(resolve => pending.push(() => resolve(response(url, 9)))));
  app.render();
  app.switchAccount(202);
  app.setTransport(async url => response(url, 2));
  app.render(); await flush(); assert.equal(app.badge(), 2);
  pending.forEach(resolve => resolve()); await flush();
  assert.equal(app.badge(), 2);
});

test('the most recent navigation refresh wins over earlier same-session requests', async () => {
  const app = harness();
  const pending = [];
  app.setTransport(url => new Promise(resolve => pending.push(() => resolve(response(url, 9)))));
  app.render();
  app.setTransport(async url => response(url, 3));
  app.emitState(); await flush(); assert.equal(app.badge(), 3);
  pending.forEach(resolve => resolve()); await flush();
  assert.equal(app.badge(), 3);
});

test('returning through complaint/document stack navigation refreshes badge source data', async () => {
  for (const tab of ['ComplaintsTab', 'DocumentsTab']) {
    const app = harness();
    app.setTransport(async url => response(url, 1));
    app.render(); await flush(); assert.equal(app.badge(), 1);
    app.setTransport(async url => response(url, 5));
    app.emitState(tab); await flush();
    assert.equal(app.badge(), 5);
  }
});

test('unmount cleanup prevents deferred requests from publishing badge state', async () => {
  const app = harness();
  const pending = [];
  app.setTransport(url => new Promise(resolve => pending.push(() => resolve(response(url, 9)))));
  app.render();
  app.unmount();
  pending.forEach(resolve => resolve()); await flush();
  assert.equal(app.badgeState().docsPending, 0);
  assert.equal(app.badgeState().complaintsUpdates, 0);
});

test('React development effect replay can subscribe and refresh again after cleanup', async () => {
  const app = harness();
  app.setTransport(async url => response(url, 2));
  app.render(); app.replayEffects(); await flush();
  assert.equal(app.badge(), 2);
});
