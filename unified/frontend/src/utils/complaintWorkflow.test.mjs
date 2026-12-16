import { test } from 'node:test'
import assert from 'node:assert/strict'
import { complaintMutation } from './complaintWorkflow.js'
test('status and response mutations bind the exact reviewed complaint revision', () => {
  const row = { id: 9, status:'under_review',revision: 'a'.repeat(64), response: null }
  const status = complaintMutation(row, 'status', 'in_progress',{reason:'FICTIONAL handling'})
  const reply = complaintMutation(row, 'response', ' Staff reply ')
  row.revision = 'b'.repeat(64)
  assert.deepEqual(status, { id: 9, expected_revision: 'a'.repeat(64), status: 'in_progress',reason:'FICTIONAL handling' })
  assert.deepEqual(reply, { id: 9, expected_revision: 'a'.repeat(64), response: 'Staff reply' })
})
test('no routine reject; resolution and exceptional closure require explicit details',()=>{
 const row={id:1,status:'received',revision:'a'.repeat(64)}
 assert.throws(()=>complaintMutation(row,'status','rejected',{reason:'x'}))
 assert.throws(()=>complaintMutation(row,'status','under_review'))
 assert.throws(()=>complaintMutation({...row,status:'in_progress'},'status','resolved',{reason:'x'}))
 assert.equal(complaintMutation({...row,status:'in_progress'},'status','resolved',{reason:'FICTIONAL completed work',resolution:'FICTIONAL outcome'}).resolution,'FICTIONAL outcome')
 assert.throws(()=>complaintMutation(row,'status','closed',{reason:'x',closure_reason:'resolved'}))
 assert.equal(complaintMutation(row,'status','closed',{reason:'FICTIONAL duplicate check',closure_reason:'duplicate'}).closure_reason,'duplicate')
})
test('malformed revisions/statuses and empty or oversized responses cannot be submitted', () => {
  const row = { id: 9, revision: 'a'.repeat(64) }
  assert.throws(() => complaintMutation({ id: 9 }, 'response', 'text'))
  assert.throws(() => complaintMutation(row, 'status', 'approved'))
  assert.throws(() => complaintMutation(row, 'response', ' '))
  assert.throws(() => complaintMutation(row, 'response', 'x'.repeat(10001)))
})
