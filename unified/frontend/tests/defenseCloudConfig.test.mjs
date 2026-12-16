// Configuration decisions only: no Vite build, server, credentials or receipt creation.
import test from 'node:test'
import assert from 'node:assert/strict'
import configuration, { ROOT, OUT, API } from '../defense-cloud.config.mjs'

const plan = () => configuration({ command: 'build', mode: 'defense-cloud' })
const gate = config => config.plugins.find(plugin => plugin.name === 'oroconnect-defense-cloud-acceptance-gate')
const resolved = config => ({ ...config, command: 'build', mode: 'defense-cloud' })

test('cloud admin rejects serve, preview and ordinary production/staging modes', () => {
  for (const options of [{ command: 'serve', mode: 'defense-cloud' }, { command: 'build', mode: 'production' },
    { command: 'build', mode: 'staging' }, { command: 'serve', mode: 'staging' }]) {
    assert.throws(() => configuration(options))
  }
})

test('cloud admin pins HTTPS, disables ambient variables and keeps a separate artifact', () => {
  const config = plan()
  assert.equal(config.envDir, false)
  assert.deepEqual(config.envPrefix, [])
  assert.equal(API, 'https://staging.oroconnect.tech/api/index.php')
  assert.equal(JSON.parse(config.define['import.meta.env.VITE_API_BASE_URL']), API)
  assert.equal(config.root, ROOT)
  assert.equal(config.build.outDir, OUT)
  assert.equal(config.build.emptyOutDir, false)
  assert.equal(config.server, undefined)
})

test('cloud admin refuses root, mode, endpoint and output overrides before runtime access', () => {
  const config = plan(), valid = resolved(config)
  for (const change of [{ command: 'serve' }, { mode: 'production' }, { root: '/' },
    { build: { ...config.build, outDir: '/tmp' } }, { define: {} },
    { define: { 'import.meta.env.VITE_API_BASE_URL': JSON.stringify('https://oroconnect.tech/api/index.php') } }]) {
    assert.throws(() => gate(config).configResolved({ ...valid, ...change }), /override refused/)
  }
})

test('missing independent runtime evidence blocks the cloud admin before bundling', () => {
  const config = plan()
  // This preparation workspace intentionally has no pinned authority/receipt.
  // The existing mobile suite independently tests altered and expired receipts
  // with ephemeral in-memory cryptographic fixtures, never installable material.
  assert.throws(() => gate(config).configResolved(resolved(config)), /blocked/)
  assert.match(gate(config).transformIndexHtml()[0].children, /SYNTHETIC ACCEPTANCE ONLY/)
})
