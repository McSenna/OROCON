import { test } from 'node:test'
import assert from 'node:assert/strict'
import { complaintMutation } from './complaintWorkflow.js'
test('status and response mutations bind the exact reviewed complaint revision', () => {
  const row = { id: 9, revision: 'a'.repeat(64), response: null }
  const status = complaintMutation(row, 'status', 'in_progress')
  const reply = complaintMutation(row, 'response', ' Staff reply ')
  row.revision = 'b'.repeat(64)
  assert.deepEqual(status, { id: 9, expected_revision: 'a'.repeat(64), status: 'in_progress' })
  assert.deepEqual(reply, { id: 9, expected_revision: 'a'.repeat(64), response: 'Staff reply' })
})
test('malformed revisions/statuses and empty or oversized responses cannot be submitted', () => {
  const row = { id: 9, revision: 'a'.repeat(64) }
  assert.throws(() => complaintMutation({ id: 9 }, 'response', 'text'))
  assert.throws(() => complaintMutation(row, 'status', 'approved'))
  assert.throws(() => complaintMutation(row, 'response', ' '))
  assert.throws(() => complaintMutation(row, 'response', 'x'.repeat(10001)))
})
