export const DOCUMENT_STATUSES = ['pending', 'approved', 'rejected', 'in_progress', 'ready_for_pickup', 'released']

export function queueParams(filter = 'queue', page = 1, search = '') {
  const status = filter === '' ? 'all' : filter
  if (!['all', 'queue', ...DOCUMENT_STATUSES].includes(status)) throw new Error('Unsupported document status filter.')
  return { status, page, per_page: 8, q: search.trim() }
}

export function statusMutation(request, mode, status = '', notes = '') {
  if (!DOCUMENT_STATUSES.includes(request?.status)) throw new Error('Reload the document request before deciding.')
  const body = { expected_status: request.status, admin_notes: notes }
  if (mode === 'status') {
    if (!DOCUMENT_STATUSES.includes(status)) throw new Error('Unsupported document status.')
    body.status = status
  }
  return body
}

export function latestQueueRequest() {
  let generation = 0
  return async (request) => {
    const current = ++generation
    try {
      const result = await request()
      return current === generation ? result : null
    } catch (error) {
      if (current === generation) throw error
      return null
    }
  }
}

// Mutations may finish after navigation to a different filter or page.
export function currentQueueLoader() {
  let current = async () => {}
  return { update: (load) => { current = load }, reload: () => current() }
}

// A request identifier, never an authorization credential.
export function documentRequestKey() {
  return globalThis.crypto?.randomUUID?.() ?? `doc-${Date.now().toString(36)}-${Math.random().toString(36).slice(2)}-${Math.random().toString(36).slice(2)}`
}
