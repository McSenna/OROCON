import { useCallback, useEffect, useRef, useState } from 'react';
import { useFocusEffect } from '@react-navigation/native';
import { Pressable, Text, View } from 'react-native';
import { DatePickerModal } from './DatePickerModal';
import api from '@/src/services/api';
import type { Appointment, CreateAppointmentApiResponse } from '@/src/types/appointment';
import { ownedAppointments } from '@/src/utils/appointmentWorkflow';
import { documentRetry } from '@/src/utils/documentWorkflow';
import { getSessionEpoch } from '@/src/utils/sessionBoundary';

export function AppointmentReschedule({ row, onSaved }: { row: Appointment; onSaved: () => Promise<void> }) {
  const [open,setOpen]=useState(false),[date,setDate]=useState(''),[busy,setBusy]=useState(false),[error,setError]=useState('');
  const retry=useRef<ReturnType<typeof documentRetry> | null>(null),lock=useRef(false),generation=useRef(0);
  const focused=useRef(false);
  useFocusEffect(useCallback(()=>{
    focused.current=true;lock.current=false;setBusy(false);
    return ()=>{focused.current=false;generation.current++;setOpen(false);};
  },[]));
  useEffect(()=>()=>{generation.current++;},[]);
  const save=async()=>{
    if(!focused.current||lock.current||!date)return;
    lock.current=true;setBusy(true);setError('');
    const token=++generation.current,epoch=getSessionEpoch();
    const current=()=>focused.current&&token===generation.current&&epoch===getSessionEpoch();
    const payload={id:Number(row.id),date,expected_date:row.appointment_date,expected_start:row.start_time};
    retry.current=documentRetry(retry.current,payload);
    try{
      const {data}=await api.post<CreateAppointmentApiResponse>('/appointment/reschedule',{...payload,request_key:retry.current.key});
      if(!current())return;
      const result=data.data?.appointment;
      if(!data.success||!result||!ownedAppointments([result],Number(row.user_id))||Number(result.id)!==Number(row.id)||result.appointment_date!==date||result.status!=='approved')throw new Error(data.message||'Rescheduling was not confirmed. Refresh your appointments.');
      await onSaved();
    }catch(e){if(current())setError(e instanceof Error?e.message:'Could not reschedule. Refresh your appointments.');}
    finally{if(current()){lock.current=false;setBusy(false);}}
  };
  return <View><Pressable accessibilityRole="button" disabled={busy} onPress={()=>setOpen(true)}><Text>Choose a new date</Text></Pressable>
    {date?<><Text>{date}. The earliest eligible time will be assigned automatically.</Text><Pressable accessibilityRole="button" disabled={busy} onPress={()=>void save()}><Text>{busy?'Rescheduling...':'Confirm reschedule'}</Text></Pressable></>:null}
    {error?<Text accessibilityRole="alert">{error}</Text>:null}
    <DatePickerModal visible={open} selectedYmd={date} officialId={row.official_id} onSelect={setDate} onClose={()=>setOpen(false)}/></View>;
}
