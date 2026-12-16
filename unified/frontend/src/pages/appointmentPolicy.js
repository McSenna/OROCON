export function appointmentStatusPayload(appointment, status, rejectionReason = '') {
  if (!Number.isSafeInteger(Number(appointment?.id)) || Number(appointment.id) < 1 || !['approved', 'completed', 'cancelled', 'rejected', 'no_show'].includes(status)) throw new Error('Invalid appointment status request.')
  const payload = { id: Number(appointment.id), status, expected_status: appointment.status }
  if (status === 'rejected') {
    const reason = typeof rejectionReason === 'string' ? rejectionReason.trim() : ''
    if (!reason || reason.length > 1000 || appointment.status !== 'pending') throw new Error('A pending appointment and a rejection reason of 1 to 1000 characters are required.')
    payload.rejection_reason = reason
  }
  return payload
}

export function officialDisplay(row) {
  if (!row || typeof row.official_name_snapshot !== 'string' || !row.official_name_snapshot.trim()) return 'Not recorded for this appointment'
  return `${row.official_name_snapshot} · ${typeof row.official_position_snapshot === 'string' ? row.official_position_snapshot : ''}`
}
