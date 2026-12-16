export const SCHEDULE_TIMEZONE = 'Asia/Manila'

export function manilaDateTime(epoch = Date.now()) {
  const parts = new Intl.DateTimeFormat('en-CA', { timeZone:SCHEDULE_TIMEZONE, year:'numeric', month:'2-digit', day:'2-digit',
    hour:'2-digit', minute:'2-digit', hourCycle:'h23' }).formatToParts(new Date(epoch))
  const get = key => parts.find(p=>p.type===key).value
  return {date:`${get('year')}-${get('month')}-${get('day')}`,time:`${get('hour')}:${get('minute')}`}
}

/** A form clock value has an explicit Manila offset; browser location is irrelevant. */
export function manilaScheduleEpoch(value) {
  if (!/^\d{4}-\d{2}-\d{2}T\d{2}:\d{2}$/.test(value)) return null
  const epoch = Date.parse(value+':00+08:00')
  if (!Number.isFinite(epoch)) return null
  const checked = manilaDateTime(epoch)
  return checked.date+'T'+checked.time===value ? epoch : null
}

/** History preserves its saved clock fields; never infer a missing historical zone. */
export function storedScheduleDate(value) {
  const match = /^(\d{4}-\d{2}-\d{2})(?:[ T](\d{2}:\d{2})(?::(\d{2}))?)?$/.exec(String(value||''))
  if (!match) return null
  const text=match[1]+'T'+(match[2]||'00:00')+':'+(match[3]||'00'),epoch=Date.parse(text+'Z')
  if (!Number.isFinite(epoch)||new Date(epoch).toISOString().slice(0,19)!==text) return null
  return new Date(epoch)
}

/** Calendar widgets use local Date objects for layout, anchored at noon. */
export function scheduleCalendarDate(value) {
  const date = storedScheduleDate(value)
  return date ? new Date(date.getUTCFullYear(),date.getUTCMonth(),date.getUTCDate(),12) : null
}
