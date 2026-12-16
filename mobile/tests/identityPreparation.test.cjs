const { test } = require('node:test');
const assert = require('node:assert/strict');
const { Buffer } = require('node:buffer');
const createLoader = require('./helpers/loadTs.cjs');

// Native boundaries only: no files, camera, network or Expo runtime are opened.
function nativeHarness({ width = 3000, height = 4000, metadataWidth = 4000, metadataHeight = 3000,
  bytes = 1025, fail, dev = false } = {}) {
  const calls = [], logs = [], releases = [];
  const base64 = Buffer.concat([Buffer.from([255, 216, 255]), Buffer.alloc(bytes - 5), Buffer.from([255, 217])]).toString('base64');
  function resized(w, h, size) {
    return size.width ? { width: size.width, height: Math.floor(size.width * h / w) }
      : { width: Math.floor(size.height * w / h), height: size.height };
  }
  const manipulator = {
    SaveFormat: { JPEG: 'jpeg' },
    // Old implementation sees different metadata from the decoded bitmap.
    manipulateAsync: async (uri, actions) => {
      const dimensions = actions.length ? resized(width, height, actions[0].resize) : { width, height };
      return { ...dimensions, uri: 'file://cache/prepared.jpg', base64 };
    },
    ImageManipulator: { manipulate(uri) {
      calls.push(['decode', uri]);
      let dimensions = { width, height }, renders = 0;
      return {
        resize(size) { calls.push(['resize', size]); dimensions = resized(width, height, size); },
        async renderAsync() {
          const stage = renders++ === 0 ? 'decode' : 'resize';
          if (fail === stage) throw new Error('PRIVATE native failure content://personal-name/id');
          const result = { ...dimensions,
            async saveAsync(options) {
              calls.push(['save', options]);
              if (fail === 'jpeg-save') throw new Error('PRIVATE native failure content://personal-name/id');
              return { ...dimensions, uri: 'file://cache/prepared.jpg', base64 };
            },
            release() { releases.push(stage); },
          };
          return result;
        },
        release() { releases.push('context'); },
      };
    } },
  };
  const load = createLoader({ 'react-native': { Image: { getSize: (uri, success) => success(metadataWidth, metadataHeight) } },
    'expo-image-manipulator': manipulator }, { Error, __DEV__: dev, console: { info: (...args) => logs.push(args) } });
  return { service: load('src/services/identityImages.ts'), calls, logs, releases };
}

test('resize uses decoded portrait dimensions when metadata axes disagree (exact Android failure regression)', async () => {
  const h = nativeHarness();
  const result = await h.service.prepareIdentityUpload('file://camera/synthetic-id.jpg');
  assert.equal(result.bytes, 1025);
  assert.equal(JSON.stringify(h.calls.find(([stage]) => stage === 'resize')?.[1]), '{"height":2400}');
  assert.deepEqual(h.releases, ['resize', 'decode', 'context']);
});

test('decoded landscape image resizes its width even when metadata is portrait', async () => {
  const h = nativeHarness({ width: 6000, height: 4000, metadataWidth: 4000, metadataHeight: 6000 });
  await h.service.prepareIdentityUpload('file://gallery/synthetic-landscape.png');
  assert.equal(JSON.stringify(h.calls.find(([stage]) => stage === 'resize')?.[1]), '{"width":2400}');
});

for (const uri of ['file://camera/cropped-id.jpg', 'file://gallery/picked-image.png', 'content://media/external/images/123']) {
  test(`local camera/gallery input (${uri.split(':')[0]}) is decoded and converted to a measured JPEG`, async () => {
    const h = nativeHarness({ width: 1800, height: 1200 });
    const image = await h.service.prepareIdentityUpload(uri);
    assert.equal(image.uri, 'file://cache/prepared.jpg');
    assert.equal(image.type, 'image/jpeg'); assert.equal(image.bytes, 1025);
    assert.equal(h.calls.filter(([stage]) => stage === 'resize').length, 0);
    assert.equal(JSON.stringify(h.calls.find(([stage]) => stage === 'save')?.[1]), '{"compress":0.88,"format":"jpeg","base64":true}');
    assert.deepEqual(h.releases, ['decode', 'context']);
  });
}

test('prepared URI retry reuses metadata; clearing cache forces fresh original decoding', async () => {
  const h = nativeHarness();
  const first = await h.service.prepareIdentityUpload('file://camera/synthetic-id.jpg');
  assert.equal(await h.service.prepareIdentityUpload(first.uri), first);
  assert.equal(await h.service.prepareIdentityUpload('file://camera/synthetic-id.jpg'), first);
  assert.equal(h.calls.filter(([stage]) => stage === 'decode').length, 1);
  h.service.clearPreparedIdentityImages();
  await h.service.prepareIdentityUpload('file://camera/synthetic-id.jpg');
  assert.equal(h.calls.filter(([stage]) => stage === 'decode').length, 2);
});

for (const fail of ['decode', 'resize', 'jpeg-save']) {
  test(`${fail} failure has safe development diagnostics and releases every acquired native reference`, async () => {
    const h = nativeHarness({ fail, dev: true });
    await assert.rejects(h.service.prepareIdentityUpload('content://personal-name/id'), error => {
      assert.match(error.message, /Choose a JPEG or PNG/);
      assert.doesNotMatch(error.message, /PRIVATE|personal-name|content:/);
      return true;
    });
    assert.ok(h.logs.some(([, event]) => event.stage === fail && event.reason === 'native-failure'));
    assert.doesNotMatch(JSON.stringify(h.logs), /PRIVATE|personal-name|content:|base64|\/9j\//);
    assert.deepEqual(h.releases, fail === 'decode' ? ['context'] : fail === 'resize' ? ['decode', 'context'] : ['resize', 'decode', 'context']);
  });
}

test('production preparation emits no diagnostics on success or native failure', async () => {
  const success = nativeHarness();
  await success.service.prepareIdentityUpload('file://camera/synthetic.jpg');
  assert.equal(success.logs.length, 0);
  const failure = nativeHarness({ fail: 'jpeg-save' });
  await assert.rejects(failure.service.prepareIdentityUpload('content://synthetic/1'));
  assert.equal(failure.logs.length, 0);
});

test('invalid decoded dimensions fail safely before resize/save and release native resources', async () => {
  for (const width of [0, NaN, Infinity]) {
    const h = nativeHarness({ width, dev: true });
    await assert.rejects(h.service.prepareIdentityUpload('file://bad.jpg'), /Choose a JPEG or PNG/);
    assert.equal(h.calls.length, 1);
    assert.deepEqual(h.releases, ['decode', 'context']);
  }
});

test('each output refusal identifies only its validation step; exact encoded bytes retain the four-million limit', async () => {
  const policy = createLoader({}, { Error })('src/utils/identityImage.ts');
  const valid = { uri: 'file://cache/prepared.jpg', width: 1200, height: 800, base64: '/9j/AA==' };
  const cases = [
    [{ uri: 'content://private/id' }, 'result', 'invalid-output-uri'],
    [{ base64: undefined }, 'result', 'missing-base64'],
    [{ width: NaN }, 'result', 'invalid-dimensions'],
    [{ height: 3200 }, 'result', 'resize-limit'],
    [{ base64: 'invalid' }, 'bytes', 'invalid-jpeg'],
  ];
  for (const [override, stage, reason] of cases) {
    const events = [];
    await assert.rejects(policy.prepareIdentityImage('file://personal-name/id', async () => ({ ...valid, ...override }), event => events.push(event)));
    assert.equal(events.at(-1).stage, stage); assert.equal(events.at(-1).reason, reason);
    assert.doesNotMatch(JSON.stringify(events), /personal-name|private|file:|content:/);
  }
  assert.equal(policy.IDENTITY_IMAGE_MAX_BYTES, 4_000_000);
});
