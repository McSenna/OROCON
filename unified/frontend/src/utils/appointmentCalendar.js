/** Calendar boundaries use the office timezone, independently of the browser. */
export function manilaAppointmentDate(now = new Date()) {
  const parts = new Intl.DateTimeFormat('en-CA', { timeZone: 'Asia/Manila', year: 'numeric', month: '2-digit', day: '2-digit' }).formatToParts(now)
  const part = name => parts.find(row => row.type === name).value
  return `${part('year')}-${part('month')}-${part('day')}`
}

export function manilaAppointmentWeek(now = new Date()) {
  const date = new Date(manilaAppointmentDate(now) + 'T00:00:00Z')
  date.setUTCDate(date.getUTCDate() - (date.getUTCDay() + 6) % 7)
  return Array.from({ length: 7 }, (_, index) => {
    const day = new Date(date); day.setUTCDate(day.getUTCDate() + index)
    return day.toISOString().slice(0, 10)
  })
}

/** A partial/mismatched response must never manufacture an open office day. */
export function appointmentWeekRow(response, date) {
  const row = response?.data?.data?.settings
  const time = value => typeof value === 'string' && /^(?:[01]\d|2[0-3]):[0-5]\d(?::00)?$/.test(value)
  if (response?.data?.success !== true || row?.date !== date
    || !time(row.start_working_time) || !time(row.end_working_time)
    || row.end_working_time.slice(0, 5) <= row.start_working_time.slice(0, 5)
    || typeof row.uses_default !== 'boolean' || typeof row.is_unavailable !== 'boolean'
    || typeof row.policy_configured !== 'boolean'
    || (!row.policy_configured && !row.is_unavailable)) throw Error('Schedule for this date is unconfirmed.')
  return { ymd: date, start: row.start_working_time.slice(0, 5), end: row.end_working_time.slice(0, 5),
    custom: !row.uses_default, closed: row.is_unavailable, configured: row.policy_configured }
}
