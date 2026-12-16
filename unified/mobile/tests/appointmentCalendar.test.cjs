const {test}=require('node:test'),assert=require('node:assert/strict');
const {readAppointmentCalendar,calendarStatusLabel}=require('./helpers/loadTs.cjs')()('src/utils/appointmentCalendar.ts');
const month='2099-02',days=Array.from({length:28},(_,i)=>({date:month+'-'+String(i+1).padStart(2,'0'),available:true,status:'available'}));
const response=rows=>({month,timezone:'Asia/Manila',days:rows});
test('calendar accepts legacy availability-only R11 while preserving authoritative date ordering',()=>{
 assert.equal(readAppointmentCalendar(response(days.map(({status,...v})=>v)),month).length,28);
 for(const change of [{timezone:'UTC'},{month:'2099-03'},{days:days.slice(1)},{days:[...days].reverse()},{days:[{...days[0],available:'true'},...days.slice(1)]}])assert.equal(readAppointmentCalendar({...response(days),...change},month),null);
});
test('status metadata accepts closed/blocked/no-slots and rejects contradiction or invented states',()=>{
 for(const status of ['past','unconfigured','blocked','holiday','closed','no_slots']){
  const value=response([{...days[0],available:false,status},...days.slice(1)]);
  assert.equal(readAppointmentCalendar(value,month)[0].status,status);assert.ok(calendarStatusLabel[status]);
  assert.equal(readAppointmentCalendar(response([{...days[0],available:true,status},...days.slice(1)]),month),null);
 }
 for(const status of ['fully_booked','__proto__','private_user_conflict'])assert.equal(readAppointmentCalendar(response([{...days[0],available:false,status},...days.slice(1)]),month),null);
 assert.equal(calendarStatusLabel.no_slots,'No slots for this selection');
});
