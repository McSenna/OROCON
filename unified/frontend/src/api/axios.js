/**
 * OROCONNECT Admin Dashboard — Axios instance
 *
 * Entry point URL so routes resolve as index.php/residents, index.php/login, etc.
 */
import axios from 'axios'
import { csrfAdapter } from './csrf.js'
import { unifiedAdminEndpoint } from './unifiedEndpoint.js'

/** Legacy storage key retained for the deprecated resident web module. */
export const AUTH_STORAGE_KEY = 'oroconnect_admin_user'

/**
 * Public build-time API endpoint. Production requires an explicit HTTPS
 * index.php URL; only development retains the local fallback/test override.
 * Staging additionally pins both its API endpoint and the browser origin.
 */
const admittedApi = unifiedAdminEndpoint(import.meta.env?.VITE_API_BASE_URL,
  typeof window !== 'undefined' ? window.location.origin : undefined,
  { enabled: import.meta.env?.VITE_GENUINE_DEVELOPMENT, reviewSha256: import.meta.env?.VITE_GENUINE_BUILD_APPROVAL_SHA256,
    official: import.meta.env?.VITE_OFFICIAL_RELEASE, releaseSha256: import.meta.env?.VITE_RELEASE_APPROVAL_SHA256,
    demo: import.meta.env?.VITE_PUBLIC_DEMO })
const apiBaseUrl = admittedApi || 'https://unconfigured.invalid/index.php'

const api = axios.create({
  baseURL: apiBaseUrl,
  timeout: 20000,
  withCredentials: true,
  headers: {
    Accept: 'application/json',
    'Content-Type': 'application/json',
  },
})

api.interceptors.request.use(config=>{
  if (!admittedApi) throw new axios.CanceledError('Unified administrator endpoint is not admitted. No request sent.')
  config.adapter=csrfAdapter(axios.getAdapter(config.adapter),apiBaseUrl)
  return config
// axios runs synchronous interceptors as try{onFulfilled}catch(e){onRejected.call(this,e)} and then
// still dispatches the request if onRejected returns. The handler must exist (an undefined one
// surfaces as "Cannot read properties of undefined (reading 'call')") and must rethrow, so a
// refused endpoint never sends a request.
},error=>{throw error},{synchronous:true})

/** Expired sessions return to login. Permission denials stay with their screen. */
api.interceptors.response.use(
  (res) => res,
  (err) => {
    const status = err.response?.status
    const passwordProofFailure=err.config?.url==='/profile/change-password' && err.response?.data?.message==='Current password is incorrect.'
    if (status === 401 && !passwordProofFailure && !err.config?.skipAuthRedirect) {
      const path = window.location.pathname
      if (!path.startsWith('/login')) {
        window.location.assign('/login')
      }
    }
    return Promise.reject(err)
  }
)

export default api
