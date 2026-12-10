-- Profile photos use the existing public website-images bucket.
BEGIN;

ALTER TABLE public.users ADD COLUMN IF NOT EXISTS profile_photo_path TEXT;

-- Attach photos to identities already authorized by these RPCs.
CREATE OR REPLACE FUNCTION public.chat_listing_context(p_actor_id INT, p_product_id INT)
RETURNS JSONB
LANGUAGE plpgsql
STABLE
SECURITY DEFINER
SET search_path = ''
AS $$
DECLARE
    listing_context JSONB;
BEGIN
    IF p_actor_id IS NULL OR p_actor_id <= 0 OR p_product_id IS NULL OR p_product_id <= 0 THEN
        RETURN jsonb_build_object('ok', false, 'code', 'invalid_input');
    END IF;

    SELECT jsonb_build_object(
        'product_id', p.id,
        'listing_title', p.title,
        'peer_name', seller.name,
        'avatar_user_id', seller.id,
        'avatar_photo_path', seller.profile_photo_path,
        'expected_seller_id', seller.id,
        'conversation_id', c.id
    ) INTO listing_context
    FROM public.products AS p
    JOIN public.users AS seller ON seller.id = p.user_id
    LEFT JOIN chat_private.conversations AS c
        ON c.product_id = p.id AND c.buyer_id = p_actor_id AND c.seller_id = p.user_id
    WHERE p.id = p_product_id
        AND p.deletion_started_at IS NULL
        AND p.user_id <> p_actor_id
        AND EXISTS (SELECT FROM public.users AS actor WHERE actor.id = p_actor_id);

    IF NOT FOUND THEN
        RETURN jsonb_build_object('ok', false, 'code', 'not_found');
    END IF;
    RETURN jsonb_build_object('ok', true, 'data', listing_context);
END;
$$;

CREATE OR REPLACE FUNCTION public.chat_inbox(p_actor_id INT, p_before_id INT)
RETURNS JSONB
LANGUAGE plpgsql
STABLE
SECURITY DEFINER
SET search_path = ''
AS $$
DECLARE
    items JSONB;
    next_before_id INT;
BEGIN
    IF p_actor_id IS NULL OR p_actor_id <= 0 OR p_before_id <= 0 THEN
        RETURN jsonb_build_object('ok', false, 'code', 'invalid_input');
    END IF;

    SELECT COALESCE(jsonb_agg(to_jsonb(inbox_item) ORDER BY inbox_item.last_message_id DESC), '[]'::JSONB)
    INTO items
    FROM (
        SELECT c.id AS conversation_id,
            p.id AS product_id,
            COALESCE(p.title, c.listing_title) AS listing_title,
            peer.name AS peer_name,
            peer.id AS avatar_user_id,
            peer.profile_photo_path AS avatar_photo_path,
            latest.id AS last_message_id,
            latest.created_at AS last_message_at
        FROM chat_private.conversations AS c
        JOIN public.users AS peer ON peer.id = CASE WHEN c.buyer_id = p_actor_id THEN c.seller_id ELSE c.buyer_id END
        LEFT JOIN public.products AS p
            ON p.id = c.product_id AND p.deletion_started_at IS NULL AND p.user_id IS NOT NULL
        JOIN LATERAL (
            SELECT m.id, m.created_at
            FROM chat_private.messages AS m
            WHERE m.conversation_id = c.id
            ORDER BY m.id DESC
            LIMIT 1
        ) AS latest ON true
        WHERE p_actor_id IN (c.buyer_id, c.seller_id)
            AND (p_before_id IS NULL OR latest.id < p_before_id)
        ORDER BY latest.id DESC
        LIMIT 21
    ) AS inbox_item;

    IF jsonb_array_length(items) > 20 THEN
        next_before_id := (items #>> '{19,last_message_id}')::INT;
        items := items - 20;
    END IF;
    RETURN jsonb_build_object('ok', true, 'data', jsonb_build_object(
        'items', items,
        'next_before_id', next_before_id
    ));
END;
$$;

CREATE OR REPLACE FUNCTION public.chat_thread(p_actor_id INT, p_conversation_id UUID, p_before_id INT, p_after_id INT)
RETURNS JSONB
LANGUAGE plpgsql
STABLE
SECURITY DEFINER
SET search_path = ''
AS $$
DECLARE
    conversation JSONB;
    messages JSONB;
    has_more BOOLEAN;
BEGIN
    IF p_actor_id IS NULL OR p_actor_id <= 0 OR p_conversation_id IS NULL
        OR (p_before_id IS NOT NULL AND p_after_id IS NOT NULL)
        OR p_before_id <= 0 OR p_after_id <= 0 THEN
        RETURN jsonb_build_object('ok', false, 'code', 'invalid_input');
    END IF;

    SELECT jsonb_build_object(
        'conversation_id', c.id,
        'product_id', p.id,
        'listing_title', COALESCE(p.title, c.listing_title),
        'peer_name', peer.name,
        'avatar_user_id', peer.id,
        'avatar_photo_path', peer.profile_photo_path
    ) INTO conversation
    FROM chat_private.conversations AS c
    JOIN public.users AS peer ON peer.id = CASE WHEN c.buyer_id = p_actor_id THEN c.seller_id ELSE c.buyer_id END
    LEFT JOIN public.products AS p
        ON p.id = c.product_id AND p.deletion_started_at IS NULL AND p.user_id IS NOT NULL
    WHERE c.id = p_conversation_id AND p_actor_id IN (c.buyer_id, c.seller_id);

    IF NOT FOUND THEN
        RETURN jsonb_build_object('ok', false, 'code', 'not_found');
    END IF;

    SELECT COALESCE(jsonb_agg(jsonb_build_object(
        'id', page.id,
        'body', page.body,
        'offer_id', page.offer_id,
        'is_mine', page.sender_id = p_actor_id,
        'created_at', page.created_at
    ) ORDER BY page.id), '[]'::JSONB) INTO messages
    FROM (
        (SELECT m.id, m.body, m.sender_id, m.created_at, m.offer_id
        FROM chat_private.messages AS m
        WHERE m.conversation_id = p_conversation_id AND p_after_id IS NULL
            AND (p_before_id IS NULL OR m.id < p_before_id)
        ORDER BY m.id DESC
        LIMIT 51)
        UNION ALL
        (SELECT m.id, m.body, m.sender_id, m.created_at, m.offer_id
        FROM chat_private.messages AS m
        WHERE m.conversation_id = p_conversation_id AND m.id > p_after_id
        ORDER BY m.id
        LIMIT 51)
    ) AS page;

    -- The extra row is first for history pages and last for polling pages.
    has_more := jsonb_array_length(messages) > 50;
    IF has_more THEN
        messages := messages - (CASE WHEN p_after_id IS NULL THEN 0 ELSE 50 END);
    END IF;
    RETURN jsonb_build_object('ok', true, 'data', jsonb_build_object(
        'conversation', conversation,
        'messages', messages,
        'has_more', has_more
    ));
END;
$$;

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
               CASE WHEN o.buyer_id = p_actor_id THEN seller.id ELSE buyer.id END AS avatar_user_id,
               CASE WHEN o.buyer_id = p_actor_id THEN seller.profile_photo_path ELSE buyer.profile_photo_path END AS avatar_photo_path,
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
        SELECT c.id AS conversation_id, buyer.name AS buyer_name, buyer.id AS avatar_user_id,
            buyer.profile_photo_path AS avatar_photo_path, latest.id AS latest_id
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
        'items', coalesce(jsonb_agg(jsonb_build_object(
            'conversation_id', conversation_id, 'buyer_name', buyer_name,
            'avatar_user_id', avatar_user_id, 'avatar_photo_path', avatar_photo_path)
            ORDER BY latest_id DESC), '[]'::jsonb),
        'snapshot_id', coalesce(p_snapshot_id, max(latest_id)),
        'next_before_id', CASE WHEN (SELECT count(*) FROM page) > 5 THEN min(latest_id) END
    ) INTO result FROM visible;

    RETURN jsonb_build_object('ok', true, 'data', result);
END;
$$;

REVOKE ALL ON FUNCTION public.chat_listing_context(INT, INT),
    public.chat_inbox(INT, INT),
    public.chat_thread(INT, UUID, INT, INT),
    public.offers_inbox(INT, INT, INT, INT, BOOLEAN, TEXT),
    public.listing_reservation_candidates(INT, INT, INT, INT)
    FROM PUBLIC, anon, authenticated;
GRANT EXECUTE ON FUNCTION public.chat_listing_context(INT, INT),
    public.chat_inbox(INT, INT),
    public.chat_thread(INT, UUID, INT, INT),
    public.offers_inbox(INT, INT, INT, INT, BOOLEAN, TEXT),
    public.listing_reservation_candidates(INT, INT, INT, INT)
    TO service_role;

NOTIFY pgrst, 'reload schema';
COMMIT;
