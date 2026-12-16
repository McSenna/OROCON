export function analyticsFixture() {
  return { snapshot_consistent: true, groups: {}, financial: {}, details: {
    contract: 'administrative-analytics.v1', from: '2026-12-01', through: '2026-12-04', timezone: 'Asia/Manila', generated_at_utc: '2026-12-04T00:00:00Z',
    residents: { total_records: 360, registered_residents: 357, verified_active: 350, new_resident_records: 10 }, accounts_created: { verified: 8, pending: 2 }, intake_states: { correction_requested: 1, admin_review: 2 },
    registration_backlog: { pending_accounts: 5, correction_requested: 3, admin_review: 4 },
    documents: { total: 357, automatically_approved: 300, preparation: 302, status: { approved: 300, in_progress: 2, pending: 5, released: 50 }, types: { 'Barangay Certification': 357 } },
    expected_fees: { expected_centavos: 3570000, unpaid_due_centavos: 300000, unknown_fee_requests: 1 }, payment_states: { unpaid: 20, free: 5 },
    physical_payments: { collected_centavos: 15000, refunded_centavos: 20000, voided_centavos: 0, net_centavos: -5000, digital_receipts: 2 },
    services: { appointments: { pending: 3, completed: 4, cancelled: 1 }, complaints: { pending: 2, in_progress: 1, resolved: 3 } }, upcoming_appointments: 3,
    trends: { registrations: [{ day: '2026-12-02', total: 10 }], documents: [{ day: '2026-12-02', total: 357 }], appointments: [], complaints: [], physical_collections: [{ day: '2026-12-03', amount_centavos: 15000 }] },
    purok_distribution: { 'Purok 1': 360 }, definitions: { money: 'Expected fees are not revenue; reversals are recorded on their actual dates.' },
  } }
}
