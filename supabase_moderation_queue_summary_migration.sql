-- Run the CALL and SELECT together in one SQL Editor submission:
-- CALL maintenance_private.summarize_moderation_queue();
-- SELECT report_type, open_reports, oldest_open_report_at
-- FROM pg_temp.moderation_queue_summary ORDER BY report_type;

BEGIN;

CREATE SCHEMA IF NOT EXISTS maintenance_private;
REVOKE ALL ON SCHEMA maintenance_private FROM PUBLIC, anon, authenticated, service_role;

CREATE OR REPLACE PROCEDURE maintenance_private.summarize_moderation_queue()
LANGUAGE plpgsql
SET search_path = ''
AS $$
BEGIN
    CREATE TEMP TABLE IF NOT EXISTS moderation_queue_summary (
        report_type TEXT,
        open_reports BIGINT,
        oldest_open_report_at TIMESTAMPTZ
    ) ON COMMIT DROP;
    TRUNCATE pg_temp.moderation_queue_summary;

    INSERT INTO pg_temp.moderation_queue_summary (report_type, open_reports, oldest_open_report_at)
    SELECT report.kind, count(*), min(report.created_at)
    FROM public.moderation_reports AS report
    WHERE NOT EXISTS (
        SELECT 1
        FROM public.moderation_actions AS action
        WHERE action.report_id = report.id
    )
    GROUP BY report.kind;
END;
$$;

REVOKE ALL ON PROCEDURE maintenance_private.summarize_moderation_queue()
    FROM PUBLIC, anon, authenticated, service_role;

DROP PROCEDURE IF EXISTS maintenance_private.run_registration_cleanup();

COMMIT;
