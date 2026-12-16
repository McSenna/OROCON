# Admin Fees & Payments Pages

## Intent

The admin panel has no UI for document pricing, payment tracking, or cashier operations. The backend endpoints exist (`publishFee`, `issueDocumentReceipt`, `verifyDocumentRequester`) and the database tables are in place (`document_fee_versions`, `document_request_fees`, `document_receipts`), but nothing in the frontend calls them. This adds the missing admin pages.

## Why

Administrators cannot set document prices, see payment status of requests, record payments, or verify requesters without direct API calls. These are core barangay hall operations.

## Goals

- Admin can view and set prices for each document type
- Admin can see which requests are paid, unpaid, free, or unconfigured
- Admin can record a payment (issue receipt) and verify a requester from the UI

## Non-goals

- Refund/void reconciliation (future work)
- Receipt PDF download (future work)
- Cashier-approval gating / staff permission system (not needed for this scope)
- Payment analytics dashboard cards

## Anti-goals

- Replicating the old `unified/` prototype's complexity and permission machinery

## Constraints

- `issueReceipt` requires `evidence_sha256` — the browser will SHA-256 hash the admin's note client-side
- All financial tables are append-only (immutable triggers) — no UPDATE/DELETE needed
- Fee publishing is idempotent (same amount returns existing version)

## Approaches

### A — Minimal (not chosen)
Wire existing endpoints into the request-detail modal only. No dedicated pages, no payment list. Fast but not usable day-to-day.

### B — Dedicated pages (chosen)
Two new admin pages with a small backend addition (one new read endpoint for payment status list). Covers the operational workflow without over-engineering.

### C — Full parity with unified prototype (not chosen)
Multi-day effort replicating analytics, refund/void, PDF downloads, and the cashier-approval permission system. Over-scoped for current needs.

**Chosen: B** — covers the real workflow, uses existing backend where possible, adds one new read endpoint.

## Design

### Backend changes

1. **Extend `GET /admin/document-types`** — include each type's current `fee_centavos` and `policy_ref` from `document_fee_versions`
2. **New `GET /admin/documents/payments`** — paginated, filterable join of `document_requests` + `document_request_fees` + `document_receipts`, returning payment status per request plus summary counts (paid/unpaid/free/unconfigured)
3. Existing endpoints used as-is: `POST /admin/document-type/fee`, `POST /admin/document-request/receipt`, `POST /admin/document-request/verify-requester`

### Frontend changes

1. **Document Pricing page** (`/document-pricing`) — table of document types with current price, form to publish a new fee
2. **Payments page** (`/payments`) — filterable table of requests with fee/payment status, "Record payment" and "Verify requester" actions per row
3. Sidebar entries added to `sidebarSections.js`, routes added to `Router.jsx`

### What's left to the builder

- Exact filter set for the payments table (status, document type, search, date range)
- Pagination defaults
- Toast/alert styling (use existing `Alert`/`Button`/`Card` components from `frontend/src/components/`)
- Whether "Record payment" opens inline or in a modal
