# Legacy Resident Web Modules

The resident web experience is deprecated. **Do not wire these back into the admin router.**

Architecture policy:
- `frontend/` is **admin-only** (production).
- `mobile/` is the official resident platform.

## Contents

| Path | Description |
|------|-------------|
| `customers/` | Resident portal pages (dashboard, documents, appointments, complaints, profile) |
| `pages/ResidentLogin.jsx` | Resident login screen |
| `components/ResidentProtectedRoute.jsx` | Auth guard for resident routes |
| `oroconnect.css` | Resident shell / bottom tab bar styles |

## Shared dependencies (admin core)

Legacy modules reference shared admin utilities if revived for reference:

- `src/api/axios.js`
- `src/components/Card.jsx`
- `src/components/StatusBadge.jsx`

To restore locally for debugging, re-import `oroconnect.css` and register `/resident/*` routes in a throwaway branch only.
