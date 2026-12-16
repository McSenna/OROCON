import { useEffect, useRef, useState } from 'react'
import { Link, useNavigate } from 'react-router-dom'
import api from '../api/axios.js'
import { Alert } from '../components/Alert.jsx'

const GENERIC = 'If an account matches that address, recovery instructions have been sent.'

export default function PasswordRecovery() {
  const navigate=useNavigate()
  const [stage,setStage]=useState('email')
  const [email,setEmail]=useState('')
  const [challengeId,setChallengeId]=useState('')
  const [otp,setOtp]=useState('')
  const [resetToken,setResetToken]=useState('')
  const [password,setPassword]=useState('')
  const [confirmation,setConfirmation]=useState('')
  const [busy,setBusy]=useState(false)
  const [error,setError]=useState('')
  const [notice,setNotice]=useState('')
  const [resendIn,setResendIn]=useState(0)
  const action=useRef({active:false,busy:false,generation:0})

  useEffect(()=>{
    const lifetime=action.current
    lifetime.active=true;lifetime.generation++
    return ()=>{lifetime.active=false;lifetime.busy=false;lifetime.generation++}
  },[])

  const beginAction=()=>{
    const lifetime=action.current
    if(!lifetime.active||lifetime.busy)return null
    lifetime.busy=true
    const generation=lifetime.generation
    return ()=>lifetime.active&&lifetime.generation===generation
  }

  useEffect(()=>{
    if(resendIn<=0)return undefined
    const timer=window.setTimeout(()=>setResendIn(value=>Math.max(0,value-1)),1000)
    return ()=>window.clearTimeout(timer)
  },[resendIn])

  const request=async(event)=>{
    event?.preventDefault()
    if(!email.trim()){setError('Enter your email address.');return}
    const current=beginAction();if(!current)return
    setBusy(true);setError('');setNotice('')
    try{
      const {data}=await api.post('/password/recovery/request',{email:email.trim()})
      if(!current())return
      const id=data?.data?.challenge_id
      if(!data?.success||typeof id!=='string'||!/^[a-f0-9]{32}$/.test(id))throw new Error(data?.message||'Password recovery is unavailable.')
      setChallengeId(id);setOtp('');setStage('otp');setResendIn(60);setNotice(GENERIC)
    }catch(e){if(current())setError(e.response?.data?.message||e.message||'Network error.')}
    finally{if(current()){action.current.busy=false;setBusy(false)}}
  }

  const verify=async(event)=>{
    event.preventDefault()
    const current=beginAction();if(!current)return
    setBusy(true);setError('');setNotice('')
    try{
      const {data}=await api.post('/password/recovery/verify',{challenge_id:challengeId,otp})
      if(!current())return
      const token=data?.data?.reset_token
      if(!data?.success||typeof token!=='string'||!/^[a-f0-9]{64}$/.test(token))throw new Error(data?.message||'The code could not be verified.')
      setResetToken(token);setOtp('');setStage('password')
    }catch(e){if(current())setError(e.response?.data?.message||e.message||'Network error.')}
    finally{if(current()){action.current.busy=false;setBusy(false)}}
  }

  const complete=async(event)=>{
    event.preventDefault()
    if(password.length<8||password!==confirmation){setError('Use at least 8 characters and enter the same password twice.');return}
    const current=beginAction();if(!current)return
    setBusy(true);setError('');setNotice('')
    try{
      const {data}=await api.post('/password/recovery/complete',{challenge_id:challengeId,reset_token:resetToken,password,password_confirmation:confirmation})
      if(!current())return
      if(!data?.success)throw new Error(data?.message||'Password update was not confirmed.')
      setPassword('');setConfirmation('');setResetToken('');setStage('done');setNotice('Password updated. Sign in with your new password; recovery has not signed you in.')
    }catch(e){if(current())setError(e.response?.data?.message||e.message||'Network error.')}
    finally{if(current()){action.current.busy=false;setBusy(false)}}
  }

  const title=stage==='email'?'Forgot password?':stage==='otp'?'Verify your email':stage==='password'?'Choose a new password':'Password updated'
  return <main className="min-h-screen bg-slate-50 px-4 py-10 text-navy-800">
    <section className="mx-auto w-full max-w-md rounded-2xl border border-slate-200 bg-white p-6 shadow-soft sm:p-8">
      <Link to="/login" className="text-sm font-semibold text-brand-700 hover:underline">← Back to sign in</Link>
      <h1 className="mt-6 text-2xl font-bold">OroConnect Admin</h1>
      <h2 className="mt-5 text-xl font-bold">{title}</h2>
      <p className="mt-2 text-sm leading-6 text-slate-600">{stage==='email'?'Enter the email address associated with your account.':stage==='otp'?`Enter the six-digit code sent to ${email}.`:stage==='password'?'Choose a new password. This will sign out existing sessions.':'Use your new password to sign in. You have not been signed in automatically.'}</p>
      {notice&&<p role="status" className="mt-4 rounded-lg bg-emerald-50 p-3 text-sm text-emerald-800">{notice}</p>}
      {error&&<div className="mt-4"><Alert tone="error">{error}</Alert></div>}
      {stage==='email'&&<form className="mt-5 space-y-4" onSubmit={request}>
        <label className="block text-sm font-semibold" htmlFor="recovery-email">Email address</label>
        <input id="recovery-email" type="email" autoComplete="email" maxLength={150} required disabled={busy} value={email} onChange={event=>setEmail(event.target.value)} className="oc-input h-11 w-full" />
        <button disabled={busy} className="w-full rounded-lg bg-gold-500 px-4 py-3 font-bold text-navy-900 disabled:opacity-60">{busy?'Sending…':'Send recovery instructions'}</button>
      </form>}
      {stage==='otp'&&<form className="mt-5 space-y-4" onSubmit={verify}>
        <label className="block text-sm font-semibold" htmlFor="recovery-otp">Recovery code</label>
        <input id="recovery-otp" type="text" inputMode="numeric" autoComplete="one-time-code" pattern="[0-9]{6}" maxLength={6} required disabled={busy} value={otp} onChange={event=>setOtp(event.target.value.replace(/\D/g,'').slice(0,6))} className="oc-input h-12 w-full text-center text-lg tracking-[.4em]" />
        <button disabled={busy||otp.length!==6} className="w-full rounded-lg bg-gold-500 px-4 py-3 font-bold text-navy-900 disabled:opacity-60">{busy?'Verifying…':'Verify code'}</button>
        <button type="button" disabled={busy||resendIn>0} onClick={()=>void request()} className="w-full py-2 text-sm font-semibold text-slate-600 disabled:opacity-50">{resendIn?`Resend in ${resendIn}s`:'Resend instructions'}</button>
      </form>}
      {stage==='password'&&<form className="mt-5 space-y-4" onSubmit={complete}>
        <label className="block text-sm font-semibold" htmlFor="recovery-password">New password</label>
        <input id="recovery-password" type="password" autoComplete="new-password" minLength={8} required disabled={busy} value={password} onChange={event=>setPassword(event.target.value)} className="oc-input h-11 w-full" />
        <label className="block text-sm font-semibold" htmlFor="recovery-confirm">Confirm password</label>
        <input id="recovery-confirm" type="password" autoComplete="new-password" minLength={8} required disabled={busy} value={confirmation} onChange={event=>setConfirmation(event.target.value)} className="oc-input h-11 w-full" />
        <button disabled={busy} className="w-full rounded-lg bg-gold-500 px-4 py-3 font-bold text-navy-900 disabled:opacity-60">{busy?'Updating…':'Update password'}</button>
      </form>}
      {stage==='done'&&<button onClick={()=>navigate('/login',{replace:true})} className="mt-5 w-full rounded-lg bg-gold-500 px-4 py-3 font-bold text-navy-900">Return to sign in</button>}
    </section>
  </main>
}
