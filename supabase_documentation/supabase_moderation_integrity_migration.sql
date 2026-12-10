BEGIN;

-- Older databases can also have a permissive gallery policy with spaces in its name.
DROP POLICY IF EXISTS "Public read listing images" ON public.listing_images;

CREATE OR REPLACE FUNCTION public.require_active_listing_seller()
RETURNS TRIGGER LANGUAGE plpgsql SET search_path = '' AS $$
BEGIN
    IF NEW.user_id IS NOT NULL THEN
        PERFORM 1 FROM public.users
        WHERE id = NEW.user_id AND account_status = 'Active' FOR SHARE;
        IF NOT FOUND THEN
            RAISE EXCEPTION 'This account cannot publish listings.' USING ERRCODE = 'PT403';
        END IF;
    END IF;
    RETURN NEW;
END;
$$;

REVOKE ALL ON FUNCTION public.require_active_listing_seller() FROM PUBLIC, anon, authenticated;

DROP TRIGGER IF EXISTS require_active_listing_seller ON public.products;
CREATE TRIGGER require_active_listing_seller BEFORE INSERT ON public.products
    FOR EACH ROW EXECUTE FUNCTION public.require_active_listing_seller();

CREATE INDEX IF NOT EXISTS moderation_reports_reporter_created_idx
    ON public.moderation_reports (reporter_id, created_at DESC);

CREATE OR REPLACE FUNCTION public.check_moderation_report_submission()
RETURNS TRIGGER LANGUAGE plpgsql SET search_path = '' AS $$
BEGIN
    -- Serialize this reporter's submissions so concurrent retries share the same checks.
    PERFORM pg_advisory_xact_lock(hashtext('rigmarket.moderation_report'), NEW.reporter_id);

    IF EXISTS (
        SELECT 1 FROM public.moderation_reports AS report
        WHERE report.reporter_id = NEW.reporter_id
            AND report.kind = NEW.kind AND report.target_id = NEW.target_id
            AND NOT EXISTS (
                SELECT 1 FROM public.moderation_actions AS action WHERE action.report_id = report.id
            )
    ) THEN
        RAISE EXCEPTION 'You already have an open report for this target.' USING ERRCODE = 'PT409';
    END IF;

    IF (
        SELECT count(*) FROM public.moderation_reports
        WHERE reporter_id = NEW.reporter_id AND created_at >= now() - INTERVAL '1 hour'
    ) >= 10 THEN
        RAISE EXCEPTION 'Too many reports. Please try again later.' USING ERRCODE = 'PT429';
    END IF;

    RETURN NEW;
END;
$$;

REVOKE ALL ON FUNCTION public.check_moderation_report_submission() FROM PUBLIC, anon, authenticated;

DROP TRIGGER IF EXISTS check_moderation_report_submission ON public.moderation_reports;
CREATE TRIGGER check_moderation_report_submission BEFORE INSERT ON public.moderation_reports
    FOR EACH ROW EXECUTE FUNCTION public.check_moderation_report_submission();

COMMIT;
