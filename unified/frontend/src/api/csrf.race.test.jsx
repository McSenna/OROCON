import { describe,it,expect,vi } from 'vitest'
import axios from 'axios'
import { csrfAdapter } from './csrf.js'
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
    // Admit only the documented synthetic origin before module evaluation.
    // Otherwise the isolation gate correctly cancels before the fake 401 can
    // reach the response interceptor, so this would not exercise session expiry.
    const assign=vi.fn();vi.stubGlobal('window',{location:{origin:'http://127.0.0.1:33940',pathname:'/profile',assign}})
    vi.stubEnv('VITE_API_BASE_URL','http://127.0.0.1:33939/api/index.php')
    vi.stubEnv('VITE_GENUINE_DEVELOPMENT','');vi.stubEnv('VITE_OFFICIAL_RELEASE','')
    vi.resetModules();const {default:api}=await import('./axios.js')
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
    }finally{api.defaults.adapter=original;vi.unstubAllEnvs()}
  })
  it('unadmitted endpoint cannot dispatch even through a custom test transport',async()=>{
    vi.stubEnv('VITE_API_BASE_URL','');vi.stubEnv('VITE_GENUINE_DEVELOPMENT','');vi.stubEnv('VITE_OFFICIAL_RELEASE','')
    vi.resetModules();const {default:api}=await import('./axios.js');const transport=vi.fn()
    const original=api.defaults.adapter;api.defaults.adapter=transport
    try{await expect(api.post('/logout',{})).rejects.toThrow();expect(transport).not.toHaveBeenCalled()}
    finally{api.defaults.adapter=original;vi.unstubAllEnvs()}
  })
  it('permission and policy denials do not discard a valid browser session',async()=>{
    const assign=vi.fn();vi.stubGlobal('window',{location:{origin:'http://127.0.0.1:33940',pathname:'/document-finance',assign}})
    vi.stubEnv('VITE_API_BASE_URL','http://127.0.0.1:33939/api/index.php')
    vi.stubEnv('VITE_GENUINE_DEVELOPMENT','');vi.stubEnv('VITE_OFFICIAL_RELEASE','')
    vi.resetModules();const {default:api}=await import('./axios.js')
    const original=api.defaults.adapter
    api.defaults.adapter=async config=>{throw new axios.AxiosError('Permission denied','ERR_BAD_RESPONSE',config,{},
      {status:403,data:{success:false,message:'Authorized staff permission required.'},config})}
    try {
      await expect(api.get('/services/receipts')).rejects.toMatchObject({response:{status:403}})
      expect(assign).not.toHaveBeenCalled()
    }finally{api.defaults.adapter=original;vi.unstubAllEnvs();vi.unstubAllGlobals()}
  })
})
