import assert from 'node:assert/strict'
import { buildResidentUpdate } from './residentUpdatePayload.js'

const resident = { id: 7, update_token: 'synthetic-revision', first_name: 'Synthetic', purok: 'Synthetic Purok',
  masterlist_status: 'inactive', occupation: 'Old role', contact_number: '09000000000', weight: '65.25', address: 'Synthetic address' }
assert.deepEqual(buildResidentUpdate(resident, { ...resident, occupation: 'New role' }),
  { id: 7, update_token: 'synthetic-revision', occupation: 'New role' })
assert.deepEqual(buildResidentUpdate(resident, { contact_number: '' }),
  { id: 7, update_token: 'synthetic-revision', contact_number: '' })
assert.deepEqual(buildResidentUpdate(resident, { first_name: 'Changed', purok: 'Changed', masterlist_status: 'active', user_id: 99 }),
  { id: 7, update_token: 'synthetic-revision' })
assert.deepEqual(buildResidentUpdate(resident, { ...resident, weight: 65.25 }),
  { id: 7, update_token: 'synthetic-revision' })
assert.deepEqual(buildResidentUpdate({ ...resident, occupation: null }, { occupation: '' }),
  { id: 7, update_token: 'synthetic-revision' })
console.log('PASS: 5 resident edit payload checks; no HTTP or database access.')
