import { AxiosHeaders, CanceledError, type AxiosAdapter } from 'axios';

export function readCsrfToken(data: unknown): string {
  if (typeof data==='string') { try { data=JSON.parse(data); } catch { throw new Error('Request security bootstrap failed.'); } }
  const response=data as { success?: boolean; data?: { csrf_token?: unknown } } | null;
  const token=response?.success===true ? response.data?.csrf_token : null;
  if (typeof token!=='string' || !/^[a-f0-9]{64}$/.test(token)) throw new Error('Request security bootstrap failed.');
  return token;
}
export function csrfAdapter(adapter: AxiosAdapter,baseURL: string,assertScope: ()=>void): AxiosAdapter {
  return async config=>{
    assertScope();
    if (!['post','put','patch','delete'].includes((config.method??'get').toLowerCase())) return adapter(config);
    if (config.baseURL!==baseURL || /^[a-z][a-z0-9+.-]*:|^[/\\]{2}/i.test(config.url??'') || (config.url??'').includes('\\')) throw new Error('Untrusted mutation target.');
    if (config.signal?.aborted) throw new CanceledError();
    const proof=await adapter({...config,method:'get',url:'/csrf-token',responseType:'text',data:undefined,params:undefined,onUploadProgress:undefined,headers:new AxiosHeaders({Accept:'application/json'})});
    assertScope();
    if (config.signal?.aborted) throw new CanceledError();
    if (proof.status!==200) throw new Error('Request security bootstrap failed.');
    const token=readCsrfToken(proof.data);
    config.headers.set('X-CSRF-Token',token);
    // No token persistence, URL parameter, or automatic mutation replay.
    return adapter(config);
  };
}
