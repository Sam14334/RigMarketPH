-- Apply to an existing database to archive legacy messages and install private chat.
-- Keep chat_private outside the Data API exposed schemas.

BEGIN;

CREATE SCHEMA IF NOT EXISTS chat_private;

DO $$
DECLARE
    archive REGCLASS;
    legacy_sequence REGCLASS;
    constraint_name NAME;
    policy_name NAME;
BEGIN
    IF to_regclass('public.messages') IS NOT NULL THEN
        IF to_regclass('chat_private.legacy_messages') IS NOT NULL THEN
            RAISE EXCEPTION 'Both public.messages and chat_private.legacy_messages exist';
        END IF;

        ALTER TABLE public.messages RENAME TO legacy_messages;
        legacy_sequence := pg_get_serial_sequence('public.legacy_messages', 'id')::REGCLASS;
        IF legacy_sequence IS NOT NULL THEN
            EXECUTE format('ALTER SEQUENCE %s RENAME TO legacy_messages_id_seq', legacy_sequence);
        END IF;
        ALTER TABLE public.legacy_messages SET SCHEMA chat_private;
    END IF;

    archive := to_regclass('chat_private.legacy_messages');
    IF archive IS NOT NULL THEN
        ALTER TABLE chat_private.legacy_messages ENABLE ROW LEVEL SECURITY;
        FOR policy_name IN
            SELECT polname FROM pg_policy WHERE polrelid = archive
        LOOP
            EXECUTE format('DROP POLICY %I ON chat_private.legacy_messages', policy_name);
        END LOOP;

        -- Preserve historical product IDs even after the product is deleted.
        FOR constraint_name IN
            SELECT fk.conname
            FROM pg_constraint AS fk
            JOIN pg_attribute AS column_info
                ON column_info.attrelid = fk.conrelid
                AND column_info.attname = 'product_id'
                AND fk.conkey = ARRAY[column_info.attnum]
            WHERE fk.conrelid = archive
                AND fk.contype = 'f'
                AND fk.confrelid = 'public.products'::REGCLASS
        LOOP
            EXECUTE format('ALTER TABLE chat_private.legacy_messages DROP CONSTRAINT %I', constraint_name);
        END LOOP;
    END IF;
END;
$$;

CREATE TABLE IF NOT EXISTS chat_private.conversations (
    id UUID PRIMARY KEY DEFAULT gen_random_uuid(),
    product_id INT REFERENCES public.products(id) ON DELETE SET NULL,
    listing_title VARCHAR(255) NOT NULL,
    buyer_id INT NOT NULL REFERENCES public.users(id) ON DELETE CASCADE,
    seller_id INT NOT NULL REFERENCES public.users(id) ON DELETE CASCADE,
    created_at TIMESTAMPTZ NOT NULL DEFAULT NOW(),
    CHECK (buyer_id <> seller_id),
    UNIQUE (product_id, buyer_id, seller_id)
);

CREATE TABLE IF NOT EXISTS chat_private.messages (
    id INT GENERATED ALWAYS AS IDENTITY CONSTRAINT chat_messages_pkey PRIMARY KEY,
    conversation_id UUID NOT NULL REFERENCES chat_private.conversations(id) ON DELETE CASCADE,
    sender_id INT NOT NULL REFERENCES public.users(id) ON DELETE CASCADE,
    receiver_id INT NOT NULL REFERENCES public.users(id) ON DELETE CASCADE,
    client_message_id UUID NOT NULL,
    body TEXT NOT NULL,
    created_at TIMESTAMPTZ NOT NULL DEFAULT NOW(),
    CHECK (sender_id <> receiver_id),
    UNIQUE (sender_id, client_message_id)
);

-- Apply the same Unicode White_Space rule to fresh and previously installed tables.
ALTER TABLE chat_private.messages DROP CONSTRAINT IF EXISTS messages_body_check;
ALTER TABLE chat_private.messages ADD CONSTRAINT messages_body_check CHECK (
    char_length(body) <= 2000 AND btrim(body,
        U&'\0009\000A\000B\000C\000D\0020\0085\00A0\1680\2000\2001\2002\2003\2004\2005\2006\2007\2008\2009\200A\2028\2029\202F\205F\3000') <> ''
);

CREATE INDEX IF NOT EXISTS chat_conversations_buyer_idx ON chat_private.conversations (buyer_id);
CREATE INDEX IF NOT EXISTS chat_conversations_seller_idx ON chat_private.conversations (seller_id);
CREATE INDEX IF NOT EXISTS chat_messages_conversation_idx ON chat_private.messages (conversation_id, id);

ALTER TABLE chat_private.conversations ENABLE ROW LEVEL SECURITY;
ALTER TABLE chat_private.messages ENABLE ROW LEVEL SECURITY;

REVOKE ALL ON SCHEMA chat_private FROM PUBLIC, anon, authenticated, service_role CASCADE;
REVOKE ALL ON ALL TABLES IN SCHEMA chat_private FROM PUBLIC, anon, authenticated, service_role CASCADE;
REVOKE ALL ON ALL SEQUENCES IN SCHEMA chat_private FROM PUBLIC, anon, authenticated, service_role CASCADE;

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
        'peer_name', peer.name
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
        'is_mine', page.sender_id = p_actor_id,
        'created_at', page.created_at
    ) ORDER BY page.id), '[]'::JSONB) INTO messages
    FROM (
        (SELECT m.id, m.body, m.sender_id, m.created_at
        FROM chat_private.messages AS m
        WHERE m.conversation_id = p_conversation_id AND p_after_id IS NULL
            AND (p_before_id IS NULL OR m.id < p_before_id)
        ORDER BY m.id DESC
        LIMIT 51)
        UNION ALL
        (SELECT m.id, m.body, m.sender_id, m.created_at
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

-- Remove the earlier signature so a subsequent install cannot leave an unguarded overload.
DROP FUNCTION IF EXISTS public.chat_send(INT, INT, UUID, TEXT, UUID);

CREATE OR REPLACE FUNCTION public.chat_send(
    p_actor_id INT, p_product_id INT, p_conversation_id UUID, p_body TEXT, p_client_message_id UUID,
    p_expected_seller_id INT
)
RETURNS JSONB
LANGUAGE plpgsql
SECURITY DEFINER
SET search_path = ''
AS $$
DECLARE
    listing public.products%ROWTYPE;
    conversation chat_private.conversations%ROWTYPE;
    sent chat_private.messages%ROWTYPE;
    message_body TEXT;
BEGIN
    -- Unicode White_Space, independent of the database locale.
    message_body := btrim(p_body,
        U&'\0009\000A\000B\000C\000D\0020\0085\00A0\1680\2000\2001\2002\2003\2004\2005\2006\2007\2008\2009\200A\2028\2029\202F\205F\3000');
    IF p_actor_id IS NULL OR p_actor_id <= 0
        OR (p_product_id IS NULL) = (p_conversation_id IS NULL) OR p_product_id <= 0
        OR (p_product_id IS NOT NULL AND (p_expected_seller_id IS NULL OR p_expected_seller_id <= 0))
        OR (p_conversation_id IS NOT NULL AND p_expected_seller_id IS NOT NULL)
        OR p_client_message_id IS NULL OR message_body IS NULL OR char_length(message_body) NOT BETWEEN 1 AND 2000 THEN
        RETURN jsonb_build_object('ok', false, 'code', 'invalid_input');
    END IF;

    PERFORM pg_advisory_xact_lock(hashtext('rigmarket.chat_send'), p_actor_id);

    IF p_product_id IS NOT NULL THEN
        -- Hold the listing owner and deletion status stable through the send.
        SELECT p.* INTO listing
        FROM public.products AS p
        WHERE p.id = p_product_id
        FOR SHARE;

        IF NOT FOUND OR listing.user_id IS DISTINCT FROM p_expected_seller_id
            OR listing.user_id = p_actor_id OR listing.deletion_started_at IS NOT NULL
            OR NOT EXISTS (SELECT FROM public.users AS actor WHERE actor.id = p_actor_id) THEN
            RETURN jsonb_build_object('ok', false, 'code', 'not_found');
        END IF;

        SELECT c.* INTO conversation
        FROM chat_private.conversations AS c
        WHERE c.product_id = p_product_id AND c.buyer_id = p_actor_id AND c.seller_id = listing.user_id;
    ELSE
        SELECT c.* INTO conversation
        FROM chat_private.conversations AS c
        WHERE c.id = p_conversation_id AND p_actor_id IN (c.buyer_id, c.seller_id);

        IF NOT FOUND THEN
            RETURN jsonb_build_object('ok', false, 'code', 'not_found');
        END IF;
    END IF;

    SELECT m.* INTO sent
    FROM chat_private.messages AS m
    WHERE m.sender_id = p_actor_id AND m.client_message_id = p_client_message_id;

    IF FOUND THEN
        IF sent.conversation_id IS DISTINCT FROM conversation.id OR sent.body IS DISTINCT FROM message_body THEN
            RETURN jsonb_build_object('ok', false, 'code', 'request_conflict');
        END IF;
    ELSE
        IF conversation.id IS NULL THEN
            INSERT INTO chat_private.conversations (product_id, listing_title, buyer_id, seller_id)
            VALUES (p_product_id, listing.title, p_actor_id, listing.user_id)
            RETURNING * INTO conversation;
        END IF;

        -- Serialize message ID allocation and commit within each conversation.
        SELECT c.* INTO conversation
        FROM chat_private.conversations AS c
        WHERE c.id = conversation.id AND p_actor_id IN (c.buyer_id, c.seller_id)
        FOR NO KEY UPDATE;

        IF NOT FOUND THEN
            RETURN jsonb_build_object('ok', false, 'code', 'not_found');
        END IF;

        INSERT INTO chat_private.messages (conversation_id, sender_id, receiver_id, client_message_id, body)
        VALUES (
            conversation.id,
            p_actor_id,
            CASE WHEN conversation.buyer_id = p_actor_id THEN conversation.seller_id ELSE conversation.buyer_id END,
            p_client_message_id,
            message_body
        )
        RETURNING * INTO sent;
    END IF;

    RETURN jsonb_build_object('ok', true, 'data', jsonb_build_object(
        'conversation_id', sent.conversation_id,
        'message', jsonb_build_object('id', sent.id, 'body', sent.body, 'is_mine', true, 'created_at', sent.created_at)
    ));
END;
$$;

REVOKE ALL ON FUNCTION
    public.chat_listing_context(INT, INT),
    public.chat_inbox(INT, INT),
    public.chat_thread(INT, UUID, INT, INT),
    public.chat_send(INT, INT, UUID, TEXT, UUID, INT)
FROM PUBLIC, anon, authenticated, service_role CASCADE;

GRANT EXECUTE ON FUNCTION
    public.chat_listing_context(INT, INT),
    public.chat_inbox(INT, INT),
    public.chat_thread(INT, UUID, INT, INT),
    public.chat_send(INT, INT, UUID, TEXT, UUID, INT)
TO service_role;

NOTIFY pgrst, 'reload schema';

COMMIT;
