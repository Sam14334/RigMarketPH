BEGIN;

CREATE OR REPLACE FUNCTION public.admin_moderation_page(
    p_admin INT, p_tab TEXT, p_page INT, p_status TEXT, p_search TEXT,
    p_user_id INT, p_include_summary BOOLEAN
)
RETURNS JSONB LANGUAGE plpgsql STABLE SET search_path = '' AS $$
DECLARE
    page_offset BIGINT;
    search_text TEXT := lower(coalesce(p_search, ''));
    result JSONB;
BEGIN
    IF NOT EXISTS (
        SELECT 1 FROM public.users AS u JOIN public.roles AS r ON r.id = u.role_id
        WHERE u.id = p_admin AND u.account_status = 'Active' AND r.name = 'admin'
    ) THEN
        RAISE EXCEPTION 'Administrator access is required.' USING ERRCODE = 'PT403';
    END IF;

    IF p_page IS NULL OR p_page < 1 OR p_tab IS NULL OR p_tab NOT IN ('reports', 'users', 'listings')
        OR (p_user_id IS NOT NULL AND (p_tab <> 'listings' OR p_user_id < 1)) THEN
        RAISE EXCEPTION 'Invalid moderation page.' USING ERRCODE = 'PT422';
    END IF;
    page_offset := (p_page::BIGINT - 1) * 20;

    CASE p_tab
        WHEN 'reports' THEN
            WITH matching AS NOT MATERIALIZED (
                SELECT r.id, r.kind, r.target_id, r.target_label, r.reason, r.created_at,
                    reporter.name AS reporter, reporter.email AS reporter_email,
                    a.action, a.note, a.created_at AS decided_at, admin.name AS decided_by
                FROM public.moderation_reports AS r
                JOIN public.users AS reporter ON reporter.id = r.reporter_id
                LEFT JOIN public.moderation_actions AS a ON a.report_id = r.id
                LEFT JOIN public.users AS admin ON admin.id = a.admin_id
                WHERE (p_status = 'All' OR p_status = CASE
                    WHEN a.id IS NULL THEN 'Open' WHEN a.action = 'dismiss' THEN 'Dismissed' ELSE 'Resolved'
                END)
                AND (search_text = '' OR strpos(r.id::TEXT, search_text) > 0 OR strpos(lower(r.target_label), search_text) > 0
                    OR strpos(lower(reporter.name), search_text) > 0 OR strpos(lower(r.reason), search_text) > 0)
            ), page AS (
                SELECT * FROM matching ORDER BY id DESC LIMIT 20 OFFSET page_offset
            )
            SELECT jsonb_build_object(
                'total', (SELECT count(*) FROM matching),
                'items', coalesce(jsonb_agg(jsonb_build_object(
                    'id', r.id, 'targetLabel', r.target_label, 'kind', r.kind,
                    'message', r.reason, 'date', r.created_at, 'reporter', r.reporter,
                    'reporterEmail', r.reporter_email, 'decision', r.action, 'decisionNote', r.note,
                    'decidedAt', r.decided_at, 'decidedBy', r.decided_by,
                    'targetListing', CASE WHEN p.id IS NOT NULL THEN jsonb_build_object(
                        'id', p.id, 'title', p.title, 'seller', coalesce(nullif(p.seller_name, ''), 'Unknown seller'),
                        'price', p.price, 'image', p.image
                    ) END,
                    'targetUser', CASE WHEN u.id IS NOT NULL THEN jsonb_build_object(
                        'id', u.id, 'name', u.name, 'email', u.email, 'status', u.account_status, 'role', role.name,
                        'avatar_user_id', u.id, 'avatar_photo_path', u.profile_photo_path
                    ) END
                ) ORDER BY r.id DESC), '[]'::JSONB)
            ) INTO result
            FROM page AS r
            LEFT JOIN public.products AS p ON r.kind = 'listing_report' AND p.id = r.target_id
                AND p.deletion_started_at IS NULL
            LEFT JOIN public.users AS u ON r.kind = 'user_report' AND u.id = r.target_id
            LEFT JOIN public.roles AS role ON role.id = u.role_id;

        WHEN 'users' THEN
            WITH matching AS NOT MATERIALIZED (
                SELECT u.id, u.name, u.email, u.account_status, u.created_at, u.profile_photo_path,
                    r.name AS role, (r.name = 'admin') AS is_admin
                FROM public.users AS u JOIN public.roles AS r ON r.id = u.role_id
                WHERE (p_status = 'All' OR p_status = u.account_status)
                    AND (search_text = '' OR strpos(lower(u.name), search_text) > 0 OR strpos(lower(u.email), search_text) > 0)
            ), page AS (
                SELECT * FROM matching ORDER BY is_admin DESC, id DESC LIMIT 20 OFFSET page_offset
            )
            SELECT jsonb_build_object(
                'total', (SELECT count(*) FROM matching),
                'adminCount', (SELECT count(*) FROM matching WHERE is_admin),
                'items', coalesce(jsonb_agg(jsonb_build_object(
                    'id', u.id, 'name', u.name, 'email', u.email, 'status', u.account_status,
                    'joined', u.created_at, 'role', u.role,
                    'avatar_user_id', u.id, 'avatar_photo_path', u.profile_photo_path,
                    'listingCount', (SELECT count(*) FROM public.products AS p
                        WHERE p.user_id = u.id AND p.deletion_started_at IS NULL),
                    'warnings', (SELECT count(*) FROM public.moderation_actions AS a
                        WHERE a.target_id = u.id AND a.action = 'warn_user'),
                    'note', (SELECT a.note FROM public.moderation_actions AS a
                        WHERE a.target_id = u.id AND a.action IN ('warn_user', 'suspend_user', 'ban_user', 'restore_user')
                        ORDER BY a.id DESC LIMIT 1)
                ) ORDER BY u.is_admin DESC, u.id DESC), '[]'::JSONB)
            ) INTO result FROM page AS u;

        WHEN 'listings' THEN
            WITH matching AS NOT MATERIALIZED (
                SELECT p.id, p.title, p.location, coalesce(nullif(p.seller_name, ''), 'Unknown seller') AS seller,
                    p.price, p.image, p.moderated_at IS NOT NULL AS hidden,
                    coalesce(c.name, 'Other') AS category,
                    CASE WHEN p.moderated_at IS NOT NULL THEN 'Hidden' ELSE p.status END AS status
                FROM public.products AS p LEFT JOIN public.categories AS c ON c.id = p.category_id
                WHERE p.deletion_started_at IS NULL AND (p_user_id IS NULL OR p.user_id = p_user_id)
            ), filtered AS NOT MATERIALIZED (
                SELECT * FROM matching
                WHERE (p_status = 'All' OR p_status = status)
                    AND (search_text = '' OR strpos(lower(title), search_text) > 0 OR strpos(lower(seller), search_text) > 0
                        OR strpos(lower(location), search_text) > 0 OR strpos(lower(category), search_text) > 0)
            ), page AS (
                SELECT * FROM filtered ORDER BY id DESC LIMIT 20 OFFSET page_offset
            )
            SELECT jsonb_build_object(
                'total', (SELECT count(*) FROM filtered),
                'items', coalesce(jsonb_agg(to_jsonb(p) ORDER BY p.id DESC), '[]'::JSONB)
            ) INTO result FROM page AS p;
    END CASE;

    IF p_include_summary THEN
        result := result || jsonb_build_object('summary', jsonb_build_object(
            'users', (SELECT count(*) FROM public.users),
            'listings', (SELECT count(*) FROM public.products WHERE deletion_started_at IS NULL),
            'activeListings', (SELECT count(*) FROM public.products WHERE deletion_started_at IS NULL
                AND moderated_at IS NULL AND status IN ('Available', 'Reserved')),
            'openReports', (SELECT count(*) FROM public.moderation_reports AS r
                WHERE NOT EXISTS (SELECT 1 FROM public.moderation_actions AS a WHERE a.report_id = r.id))
        ));
    END IF;

    RETURN result;
END;
$$;

REVOKE ALL ON FUNCTION public.admin_moderation_page(INT, TEXT, INT, TEXT, TEXT, INT, BOOLEAN)
    FROM PUBLIC, anon, authenticated;
GRANT EXECUTE ON FUNCTION public.admin_moderation_page(INT, TEXT, INT, TEXT, TEXT, INT, BOOLEAN)
    TO service_role;

NOTIFY pgrst, 'reload schema';

COMMIT;
