/** Scope the existing DOM without copying resident data into another window.
 * Attributes affect print media only and are restored on afterprint/unmount. */
export function prepareSelectedReportPrint(report) {
  if (!(report instanceof HTMLElement) || !report.isConnected || !document.body.contains(report))
    throw Error('CONNECTED_REPORT_REQUIRED')
  if (document.body.hasAttribute('data-oc-print-report')) throw Error('PRINT_SCOPE_ALREADY_ACTIVE')
  const changes = []
  const mark = (element, name, value = '') => {
    changes.push([element, name, element.getAttribute(name)])
    element.setAttribute(name, value)
  }
  mark(document.body, 'data-oc-print-report', 'administrative')
  mark(report, 'data-oc-selected-report')
  for (const element of report.querySelectorAll('[data-oc-report-exclude]')) mark(element, 'data-oc-print-suppressed')
  for (let child = report; child !== document.body; child = child.parentElement) {
    const parent = child.parentElement
    if (!parent) throw Error('REPORT_ANCESTOR_REQUIRED')
    for (const sibling of parent.children) if (sibling !== child) mark(sibling, 'data-oc-print-suppressed')
    if (parent !== document.body) mark(parent, 'data-oc-print-ancestor')
  }
  // Only the report's explicit chart-value/definition appendices expand.
  for (const detail of report.querySelectorAll('details[data-oc-print-expand]')) mark(detail, 'open')
  let restored = false
  const restore = () => {
    if (restored) return
    restored = true; window.removeEventListener('afterprint', restore)
    for (const [element, name, value] of changes.reverse()) {
      if (value === null) element.removeAttribute(name)
      else element.setAttribute(name, value)
    }
  }
  window.addEventListener('afterprint', restore, { once: true })
  return restore
}
