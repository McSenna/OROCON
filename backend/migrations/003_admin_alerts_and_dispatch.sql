-- =============================================================================
-- 003_admin_alerts_and_dispatch.sql
-- Converted from the MariaDB reference, PART 2: admin alert read-state and the
-- scheduled email dispatch queue.
-- =============================================================================

-- -----------------------------------------------------------------------------
-- admin_alert_reads — per-admin read markers over the four alert sources.
-- -----------------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS admin_alert_reads (
  admin_id    integer     NOT NULL REFERENCES users (id) ON DELETE CASCADE ON UPDATE CASCADE,
  source_type varchar(20) NOT NULL,
  source_id   integer     NOT NULL,
  read_at     timestamptz NOT NULL DEFAULT now(),
  PRIMARY KEY (admin_id, source_type, source_id),
  CONSTRAINT chk_admin_alert_reads_type
    CHECK (source_type IN ('appointment','document','complaint','verification')),
  CONSTRAINT ck_admin_alert_reads_source CHECK (source_id > 0)
);


-- -----------------------------------------------------------------------------
-- scheduled_email_dispatches — idempotent claim/dispatch ledger in front of
-- scheduled_notifications. 'unknown' records a provider response that could
-- not be confirmed either way, so a retry never silently double-sends.
-- -----------------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS scheduled_email_dispatches (
  schedule_id      integer     NOT NULL PRIMARY KEY
                     REFERENCES scheduled_notifications (id) ON DELETE RESTRICT,
  requested_by     integer     NOT NULL REFERENCES users (id) ON DELETE RESTRICT,
  request_key      varchar(64) NOT NULL,
  request_sha256   varchar(64) NOT NULL,
  payload_sha256   varchar(64) NOT NULL,
  due_at_utc       timestamptz NOT NULL,
  state            varchar(12) NOT NULL,
  claim_token      varchar(64) NULL,
  started_at_utc   timestamptz NULL,
  updated_at_utc   timestamptz NOT NULL,
  completed_at_utc timestamptz NULL,
  CONSTRAINT uq_scheduled_email_request UNIQUE (requested_by, request_key),
  CONSTRAINT ck_sed_state
    CHECK (state IN ('pending','dispatching','accepted','rejected','unknown','cancelled')),
  CONSTRAINT ck_sed_hashes CHECK (
    request_key    ~ '^[a-f0-9]{64}$' AND
    request_sha256 ~ '^[a-f0-9]{64}$' AND
    payload_sha256 ~ '^[a-f0-9]{64}$' AND
    (claim_token IS NULL OR claim_token ~ '^[a-f0-9]{64}$')
  )
);
CREATE INDEX IF NOT EXISTS idx_scheduled_email_due ON scheduled_email_dispatches (state, due_at_utc);
