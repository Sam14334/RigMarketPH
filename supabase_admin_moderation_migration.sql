BEGIN;

ALTER TABLE public.users
    ADD COLUMN IF NOT EXISTS account_status TEXT NOT NULL DEFAULT 'Active'
        CHECK (account_status IN ('Active', 'Suspended', 'Banned')),
    ADD COLUMN IF NOT EXISTS session_version INT NOT NULL DEFAULT 0;

ALTER TABLE public.products ADD COLUMN IF NOT EXISTS moderated_at TIMESTAMPTZ;

CREATE TABLE IF NOT EXISTS public.moderation_reports (
    id INT GENERATED ALWAYS AS IDENTITY PRIMARY KEY,
    reporter_id INT NOT NULL REFERENCES public.users(id),
    kind TEXT NOT NULL CHECK (kind IN ('listing_report', 'user_report')),
    target_id INT NOT NULL,
    target_label TEXT NOT NULL,
    reason TEXT NOT NULL CHECK (char_length(reason) BETWEEN 1 AND 1000),
    created_at TIMESTAMPTZ NOT NULL DEFAULT now()
);

CREATE TABLE IF NOT EXISTS public.moderation_actions (
    id INT GENERATED ALWAYS AS IDENTITY PRIMARY KEY,
    admin_id INT NOT NULL REFERENCES public.users(id),
    report_id INT UNIQUE REFERENCES public.moderation_reports(id),
    target_id INT NOT NULL,
    action TEXT NOT NULL CHECK (action IN (
        'dismiss', 'remove_listing', 'restore_listing', 'warn_user',
        'suspend_user', 'ban_user', 'restore_user'
    )),
    note TEXT NOT NULL CHECK (char_length(note) <= 1000),
    created_at TIMESTAMPTZ NOT NULL DEFAULT now()
);

CREATE INDEX IF NOT EXISTS moderation_user_actions_idx
    ON public.moderation_actions (target_id, id DESC)
    WHERE action IN ('warn_user', 'suspend_user', 'ban_user', 'restore_user');

ALTER TABLE public.moderation_reports ENABLE ROW LEVEL SECURITY;
ALTER TABLE public.moderation_actions ENABLE ROW LEVEL SECURITY;
REVOKE ALL ON TABLE public.moderation_reports, public.moderation_actions FROM PUBLIC, anon, authenticated;
GRANT SELECT, INSERT ON TABLE public.moderation_reports, public.moderation_actions TO service_role;
-- PostgreSQL requires an UPDATE privilege to lock an existing report row.
GRANT UPDATE (id) ON TABLE public.moderation_reports TO service_role;
GRANT USAGE ON SEQUENCE public.moderation_reports_id_seq, public.moderation_actions_id_seq TO service_role;
GRANT SELECT ON TABLE public.categories TO service_role;

DROP POLICY IF EXISTS "Public read products" ON public.products;
CREATE POLICY "Public read products" ON public.products FOR SELECT
    USING (deletion_started_at IS NULL AND moderated_at IS NULL);

DROP POLICY IF EXISTS "Public read listing_images" ON public.listing_images;
CREATE POLICY "Public read listing_images" ON public.listing_images FOR SELECT USING (
    EXISTS (
        SELECT 1 FROM public.products
        WHERE products.id = listing_images.product_id
            AND products.deletion_started_at IS NULL AND products.moderated_at IS NULL
    )
);

-- chat_send locks the listing before inserting a conversation. Check moderation
-- inside that transaction so a listing hidden during a request cannot start a new chat.
CREATE OR REPLACE FUNCTION chat_private.require_visible_listing()
RETURNS TRIGGER LANGUAGE plpgsql SET search_path = '' AS $$
BEGIN
    IF EXISTS (SELECT 1 FROM public.products WHERE id = NEW.product_id AND moderated_at IS NOT NULL) THEN
        RAISE EXCEPTION 'Listing not found.' USING ERRCODE = 'PT404';
    END IF;
    RETURN NEW;
END;
$$;

DROP TRIGGER IF EXISTS require_visible_listing ON chat_private.conversations;
CREATE TRIGGER require_visible_listing BEFORE INSERT ON chat_private.conversations
    FOR EACH ROW EXECUTE FUNCTION chat_private.require_visible_listing();

CREATE OR REPLACE FUNCTION chat_private.require_active_sender()
RETURNS TRIGGER LANGUAGE plpgsql SET search_path = '' AS $$
BEGIN
    PERFORM 1 FROM public.users WHERE id = NEW.sender_id AND account_status = 'Active' FOR SHARE;
    IF NOT FOUND THEN
        RAISE EXCEPTION 'The sender cannot send messages.' USING ERRCODE = 'PT423';
    END IF;
    RETURN NEW;
END;
$$;

DROP TRIGGER IF EXISTS require_active_sender ON chat_private.messages;
CREATE TRIGGER require_active_sender BEFORE INSERT ON chat_private.messages
    FOR EACH ROW EXECUTE FUNCTION chat_private.require_active_sender();

CREATE OR REPLACE FUNCTION public.submit_moderation_report(
    p_reporter INT, p_listing_id INT, p_kind TEXT, p_reason TEXT, p_conversation UUID
) RETURNS JSONB LANGUAGE plpgsql SECURITY DEFINER SET search_path = '' AS $$
DECLARE
    listing public.products%ROWTYPE;
    reported_id INT;
    reported_label TEXT;
    report_id INT;
BEGIN
    IF (p_listing_id IS NULL) = (p_conversation IS NULL)
        OR p_kind IS NULL OR p_kind NOT IN ('listing_report', 'user_report')
        OR (p_conversation IS NOT NULL AND p_kind <> 'user_report')
        OR p_reason IS NULL OR char_length(btrim(p_reason)) NOT BETWEEN 1 AND 1000 THEN
        RAISE EXCEPTION 'Invalid report.' USING ERRCODE = 'PT422';
    END IF;
    PERFORM 1 FROM public.users
    WHERE id = p_reporter AND account_status IN ('Active', 'Suspended') FOR SHARE;
    IF NOT FOUND THEN
        RAISE EXCEPTION 'Your account cannot file a report.' USING ERRCODE = 'PT403';
    END IF;
    IF p_conversation IS NOT NULL THEN
        SELECT peer.id, peer.name INTO reported_id, reported_label
        FROM chat_private.conversations AS c
        JOIN public.users AS peer ON peer.id = CASE WHEN c.buyer_id = p_reporter THEN c.seller_id ELSE c.buyer_id END
        WHERE c.id = p_conversation AND p_reporter IN (c.buyer_id, c.seller_id);
        IF NOT FOUND THEN
            RAISE EXCEPTION 'Conversation not found.' USING ERRCODE = 'PT404';
        END IF;
    ELSE
        SELECT * INTO listing FROM public.products
        WHERE id = p_listing_id AND moderated_at IS NULL AND deletion_started_at IS NULL FOR SHARE;
        IF NOT FOUND THEN
            RAISE EXCEPTION 'Listing not found.' USING ERRCODE = 'PT404';
        END IF;
        IF listing.user_id = p_reporter THEN
            RAISE EXCEPTION 'You cannot report your own listing or account.' USING ERRCODE = 'PT422';
        END IF;
        IF p_kind = 'listing_report' THEN
            reported_id := listing.id;
            reported_label := listing.title;
        ELSE
            SELECT id, name INTO reported_id, reported_label FROM public.users WHERE id = listing.user_id;
            IF NOT FOUND THEN
                RAISE EXCEPTION 'Seller account not found.' USING ERRCODE = 'PT404';
            END IF;
        END IF;
    END IF;

    INSERT INTO public.moderation_reports (reporter_id, kind, target_id, target_label, reason)
    VALUES (p_reporter, p_kind, reported_id, reported_label, btrim(p_reason))
    RETURNING id INTO report_id;
    RETURN jsonb_build_object('id', report_id);
END;
$$;

CREATE OR REPLACE FUNCTION public.apply_moderation_action(
    p_admin INT, p_action TEXT, p_target INT, p_report INT, p_note TEXT
) RETURNS JSONB LANGUAGE plpgsql SET search_path = '' AS $$
DECLARE
    report public.moderation_reports%ROWTYPE;
    target_id INT := p_target;
    target_status TEXT;
    target_role TEXT;
    action_id INT;
BEGIN
    PERFORM 1 FROM public.users AS u JOIN public.roles AS r ON r.id = u.role_id
    WHERE u.id = p_admin AND u.account_status = 'Active' AND r.name = 'admin' FOR SHARE OF u;
    IF NOT FOUND THEN
        RAISE EXCEPTION 'Administrator access is required.' USING ERRCODE = 'PT403';
    END IF;
    IF p_action IS NULL OR p_action NOT IN (
        'dismiss', 'remove_listing', 'restore_listing', 'warn_user',
        'suspend_user', 'ban_user', 'restore_user'
    ) OR char_length(coalesce(p_note, '')) > 1000 THEN
        RAISE EXCEPTION 'Invalid moderation action.' USING ERRCODE = 'PT422';
    END IF;

    IF p_report IS NOT NULL THEN
        SELECT * INTO report FROM public.moderation_reports WHERE id = p_report FOR UPDATE;
        IF NOT FOUND THEN
            RAISE EXCEPTION 'Report not found.' USING ERRCODE = 'PT404';
        END IF;
        IF EXISTS (SELECT 1 FROM public.moderation_actions AS a WHERE a.report_id = p_report) THEN
            RAISE EXCEPTION 'This report has already been closed.' USING ERRCODE = 'PT409';
        END IF;
        IF p_action <> 'dismiss' AND NOT (
            (report.kind = 'listing_report' AND p_action = 'remove_listing') OR
            (report.kind = 'user_report' AND p_action IN ('warn_user', 'suspend_user', 'ban_user'))
        ) THEN
            RAISE EXCEPTION 'This action does not apply to the report.' USING ERRCODE = 'PT422';
        END IF;
        target_id := report.target_id;
    ELSIF p_action = 'dismiss' OR target_id IS NULL THEN
        RAISE EXCEPTION 'Choose a moderation target.' USING ERRCODE = 'PT422';
    END IF;

    IF p_action IN ('remove_listing', 'restore_listing') THEN
        UPDATE public.products
        SET moderated_at = CASE WHEN p_action = 'remove_listing' THEN coalesce(moderated_at, now()) ELSE NULL END
        WHERE id = target_id AND deletion_started_at IS NULL
            AND (p_action = 'remove_listing' OR moderated_at IS NOT NULL);
        IF NOT FOUND THEN
            RAISE EXCEPTION 'The listing is no longer available for this action.' USING ERRCODE = 'PT409';
        END IF;
    ELSIF p_action <> 'dismiss' THEN
        SELECT u.account_status, r.name INTO target_status, target_role
        FROM public.users AS u JOIN public.roles AS r ON r.id = u.role_id
        WHERE u.id = target_id FOR UPDATE OF u;
        IF NOT FOUND THEN
            RAISE EXCEPTION 'Account not found.' USING ERRCODE = 'PT404';
        END IF;
        IF target_role = 'admin' THEN
            RAISE EXCEPTION 'Administrator accounts are protected.' USING ERRCODE = 'PT403';
        END IF;
        IF p_action = 'suspend_user' AND target_status = 'Banned' THEN
            RAISE EXCEPTION 'Restore the banned account before suspending it.' USING ERRCODE = 'PT409';
        END IF;
        IF p_action <> 'warn_user' THEN
            UPDATE public.users
            SET account_status = CASE p_action
                    WHEN 'suspend_user' THEN 'Suspended'
                    WHEN 'ban_user' THEN 'Banned'
                    ELSE 'Active'
                END,
                session_version = session_version + CASE
                    WHEN p_action = 'ban_user' AND target_status <> 'Banned' THEN 1 ELSE 0
                END
            WHERE id = target_id;
        END IF;
    END IF;

    INSERT INTO public.moderation_actions (admin_id, report_id, target_id, action, note)
    VALUES (p_admin, p_report, target_id, p_action, btrim(coalesce(p_note, '')))
    RETURNING id INTO action_id;
    RETURN jsonb_build_object('id', action_id);
END;
$$;

CREATE OR REPLACE FUNCTION public.admin_moderation_data(p_admin INT)
RETURNS JSONB LANGUAGE plpgsql STABLE SET search_path = '' AS $$
BEGIN
    IF NOT EXISTS (
        SELECT 1 FROM public.users AS u JOIN public.roles AS r ON r.id = u.role_id
        WHERE u.id = p_admin AND u.account_status = 'Active' AND r.name = 'admin'
    ) THEN
        RAISE EXCEPTION 'Administrator access is required.' USING ERRCODE = 'PT403';
    END IF;

    RETURN jsonb_build_object(
        'users', coalesce((
            SELECT jsonb_agg(jsonb_build_object(
                'id', u.id, 'name', u.name, 'email', u.email, 'role', r.name,
                'status', u.account_status, 'joined', u.created_at,
                'warnings', (
                    SELECT count(*) FROM public.moderation_actions AS a
                    WHERE a.target_id = u.id AND a.action = 'warn_user'
                ),
                'note', (
                    SELECT a.note FROM public.moderation_actions AS a
                    WHERE a.target_id = u.id AND a.action IN ('warn_user', 'suspend_user', 'ban_user', 'restore_user')
                    ORDER BY a.id DESC LIMIT 1
                )
            ) ORDER BY u.id DESC)
            FROM public.users AS u JOIN public.roles AS r ON r.id = u.role_id
        ), '[]'::jsonb),
        'listings', coalesce((
            SELECT jsonb_agg(jsonb_build_object(
                'id', p.id, 'userId', p.user_id, 'title', p.title, 'category', coalesce(c.name, 'Other'),
                'location', p.location, 'seller', p.seller_name, 'price', p.price, 'status', p.status,
                'image', p.image, 'hidden', p.moderated_at IS NOT NULL
            ) ORDER BY p.id DESC)
            FROM public.products AS p LEFT JOIN public.categories AS c ON c.id = p.category_id
            WHERE p.deletion_started_at IS NULL
        ), '[]'::jsonb),
        'reports', coalesce((
            SELECT jsonb_agg(jsonb_build_object(
                'id', r.id, 'kind', r.kind, 'targetId', r.target_id, 'targetLabel', r.target_label,
                'message', r.reason, 'date', r.created_at, 'reporter', reporter.name,
                'reporterEmail', reporter.email, 'decision', a.action, 'decisionNote', a.note,
                'decidedAt', a.created_at, 'decidedBy', admin.name
            ) ORDER BY r.id DESC)
            FROM public.moderation_reports AS r JOIN public.users AS reporter ON reporter.id = r.reporter_id
            LEFT JOIN public.moderation_actions AS a ON a.report_id = r.id
            LEFT JOIN public.users AS admin ON admin.id = a.admin_id
        ), '[]'::jsonb)
    );
END;
$$;

REVOKE ALL ON FUNCTION public.submit_moderation_report(INT, INT, TEXT, TEXT, UUID),
    public.apply_moderation_action(INT, TEXT, INT, INT, TEXT), public.admin_moderation_data(INT)
    FROM PUBLIC, anon, authenticated;
GRANT EXECUTE ON FUNCTION public.submit_moderation_report(INT, INT, TEXT, TEXT, UUID),
    public.apply_moderation_action(INT, TEXT, INT, INT, TEXT), public.admin_moderation_data(INT)
    TO service_role;

COMMIT;
