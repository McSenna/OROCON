import { describe, expect, it } from 'vitest'
import { appointmentStatusPayload, officialDisplay } from './appointmentPolicy.js'

describe('appointment official and rejection UI contracts', () => {
  it('sends a numeric appointment id and mandatory trimmed pending rejection reason', () => {
    expect(appointmentStatusPayload({ id: '21', status: 'pending' }, 'rejected', '  Missing papers  ')).toEqual({ id: 21, status: 'rejected', expected_status: 'pending', rejection_reason: 'Missing papers' })
    for (const reason of ['', '  ', 'x'.repeat(1001)]) expect(() => appointmentStatusPayload({ id: 21, status: 'pending' }, 'rejected', reason)).toThrow()
    expect(() => appointmentStatusPayload({ id: 21, status: 'approved' }, 'rejected', 'Reason')).toThrow()
  })
  it('keeps approval payloads free of rejection data', () => {
    expect(appointmentStatusPayload({ id: 8, status: 'pending' }, 'approved')).toEqual({ id: 8, status: 'approved', expected_status: 'pending' })
  })
  it('renders immutable appointment official snapshots and handles legacy rows', () => {
    expect(officialDisplay({ official_name_snapshot: 'Hon. Example', official_position_snapshot: 'Kagawad' })).toBe('Hon. Example · Kagawad')
    expect(officialDisplay({ official_name_snapshot: null })).toBe('Not recorded for this appointment')
  })
})
