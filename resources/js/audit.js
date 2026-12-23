// Who created / last modified a record (created_by / updated_by) and the application history.
// The app and database store timestamps in UTC; they are shown in Pacific time.
export function auditTime(value) {
    if (!value) return ''
    const text = String(value)
    const iso = /[zZ]|[+-]\d{2}:?\d{2}$/.test(text) ? text.replace(' ', 'T') : text.replace(' ', 'T') + 'Z'
    const date = new Date(iso)
    if (Number.isNaN(date.getTime())) return text
    return date.toLocaleString('en-CA', { timeZone: 'America/Vancouver', year: 'numeric', month: 'short', day: 'numeric', hour: 'numeric', minute: '2-digit' })
}

/** "Jane Smith (IDIR), Dec 23, 2026, 10:38 a.m." — or "—" for records migrated from the CRM. */
export function auditStamp(by, at) {
    if (!by && !at) return '—'
    return [by || 'Unknown', auditTime(at)].filter(Boolean).join(', ')
}
