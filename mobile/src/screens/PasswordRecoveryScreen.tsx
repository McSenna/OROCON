import type { NativeStackScreenProps } from '@react-navigation/native-stack';
import { useFocusEffect } from '@react-navigation/native';
import { useCallback, useEffect, useRef, useState } from 'react';
import { ActivityIndicator, Alert, KeyboardAvoidingView, Platform, Pressable, ScrollView, StyleSheet, Text, TextInput, View } from 'react-native';
import { SafeAreaView } from 'react-native-safe-area-context';
import api from '@/src/services/api';
import type { GuestStackParamList } from '@/src/navigation/types';
import { background, border, primary, surface, textPrimary } from '@/src/theme/colors';

type Props = NativeStackScreenProps<GuestStackParamList, 'PasswordRecovery'>;
type RecoveryResponse = { success?: boolean; message?: string; data?: { challenge_id?: unknown; reset_token?: unknown } };
type Stage = 'email' | 'otp' | 'password' | 'done';

export function PasswordRecoveryScreen({ navigation }: Props) {
  const [stage,setStage]=useState<Stage>('email');
  const [email,setEmail]=useState('');
  const [challengeId,setChallengeId]=useState('');
  const [otp,setOtp]=useState('');
  const [resetToken,setResetToken]=useState('');
  const [password,setPassword]=useState('');
  const [confirmation,setConfirmation]=useState('');
  const [busy,setBusy]=useState(false);
  const [resendIn,setResendIn]=useState(0);
  const action=useRef({active:false,busy:false,generation:0});

  useFocusEffect(useCallback(()=>{
    const lifetime=action.current;
    lifetime.active=true;lifetime.busy=false;lifetime.generation++;
    // A return to this screen starts a fresh recovery attempt. Old responses
    // must not restore an OTP/reset proof from the previous visit.
    setStage('email');setChallengeId('');setOtp('');setResetToken('');
    setPassword('');setConfirmation('');setBusy(false);setResendIn(0);
    return ()=>{lifetime.active=false;lifetime.busy=false;lifetime.generation++;};
  },[]));

  const beginAction=()=>{
    const lifetime=action.current;
    if(!lifetime.active || lifetime.busy)return null;
    lifetime.busy=true;
    const generation=lifetime.generation;
    return ()=>lifetime.active && lifetime.generation===generation;
  };

  useEffect(()=>{
    if(resendIn<=0)return undefined;
    const timer=setTimeout(()=>setResendIn(value=>Math.max(0,value-1)),1000);
    return ()=>clearTimeout(timer);
  },[resendIn]);

  const submitRequest=async()=>{
    const normalized=email.trim();
    if(!normalized){Alert.alert('Email required','Enter the email address for the account.');return;}
    const current=beginAction();if(!current)return;
    setBusy(true);
    try{
      const response=await api.post<RecoveryResponse>('/password/recovery/request',{email:normalized});
      if(!current())return;
      const id=response.data?.data?.challenge_id;
      if(response.data?.success!==true || typeof id!=='string' || !/^[a-f0-9]{32}$/.test(id)) throw new Error(response.data?.message||'Could not start recovery.');
      setEmail(normalized);setChallengeId(id);setOtp('');setResetToken('');setStage('otp');setResendIn(60);
      Alert.alert('Check your email','If an account matches that address, recovery instructions have been sent.');
    }catch(error){if(current())Alert.alert('Password recovery',apiMessage(error));}
    finally{if(current()){action.current.busy=false;setBusy(false);}}
  };

  const verify=async()=>{
    if(!/^\d{6}$/.test(otp)){Alert.alert('Validation','Enter the 6-digit recovery code.');return;}
    const current=beginAction();if(!current)return;
    setBusy(true);
    try{
      const response=await api.post<RecoveryResponse>('/password/recovery/verify',{challenge_id:challengeId,otp});
      if(!current())return;
      const token=response.data?.data?.reset_token;
      if(response.data?.success!==true || typeof token!=='string' || !/^[a-f0-9]{64}$/.test(token)) throw new Error(response.data?.message||'The code could not be verified.');
      setResetToken(token);setOtp('');setStage('password');
    }catch(error){if(current())Alert.alert('Code not accepted',apiMessage(error));}
    finally{if(current()){action.current.busy=false;setBusy(false);}}
  };

  const complete=async()=>{
    if(password.length<8 || password!==confirmation){Alert.alert('Validation','Use at least 8 characters and enter the same password twice.');return;}
    const current=beginAction();if(!current)return;
    setBusy(true);
    try{
      const response=await api.post<RecoveryResponse>('/password/recovery/complete',{challenge_id:challengeId,reset_token:resetToken,password,password_confirmation:confirmation});
      if(!current())return;
      if(response.data?.success!==true) throw new Error(response.data?.message||'Password update was not confirmed.');
      setPassword('');setConfirmation('');setResetToken('');setStage('done');
    }catch(error){if(current())Alert.alert('Password update not confirmed',apiMessage(error));}
    finally{if(current()){action.current.busy=false;setBusy(false);}}
  };

  return <SafeAreaView style={styles.safe}>
    <KeyboardAvoidingView style={styles.flex} behavior={Platform.OS==='ios'?'padding':undefined}>
      <ScrollView contentContainerStyle={styles.content} keyboardShouldPersistTaps="handled">
        <Pressable onPress={()=>navigation.navigate('Login')} disabled={busy} accessibilityRole="button"><Text style={styles.back}>‹  Back to sign in</Text></Pressable>
        <View style={styles.card}>
          <Text style={styles.title}>{stage==='done'?'Password updated':stage==='email'?'Forgot password?':stage==='otp'?'Verify your email':'Choose a new password'}</Text>
          <Text style={styles.description}>{stage==='done'?'Sign in with your new password. Password recovery does not sign you in automatically.':stage==='email'?'Enter the email address associated with your OroConnect account. We will show the same confirmation either way.':stage==='otp'?`Enter the 6-digit code sent to ${email}.`:'Your reset session is temporary and can be used once.'}</Text>
          {stage==='email' && <>
            <Text style={styles.label}>Email address</Text><TextInput style={styles.input} autoCapitalize="none" autoComplete="email" keyboardType="email-address" value={email} onChangeText={setEmail} editable={!busy} maxLength={150} />
            <Button label="Send recovery instructions" busy={busy} onPress={()=>void submitRequest()} />
          </>}
          {stage==='otp' && <>
            <Text style={styles.label}>Recovery code</Text><TextInput style={styles.input} keyboardType="number-pad" autoComplete="one-time-code" maxLength={6} value={otp} onChangeText={value=>setOtp(value.replace(/\D/g,'').slice(0,6))} editable={!busy} />
            <Button label="Verify code" busy={busy} onPress={()=>void verify()} />
            <Pressable disabled={busy||resendIn>0} onPress={()=>void submitRequest()}><Text style={[styles.link,(busy||resendIn>0)&&styles.disabled]}>{resendIn>0?`Resend in ${resendIn}s`:'Resend instructions'}</Text></Pressable>
          </>}
          {stage==='password' && <>
            <Text style={styles.label}>New password</Text><TextInput style={styles.input} secureTextEntry autoComplete="new-password" value={password} onChangeText={setPassword} editable={!busy} />
            <Text style={styles.label}>Confirm password</Text><TextInput style={styles.input} secureTextEntry autoComplete="new-password" value={confirmation} onChangeText={setConfirmation} editable={!busy} />
            <Button label="Update password" busy={busy} onPress={()=>void complete()} />
          </>}
          {stage==='done'&&<Button label="Return to sign in" busy={false} onPress={()=>navigation.navigate('Login')} />}
        </View>
      </ScrollView>
    </KeyboardAvoidingView>
  </SafeAreaView>;
}

function Button({label,busy,onPress}:{label:string;busy:boolean;onPress:()=>void}){
  return <Pressable accessibilityRole="button" disabled={busy} onPress={onPress} style={[styles.button,busy&&styles.disabled]}>{busy?<ActivityIndicator color="#fff"/>:<Text style={styles.buttonText}>{label}</Text>}</Pressable>;
}

function apiMessage(error:unknown):string{
  const response=(error as {response?:{data?:{message?:unknown}}})?.response?.data?.message;
  return typeof response==='string'?response:error instanceof Error?error.message:'Network error. Check your connection and try again.';
}

const styles=StyleSheet.create({
  safe:{flex:1,backgroundColor:background},flex:{flex:1},content:{flexGrow:1,padding:22,justifyContent:'center'},
  back:{color:primary,fontSize:15,fontWeight:'700',marginBottom:16},card:{backgroundColor:surface,borderRadius:20,padding:22,borderWidth:1,borderColor:border},
  title:{fontSize:24,fontWeight:'800',color:textPrimary,marginBottom:8},description:{fontSize:14,lineHeight:21,color:'#65758B',marginBottom:22},
  label:{fontSize:13,fontWeight:'700',color:textPrimary,marginBottom:7,marginTop:10},input:{height:48,borderWidth:1,borderColor:border,borderRadius:11,paddingHorizontal:13,color:textPrimary,backgroundColor:'#fff'},
  button:{minHeight:48,marginTop:19,borderRadius:11,backgroundColor:primary,alignItems:'center',justifyContent:'center',paddingHorizontal:14},buttonText:{color:'#fff',fontSize:15,fontWeight:'800'},
  link:{textAlign:'center',color:primary,fontWeight:'700',padding:13},disabled:{opacity:.5},
});
