const { test } = require('node:test')
const assert = require('node:assert/strict')
const createLoader = require('./helpers/loadTs.cjs')

const feed = createLoader()('src/utils/dashboardFeed.ts')
const plain = value => JSON.parse(JSON.stringify(value))

test('dashboard feed distinguishes a loaded empty response from a failed request', () => {
  assert.deepEqual(plain(feed.dashboardFeedState(false, false, [])), { kind: 'empty' })
  assert.deepEqual(plain(feed.dashboardFeedState(false, true, [])), { kind: 'error' })
  assert.deepEqual(plain(feed.dashboardFeedState(true, false, [])), { kind: 'loading' })
  assert.deepEqual(plain(feed.dashboardFeedState(false, false, ['notice'])), { kind: 'items', items: ['notice'] })
})
