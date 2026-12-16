import { AxiosHeaders, CanceledError } from 'axios'

export function csrfAdapter(adapter,baseURL) {
  return async config=>{
    if (!['post','put','patch','delete'].includes((config.method??'get').toLowerCase())) return adapter(config)
    if (config.baseURL!==baseURL || /^[a-z][a-z0-9+.-]*:|^[/\\]{2}/i.test(config.url??'') || (config.url??'').includes('\\')) throw new Error('Untrusted mutation target.')
    if (config.signal?.aborted) throw new CanceledError()
    const proof=await adapter({...config,method:'get',url:'/csrf-token',responseType:'text',data:undefined,params:undefined,headers:new AxiosHeaders({Accept:'application/json'})})
    if (config.signal?.aborted) throw new CanceledError()
    let data=proof.data
    if (typeof data==='string') { try { data=JSON.parse(data) } catch { throw new Error('Request security bootstrap failed.') } }
    const token=proof.status===200 && data?.success===true?data?.data?.csrf_token:null
    if (typeof token!=='string' || !/^[a-f0-9]{64}$/.test(token)) throw new Error('Request security bootstrap failed.')
    config.headers.set('X-CSRF-Token',token)
    return adapter(config)
  }
}
