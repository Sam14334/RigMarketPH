-- Apply after supabase_offer_listing_groups_migration.sql.
BEGIN;

DROP FUNCTION IF EXISTS public.offers_inbox(INT, INT, INT, INT, BOOLEAN);
DROP FUNCTION IF EXISTS public.offers_listing_groups(INT, INT);

CREATE OR REPLACE FUNCTION public.offers_inbox(
    p_actor_id INT, p_product_id INT, p_before_id INT, p_offer_id INT DEFAULT NULL,
    p_removed_only BOOLEAN DEFAULT FALSE, p_side TEXT DEFAULT NULL
)
RETURNS JSONB
LANGUAGE plpgsql STABLE SECURITY DEFINER SET search_path = ''
AS $$
DECLARE
    result JSONB;
BEGIN
    IF p_side IS NOT NULL AND p_side NOT IN ('received', 'sent') THEN
        RETURN jsonb_build_object('ok', false, 'code', 'invalid_input');
    END IF;
    IF NOT EXISTS (SELECT 1 FROM public.users WHERE id = p_actor_id AND account_status = 'Active') THEN
        RETURN jsonb_build_object('ok', false, 'code', 'account_restricted');
    END IF;

    WITH page AS (
        SELECT o.id, p.id AS product_id, o.listing_title, o.amount::TEXT, o.status,
               o.created_at, o.previous_offer_id IS NOT NULL AS is_counter,
               o.buyer_id = p_actor_id AS is_buyer, o.proposer_id = p_actor_id AS is_proposer,
               CASE WHEN o.buyer_id = p_actor_id THEN seller.name ELSE buyer.name END AS peer_name,
               o.status = 'Pending' AND o.proposer_id <> p_actor_id AS can_respond,
               coalesce(p.status = 'Available' AND buyer.account_status = 'Active'
                        AND seller.account_status = 'Active', false) AS can_negotiate
        FROM offers_private.offers AS o
        JOIN public.users AS buyer ON buyer.id = o.buyer_id
        JOIN public.users AS seller ON seller.id = o.seller_id
        LEFT JOIN public.products AS p ON p.id = o.product_id AND p.user_id = o.seller_id
            AND p.deletion_started_at IS NULL AND p.moderated_at IS NULL
        WHERE p_actor_id IN (o.buyer_id, o.seller_id)
            AND (p_side IS NULL
                OR (p_side = 'received' AND o.seller_id = p_actor_id)
                OR (p_side = 'sent' AND o.buyer_id = p_actor_id))
            AND (p_product_id IS NULL OR o.product_id = p_product_id)
            AND (p_before_id IS NULL OR o.id < p_before_id)
            AND (p_offer_id IS NULL OR o.id = p_offer_id)
            AND (p_removed_only IS NOT TRUE OR o.product_id IS NULL)
        ORDER BY o.id DESC
        LIMIT 21
    ), visible AS (
        SELECT * FROM page ORDER BY id DESC LIMIT 20
    )
    SELECT jsonb_build_object(
        'ok', true,
        'data', coalesce(jsonb_agg(to_jsonb(visible) ORDER BY visible.id DESC), '[]'::JSONB),
        'next_before_id', CASE WHEN (SELECT count(*) FROM page) > 20 THEN min(visible.id) END
    ) INTO result
    FROM visible;

    RETURN result;
END;
$$;

CREATE OR REPLACE FUNCTION public.offers_listing_groups(
    p_actor_id INT, p_before_id INT, p_side TEXT DEFAULT NULL
)
RETURNS JSONB
LANGUAGE plpgsql STABLE SECURITY DEFINER SET search_path = ''
AS $$
DECLARE
    result JSONB;
BEGIN
    IF p_side IS NOT NULL AND p_side NOT IN ('received', 'sent') THEN
        RETURN jsonb_build_object('ok', false, 'code', 'invalid_input');
    END IF;
    IF NOT EXISTS (SELECT 1 FROM public.users WHERE id = p_actor_id AND account_status = 'Active') THEN
        RETURN jsonb_build_object('ok', false, 'code', 'account_restricted');
    END IF;

    WITH grouped AS (
        SELECT o.product_id, max(o.id) AS latest_offer_id, count(*) AS offer_count
        FROM offers_private.offers AS o
        WHERE p_actor_id IN (o.buyer_id, o.seller_id)
            AND (p_side IS NULL
                OR (p_side = 'received' AND o.seller_id = p_actor_id)
                OR (p_side = 'sent' AND o.buyer_id = p_actor_id))
        GROUP BY o.product_id
    ), page AS (
        SELECT * FROM grouped
        WHERE p_before_id IS NULL OR latest_offer_id < p_before_id
        ORDER BY latest_offer_id DESC
        LIMIT 21
    ), visible AS (
        SELECT page.product_id AS listing_id, page.latest_offer_id, page.offer_count,
               CASE WHEN page.product_id IS NULL THEN 'Removed listings'
                    ELSE coalesce(p.title, latest.listing_title) END AS listing_title,
               p.image
        FROM page
        JOIN offers_private.offers AS latest ON latest.id = page.latest_offer_id
        LEFT JOIN public.products AS p ON p.id = page.product_id AND p.user_id = latest.seller_id
            AND p.deletion_started_at IS NULL AND p.moderated_at IS NULL
        ORDER BY page.latest_offer_id DESC
        LIMIT 20
    )
    SELECT jsonb_build_object(
        'ok', true,
        'data', coalesce(jsonb_agg(to_jsonb(visible) ORDER BY visible.latest_offer_id DESC), '[]'::JSONB),
        'next_before_id', CASE WHEN (SELECT count(*) FROM page) > 20 THEN min(visible.latest_offer_id) END
    ) INTO result
    FROM visible;

    RETURN result;
END;
$$;

REVOKE ALL ON FUNCTION public.offers_inbox(INT, INT, INT, INT, BOOLEAN, TEXT) FROM PUBLIC, anon, authenticated;
GRANT EXECUTE ON FUNCTION public.offers_inbox(INT, INT, INT, INT, BOOLEAN, TEXT) TO service_role;
REVOKE ALL ON FUNCTION public.offers_listing_groups(INT, INT, TEXT) FROM PUBLIC, anon, authenticated;
GRANT EXECUTE ON FUNCTION public.offers_listing_groups(INT, INT, TEXT) TO service_role;

NOTIFY pgrst, 'reload schema';
COMMIT;
