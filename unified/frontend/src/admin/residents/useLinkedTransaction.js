import { useEffect, useRef } from 'react'
import { useLocation } from 'react-router-dom'

export function linkedTransactionId(search) {
  const params = new URLSearchParams(search)
  const ids = params.getAll('transaction')
  return ids.length === 1 && /^[1-9]\d{0,9}$/.test(ids[0]) && Number(ids[0]) <= 2147483647 ? Number(ids[0]) : null
}

// Links open an existing server-authorized record. They never perform a mutation
// or fall back to another resident's first visible record when the ID is absent.
export default function useLinkedTransaction(rows, loading, onOpen, onError) {
  const { search } = useLocation()
  const id = linkedTransactionId(search), handled = useRef(null)
  useEffect(() => {
    if (id === null) { handled.current = null; return }
    if (loading || handled.current === search) return
    handled.current = search
    const row = rows.find(item => Number(item.id) === id)
    if (row) onOpen(row)
    else onError('The linked transaction is unavailable in your authorized view. No different record was opened.')
  }, [rows, loading, id, search, onOpen, onError])
  return id
}
