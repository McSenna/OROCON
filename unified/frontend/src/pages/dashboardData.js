const requiredArray = (result, label, selector) => {
  if (result?.status !== 'fulfilled') throw new Error(`Could not load the ${label} summary.`)
  const envelope = result.value?.data
  if (!envelope?.success) throw new Error(envelope?.message || `Could not load the ${label} summary.`)
  const value = selector(envelope.data)
  if (!Array.isArray(value)) throw new Error(`The ${label} summary returned an invalid response.`)
  return value
}

const optionalArray = (result, label, selector, warnings) => {
  try {
    return requiredArray(result, label, selector)
  } catch {
    warnings.push(label)
    return []
  }
}

/** Validate the dashboard's three required and two auxiliary API contracts. */
export function readDashboardResponses(results) {
  if (!Array.isArray(results) || results.length !== 5) {
    throw new Error('Dashboard response set is incomplete.')
  }

  const documents = requiredArray(results[0], 'document', (data) => data?.requests)
  const appointments = requiredArray(results[1], 'appointment', (data) => {
    if (Array.isArray(data?.appointments)) return data.appointments
    if (data?.by_date && typeof data.by_date === 'object' && !Array.isArray(data.by_date)) {
      return Object.values(data.by_date).flatMap((items) => Array.isArray(items) ? items : [])
    }
    return null
  })
  const complaints = requiredArray(results[2], 'complaint', (data) => data?.complaints)
  const warnings = []
  const residents = optionalArray(results[3], 'resident', (data) => data?.residents, warnings)
  const announcements = optionalArray(results[4], 'announcement', (data) => data?.announcements, warnings)

  return {
    documents,
    appointments,
    complaints,
    residents,
    announcements,
    warning: warnings.length
      ? `Some dashboard summaries could not be loaded: ${warnings.map((name) => `${name} summary`).join(', ')}.`
      : '',
  }
}
