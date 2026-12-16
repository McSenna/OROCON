const errorMessage = (error) => error.response?.data?.message || error.message || 'Appointment operation failed.'
const fresh = (date) => ({ date, start: '08:00', end: '17:00', saved: { start: '08:00', end: '17:00' }, policy: null, savedPolicy: null, policySource: 'missing', scope: 'date', revision: '', usesDefault: true, loaded: false, loading: false, saving: false, error: '', saveError: '', notice: '', existingBookings: 0, unavailable: false })

/** A date owns its editor, immutable save snapshot and pending state across A→B→A. */
export function createAppointmentEditor(api, initialDate) {
  let selected = initialDate, generation = 0
  const records = new Map([[initialDate, fresh(initialDate)]]), pending = new Set(), listeners = new Set()
  const get = (date) => records.get(date) || fresh(date)
  const update = (date, changes) => {
    records.set(date, { ...get(date), ...changes, saving: pending.has(date) })
    if (date === selected) for (const listener of listeners) listener()
  }
  const parse = (response, date) => {
    const row = response.data?.data?.settings
    if (!response.data?.success || row?.date !== date || !/^[a-f0-9]{64}$/.test(row?.revision || '')) throw new Error(response.data?.message || 'Could not load this date. Reload before editing.')
    return { policySource: ['configured','preserved_legacy','missing'].includes(row.policy_source) ? row.policy_source : 'missing', policy: row.policy ?? null, savedPolicy: row.policy ?? null, policyConfigured: row.policy_configured === true, unavailableNote: typeof row.unavailable_note === 'string' ? row.unavailable_note : '', scope: 'date', start: row.start_working_time.slice(0, 5), end: row.end_working_time.slice(0, 5), revision: row.revision, usesDefault: !!row.uses_default, existingBookings: row.existing_bookings ?? 0, unavailable: !!row.is_unavailable }
  }
  const load = async () => {
    const date = selected, token = ++generation
    update(date, { loading: true, loaded: false, error: get(date).saveError })
    try {
      const response = await api.get('/appointment/settings', { params: { date } })
      if (selected !== date || token !== generation) return
      const value = parse(response, date)
      update(date, { ...value, saved: { start: value.start, end: value.end }, loaded: true })
    } catch (error) { if (selected === date && token === generation) update(date, { error: errorMessage(error) }) }
    finally { if (selected === date && token === generation) update(date, { loading: false }) }
  }
  return {
    subscribe: (listener) => { listeners.add(listener); return () => listeners.delete(listener) },
    getSnapshot: () => records.get(selected),
    load,
    select: (date) => { selected = date; if (!records.has(date)) records.set(date, fresh(date)); return load() },
    cancelLoads: () => { generation++ },
    edit: (changes) => { const row = get(selected); if (row.loaded && !row.loading && !pending.has(selected)) update(selected, { ...changes, notice: '', error: '', saveError: '' }) },
    save: async () => {
      const row = get(selected), date = selected
      if (!row.loaded || row.loading || pending.has(date)) return false
      const minutes = (time) => Number(time.slice(0, 2)) * 60 + Number(time.slice(3))
      if (![row.start, row.end].every((t) => /^(?:[01]\d|2[0-3]):[0-5]\d$/.test(t)) || minutes(row.end) - minutes(row.start) < (row.policy?.duration_minutes ?? 30)) { update(date, { error: 'Working hours must contain at least one complete appointment slot.' }); return false }
      const snapshot = Object.freeze({ ...(row.policy ? {policy:structuredClone(row.policy),scope:row.scope} : {}), date, start_working_time: `${row.start}:00`, end_working_time: `${row.end}:00`, expected_revision: row.revision })
      pending.add(date); update(date, { error: '', saveError: '', notice: '' })
      try {
        const response = await api.post('/appointment/settings/update', snapshot)
        parse(response, date)
        pending.delete(date)
        if (selected === date) await load()
        update(date, { notice: `Working hours saved for ${date}.` })
        return true
      } catch (error) {
        pending.delete(date)
        if (error.response?.status === 409 && selected === date) await load()
        const message = `${date}: ${errorMessage(error)}`
        update(date, { error: message, saveError: message })
        return false
      } finally { pending.delete(date); update(date, {}) }
    },
  }
}
