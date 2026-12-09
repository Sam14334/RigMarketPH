-- Apply after listing management and moderation. Keep offers_private off the Data API.
BEGIN;

CREATE SCHEMA IF NOT EXISTS offers_private;

CREATE TABLE IF NOT EXISTS offers_private.offers (
    id INT GENERATED ALWAYS AS IDENTITY PRIMARY KEY,
    product_id INT REFERENCES public.products(id) ON DELETE SET NULL,
    listing_title VARCHAR(255) NOT NULL,
    buyer_id INT NOT NULL REFERENCES public.users(id) ON DELETE CASCADE,
    seller_id INT NOT NULL REFERENCES public.users(id) ON DELETE CASCADE,
    proposer_id INT NOT NULL CHECK (proposer_id IN (buyer_id, seller_id)),
    previous_offer_id INT UNIQUE REFERENCES offers_private.offers(id),
    request_id UUID NOT NULL,
    amount NUMERIC(12, 2) NOT NULL CHECK (amount > 0),
    status TEXT NOT NULL DEFAULT 'Pending'
        CHECK (status IN ('Pending', 'Countered', 'Accepted', 'Declined', 'Withdrawn', 'Closed')),
    created_at TIMESTAMPTZ NOT NULL DEFAULT now(),
    CHECK (buyer_id <> seller_id),
    UNIQUE (proposer_id, request_id)
);

CREATE UNIQUE INDEX IF NOT EXISTS offers_one_pending_per_buyer
    ON offers_private.offers (product_id, buyer_id) WHERE status = 'Pending';
CREATE INDEX IF NOT EXISTS offers_listing_pending_idx
    ON offers_private.offers (product_id) WHERE status = 'Pending';
CREATE INDEX IF NOT EXISTS offers_buyer_inbox_idx ON offers_private.offers (buyer_id, id DESC);
CREATE INDEX IF NOT EXISTS offers_seller_inbox_idx ON offers_private.offers (seller_id, id DESC);

ALTER TABLE offers_private.offers ENABLE ROW LEVEL SECURITY;
REVOKE ALL ON SCHEMA offers_private FROM PUBLIC, anon, authenticated, service_role CASCADE;
REVOKE ALL ON ALL TABLES IN SCHEMA offers_private FROM PUBLIC, anon, authenticated, service_role CASCADE;
REVOKE ALL ON ALL SEQUENCES IN SCHEMA offers_private FROM PUBLIC, anon, authenticated, service_role CASCADE;

CREATE OR REPLACE FUNCTION offers_private.close_deleted_listing_offers()
RETURNS TRIGGER
LANGUAGE plpgsql SECURITY DEFINER SET search_path = ''
AS $$
BEGIN
    UPDATE offers_private.offers SET status = 'Closed'
    WHERE product_id = OLD.id AND status = 'Pending';
    RETURN OLD;
END;
$$;

REVOKE ALL ON FUNCTION offers_private.close_deleted_listing_offers() FROM PUBLIC, anon, authenticated, service_role;
DROP TRIGGER IF EXISTS close_deleted_listing_offers ON public.products;
CREATE TRIGGER close_deleted_listing_offers BEFORE DELETE ON public.products
    FOR EACH ROW EXECUTE FUNCTION offers_private.close_deleted_listing_offers();

CREATE OR REPLACE FUNCTION public.offers_inbox(p_actor_id INT, p_product_id INT, p_before_id INT)
RETURNS JSONB
LANGUAGE plpgsql STABLE SECURITY DEFINER SET search_path = ''
AS $$
DECLARE
    result JSONB;
BEGIN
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
            AND (p_product_id IS NULL OR o.product_id = p_product_id)
            AND (p_before_id IS NULL OR o.id < p_before_id)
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

CREATE OR REPLACE FUNCTION public.offer_write(
    p_actor_id INT, p_action TEXT, p_product_id INT, p_expected_seller_id INT,
    p_offer_id INT, p_amount TEXT, p_request_id UUID
)
RETURNS JSONB
LANGUAGE plpgsql SECURITY DEFINER SET search_path = ''
AS $$
DECLARE
    offer offers_private.offers%ROWTYPE;
    existing offers_private.offers%ROWTYPE;
    listing public.products%ROWTYPE;
    product_id INT;
    buyer_id INT;
    seller_id INT;
    amount NUMERIC(12, 2);
    next_status TEXT;
    result_id INT;
BEGIN
    IF p_action IS NULL OR p_action NOT IN ('create', 'counter', 'accept', 'decline', 'withdraw')
        OR (p_action = 'create' AND (p_product_id IS NULL OR p_expected_seller_id IS NULL OR p_offer_id IS NOT NULL))
        OR (p_action <> 'create' AND (p_offer_id IS NULL OR p_product_id IS NOT NULL OR p_expected_seller_id IS NOT NULL)) THEN
        RETURN jsonb_build_object('ok', false, 'code', 'invalid_input');
    END IF;

    IF NOT EXISTS (SELECT 1 FROM public.users WHERE id = p_actor_id AND account_status = 'Active') THEN
        RETURN jsonb_build_object('ok', false, 'code', 'account_restricted');
    END IF;

    IF p_action IN ('create', 'counter') THEN
        IF p_request_id IS NULL OR p_amount IS NULL OR p_amount !~ '^[0-9]{1,10}([.][0-9]{1,2})?$' THEN
            RETURN jsonb_build_object('ok', false, 'code', 'invalid_input');
        END IF;
        amount := p_amount::NUMERIC;
        IF amount <= 0 THEN
            RETURN jsonb_build_object('ok', false, 'code', 'invalid_input');
        END IF;

        -- A retry can race the original request, including one with a different target.
        PERFORM pg_advisory_xact_lock(p_actor_id, hashtext(p_request_id::TEXT));
        SELECT * INTO existing FROM offers_private.offers AS o
        WHERE o.proposer_id = p_actor_id AND o.request_id = p_request_id;
        IF FOUND THEN
            IF existing.amount = amount AND (
                (p_action = 'create' AND existing.previous_offer_id IS NULL
                    AND existing.product_id = p_product_id AND existing.seller_id = p_expected_seller_id)
                OR (p_action = 'counter' AND existing.previous_offer_id = p_offer_id)
            ) THEN
                RETURN jsonb_build_object('ok', true, 'id', existing.id);
            END IF;
            RETURN jsonb_build_object('ok', false, 'code', 'request_conflict');
        END IF;
    END IF;

    IF p_action = 'create' THEN
        product_id := p_product_id;
        buyer_id := p_actor_id;
        seller_id := p_expected_seller_id;
    ELSE
        SELECT * INTO offer FROM offers_private.offers AS o
        WHERE o.id = p_offer_id AND p_actor_id IN (o.buyer_id, o.seller_id);
        IF NOT FOUND THEN
            RETURN jsonb_build_object('ok', false, 'code', 'not_found');
        END IF;
        product_id := offer.product_id;
        buyer_id := offer.buyer_id;
        seller_id := offer.seller_id;
    END IF;

    -- Lock the listing before any offer row so acceptance and listing updates serialize.
    SELECT * INTO listing FROM public.products AS p WHERE p.id = product_id FOR UPDATE;

    IF p_action <> 'create' THEN
        SELECT * INTO offer FROM offers_private.offers AS o WHERE o.id = p_offer_id FOR UPDATE;
        IF NOT FOUND THEN
            RETURN jsonb_build_object('ok', false, 'code', 'not_found');
        END IF;
        IF (p_action = 'withdraw' AND p_actor_id <> buyer_id)
            OR (p_action <> 'withdraw' AND p_actor_id = offer.proposer_id) THEN
            RETURN jsonb_build_object('ok', false, 'code', 'wrong_turn');
        END IF;

        next_status := CASE p_action
            WHEN 'counter' THEN 'Countered'
            WHEN 'accept' THEN 'Accepted'
            WHEN 'decline' THEN 'Declined'
            WHEN 'withdraw' THEN 'Withdrawn'
        END;
        IF offer.status <> 'Pending' THEN
            IF p_action <> 'counter' AND offer.status = next_status THEN
                RETURN jsonb_build_object('ok', true, 'id', offer.id);
            END IF;
            RETURN jsonb_build_object('ok', false, 'code', 'offer_closed');
        END IF;
    END IF;

    IF p_action = 'create' AND (listing.user_id IS DISTINCT FROM seller_id OR buyer_id = seller_id) THEN
        RETURN jsonb_build_object('ok', false, 'code', 'not_found');
    END IF;

    IF p_action IN ('create', 'counter', 'accept') THEN
        IF listing.id IS NULL OR listing.user_id IS DISTINCT FROM seller_id OR listing.status <> 'Available'
            OR listing.moderated_at IS NOT NULL OR listing.deletion_started_at IS NOT NULL THEN
            RETURN jsonb_build_object('ok', false, 'code', 'listing_unavailable');
        END IF;
        IF (SELECT count(*) FROM (
            SELECT u.id FROM public.users AS u
            WHERE u.id IN (buyer_id, seller_id) AND u.account_status = 'Active'
            ORDER BY u.id FOR SHARE
        ) AS active_people) <> 2 THEN
            RETURN jsonb_build_object('ok', false, 'code', 'account_restricted');
        END IF;
    ELSE
        PERFORM 1 FROM public.users WHERE id = p_actor_id AND account_status = 'Active' FOR SHARE;
        IF NOT FOUND THEN
            RETURN jsonb_build_object('ok', false, 'code', 'account_restricted');
        END IF;
    END IF;

    IF p_action = 'create' AND EXISTS (
        SELECT 1 FROM offers_private.offers AS o
        WHERE o.product_id = listing.id AND o.buyer_id = p_actor_id AND o.status = 'Pending'
    ) THEN
        RETURN jsonb_build_object('ok', false, 'code', 'pending_offer');
    END IF;

    IF p_action <> 'create' THEN
        UPDATE offers_private.offers SET status = next_status WHERE id = p_offer_id;
        result_id := p_offer_id;
    END IF;

    IF p_action IN ('create', 'counter') THEN
        INSERT INTO offers_private.offers (
            product_id, listing_title, buyer_id, seller_id, proposer_id, previous_offer_id, request_id, amount
        ) VALUES (
            listing.id, listing.title, buyer_id, seller_id, p_actor_id, p_offer_id, p_request_id, amount
        ) RETURNING id INTO result_id;
    ELSIF p_action = 'accept' THEN
        UPDATE public.products SET status = 'Reserved' WHERE id = listing.id;
        UPDATE offers_private.offers AS o SET status = 'Closed'
        WHERE o.product_id = listing.id AND o.status = 'Pending';
    END IF;

    RETURN jsonb_build_object('ok', true, 'id', result_id);
END;
$$;

REVOKE ALL ON FUNCTION public.offers_inbox(INT, INT, INT) FROM PUBLIC, anon, authenticated;
REVOKE ALL ON FUNCTION public.offer_write(INT, TEXT, INT, INT, INT, TEXT, UUID) FROM PUBLIC, anon, authenticated;
GRANT EXECUTE ON FUNCTION public.offers_inbox(INT, INT, INT) TO service_role;
GRANT EXECUTE ON FUNCTION public.offer_write(INT, TEXT, INT, INT, INT, TEXT, UUID) TO service_role;

NOTIFY pgrst, 'reload schema';
COMMIT;
