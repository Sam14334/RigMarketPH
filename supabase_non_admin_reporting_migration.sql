BEGIN;

CREATE OR REPLACE FUNCTION public.require_non_admin_reporter()
RETURNS TRIGGER LANGUAGE plpgsql SET search_path = '' AS $$
BEGIN
    IF EXISTS (
        SELECT 1
        FROM public.users AS reporter
        JOIN public.roles AS role ON role.id = reporter.role_id
        WHERE reporter.id = NEW.reporter_id AND role.name = 'admin'
    ) THEN
        RAISE EXCEPTION 'Administrators review reports and cannot submit them.' USING ERRCODE = 'PT403';
    END IF;
    RETURN NEW;
END;
$$;

REVOKE ALL ON FUNCTION public.require_non_admin_reporter() FROM PUBLIC, anon, authenticated;

DROP TRIGGER IF EXISTS block_admin_report_submission ON public.moderation_reports;
CREATE TRIGGER block_admin_report_submission BEFORE INSERT ON public.moderation_reports
    FOR EACH ROW EXECUTE FUNCTION public.require_non_admin_reporter();

COMMIT;
