-- Document metadata; file bytes live in the private "uploads" bucket.
-- Primary key gives Realtime a stable replica identity. No RLS: Realtime
-- rejects tables with RLS, so authorization is done in queries by user_id.
CREATE TABLE IF NOT EXISTS resident_documents (
  id           uuid PRIMARY KEY,
  user_id      text NOT NULL,
  object_key   text NOT NULL UNIQUE,
  filename     text NOT NULL,
  content_type text NOT NULL,
  size_bytes   integer NOT NULL CHECK (size_bytes > 0),
  created_at   timestamptz NOT NULL DEFAULT now()
);

CREATE INDEX IF NOT EXISTS resident_documents_user_created_idx
  ON resident_documents (user_id, created_at DESC);
