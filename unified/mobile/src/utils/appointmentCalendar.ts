export type CalendarStatus = 'available' | 'past' | 'unconfigured' | 'blocked' | 'holiday' | 'closed' | 'no_slots' | 'unavailable'
export type CalendarDay = {date:string;available:boolean;status?:CalendarStatus}
export const calendarStatusLabel:Record<CalendarStatus,string> = {
  available:'Available',past:'Past date',unconfigured:'Schedule not configured',blocked:'Blocked date',
  holiday:'Holiday',closed:'Office closed',no_slots:'No slots for this selection',unavailable:'Unavailable',
}
/** R11 availability-only responses remain supported during a coordinated release. */
export function readAppointmentCalendar(value:unknown,month:string):CalendarDay[]|null {
  if(!value||typeof value!=='object'||!/^\d{4}-(0[1-9]|1[0-2])$/.test(month))return null
  const v=value as Record<string,unknown>,[year,m]=month.split('-').map(Number)
  if(v.month!==month||v.timezone!=='Asia/Manila'||!Array.isArray(v.days)||v.days.length!==new Date(Date.UTC(year,m,0)).getUTCDate())return null
  if(!v.days.every((d:CalendarDay,i:number)=>d&&d.date===`${month}-${String(i+1).padStart(2,'0')}`&&typeof d.available==='boolean'
    &&(d.status===undefined||(Object.hasOwn(calendarStatusLabel,d.status)&&d.available===(d.status==='available')))))return null
  return v.days as CalendarDay[]
}
