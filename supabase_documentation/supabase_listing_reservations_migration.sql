-- Apply after supabase_offer_sections_migration.sql.
BEGIN;

CREATE TABLE IF NOT EXISTS offers_private.listing_reservations (
    product_id INT PRIMARY KEY REFERENCES public.products(id) ON DELETE CASCADE,
    buyer_id INT NOT NULL REFERENCES public.users(id) ON DELETE CASCADE,
    revision UUID NOT NULL DEFAULT gen_random_uuid()
);
CREATE INDEX IF NOT EXISTS listing_reservations_buyer_idx ON offers_private.listing_reservations (buyer_id);
ALTER TABLE offers_private.listing_reservations ENABLE ROW LEVEL SECURITY;
REVOKE ALL ON TABLE offers_private.listing_reservations FROM PUBLIC, anon, authenticated, service_role;

CREATE OR REPLACE FUNCTION offers_private.clear_listing_reservation()
RETURNS TRIGGER
LANGUAGE plpgsql SECURITY DEFINER SET search_path = ''
AS $$
BEGIN
    DELETE FROM offers_private.listing_reservations WHERE product_id = NEW.id;
    RETURN NEW;
END;
$$;

DROP TRIGGER IF EXISTS clear_listing_reservation ON public.products;
CREATE TRIGGER clear_listing_reservation
    AFTER UPDATE OF status, user_id, deletion_started_at ON public.products
    FOR EACH ROW WHEN (
        NEW.status <> 'Reserved' OR NEW.user_id IS DISTINCT FROM OLD.user_id OR NEW.deletion_started_at IS NOT NULL
    )
    EXECUTE FUNCTION offers_private.clear_listing_reservation();

CREATE OR REPLACE FUNCTION offers_private.assign_accepted_offer_reservation()
RETURNS TRIGGER
LANGUAGE plpgsql SECURITY DEFINER SET search_path = ''
AS $$
BEGIN
    -- offer_write already holds the listing lock and sets Reserved in this transaction.
    INSERT INTO offers_private.listing_reservations (product_id, buyer_id)
    VALUES (NEW.product_id, NEW.buyer_id)
    ON CONFLICT (product_id) DO UPDATE
    SET buyer_id = EXCLUDED.buyer_id, revision = EXCLUDED.revision;
    RETURN NEW;
END;
$$;

DROP TRIGGER IF EXISTS assign_accepted_offer_reservation ON offers_private.offers;
CREATE TRIGGER assign_accepted_offer_reservation AFTER UPDATE OF status ON offers_private.offers
    FOR EACH ROW WHEN (OLD.status = 'Pending' AND NEW.status = 'Accepted')
    EXECUTE FUNCTION offers_private.assign_accepted_offer_reservation();

REVOKE ALL ON FUNCTION offers_private.clear_listing_reservation() FROM PUBLIC, anon, authenticated, service_role;
REVOKE ALL ON FUNCTION offers_private.assign_accepted_offer_reservation() FROM PUBLIC, anon, authenticated, service_role;

CREATE OR REPLACE FUNCTION public.listing_reservation_context(p_actor_id INT, p_product_id INT)
RETURNS JSONB
LANGUAGE plpgsql STABLE SECURITY DEFINER SET search_path = ''
AS $$
DECLARE
    result JSONB;
BEGIN
    SELECT jsonb_build_object(
        'status', p.status,
        'can_manage', coalesce(p.user_id = p_actor_id AND p.status IN ('Available', 'Reserved'), false),
        'buyer_name', CASE WHEN p.user_id = p_actor_id THEN buyer.name END,
        'reserved_for_you', coalesce(r.buyer_id = p_actor_id, false),
        'revision', CASE WHEN p.user_id = p_actor_id THEN r.revision END
    )
    INTO result
    FROM public.products p
    JOIN public.users viewer ON viewer.id = p_actor_id AND viewer.account_status = 'Active'
    LEFT JOIN offers_private.listing_reservations r ON r.product_id = p.id AND p.status = 'Reserved'
    LEFT JOIN public.users buyer ON buyer.id = r.buyer_id AND p.user_id = p_actor_id
    WHERE p.id = p_product_id AND p.deletion_started_at IS NULL AND p.moderated_at IS NULL;

    IF NOT FOUND THEN
        RETURN jsonb_build_object('ok', false, 'code', 'not_found');
    END IF;
    RETURN jsonb_build_object('ok', true, 'data', result);
END;
$$;

CREATE OR REPLACE FUNCTION public.listing_reservation_candidates(
    p_actor_id INT, p_product_id INT, p_snapshot_id INT DEFAULT NULL, p_before_id INT DEFAULT NULL
)
RETURNS JSONB
LANGUAGE plpgsql STABLE SECURITY DEFINER SET search_path = ''
AS $$
DECLARE
    result JSONB;
BEGIN
    IF p_snapshot_id <= 0 OR p_before_id <= 0 OR
        (p_before_id IS NOT NULL AND (p_snapshot_id IS NULL OR p_before_id > p_snapshot_id)) THEN
        RETURN jsonb_build_object('ok', false, 'code', 'invalid_input');
    END IF;

    IF NOT EXISTS (
        SELECT 1 FROM public.products p
        JOIN public.users seller ON seller.id = p.user_id AND seller.account_status = 'Active'
        WHERE p.id = p_product_id AND p.user_id = p_actor_id AND p.status IN ('Available', 'Reserved')
            AND p.deletion_started_at IS NULL AND p.moderated_at IS NULL
    ) THEN
        RETURN jsonb_build_object('ok', false, 'code', 'not_found');
    END IF;

    WITH chats AS (
        SELECT c.id AS conversation_id, buyer.name AS buyer_name, latest.id AS latest_id
        FROM chat_private.conversations c
        JOIN public.users buyer ON buyer.id = c.buyer_id AND buyer.account_status = 'Active'
        CROSS JOIN LATERAL (
            SELECT m.id FROM chat_private.messages m
            WHERE m.conversation_id = c.id AND (p_snapshot_id IS NULL OR m.id <= p_snapshot_id)
            ORDER BY m.id DESC LIMIT 1
        ) latest
        WHERE c.product_id = p_product_id AND c.seller_id = p_actor_id
    ), page AS (
        SELECT * FROM chats
        WHERE p_before_id IS NULL OR latest_id < p_before_id
        ORDER BY latest_id DESC LIMIT 6
    ), visible AS (
        SELECT * FROM page ORDER BY latest_id DESC LIMIT 5
    )
    SELECT jsonb_build_object(
        'items', coalesce(jsonb_agg(jsonb_build_object('conversation_id', conversation_id, 'buyer_name', buyer_name)
            ORDER BY latest_id DESC), '[]'::jsonb),
        'snapshot_id', coalesce(p_snapshot_id, max(latest_id)),
        'next_before_id', CASE WHEN (SELECT count(*) FROM page) > 5 THEN min(latest_id) END
    ) INTO result FROM visible;

    RETURN jsonb_build_object('ok', true, 'data', result);
END;
$$;

CREATE OR REPLACE FUNCTION public.reserve_listing(
    p_actor_id INT, p_product_id INT, p_conversation_id UUID, p_expected_status TEXT, p_expected_revision UUID
)
RETURNS JSONB
LANGUAGE plpgsql SECURITY DEFINER SET search_path = ''
AS $$
DECLARE
    listing public.products%ROWTYPE;
    current_revision UUID;
    selected_buyer INT;
BEGIN
    IF p_expected_status IS NULL OR p_expected_status NOT IN ('Available', 'Reserved') THEN
        RETURN jsonb_build_object('ok', false, 'code', 'invalid_input');
    END IF;

    SELECT * INTO listing FROM public.products WHERE id = p_product_id FOR UPDATE;
    IF NOT FOUND OR listing.user_id IS NULL OR listing.user_id IS DISTINCT FROM p_actor_id
        OR listing.moderated_at IS NOT NULL OR listing.deletion_started_at IS NOT NULL THEN
        RETURN jsonb_build_object('ok', false, 'code', 'not_found');
    END IF;

    PERFORM 1 FROM public.users WHERE id = p_actor_id AND account_status = 'Active' FOR SHARE;
    IF NOT FOUND THEN
        RETURN jsonb_build_object('ok', false, 'code', 'not_found');
    END IF;

    SELECT r.revision INTO current_revision FROM offers_private.listing_reservations r
    WHERE r.product_id = p_product_id;
    IF listing.status IS DISTINCT FROM p_expected_status OR current_revision IS DISTINCT FROM p_expected_revision THEN
        RETURN jsonb_build_object('ok', false, 'code', 'reservation_changed');
    END IF;

    IF p_conversation_id IS NOT NULL THEN
        SELECT c.buyer_id INTO selected_buyer FROM chat_private.conversations c
        JOIN public.users buyer ON buyer.id = c.buyer_id AND buyer.account_status = 'Active'
        WHERE c.id = p_conversation_id AND c.product_id = p_product_id AND c.seller_id = p_actor_id
            AND EXISTS (SELECT 1 FROM chat_private.messages m WHERE m.conversation_id = c.id)
        FOR SHARE OF buyer FOR KEY SHARE OF c;
        IF NOT FOUND THEN
            RETURN jsonb_build_object('ok', false, 'code', 'invalid_buyer');
        END IF;
    ELSIF current_revision IS NOT NULL THEN
        RETURN jsonb_build_object('ok', false, 'code', 'invalid_buyer');
    END IF;

    IF listing.status <> 'Reserved' THEN
        UPDATE public.products SET status = 'Reserved' WHERE id = p_product_id;
    END IF;
    IF selected_buyer IS NOT NULL THEN
        INSERT INTO offers_private.listing_reservations AS r (product_id, buyer_id)
        VALUES (p_product_id, selected_buyer)
        ON CONFLICT (product_id) DO UPDATE
        SET buyer_id = EXCLUDED.buyer_id, revision = EXCLUDED.revision
        WHERE r.buyer_id IS DISTINCT FROM EXCLUDED.buyer_id;
    END IF;

    RETURN public.listing_reservation_context(p_actor_id, p_product_id);
END;
$$;

REVOKE ALL ON FUNCTION public.listing_reservation_context(INT, INT),
    public.listing_reservation_candidates(INT, INT, INT, INT),
    public.reserve_listing(INT, INT, UUID, TEXT, UUID)
    FROM PUBLIC, anon, authenticated;
GRANT EXECUTE ON FUNCTION public.listing_reservation_context(INT, INT),
    public.listing_reservation_candidates(INT, INT, INT, INT),
    public.reserve_listing(INT, INT, UUID, TEXT, UUID)
    TO service_role;

NOTIFY pgrst, 'reload schema';
COMMIT;
