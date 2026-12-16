import React from 'react'
import { describe, expect, it, vi } from 'vitest'
import { render, waitFor } from '@testing-library/react'
import { AdminAuditFixture, installAdminFixture } from './adminAuditFixture.jsx'
vi.mock('../api/axios.js',()=>{
 const client={defaults:{adapter:null}}
 client.get=(url,config={})=>client.defaults.adapter({method:'get',url,...config})
 client.post=()=>Promise.reject(new Error('LOCAL_VISUAL_WRITES_FORBIDDEN'))
 return {default:client}
})

// Real route components and response contracts; no browser layout claims or live calls.
const routes=['dashboard','documents','types','residents','appointments','settings','appointmentAnnouncements','officials','announcements','complaints','notifications','ocr','verification','queue','intake','scheduled','activity','finance','reports']
describe('complete operational route mount and read-only fixture contract',()=>{
 for(const view of routes)it(view+' mounts its implemented interface without unexpected API calls',async()=>{
  vi.stubEnv('VITE_RELEASE_SCOPE','core-services-kyc-disabled')
  installAdminFixture(false)
  const result=render(<AdminAuditFixture view={view}/> )
  await waitFor(()=>expect(result.container.querySelector('main h1,main h2,main h3')).not.toBeNull())
  await waitFor(()=>expect(result.container.textContent).not.toMatch(/Loading report|Loading appointments|Loading residents/))
  expect(window.__unexpectedVisualRoutes).toEqual([])
  if(!['ocr','verification','queue','intake'].includes(view))expect(window.__visualRequests.length).toBeGreaterThan(0)
  expect(window.__visualRequests.every(r=>r.method==='get')).toBe(true)
  expect(window.__visualRequests.some(r=>/ocr|face|registration|verification/.test(r.route))).toBe(false)
  expect([...result.container.querySelectorAll('nav a')].some(e=>e.textContent.includes('DEMO Linked Accounts'))).toBe(false)
  if(['ocr','verification','queue','intake'].includes(view)){
   expect(result.container.querySelector('fieldset[disabled]')).not.toBeNull()
   expect([...result.container.querySelectorAll('fieldset input,fieldset select,fieldset button,fieldset textarea')].filter(e=>!e.matches(':disabled'))).toHaveLength(0)
  }
  if(['dashboard','reports'].includes(view)){
   await waitFor(()=>expect(result.container.textContent).toContain('Total resident records (current)'))
   expect(result.container.textContent).not.toContain('Analytics unavailable.')
  }
 })
})
