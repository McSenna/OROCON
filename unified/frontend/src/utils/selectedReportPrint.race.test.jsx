import { expect, it } from 'vitest'
import { prepareSelectedReportPrint } from './selectedReportPrint.js'

it('isolates the selected report at every ancestor without copying or changing its data', () => {
  const root=document.createElement('div')
  root.innerHTML='<nav>FICTIONAL NAV</nav><main><div><p>FICTIONAL NOTICE</p><section><h1>FICTIONAL REPORT</h1><details data-oc-print-expand><summary>Exact values</summary><p>7</p></details><details><summary>Unselected detail</summary></details></section><aside>UNRELATED FICTIONAL REQUESTS</aside></div></main>'
  document.body.append(root)
  const report=root.querySelector('section'), original=report.innerHTML
  const restore=prepareSelectedReportPrint(report)
  expect(root.querySelector('nav').hasAttribute('data-oc-print-suppressed')).toBe(true)
  expect(root.querySelector('aside').hasAttribute('data-oc-print-suppressed')).toBe(true)
  expect(root.querySelector('p').hasAttribute('data-oc-print-suppressed')).toBe(true)
  expect(report.hasAttribute('data-oc-selected-report')).toBe(true)
  expect(root.querySelector('[data-oc-print-expand]').open).toBe(true)
  expect(root.querySelector('details:not([data-oc-print-expand])').open).toBe(false)
  window.dispatchEvent(new Event('afterprint'))
  expect(report.innerHTML).toBe(original)
  expect(root.querySelector('[data-oc-print-suppressed]')).toBeNull()
  expect(document.body.hasAttribute('data-oc-print-report')).toBe(false)
  restore();root.remove()
})
it('restores preexisting attributes and open states and refuses concurrent print scopes', () => {
  const root=document.createElement('div');root.innerHTML='<p data-oc-print-suppressed="prior">OTHER</p><section><details data-oc-print-expand open></details></section>';document.body.append(root)
  const report=root.querySelector('section'),restore=prepareSelectedReportPrint(report)
  expect(()=>prepareSelectedReportPrint(report)).toThrow('PRINT_SCOPE_ALREADY_ACTIVE')
  restore();expect(root.querySelector('p').getAttribute('data-oc-print-suppressed')).toBe('prior')
  expect(root.querySelector('details').open).toBe(true);root.remove()
})
it('refuses detached or missing reports without modifying the page', () => {
  expect(()=>prepareSelectedReportPrint(document.createElement('section'))).toThrow('CONNECTED_REPORT_REQUIRED')
  expect(()=>prepareSelectedReportPrint(null)).toThrow('CONNECTED_REPORT_REQUIRED')
  expect(document.body.hasAttribute('data-oc-print-report')).toBe(false)
})
it('excludes unrelated panels nested inside the report and restores their prior state', () => {
  const report=document.createElement('section')
  report.innerHTML='<h1>FICTIONAL REPORT</h1><div data-oc-report-exclude data-oc-print-suppressed="existing">FICTIONAL OPERATIONAL PANEL</div><p>SELECTED TOTAL</p>'
  document.body.append(report)
  const before=report.innerHTML, restore=prepareSelectedReportPrint(report)
  expect(report.querySelector('[data-oc-report-exclude]').getAttribute('data-oc-print-suppressed')).not.toBe('existing')
  expect(report.querySelector('p').hasAttribute('data-oc-print-suppressed')).toBe(false)
  restore();expect(report.innerHTML).toBe(before);report.remove()
})
