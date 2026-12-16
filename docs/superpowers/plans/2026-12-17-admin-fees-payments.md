# Admin Fees & Payments Implementation Plan

> **For agentic workers:** REQUIRED SUB-SKILL: Use superpowers:subagent-driven-development or superpowers:executing-plans to implement this plan task-by-task. Steps use checkbox (`- [ ]`) syntax for tracking.

**Goal:** Add two admin pages — Document Pricing and Payments — so administrators can set fees, see payment status of requests, record payments, and verify requesters from the UI.

**Architecture:** The backend already has the endpoints (`POST /admin/document-type/fee`, `POST /admin/document-request/receipt`, `POST /admin/document-request/verify-requester`) and `GET /documents` already joins fee/receipt data per request. The only backend change is extending `GET /admin/document-types` to include each type's current fee. The frontend adds two new pages using the existing `Card`, `Button`, `Alert` component system, wired into the sidebar and router.

**Tech Stack:** React (Vite), Hono (Node/TypeScript backend), PostgreSQL, Vitest + Testing Library for frontend tests, `node:test` + `node:assert` for backend tests.

**Spec:** `docs/superpowers/specs/2026-12-17-admin-fees-payments-design.md`

## Global Constraints

- Fees are in PHP centavos (integer, >= 0). Display as `PHP X.XX`.
- All financial tables are append-only (immutable triggers). No UPDATE/DELETE.
- `issueReceipt` requires `evidence_sha256` — a hex SHA-256 hash. The browser computes it over the payment reference string using `crypto.subtle.digest`.
- Use existing `api` (Axios) from `frontend/src/api/axios.js` for all API calls.
- Use existing `Card`, `Button`, `Alert` components from `frontend/src/components/`.
- Follow the existing page pattern: a default-exported function component in `frontend/src/pages/`, data loaded via `useEffect` + `api.get`, errors shown via `Alert`.
- Backend tests use `node:test` + `node:assert/strict`. Frontend tests use `vitest` + `@testing-library/react`.
- Sidebar entries use icons from `react-icons/fi`.

## Review Focus

1. **Fee of zero vs. null** — zero means "free document, no receipt needed"; null means "no fee configured yet". The pricing table must distinguish these visually (show "Free" vs. "Not set"). The payments page must not offer "Record payment" for either.
2. **Concurrent fee publish** — two admins publishing different prices for the same type at the same moment. The backend's idempotency check handles same-amount, but different amounts both succeed (append-only). The UI should reload after save to show the actual current value.
3. **Double receipt** — `document_receipts.request_id` is UNIQUE. The backend returns the existing receipt on retry with the same `payment_ref`, or 409 on a different ref. The UI must handle 409 gracefully ("A receipt has already been issued").
4. **SHA-256 on empty string** — if the admin submits an empty payment reference, the evidence hash would be computed on an empty string. The form must require a non-empty reference before enabling submission.
5. **Stale request status** — the payments page shows request status at load time. An admin approving a request on another tab doesn't update this page. The "Record payment" action will fail server-side if the request is still pending/rejected. The error message must surface this clearly.

---

### Task 1: Extend admin document types endpoint to include fees

**Files:**
- Modify: `backend/src/http/controllers/documentController.ts` (the `getAdminDocumentTypes` handler)
- Modify: `backend/src/services/documentService.ts` (new `getAdminDocumentTypesWithFees` function)
- Test: `backend/tests/adminDocumentTypes.test.ts`

**Interfaces:**
- Consumes: `documents.listDocumentTypes(false)`, `documents.listCurrentFees()` from `documentRepository.ts`
- Produces: `GET /admin/document-types` now returns `{ document_types: [..., { fee_centavos: number | null, fee_policy_ref: string | null }], supported_services: string[] }`

- [ ] **Step 1: Write the failing test**

```typescript
// backend/tests/adminDocumentTypes.test.ts
import { test } from "node:test";
import assert from "node:assert/strict";
import * as service from "../src/services/documentService.ts";

test("getAdminDocumentTypesWithFees includes fee_centavos from current fee version", async () => {
  const result = await service.getAdminDocumentTypesWithFees();
  assert.ok(Array.isArray(result.types));
  for (const t of result.types) {
    assert.ok("fee_centavos" in t, `fee_centavos missing on type ${t.name}`);
    assert.ok("fee_policy_ref" in t, `fee_policy_ref missing on type ${t.name}`);
  }
});
```

- [ ] **Step 2: Run test to verify it fails**

Run: `cd backend && npx tsx --test tests/adminDocumentTypes.test.ts`
Expected: FAIL — `getAdminDocumentTypesWithFees` is not exported.

- [ ] **Step 3: Implement `getAdminDocumentTypesWithFees()` in `backend/src/services/documentService.ts`**

Add a function that calls both `documents.listDocumentTypes(false)` and `documents.listCurrentFees()`, then merges them: each type gets `fee_centavos` and `fee_policy_ref` from the matching fee version row (by `document_type` matching the canonical name), or `null` for both if no fee version exists. Also add `canonical_name`, `is_supported`, `is_requestable`, `name_editable: false` — same annotations as the existing `getAdminDocumentTypes` handler.

- [ ] **Step 4: Update `getAdminDocumentTypes` handler in `documentController.ts`**

Replace the inline annotation logic with a call to `getAdminDocumentTypesWithFees()`. The response shape gains `fee_centavos` and `fee_policy_ref` per type; everything else stays the same.

- [ ] **Step 5: Run test to verify it passes**

Run: `cd backend && npx tsx --test tests/adminDocumentTypes.test.ts`
Expected: PASS (requires a running database with the schema applied).

- [ ] **Step 6: Commit**

```bash
git add backend/src/services/documentService.ts backend/src/http/controllers/documentController.ts backend/tests/adminDocumentTypes.test.ts
git commit -m "feat: include fee data in admin document types endpoint"
```

---

### Task 2: Document Pricing admin page

**Files:**
- Create: `frontend/src/pages/DocumentPricing.jsx`
- Create: `frontend/src/pages/DocumentPricing.race.test.jsx`

**Interfaces:**
- Consumes: `GET /admin/document-types` (from Task 1, returns `document_types[].fee_centavos`, `document_types[].fee_policy_ref`), `POST /admin/document-type/fee` (existing, takes `{ document_type, amount_centavos, policy_ref }`)
- Produces: `<DocumentPricing />` — default-exported React component. Used by Task 4 in the router.

- [ ] **Step 1: Write the failing test**

```jsx
// frontend/src/pages/DocumentPricing.race.test.jsx
import { describe, it, expect, vi, beforeEach } from 'vitest'
import { render, screen, fireEvent, waitFor } from '@testing-library/react'
import { MemoryRouter } from 'react-router-dom'
import api from '../api/axios.js'
import DocumentPricing from './DocumentPricing.jsx'

vi.mock('../api/axios.js', () => ({ default: { get: vi.fn(), post: vi.fn() } }))

const typesResponse = {
  data: {
    success: true,
    data: {
      document_types: [
        { id: 1, name: 'Barangay Clearance', is_active: true, fee_centavos: 5000, fee_policy_ref: 'ORD-2024-01' },
        { id: 2, name: 'Barangay Certification', is_active: true, fee_centavos: null, fee_policy_ref: null },
        { id: 3, name: 'Certificate of Indigency', is_active: true, fee_centavos: 0, fee_policy_ref: 'ORD-2024-02' },
      ],
      supported_services: ['Barangay Clearance', 'Barangay Certification', 'Certificate of Indigency'],
    },
  },
}

describe('DocumentPricing', () => {
  beforeEach(() => { vi.clearAllMocks(); api.get.mockResolvedValue(typesResponse) })

  it('renders current prices distinguishing priced, free, and not set', async () => {
    render(<MemoryRouter><DocumentPricing /></MemoryRouter>)
    await screen.findByText('PHP 50.00')
    expect(screen.getByText('Free')).toBeTruthy()
    expect(screen.getByText('Not set')).toBeTruthy()
  })

  it('submits a fee and reloads', async () => {
    api.post.mockResolvedValue({ data: { success: true } })
    render(<MemoryRouter><DocumentPricing /></MemoryRouter>)
    await screen.findByText('PHP 50.00')

    fireEvent.change(screen.getByLabelText('Document type'), { target: { value: 'Barangay Clearance' } })
    fireEvent.change(screen.getByLabelText('Price (PHP)'), { target: { value: '75.00' } })
    fireEvent.change(screen.getByLabelText('Policy reference'), { target: { value: 'ORD-2024-03' } })
    fireEvent.click(screen.getByRole('button', { name: /save/i }))

    await waitFor(() => expect(api.post).toHaveBeenCalledWith('/admin/document-type/fee', {
      document_type: 'Barangay Clearance',
      amount_centavos: 7500,
      policy_ref: 'ORD-2024-03',
    }))
    expect(api.get).toHaveBeenCalledTimes(2) // initial load + reload after save
  })
})
```

- [ ] **Step 2: Run test to verify it fails**

Run: `cd frontend && npx vitest run src/pages/DocumentPricing.race.test.jsx`
Expected: FAIL — module `./DocumentPricing.jsx` not found.

- [ ] **Step 3: Implement `DocumentPricing` component**

A page with:
- Load `GET /admin/document-types` on mount. Store in state.
- **Price table**: one row per type. Columns: Document, Current Price, Status. Price shows `PHP X.XX` for a configured fee, `Free` for `fee_centavos === 0`, `Not set` for `null`. Status column shows a colored badge matching those three states.
- **Set price form** (below the table): select for document type (populated from loaded types), numeric input for price in PHP (label "Price (PHP)"), text input for policy reference (label "Policy reference"). On submit, convert PHP to centavos (`Math.round(parseFloat(value) * 100)`), POST to `/admin/document-type/fee`, reload on success, show `Alert` on error.
- Selecting a type in the dropdown pre-fills the current price if one exists.
- Use `Card` for the table section and form section. Use `Button variant="primary"` for save.

- [ ] **Step 4: Run test to verify it passes**

Run: `cd frontend && npx vitest run src/pages/DocumentPricing.race.test.jsx`
Expected: PASS

- [ ] **Step 5: Commit**

```bash
git add frontend/src/pages/DocumentPricing.jsx frontend/src/pages/DocumentPricing.race.test.jsx
git commit -m "feat: add Document Pricing admin page"
```

---

### Task 3: Payments admin page

**Files:**
- Create: `frontend/src/pages/Payments.jsx`
- Create: `frontend/src/pages/Payments.race.test.jsx`

**Interfaces:**
- Consumes: `GET /documents` (existing admin endpoint, returns `items[].amount_centavos`, `items[].receipt_number`, `items[].status`, `items[].document_type`, `items[].user_name`, `items[].id`; accepts `?status=&document_type=&search=&page=&per_page=`), `POST /admin/document-request/receipt` (existing, takes `{ request_id, payment_ref, evidence_sha256 }`), `POST /admin/document-request/verify-requester` (existing, takes `{ request_id, presented_user_id }`)
- Produces: `<Payments />` — default-exported React component. Used by Task 4 in the router.

- [ ] **Step 1: Write the failing test**

```jsx
// frontend/src/pages/Payments.race.test.jsx
import { describe, it, expect, vi, beforeEach } from 'vitest'
import { render, screen, fireEvent, waitFor } from '@testing-library/react'
import { MemoryRouter } from 'react-router-dom'
import api from '../api/axios.js'
import Payments from './Payments.jsx'

vi.mock('../api/axios.js', () => ({ default: { get: vi.fn(), post: vi.fn() } }))

const listResponse = {
  data: {
    success: true,
    data: {
      items: [
        { id: 1, user_name: 'Juan Cruz', document_type: 'Barangay Clearance', status: 'approved', amount_centavos: 5000, receipt_number: null, user_id: 10 },
        { id: 2, user_name: 'Maria Santos', document_type: 'Barangay Certification', status: 'approved', amount_centavos: 3000, receipt_number: 'OR-2026-000001', user_id: 11 },
        { id: 3, user_name: 'Pedro Reyes', document_type: 'Certificate of Indigency', status: 'approved', amount_centavos: 0, receipt_number: null, user_id: 12 },
        { id: 4, user_name: 'Ana Lim', document_type: 'Barangay Clearance', status: 'pending', amount_centavos: null, receipt_number: null, user_id: 13 },
      ],
      total: 4,
    },
  },
}

describe('Payments', () => {
  beforeEach(() => { vi.clearAllMocks(); api.get.mockResolvedValue(listResponse) })

  it('renders payment status for each request', async () => {
    render(<MemoryRouter><Payments /></MemoryRouter>)
    await screen.findByText('Juan Cruz')
    expect(screen.getByText('Unpaid')).toBeTruthy()
    expect(screen.getByText('OR-2026-000001')).toBeTruthy()
    expect(screen.getByText('Free')).toBeTruthy()
    expect(screen.getByText('No fee')).toBeTruthy()
  })

  it('shows record-payment form when clicking Record Payment on an unpaid row', async () => {
    render(<MemoryRouter><Payments /></MemoryRouter>)
    await screen.findByText('Juan Cruz')
    fireEvent.click(screen.getAllByRole('button', { name: /record payment/i })[0])
    expect(screen.getByLabelText('Payment reference')).toBeTruthy()
  })

  it('submits receipt with SHA-256 evidence hash', async () => {
    // Mock crypto.subtle.digest
    const fakeHash = new Uint8Array(32).fill(0xab)
    vi.stubGlobal('crypto', { subtle: { digest: vi.fn().mockResolvedValue(fakeHash.buffer) } })
    api.post.mockResolvedValue({ data: { success: true, data: { receipt_number: 'OR-2026-000002' } } })

    render(<MemoryRouter><Payments /></MemoryRouter>)
    await screen.findByText('Juan Cruz')
    fireEvent.click(screen.getAllByRole('button', { name: /record payment/i })[0])
    fireEvent.change(screen.getByLabelText('Payment reference'), { target: { value: 'RB-001' } })
    fireEvent.click(screen.getByRole('button', { name: /confirm/i }))

    await waitFor(() => expect(api.post).toHaveBeenCalledWith('/admin/document-request/receipt', expect.objectContaining({
      request_id: 1,
      payment_ref: 'RB-001',
    })))
    vi.unstubAllGlobals()
  })
})
```

- [ ] **Step 2: Run test to verify it fails**

Run: `cd frontend && npx vitest run src/pages/Payments.race.test.jsx`
Expected: FAIL — module `./Payments.jsx` not found.

- [ ] **Step 3: Implement `Payments` component**

A page with:
- Load `GET /documents?page=1&per_page=20` on mount. Support pagination via `page` state.
- **Filter bar**: text search input, document type dropdown (populated from the distinct types in results or hardcoded from `DOCUMENT_CATALOG`), payment status dropdown (`All`, `Paid`, `Unpaid`, `Free`, `No fee set`). Changing filters reloads with the corresponding query params.
- **Request table**: columns — ID, Resident, Document Type, Request Status, Fee, Payment Status, Actions.
  - Fee column: `PHP X.XX` for configured, `Free` for 0, `No fee` for null.
  - Payment Status: `receipt_number` if present (shows the number), `Unpaid` if `amount_centavos > 0` and no receipt, `Free` if `amount_centavos === 0`, `No fee` if `amount_centavos === null`.
  - Actions: "Record Payment" button — only shown when `amount_centavos > 0`, `receipt_number` is null, and `status` is not `pending`/`rejected`.
- **Record Payment inline form** (expands below the row or as a small modal): text input labeled "Payment reference", a "Confirm" button. On confirm:
  1. Compute `evidence_sha256 = hex(await crypto.subtle.digest('SHA-256', new TextEncoder().encode(paymentRef)))`.
  2. POST to `/admin/document-request/receipt` with `{ request_id, payment_ref, evidence_sha256 }`.
  3. On success: show toast, reload list. On 409: show "A receipt has already been issued" in Alert. On other error: show server message.
- Use `Card` wrapper, `Button` for actions, `Alert` for errors.
- Pagination: simple Previous/Next buttons with page count.

- [ ] **Step 4: Run test to verify it passes**

Run: `cd frontend && npx vitest run src/pages/Payments.race.test.jsx`
Expected: PASS

- [ ] **Step 5: Commit**

```bash
git add frontend/src/pages/Payments.jsx frontend/src/pages/Payments.race.test.jsx
git commit -m "feat: add Payments admin page with receipt recording"
```

---

### Task 4: Wire pages into sidebar and router

**Files:**
- Modify: `frontend/src/constants/sidebarSections.js`
- Modify: `frontend/src/components/Layout.jsx`
- Modify: `frontend/src/router/Router.jsx`

**Interfaces:**
- Consumes: `<DocumentPricing />` from Task 2, `<Payments />` from Task 3
- Produces: `/document-pricing` and `/payments` routes accessible from the sidebar

- [ ] **Step 1: Add sidebar entries in `frontend/src/constants/sidebarSections.js`**

In the `Resident Services` section, after the `{ to: '/documents', ... }` entry, add:
```js
{ to: '/document-pricing', label: 'Document Pricing', icon: FiCreditCard },
{ to: '/payments', label: 'Payments', icon: FiCreditCard },
```
Import `FiCreditCard` from `react-icons/fi` (already in the import list in the unified version; add it here).

- [ ] **Step 2: Add page titles in `frontend/src/components/Layout.jsx`**

Add to the `titles` object:
```js
'/document-pricing': { title: 'Document Pricing', subtitle: 'Set and manage official document fees' },
'/payments': { title: 'Payments', subtitle: 'Payment status and receipt recording for document requests' },
```

- [ ] **Step 3: Add routes in `frontend/src/router/Router.jsx`**

Import `DocumentPricing` and `Payments` from `../pages/`. Add inside the `<Layout>` route group, after the `documents` route:
```jsx
<Route path="document-pricing" element={<DocumentPricing />} />
<Route path="payments" element={<Payments />} />
```

- [ ] **Step 4: Verify sidebar renders the new entries**

Run: `cd frontend && npx vitest run` (full suite — ensure no existing tests break and sidebar items render).
Expected: All tests PASS, no regressions.

- [ ] **Step 5: Commit**

```bash
git add frontend/src/constants/sidebarSections.js frontend/src/components/Layout.jsx frontend/src/router/Router.jsx
git commit -m "feat: wire Document Pricing and Payments into sidebar and router"
```
