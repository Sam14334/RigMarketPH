-- On a fresh database, run supabase_schema.sql before applying this migration.
-- Apply as the database owner. These commands are examples:
-- CALL maintenance_private.preview_expired_registration_challenges(statement_timestamp());
-- CALL maintenance_private.purge_expired_registration_challenges(NULL);
-- Run the preview CALL together with this SELECT in a single SQL Editor submission:
-- SELECT action, issued_at, expires_at FROM pg_temp.registration_cleanup_results ORDER BY expires_at;

BEGIN;

CREATE SCHEMA IF NOT EXISTS maintenance_private;
REVOKE ALL ON SCHEMA maintenance_private FROM PUBLIC, anon, authenticated, service_role;

CREATE OR REPLACE PROCEDURE maintenance_private.preview_expired_registration_challenges(
    IN cutoff TIMESTAMPTZ
)
LANGUAGE plpgsql
SET search_path = ''
AS $$
DECLARE
    expired_count BIGINT;
BEGIN
    CREATE TEMP TABLE IF NOT EXISTS registration_cleanup_results (
        action TEXT,
        issued_at TIMESTAMPTZ,
        expires_at TIMESTAMPTZ
    ) ON COMMIT DROP;
    TRUNCATE pg_temp.registration_cleanup_results;

    INSERT INTO pg_temp.registration_cleanup_results (action, issued_at, expires_at)
    SELECT 'would delete', issued_at, expires_at
    FROM public.pending_registrations
    WHERE expires_at <= cutoff
      AND expires_at <= statement_timestamp();

    GET DIAGNOSTICS expired_count = ROW_COUNT;
    RAISE NOTICE 'Expired signup verification records: %', expired_count;
END;
$$;

CREATE OR REPLACE PROCEDURE maintenance_private.purge_expired_registration_challenges(
    OUT deleted_count INTEGER
)
LANGUAGE plpgsql
SET search_path = ''
AS $$
BEGIN
    DELETE FROM public.pending_registrations
    WHERE expires_at <= statement_timestamp();

    GET DIAGNOSTICS deleted_count = ROW_COUNT;
END;
$$;

REVOKE ALL ON PROCEDURE maintenance_private.preview_expired_registration_challenges(TIMESTAMPTZ)
    FROM PUBLIC, anon, authenticated, service_role;
REVOKE ALL ON PROCEDURE maintenance_private.purge_expired_registration_challenges()
    FROM PUBLIC, anon, authenticated, service_role;

COMMIT;
