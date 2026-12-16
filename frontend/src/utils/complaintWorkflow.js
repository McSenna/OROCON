export function complaintMutation(row, kind, value) {
  if (!row?.id || !/^[a-f0-9]{64}$/.test(row.revision || '')) throw new Error('Reload this complaint before saving.')
  const body = { id: row.id, expected_revision: row.revision }
  if (kind === 'status') {
    if (!['pending','in_progress','resolved','rejected'].includes(value)) throw new Error('Unsupported complaint status.')
    body.status = value
  } else {
    if (typeof value !== 'string' || !value.trim() || value.length > 10000) throw new Error('Enter a response of at most 10000 characters.')
    body.response = value.trim()
  }
  return body
}
