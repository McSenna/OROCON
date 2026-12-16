import { describe, expect, it } from 'vitest'
import { readDashboardResponses } from './dashboardData.js'

const ok = (data) => ({ status: 'fulfilled', value: { data: { success: true, data } } })

describe('readDashboardResponses', () => {
  it('preserves valid core and optional dashboard data', () => {
    const result = readDashboardResponses([
      ok({ requests: [{ id: 1 }] }),
      ok({ appointments: [{ id: 2 }] }),
      ok({ complaints: [{ id: 3 }] }),
      ok({ residents: [{ id: 4 }] }),
      ok({ announcements: [{ id: 5, is_active: 1 }] }),
    ])

    expect(result.documents).toEqual([{ id: 1 }])
    expect(result.appointments).toEqual([{ id: 2 }])
    expect(result.complaints).toEqual([{ id: 3 }])
    expect(result.residents).toEqual([{ id: 4 }])
    expect(result.announcements).toEqual([{ id: 5, is_active: 1 }])
    expect(result.warning).toBe('')
  })

  it('marks optional request failures as degraded instead of successful empty data', () => {
    const result = readDashboardResponses([
      ok({ requests: [] }), ok({ appointments: [] }), ok({ complaints: [] }),
      { status: 'rejected', reason: new Error('private transport detail') },
      ok({ announcements: [] }),
    ])

    expect(result.residents).toEqual([])
    expect(result.warning).toContain('resident summary')
    expect(result.warning).not.toContain('private transport detail')
  })

  it('marks malformed optional response envelopes as degraded', () => {
    const result = readDashboardResponses([
      ok({ requests: [] }), ok({ appointments: [] }), ok({ complaints: [] }),
      { status: 'fulfilled', value: { data: { success: true, data: { residents: 'not-an-array' } } } },
      ok({ announcements: [] }),
    ])

    expect(result.warning).toContain('resident summary')
  })

  it('fails closed when a required core response is rejected or malformed', () => {
    const valid = [ok({ requests: [] }), ok({ appointments: [] }), ok({ complaints: [] }), ok({ residents: [] }), ok({ announcements: [] })]
    valid[0] = { status: 'rejected', reason: new Error('offline') }
    expect(() => readDashboardResponses(valid)).toThrow('document summary')

    valid[0] = ok({ requests: 'not-an-array' })
    expect(() => readDashboardResponses(valid)).toThrow('document summary')
  })

  it('accepts the backend grouped-by-date appointment contract', () => {
    const result = readDashboardResponses([
      ok({ requests: [] }), ok({ by_date: { '2026-10-23': [{ id: 9 }] } }), ok({ complaints: [] }), ok({ residents: [] }), ok({ announcements: [] }),
    ])
    expect(result.appointments).toEqual([{ id: 9 }])
  })
})
