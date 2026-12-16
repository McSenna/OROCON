import { test } from 'node:test'
import assert from 'node:assert/strict'
import { currentQueueLoader, queueParams, statusMutation, latestQueueRequest } from './documentWorkflow.js'

test('All is always explicit and pagination/search are preserved', () => {
  assert.deepEqual(queueParams('', 3, ' synthetic '), { status: 'all', page: 3, per_page: 8, q: 'synthetic' })
  assert.equal(queueParams('ready_for_pickup').status, 'ready_for_pickup')
  assert.throws(() => queueParams('completed'))
})
test('mutation carries the state actually reviewed and only canonical values', () => {
  assert.deepEqual(statusMutation({ status: 'pending' }, 'approve', '', 'review'), { expected_status: 'pending', admin_notes: 'review' })
  assert.deepEqual(statusMutation({ status: 'approved' }, 'status', 'ready_for_pickup'), { expected_status: 'approved', admin_notes: '', status: 'ready_for_pickup' })
  assert.throws(() => statusMutation({ status: 'pending' }, 'status', 'completed'))
})
test('a delayed prior filter response cannot replace the latest queue', async () => {
  const load = latestQueueRequest()
  let finishOld
  const old = load(() => new Promise((resolve) => { finishOld = resolve }))
  assert.equal(await load(async () => 'current queue'), 'current queue')
  finishOld('old queue')
  assert.equal(await old, null)
})

test('a mutation completing after filter navigation reloads the current filter and page', async () => {
  const current = currentQueueLoader()
  const latest = latestQueueRequest()
  const read = (filter, page) => () => latest(async () => queueParams(filter, page))
  current.update(read('queue', 1))
  let finishMutation
  const mutation = new Promise((resolve) => { finishMutation = resolve })
  const afterMutation = mutation.then(() => current.reload())
  current.update(read('released', 3))
  assert.equal((await current.reload()).status, 'released')
  finishMutation()
  assert.deepEqual(await afterMutation, queueParams('released', 3))
})
