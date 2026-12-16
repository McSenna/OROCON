const {test}=require('node:test'),assert=require('node:assert/strict');
const load=()=>import('../../frontend/src/utils/scheduledNotificationTime.js');
test('Manila form defaults and instant validation stay invariant across browser zones',async()=>{
 const {manilaDateTime,manilaScheduleEpoch}=await load(),original=process.env.TZ;
 try{for(const zone of ['UTC','America/Los_Angeles','Asia/Manila']){
  process.env.TZ=zone;
  assert.deepEqual(manilaDateTime(Date.parse('2026-12-09T16:05:00Z')),{date:'2026-12-10',time:'00:05'});
  assert.equal(manilaScheduleEpoch('2026-12-10T00:05'),Date.parse('2026-12-09T16:05:00Z'));
 }}finally{if(original===undefined)delete process.env.TZ;else process.env.TZ=original;}
});
test('invalid or ambiguous calendar input cannot silently roll or adopt the browser zone',async()=>{
 const {manilaScheduleEpoch}=await load();
 for(const value of ['tomorrow','2026-02-30T10:00','2026-12-09T24:00','2026-12-09T10:60','2026-12-09T10:00Z','2026-12-09'])assert.equal(manilaScheduleEpoch(value),null);
 assert.equal(manilaScheduleEpoch('2028-02-29T10:00'),Date.parse('2028-02-29T02:00:00Z'));
});
test('historical saved clock fields are preserved without inventing a timezone conversion',async()=>{
 const {storedScheduleDate}=await load();assert.equal(storedScheduleDate('2020-01-01 10:00:00').toISOString(),'2020-01-01T10:00:00.000Z');
 assert.equal(storedScheduleDate('2020-02-30 10:00:00'),null);
});
test('calendar selection retains its date in a western browser timezone',async()=>{
 const {scheduleCalendarDate}=await load(),original=process.env.TZ;
 try{process.env.TZ='America/Los_Angeles';const date=scheduleCalendarDate('2099-01-01');assert.equal(date.getFullYear(),2099);assert.equal(date.getMonth(),0);assert.equal(date.getDate(),1);}
 finally{if(original===undefined)delete process.env.TZ;else process.env.TZ=original;}
});
