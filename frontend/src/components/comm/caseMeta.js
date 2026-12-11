// Labels and links shared by the dispute / problem-report screens.

export const CASE_STATUS = {
  open: ['Open', 'amber'], responded: ['HR responded', 'blue'], escalated: ['With the admin', 'violet'],
  resolved: ['Resolved', 'green'], withdrawn: ['Withdrawn', 'gray'],
}
export const OUTCOME_TONE = { upheld: 'green', partially_upheld: 'blue', rejected: 'red', action_taken: 'green', no_action: 'gray' }
export const POSTING_REPORT_CATEGORIES = [
  { value: 'misleading_posting', label: 'Misleading posting' }, { value: 'fraud', label: 'Fraud or scam' },
  { value: 'inappropriate', label: 'Inappropriate content' }, { value: 'other', label: 'Other' },
]

/** Where a case opens for the current role. */
export function caseLink(role, c) {
  if (role === 'admin') return `/admin/cases/${c.id}`
  if (role === 'company' && c.kind === 'dispute') return `/company/disputes/${c.id}`
  return `/${role}/cases/${c.id}`
}

