LOCAL SCHEDULED EMAIL IMPLEMENTATION — NOT ACTIVE IN PRODUCTION

ScheduledEmailQueue provides actual transactional enrollment, UTC due selection,
durable dispatch reservations, payload/owner binding, fixed outcome states and
audit writes. ScheduledGmailTransport implements one bounded Gmail STARTTLS send.
Admitted operator methods list state metadata without recipients, messages or
claim tokens and cancel only pending unreserved enrollment. ScheduledEmailWorker
runs one bounded batch; it checks its deadline between handoffs and stops on
uncertain persistence. A native process limit must bound the entire future worker.
The existing synthetic DeliveryLedger and retired worker remain unchanged.

Current local composition status:
- GET/POST /notifications/scheduled/email and POST .../cancel call the actual
  engine through administrator/CSRF and private-runtime admission boundaries.
- ScheduledEmailDeliveryPanel provides enrollment, durable state readback,
  explicit same-key reconciliation and pending-only cancellation. It preserves
  the legacy history; missing configuration never becomes an inferred empty queue.
- A Linux-only single-pass CLI entry point and non-installed systemd templates
  are present. No service/timer has been installed, started or enabled.
- No production configuration or grant has been installed.
- The REVIEW SQL has not been applied to production.
- Historical pending schedules are not enrolled or interpreted as unsent.
- Existing schedule capabilities still report dispatch_available=false.
- SMS remains outside this implementation.

Runtime composition verifies private policy/configuration custody, source/schema
pins, exact DB identity, existing release/Gmail permission and expiry. It requires
the pinned timer to be active. The CLI additionally requires its exact native
cgroup: CPU at most10%, RAM32-128MiB, swap0, tasks at most32 and2GiB host reserve.
The service template caps the whole pass at90seconds and adds no process restart.
Originating administrators are checked before reservation and just before SMTP;
revoked authority cannot become a new handoff. Only the already reviewed legacy
administrator exception can preserve an unverified account; no status is changed.

Before activation, the consolidated release still requires:
1. Review/approval of the new table, populated private policy and timer activation.
   No populated policy or default grant is supplied by these source files.
2. Actual positive Linux unit/private-configuration and HTTP/browser acceptance.
   The27 initial policy/profile checks were expanded to38 with account-state cases;
   they are pure fictional tests, not a positive live systemd run.
3. Extend/revalidate native MariaDB claim and cancellation races for the final HTTP/CLI
   composition. The local fixture used two actual concurrent workers, one inert
   handoff and atomic audits; no SMTP or production database was used.
4. Verify the composed single-pass worker and operator interface together.
   A crashed/uncertain handoff stays suppressed. It must not be requeued merely
   because its lease or timeout expires. SMTP acceptance is not proof of receipt.
5. Controlled Gmail acceptance using explicitly authorized recipients only.

The service interfaces are dependency-injection boundaries, not evidence of
institutional approval. Tests use inert fictional authorization/transport only.
Do not claim full scheduled delivery acceptance from these local tests.
