export const complaintTransitions = row => ({ pending: [['under_review','Begin Review'],['in_progress','Mark In Progress'],['closed','Close exceptional case']],received:[['under_review','Begin Review'],['closed','Close exceptional case']],under_review:[['in_progress','Mark In Progress'],['closed','Close exceptional case']],in_progress:[['resolved','Mark Resolved'],['closed','Close exceptional case']],resolved:[['closed','Close resolved case']] }[row?.status] || [])
export function complaintMutation(row, kind, value, detail = {}) {
  if (!row?.id || !/^[a-f0-9]{64}$/.test(row.revision || '')) throw new Error('Reload this complaint before saving.')
  const body = { id: row.id, expected_revision: row.revision }
  if (kind === 'status') {
    if (!complaintTransitions(row).some(([s])=>s===value)) throw new Error('Unsupported complaint status transition.')
    if(typeof detail.reason!=='string'||!detail.reason.trim()||[...detail.reason].length>2000)throw new Error('Record a handling reason of at most 2000 characters.')
    body.status = value
    body.reason=detail.reason.trim()
    if(value==='resolved'){if(typeof detail.resolution!=='string'||!detail.resolution.trim()||[...detail.resolution].length>10000)throw new Error('Record the actual resolution.');body.resolution=detail.resolution.trim()}
    if(value==='closed'){if(!['resolved','spam','invalid_submission','abuse','duplicate','outside_jurisdiction'].includes(detail.closure_reason)||(row.status==='resolved')!==(detail.closure_reason==='resolved'))throw new Error('Select an applicable closure reason.');body.closure_reason=detail.closure_reason}
  } else {
    if (typeof value !== 'string' || !value.trim() || value.length > 10000) throw new Error('Enter a response of at most 10000 characters.')
    body.response = value.trim()
  }
  return body
}
