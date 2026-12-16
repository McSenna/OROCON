const { test } = require('node:test');
const assert = require('node:assert/strict');
const path = require('node:path');
const { pathToFileURL } = require('node:url');
const load = () => import(pathToFileURL(path.resolve(__dirname, '../../frontend/src/utils/appointmentCalendar.js')));
test('Manila day and Monday-first week cross browser dates and years correctly', async () => {
  const { manilaAppointmentDate, manilaAppointmentWeek } = await load();
  const now = new Date('2026-12-31T16:30:00Z');
  assert.equal(manilaAppointmentDate(now), '2027-01-01');
  assert.deepEqual(manilaAppointmentWeek(now), ['2026-12-28','2026-12-29','2026-12-30','2026-12-31','2027-01-01','2027-01-02','2027-01-03']);
  assert.equal(manilaAppointmentDate(new Date('2026-12-13T16:01:00Z')), '2026-12-14');
  assert.equal(manilaAppointmentWeek(new Date('2026-12-13T16:01:00Z'))[0], '2026-12-14');
});
test('weekly row preserves dated hours and explicit policy closure', async () => {
  const { appointmentWeekRow } = await load();
  const date = '2026-11-16';
  const row = { date, start_working_time:'09:30:00',end_working_time:'17:00:00',uses_default:false,is_unavailable:false,policy_configured:true };
  const response = row => ({data:{success:true,data:{settings:row}}});
  assert.deepEqual(appointmentWeekRow(response(row),date),{ymd:date,start:'09:30',end:'17:00',custom:true,closed:false,configured:true});
  assert.equal(appointmentWeekRow(response({...row,policy_configured:false,is_unavailable:true}),date).configured,false);
});
test('partial, wrong-date and invalid-time responses never imply open office', async () => {
  const { appointmentWeekRow } = await load();const date='2026-11-16';
  const row={date,start_working_time:'09:30:00',end_working_time:'17:00:00',uses_default:false,is_unavailable:false,policy_configured:true};
  for(const r of [null,{}, {...row,date:'2026-11-17'}, {...row,start_working_time:'25:00:00'}, {...row,end_working_time:'09:30'}, {...row,policy_configured:false}, {...row,is_unavailable:'false'}])
    assert.throws(()=>appointmentWeekRow({data:{success:true,data:{settings:r}}},date));
});
