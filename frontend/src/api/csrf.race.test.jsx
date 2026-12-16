import { describe,it,expect,vi } from 'vitest'
import axios from 'axios'
import { csrfAdapter } from './csrf.js'
import api from './axios.js'
describe('browser session-bound mutation proof',()=>{
  it('gets fresh proof for every mutation and preserves credentials',async()=>{
    const calls=[];const transport=async config=>{calls.push(config);return {config,status:200,data:JSON.stringify({success:true,data:{csrf_token:'a'.repeat(64)}})}}
    const api=axios.create({baseURL:'https://api.synthetic.invalid',withCredentials:true})
    api.interceptors.request.use(config=>{config.adapter=csrfAdapter(transport,api.defaults.baseURL);return config},undefined,{synchronous:true})
    await api.post('/login',{});await api.post('/logout',{})
    expect(calls.map(c=>c.url)).toEqual(['/csrf-token','/login','/csrf-token','/logout'])
    expect(calls[1].headers.get('X-CSRF-Token')).toBe('a'.repeat(64));expect(calls[0].withCredentials).toBe(true)
  })
  it('never sends malformed proof or an arbitrary absolute URL',async()=>{
    let calls=0;const transport=async config=>{calls++;return {config,status:200,data:{success:true,data:{}}}}
    const adapter=csrfAdapter(transport,'https://api.synthetic.invalid')
    await expect(adapter({method:'post',url:'/login',baseURL:'https://api.synthetic.invalid',headers:new axios.AxiosHeaders()})).rejects.toThrow()
    expect(calls).toBe(1)
    await expect(adapter({method:'post',url:'https://other.synthetic.invalid',baseURL:'https://api.synthetic.invalid',headers:new axios.AxiosHeaders()})).rejects.toThrow()
    expect(calls).toBe(1)
  })
  it('incorrect current-password proof preserves browser authority while expiry redirects',async()=>{
    const assign=vi.fn();vi.stubGlobal('window',{location:{pathname:'/profile',assign}})
    const original=api.defaults.adapter;let message='Current password is incorrect.'
    api.defaults.adapter=async config=>{
      if(config.url==='/csrf-token')return {config,status:200,data:JSON.stringify({success:true,data:{csrf_token:'a'.repeat(64)}})}
      throw new axios.AxiosError('Synthetic denial','ERR_BAD_RESPONSE',config,{}, {status:401,data:{message},config})
    }
    try {
      await api.post('/profile/change-password',{}).catch(()=>{})
      expect(assign).not.toHaveBeenCalled()
      message='Unauthorized session.';await api.post('/profile/change-password',{}).catch(()=>{})
      expect(assign).toHaveBeenCalledWith('/login')
    }finally{api.defaults.adapter=original}
  })
})
