/**
 * OROCONNECT Admin Dashboard — Axios instance
 *
 * Base URL for the Node/TypeScript API: routes resolve as <base>/residents,
 * <base>/login, and so on.
 */
import axios from 'axios'
import { csrfAdapter } from './csrf.js'
import { resolveApiBaseUrl } from './stagingApiConfig.js'

/** Legacy storage key retained for the deprecated resident web module. */
export const AUTH_STORAGE_KEY = 'oroconnect_admin_user'

/**
 * Public build-time API endpoint. Production requires an explicit HTTPS
 * origin; only development retains the local fallback/test override.
 * Staging additionally pins both its API endpoint and the browser origin.
 */
const apiBaseUrl = resolveApiBaseUrl({
  mode: import.meta.env?.MODE || 'production',
  production: import.meta.env?.PROD ?? true,
  configured: import.meta.env?.VITE_API_BASE_URL || '',
  pageOrigin: typeof window !== 'undefined' ? window.location.origin : undefined,
})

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
  config.adapter=csrfAdapter(axios.getAdapter(config.adapter),apiBaseUrl)
  return config
},undefined,{synchronous:true})

/** Expired / forbidden: clear session and return to login */
api.interceptors.response.use(
  (res) => res,
  (err) => {
    const status = err.response?.status
    const passwordProofFailure=err.config?.url==='/profile/change-password' && err.response?.data?.message==='Current password is incorrect.'
    if (((status === 401 && !passwordProofFailure) || (status === 403 && err.response?.data?.data?.code!=='CSRF_INVALID')) && !err.config?.skipAuthRedirect) {
      const path = window.location.pathname
      if (!path.startsWith('/login')) {
        window.location.assign('/login')
      }
    }
    return Promise.reject(err)
  }
)

export default api
