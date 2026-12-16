/* global __dirname */
const {test}=require('node:test');
const assert=require('node:assert/strict');
const fs=require('node:fs');
const path=require('node:path');
const loadTs=require('./helpers/loadTs.cjs');
const {appointmentAvailability,ownedAppointments}=loadTs()('src/utils/appointmentWorkflow.ts');
test('server configured duration accepted while invalid bounds stay denied',()=>{
 const row={date:'2099-01-05',timezone:'Asia/Manila',duration_minutes:20,auto_assign:true,available_count:1,settings:{date:'2099-01-05',is_unavailable:false},announcements:[],slots:[{start:'09:00:00',end:'09:20:00',available:true}]};
 assert.ok(appointmentAvailability(row,row.date));
 for(const d of [0,4,481,1.5,'30',null])assert.equal(appointmentAvailability({...row,duration_minutes:d},row.date),null);
});
test('records accept terminal no-show without permitting foreign data',()=>{
 const r={id:1,user_id:2,reason:'Fictional',appointment_date:'2099-01-05',start_time:'09:00',end_time:'09:30',status:'no_show'};
 assert.ok(ownedAppointments([r],2));assert.equal(ownedAppointments([r],3),null);
});
test('booking UX preserves selected date and disables full-date submission',()=>{
 const source=fs.readFileSync(path.join(__dirname,'../src/screens/AppointmentScreen.tsx'),'utf8');
 assert.ok(source.includes('currentAvailability.available_count > 0'));
 assert.ok(source.includes('Appointment Confirmed'));assert.ok(!source.includes('A later open day will be assigned'));
 assert.ok(!source.includes('isSundayYmd'));assert.ok(!source.includes('start_time:'));
});
test('calendar requires server verified capacity and reschedule uses stale/ownership response guards',()=>{
 const picker=fs.readFileSync(path.join(__dirname,'../src/components/services/DatePickerModal.tsx'),'utf8');
 assert.ok(picker.includes('if (draft && draft >= today && selectable(draft))'));assert.ok(picker.includes('const disabled = isPast || !selectable(ymd)'));
 const move=fs.readFileSync(path.join(__dirname,'../src/components/services/AppointmentReschedule.tsx'),'utf8');
 for(const v of ['expected_date','expected_start','request_key','getSessionEpoch','ownedAppointments'])assert.ok(move.includes(v));
});
