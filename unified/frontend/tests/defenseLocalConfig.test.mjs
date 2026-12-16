import test from 'node:test'
import assert from 'node:assert/strict'
import { isAbsolute } from 'node:path'
import configuration, { DEFENSE_TAILWIND_CONTENT } from '../defense-local.config.mjs'

function withFlag(value, callback) {
  const previous = process.env.OROCONNECT_DEFENSE_LOCAL
  try {
    if (value === undefined) delete process.env.OROCONNECT_DEFENSE_LOCAL
    else process.env.OROCONNECT_DEFENSE_LOCAL = value
    return callback()
  } finally {
    if (previous === undefined) delete process.env.OROCONNECT_DEFENSE_LOCAL
    else process.env.OROCONNECT_DEFENSE_LOCAL = previous
  }
}

test('local UI refuses absent or incorrect opt-in, release builds and other modes', () => {
  for (const flag of [undefined, '', 'true', '0']) {
    withFlag(flag, () => assert.throws(() => configuration({ command: 'serve', mode: 'defense-local' })))
  }
  withFlag('1', () => {
    for (const options of [{ command: 'build', mode: 'defense-local' }, { command: 'serve', mode: 'production' }, { command: 'serve', mode: 'staging' }]) {
      assert.throws(() => configuration(options))
    }
  })
})

test('local UI pins loopback API, ignores env files and exposes no ambient Vite variables', () => {
  const config = withFlag('1', () => configuration({ command: 'serve', mode: 'defense-local' }))
  assert.equal(config.envDir, false)
  assert.deepEqual(config.envPrefix, [])
  assert.equal(JSON.parse(config.define['import.meta.env.VITE_API_BASE_URL']), 'http://127.0.0.1:18087/oroconnect/backend/index.php')
  assert.equal(config.server.host, '127.0.0.1')
  assert.equal(config.server.port, 18089)
  assert.equal(config.server.strictPort, true)
  assert.equal(config.server.open, false)
  assert.equal(config.server.origin, 'http://127.0.0.1:18089')
  assert.equal(config.server.cors.origin, config.server.origin)
  assert.equal(config.server.fs.strict, true)
  assert.equal(config.server.fs.allow.length, 1)
  assert.equal(config.server.proxy, undefined)
  assert.deepEqual(config.css.postcss.plugins.map(plugin => plugin.postcssPlugin), ['tailwindcss', 'autoprefixer'])
  assert.equal(DEFENSE_TAILWIND_CONTENT.length, 2)
  assert.ok(DEFENSE_TAILWIND_CONTENT.every(pattern => isAbsolute(pattern) && !pattern.includes('\\')))
  assert.ok(DEFENSE_TAILWIND_CONTENT[0].endsWith('/frontend/index.html'))
  assert.ok(DEFENSE_TAILWIND_CONTENT[1].endsWith('/frontend/src/**/*.{js,jsx}'))
})

test('local UI middleware rejects foreign or missing Host and foreign Origin without starting HTTP', () => {
  const config = withFlag('1', () => configuration({ command: 'serve', mode: 'defense-local' }))
  let middleware
  config.plugins.find(plugin => plugin.name === 'oroconnect-defense-loopback-boundary')
    .configureServer({ middlewares: { use: handler => { middleware = handler } } })
  for (const headers of [{}, { host: 'localhost:18089' }, { host: 'oroconnect.tech' }, { host: '127.0.0.1:18089', origin: 'https://oroconnect.tech' }]) {
    let next = 0, message
    const response = { end: value => { message = value } }
    middleware({ headers }, response, () => { next++ })
    assert.equal(response.statusCode, 403)
    assert.equal(next, 0)
    assert.equal(message, 'Local defense origin required.')
  }
  for (const headers of [{ host: '127.0.0.1:18089' }, { host: '127.0.0.1:18089', origin: 'http://127.0.0.1:18089' }]) {
    let next = 0
    middleware({ headers }, { end: () => assert.fail('Allowed local request rejected.') }, () => { next++ })
    assert.equal(next, 1)
  }
})
