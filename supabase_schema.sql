-- ==============================================================================
-- RigMarket PH — Cloud Database Schema (Supabase PostgreSQL)
-- Stack: PostgreSQL 15+, PostgREST, Supabase Storage
-- ==============================================================================

BEGIN;

-- USER ROLES
CREATE TABLE IF NOT EXISTS public.roles (
    id INT PRIMARY KEY,
    name VARCHAR(20) NOT NULL UNIQUE
);

INSERT INTO public.roles (id, name) VALUES
(1, 'user'),
(2, 'admin')
ON CONFLICT (id) DO UPDATE SET name = EXCLUDED.name;

-- 1. USERS TABLE
-- Existing databases can upgrade roles with supabase_roles_migration.sql.
CREATE TABLE IF NOT EXISTS public.users (
    id SERIAL PRIMARY KEY,
    name VARCHAR(100) NOT NULL,
    email VARCHAR(150) NOT NULL UNIQUE,
    password VARCHAR(255) NOT NULL,
    role_id INT NOT NULL DEFAULT 1 REFERENCES public.roles(id),
    created_at TIMESTAMPTZ NOT NULL DEFAULT NOW()
);

ALTER TABLE public.users ADD COLUMN IF NOT EXISTS profile_photo_path TEXT;
CREATE UNIQUE INDEX IF NOT EXISTS users_normalized_email_idx ON public.users (lower(email));
CREATE INDEX IF NOT EXISTS idx_users_role_id ON public.users (role_id);

-- SIGNUP EMAIL VERIFICATION
CREATE TABLE IF NOT EXISTS public.pending_registrations (
    challenge_id TEXT PRIMARY KEY,
    email VARCHAR(150) NOT NULL,
    name VARCHAR(100) NOT NULL,
    password_hash VARCHAR(255) NOT NULL,
    code_digest TEXT NOT NULL,
    issued_at TIMESTAMPTZ NOT NULL,
    expires_at TIMESTAMPTZ NOT NULL,
    failed_attempts SMALLINT NOT NULL DEFAULT 0
        CONSTRAINT pending_registrations_failed_attempts_check CHECK (failed_attempts >= 0)
);

CREATE INDEX IF NOT EXISTS pending_registrations_issued_at_idx
    ON public.pending_registrations (issued_at);
CREATE INDEX IF NOT EXISTS pending_registration_codes_idx
    ON public.pending_registrations (email, code_digest);

CREATE TABLE IF NOT EXISTS public.registration_rate_events (
    id BIGINT GENERATED ALWAYS AS IDENTITY PRIMARY KEY,
    scope TEXT NOT NULL,
    identifier TEXT NOT NULL,
    attempted_at TIMESTAMPTZ NOT NULL
);

CREATE INDEX IF NOT EXISTS registration_rate_lookup_idx
    ON public.registration_rate_events (scope, identifier, attempted_at);
CREATE INDEX IF NOT EXISTS registration_rate_pruning_idx
    ON public.registration_rate_events (attempted_at);

ALTER TABLE public.pending_registrations ENABLE ROW LEVEL SECURITY;
ALTER TABLE public.registration_rate_events ENABLE ROW LEVEL SECURITY;
REVOKE ALL ON TABLE public.pending_registrations, public.registration_rate_events
    FROM PUBLIC, anon, authenticated;
GRANT SELECT, INSERT, UPDATE, DELETE ON TABLE public.pending_registrations TO service_role;
GRANT SELECT, INSERT, DELETE ON TABLE public.registration_rate_events TO service_role;
-- The pruning routine locks rate events before deleting them.
GRANT UPDATE (id) ON TABLE public.registration_rate_events TO service_role;

CREATE SCHEMA IF NOT EXISTS registration_private;
REVOKE ALL ON SCHEMA registration_private FROM PUBLIC, anon, authenticated;
GRANT USAGE ON SCHEMA registration_private TO service_role;

CREATE OR REPLACE FUNCTION registration_private.prune()
RETURNS void
LANGUAGE sql
SET search_path = ''
AS $$
    DELETE FROM public.pending_registrations
    WHERE challenge_id IN (
        SELECT challenge_id FROM public.pending_registrations
        WHERE issued_at < statement_timestamp() - interval '24 hours'
        ORDER BY issued_at LIMIT 100 FOR UPDATE SKIP LOCKED
    );

    DELETE FROM public.registration_rate_events
    WHERE id IN (
        SELECT id FROM public.registration_rate_events
        WHERE attempted_at < statement_timestamp() - interval '1 hour'
        ORDER BY attempted_at LIMIT 100 FOR UPDATE SKIP LOCKED
    );
$$;

CREATE OR REPLACE FUNCTION registration_private.rate_wait(
    p_scope TEXT,
    p_identifier TEXT,
    p_now TIMESTAMPTZ,
    p_window INTERVAL,
    p_limit INTEGER
)
RETURNS integer
LANGUAGE sql
STABLE
SET search_path = ''
AS $$
    SELECT COALESCE((
        SELECT greatest(1, ceil(extract(epoch FROM (attempted_at + p_window - p_now)))::integer)
        FROM public.registration_rate_events
        WHERE scope = p_scope AND identifier = p_identifier AND attempted_at > p_now - p_window
        ORDER BY attempted_at DESC OFFSET (p_limit - 1) LIMIT 1
    ), 0);
$$;

CREATE OR REPLACE FUNCTION public.issue_registration_code(
    p_challenge_id TEXT,
    p_email TEXT,
    p_ip_key TEXT,
    p_code_digest TEXT,
    p_name TEXT,
    p_password_hash TEXT
)
RETURNS jsonb
LANGUAGE plpgsql
SET search_path = ''
AS $$
DECLARE
    v_email text := lower(btrim(p_email));
    v_previous_digest text;
    v_now timestamptz;
    v_retry integer;
BEGIN
    PERFORM registration_private.prune();

    -- Serialize rate checks with their event inserts across requests and app servers.
    PERFORM pg_advisory_xact_lock(hashtextextended('registration:send:ip:' || p_ip_key, 0));
    PERFORM pg_advisory_xact_lock(hashtextextended('registration:send:email:' || v_email, 0));
    v_now := clock_timestamp();

    v_retry := greatest(
        registration_private.rate_wait('send_email', v_email, v_now, interval '60 seconds', 1),
        registration_private.rate_wait('send_email', v_email, v_now, interval '1 hour', 3),
        registration_private.rate_wait('send_ip', p_ip_key, v_now, interval '1 hour', 15)
    );
    IF v_retry > 0 THEN
        RETURN jsonb_build_object('status', 'rate_limited', 'retry_after', v_retry);
    END IF;

    IF EXISTS (SELECT 1 FROM public.users WHERE lower(email) = v_email) THEN
        RETURN jsonb_build_object('status', 'account_exists');
    END IF;

    -- A code cannot prove ownership of two active registrations for the same email.
    IF EXISTS (
        SELECT 1 FROM public.pending_registrations
        WHERE email = v_email AND code_digest = p_code_digest AND expires_at > v_now
    ) THEN
        RETURN jsonb_build_object('status', 'code_conflict');
    END IF;

    IF p_name IS NULL AND p_password_hash IS NULL THEN
        SELECT code_digest INTO v_previous_digest FROM public.pending_registrations
        WHERE challenge_id = p_challenge_id AND email = v_email FOR UPDATE;
        IF NOT FOUND THEN
            RETURN jsonb_build_object('status', 'missing');
        END IF;
        IF v_previous_digest = p_code_digest THEN
            RETURN jsonb_build_object('status', 'code_conflict');
        END IF;

        v_now := clock_timestamp();
        UPDATE public.pending_registrations
        SET code_digest = p_code_digest, issued_at = v_now,
            expires_at = v_now + interval '10 minutes', failed_attempts = 0
        WHERE challenge_id = p_challenge_id;
    ELSE
        INSERT INTO public.pending_registrations
            (challenge_id, email, name, password_hash, code_digest, issued_at, expires_at)
        VALUES
            (p_challenge_id, v_email, p_name, p_password_hash, p_code_digest,
             v_now, v_now + interval '10 minutes');
    END IF;

    INSERT INTO public.registration_rate_events (scope, identifier, attempted_at)
    VALUES ('send_email', v_email, v_now), ('send_ip', p_ip_key, v_now);

    RETURN jsonb_build_object('status', 'issued');
END;
$$;

CREATE OR REPLACE FUNCTION public.verify_registration_code(
    p_challenge_id TEXT,
    p_ip_key TEXT,
    p_code_digest TEXT
)
RETURNS jsonb
LANGUAGE plpgsql
SET search_path = ''
AS $$
DECLARE
    v_pending public.pending_registrations%ROWTYPE;
    v_user public.users%ROWTYPE;
    v_now timestamptz;
    v_retry integer;
BEGIN
    PERFORM registration_private.prune();
    PERFORM pg_advisory_xact_lock(hashtextextended('registration:verify:ip:' || p_ip_key, 0));
    v_now := clock_timestamp();

    v_retry := registration_private.rate_wait('verify_ip', p_ip_key, v_now, interval '10 minutes', 30);
    IF v_retry > 0 THEN
        RETURN jsonb_build_object('status', 'rate_limited', 'retry_after', v_retry);
    END IF;

    INSERT INTO public.registration_rate_events (scope, identifier, attempted_at)
    VALUES ('verify_ip', p_ip_key, v_now);

    SELECT * INTO v_pending FROM public.pending_registrations
    WHERE challenge_id = p_challenge_id FOR UPDATE;
    IF NOT FOUND THEN
        RETURN jsonb_build_object('status', 'missing');
    END IF;
    IF v_pending.expires_at <= clock_timestamp() THEN
        RETURN jsonb_build_object('status', 'expired');
    END IF;
    IF v_pending.failed_attempts >= 5 THEN
        RETURN jsonb_build_object('status', 'attempts_exhausted');
    END IF;
    IF v_pending.code_digest IS DISTINCT FROM p_code_digest THEN
        UPDATE public.pending_registrations SET failed_attempts = failed_attempts + 1
        WHERE challenge_id = p_challenge_id;
        RETURN jsonb_build_object('status', CASE
            WHEN v_pending.failed_attempts = 4 THEN 'attempts_exhausted' ELSE 'invalid_code' END);
    END IF;

    INSERT INTO public.users (name, email, password)
    SELECT v_pending.name, v_pending.email, v_pending.password_hash
    WHERE NOT EXISTS (SELECT 1 FROM public.users WHERE lower(email) = v_pending.email)
    ON CONFLICT (email) DO NOTHING
    RETURNING * INTO v_user;

    DELETE FROM public.pending_registrations WHERE challenge_id = p_challenge_id;
    IF v_user.id IS NULL THEN
        RETURN jsonb_build_object('status', 'account_exists');
    END IF;

    RETURN jsonb_build_object('status', 'verified', 'user',
        jsonb_build_object('id', v_user.id, 'name', v_user.name, 'email', v_user.email));
END;
$$;

REVOKE ALL ON FUNCTION
    registration_private.prune(),
    registration_private.rate_wait(TEXT, TEXT, TIMESTAMPTZ, INTERVAL, INTEGER),
    public.issue_registration_code(TEXT, TEXT, TEXT, TEXT, TEXT, TEXT),
    public.verify_registration_code(TEXT, TEXT, TEXT)
    FROM PUBLIC, anon, authenticated;
GRANT EXECUTE ON FUNCTION
    registration_private.prune(),
    registration_private.rate_wait(TEXT, TEXT, TIMESTAMPTZ, INTERVAL, INTEGER),
    public.issue_registration_code(TEXT, TEXT, TEXT, TEXT, TEXT, TEXT),
    public.verify_registration_code(TEXT, TEXT, TEXT)
    TO service_role;

-- 2. CATEGORIES TABLE
CREATE TABLE IF NOT EXISTS public.categories (
    id SERIAL PRIMARY KEY,
    name VARCHAR(100) NOT NULL UNIQUE,
    slug VARCHAR(100) NOT NULL UNIQUE
);

-- Seed Categories
INSERT INTO public.categories (name, slug) VALUES
('Processors', 'processors'),
('Graphics Cards (GPU)', 'gpus'),
('Laptops', 'laptops'),
('Monitors', 'monitors'),
('Peripherals', 'peripherals'),
('Full Rigs', 'full-rigs')
ON CONFLICT DO NOTHING;

-- 3. PRODUCTS TABLE
CREATE TABLE IF NOT EXISTS public.products (
    id SERIAL PRIMARY KEY,
    user_id INT REFERENCES public.users(id) ON DELETE SET NULL,
    title VARCHAR(255) NOT NULL,
    price NUMERIC(12, 2) NOT NULL
        CONSTRAINT products_price_nonnegative_check CHECK (price >= 0),
    category_id INT REFERENCES public.categories(id) ON DELETE SET NULL,
    condition VARCHAR(50) NOT NULL,
    brand VARCHAR(100) DEFAULT 'Other',
    location VARCHAR(150) NOT NULL,
    image TEXT NULL,
    specs TEXT NULL,
    description TEXT NULL,
    status VARCHAR(50) NOT NULL DEFAULT 'Available'
        CONSTRAINT products_status_check CHECK (status IN ('Available', 'Reserved', 'Sold')),
    deletion_started_at TIMESTAMPTZ,
    seller_name VARCHAR(100) NULL,
    date_posted VARCHAR(50) NULL,
    created_at TIMESTAMPTZ NOT NULL DEFAULT NOW()
);

-- Performance Indexes for Products
CREATE INDEX IF NOT EXISTS idx_products_category_id ON public.products(category_id);
CREATE INDEX IF NOT EXISTS idx_products_user_id ON public.products(user_id);
CREATE INDEX IF NOT EXISTS idx_products_status ON public.products(status);

-- 4. LISTING IMAGES TABLE (Multi-Image & Video Gallery Support)
CREATE TABLE IF NOT EXISTS public.listing_images (
    id SERIAL PRIMARY KEY,
    product_id INT NOT NULL REFERENCES public.products(id) ON DELETE CASCADE,
    image_url TEXT NOT NULL,
    storage_path TEXT NULL,
    media_type VARCHAR(10) NOT NULL DEFAULT 'image' CHECK (media_type IN ('image', 'video')),
    is_primary BOOLEAN NOT NULL DEFAULT FALSE,
    display_order INT NOT NULL DEFAULT 0,
    alt_text VARCHAR(255) NULL,
    created_at TIMESTAMPTZ NOT NULL DEFAULT NOW()
);

-- Performance Indexes for Listing Images
CREATE INDEX IF NOT EXISTS idx_listing_images_product_id ON public.listing_images(product_id);
CREATE INDEX IF NOT EXISTS idx_listing_images_primary ON public.listing_images(product_id, is_primary);

-- 5. INQUIRIES TABLE (Contact Support Tickets)
CREATE TABLE IF NOT EXISTS public.inquiries (
    id SERIAL PRIMARY KEY,
    name VARCHAR(100) NOT NULL,
    email VARCHAR(150) NOT NULL,
    category VARCHAR(100) NOT NULL,
    issue VARCHAR(150) NOT NULL,
    message TEXT NOT NULL,
    created_at TIMESTAMPTZ NOT NULL DEFAULT NOW()
);

-- 6. PRIVATE CHAT STORAGE
-- Keep chat_private outside the Data API exposed schemas.
CREATE SCHEMA IF NOT EXISTS chat_private;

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

ALTER TABLE chat_private.messages ADD COLUMN IF NOT EXISTS offer_id INT;

-- Apply the same Unicode White_Space rule to fresh and previously installed tables.
ALTER TABLE chat_private.messages DROP CONSTRAINT IF EXISTS messages_body_check;
ALTER TABLE chat_private.messages ADD CONSTRAINT messages_body_check CHECK (
    char_length(body) <= 2000 AND btrim(body,
        U&'\0009\000A\000B\000C\000D\0020\0085\00A0\1680\2000\2001\2002\2003\2004\2005\2006\2007\2008\2009\200A\2028\2029\202F\205F\3000') <> ''
);

CREATE INDEX IF NOT EXISTS chat_conversations_buyer_idx ON chat_private.conversations (buyer_id);
CREATE INDEX IF NOT EXISTS chat_conversations_seller_idx ON chat_private.conversations (seller_id);
CREATE INDEX IF NOT EXISTS chat_messages_conversation_idx ON chat_private.messages (conversation_id, id);
CREATE INDEX IF NOT EXISTS idx_chat_messages_receiver_id ON chat_private.messages (receiver_id);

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

-- ==============================================================================
-- ROW LEVEL SECURITY (RLS) POLICIES
-- On existing deployments, deploy PHP with SUPABASE_SECRET_KEY before applying
-- these policy changes so listing and contact writes continue to work.
-- ==============================================================================

-- Enable RLS on all tables
ALTER TABLE public.roles ENABLE ROW LEVEL SECURITY;
ALTER TABLE public.users ENABLE ROW LEVEL SECURITY;
ALTER TABLE public.categories ENABLE ROW LEVEL SECURITY;
ALTER TABLE public.products ENABLE ROW LEVEL SECURITY;
ALTER TABLE public.listing_images ENABLE ROW LEVEL SECURITY;
ALTER TABLE public.inquiries ENABLE ROW LEVEL SECURITY;

-- Private data and writes go through the PHP server.
REVOKE ALL ON TABLE public.roles FROM PUBLIC, anon, authenticated;
GRANT SELECT ON TABLE public.roles TO service_role;
REVOKE ALL ON TABLE public.users, public.categories, public.products, public.listing_images, public.inquiries
    FROM PUBLIC, anon, authenticated;
GRANT SELECT, INSERT, UPDATE ON TABLE public.users TO service_role;
GRANT SELECT, INSERT, UPDATE, DELETE ON TABLE public.categories, public.products, public.listing_images, public.inquiries
    TO service_role;
GRANT USAGE ON SEQUENCE public.users_id_seq, public.products_id_seq, public.listing_images_id_seq,
    public.inquiries_id_seq TO service_role;

-- Public catalog reads
GRANT SELECT ON TABLE public.categories, public.products, public.listing_images TO anon, authenticated;
DROP POLICY IF EXISTS "Public read categories" ON public.categories;
DROP POLICY IF EXISTS "Public read products" ON public.products;
DROP POLICY IF EXISTS "Public read listing_images" ON public.listing_images;
CREATE POLICY "Public read categories" ON public.categories FOR SELECT USING (true);
CREATE POLICY "Public read products" ON public.products FOR SELECT USING (deletion_started_at IS NULL);
CREATE POLICY "Public read listing_images" ON public.listing_images FOR SELECT USING (
    EXISTS (
        SELECT 1 FROM public.products
        WHERE products.id = listing_images.product_id AND products.deletion_started_at IS NULL
    )
);

-- Remove legacy public access policies from existing projects.
DROP POLICY IF EXISTS "Public read inquiries" ON public.inquiries;
DROP POLICY IF EXISTS "Public insert products" ON public.products;
DROP POLICY IF EXISTS "Public update products" ON public.products;
DROP POLICY IF EXISTS "Public insert listing_images" ON public.listing_images;
DROP POLICY IF EXISTS "Public insert listing images" ON public.listing_images;
DROP POLICY IF EXISTS "Public insert inquiries" ON public.inquiries;


-- A retired upload path must never be attached to a new listing.
CREATE TABLE IF NOT EXISTS public.retired_listing_media (
    bucket TEXT NOT NULL CHECK (bucket IN ('listing-images', 'listing-videos')),
    storage_path TEXT NOT NULL,
    PRIMARY KEY (bucket, storage_path)
);

ALTER TABLE public.retired_listing_media ENABLE ROW LEVEL SECURITY;
REVOKE ALL ON TABLE public.retired_listing_media FROM PUBLIC, anon, authenticated;
GRANT SELECT, INSERT ON TABLE public.retired_listing_media TO service_role;

CREATE OR REPLACE FUNCTION public.reserve_listing_media_cleanup(
    p_owner_id INT, p_objects JSONB, p_active_references_only BOOLEAN
)
RETURNS JSONB
LANGUAGE plpgsql
SECURITY INVOKER
SET search_path = ''
AS $$
DECLARE
    unused_objects JSONB;
BEGIN
    -- Creation takes the same lock before attaching uploads.
    PERFORM id FROM public.users WHERE id = p_owner_id FOR UPDATE;
    IF NOT FOUND THEN
        RETURN '[]'::JSONB;
    END IF;

    SELECT COALESCE(jsonb_agg(jsonb_build_object('bucket', candidate.bucket, 'storage_path', candidate.storage_path)), '[]'::JSONB)
    INTO unused_objects
    FROM jsonb_to_recordset(p_objects) AS candidate(bucket TEXT, storage_path TEXT, image_url TEXT)
    WHERE candidate.storage_path ~ (
        '^' || p_owner_id || '/[a-f0-9]{32}[.]' || CASE candidate.bucket
            WHEN 'listing-images' THEN '(jpg|png|webp)$'
            WHEN 'listing-videos' THEN '(mp4|webm)$'
        END
    )
    AND NOT EXISTS (
        SELECT 1 FROM public.products
        WHERE image = candidate.image_url AND (NOT p_active_references_only OR deletion_started_at IS NULL)
    )
    AND NOT EXISTS (
        SELECT 1 FROM public.listing_images AS gallery
        JOIN public.products ON products.id = gallery.product_id
        WHERE (NOT p_active_references_only OR products.deletion_started_at IS NULL)
          AND (
              gallery.image_url = candidate.image_url
              OR (gallery.storage_path = candidate.storage_path AND gallery.media_type =
                  CASE candidate.bucket WHEN 'listing-images' THEN 'image' ELSE 'video' END)
          )
    );

    INSERT INTO public.retired_listing_media (bucket, storage_path)
    SELECT bucket, storage_path
    FROM jsonb_to_recordset(unused_objects) AS unused(bucket TEXT, storage_path TEXT)
    ON CONFLICT DO NOTHING;

    RETURN unused_objects;
END;
$$;

REVOKE ALL ON FUNCTION public.reserve_listing_media_cleanup(INT, JSONB, BOOLEAN) FROM PUBLIC, anon, authenticated;
GRANT EXECUTE ON FUNCTION public.reserve_listing_media_cleanup(INT, JSONB, BOOLEAN) TO service_role;

-- Function with Exception Handling: public.create_listing_with_media
-- Publishes a listing and its media gallery atomically, catching missing category FK violations.
ALTER TABLE public.products ADD COLUMN IF NOT EXISTS negotiable BOOLEAN NOT NULL DEFAULT FALSE;

CREATE OR REPLACE FUNCTION public.create_listing_with_media(p_product JSONB, p_media JSONB)
RETURNS JSONB
LANGUAGE plpgsql
SECURITY INVOKER
SET search_path = ''
AS $$
DECLARE
    saved_product public.products%ROWTYPE;
    failed_constraint TEXT;
BEGIN
    PERFORM id FROM public.users WHERE id = (p_product->>'user_id')::INT FOR UPDATE;
    IF EXISTS (
        SELECT 1 FROM jsonb_to_recordset(p_media) AS media(media_type TEXT, storage_path TEXT)
        JOIN public.retired_listing_media AS retired
          ON retired.storage_path = media.storage_path
         AND retired.bucket = CASE media.media_type WHEN 'image' THEN 'listing-images' WHEN 'video' THEN 'listing-videos' END
    ) THEN
        RAISE EXCEPTION 'A listing upload has already been removed.' USING ERRCODE = 'unique_violation';
    END IF;

    INSERT INTO public.products (
        user_id, title, price, category_id, condition, location, specs, description, image, seller_name, date_posted, negotiable
    )
    SELECT user_id, title, price, category_id, condition, location, specs, description, image, seller_name, date_posted, COALESCE(negotiable, FALSE)
    FROM jsonb_populate_record(NULL::public.products, p_product)
    RETURNING * INTO saved_product;

    INSERT INTO public.listing_images (
        product_id, image_url, storage_path, media_type, is_primary, display_order, alt_text
    )
    SELECT saved_product.id, image_url, storage_path, media_type, is_primary, display_order, alt_text
    FROM jsonb_populate_recordset(NULL::public.listing_images, p_media);

    RETURN to_jsonb(saved_product);
-- Exception Handling: translates FK, CHECK, and invalid input errors into clean PT422 messages.
EXCEPTION
    WHEN foreign_key_violation THEN
        GET STACKED DIAGNOSTICS failed_constraint = CONSTRAINT_NAME;
        IF failed_constraint = 'products_category_id_fkey' THEN
            RAISE EXCEPTION 'The selected listing category no longer exists.' USING ERRCODE = 'PT422';
        END IF;
        RAISE;
    WHEN check_violation THEN
        GET STACKED DIAGNOSTICS failed_constraint = CONSTRAINT_NAME;
        IF failed_constraint = 'products_price_nonnegative_check' THEN
            RAISE EXCEPTION 'Listing price cannot be negative.' USING ERRCODE = 'PT422';
        ELSIF failed_constraint = 'products_status_check' THEN
            RAISE EXCEPTION 'Invalid listing status.' USING ERRCODE = 'PT422';
        END IF;
        RAISE;
    WHEN invalid_text_representation THEN
        RAISE EXCEPTION 'Invalid listing field value.' USING ERRCODE = 'PT422';
END;
$$;

REVOKE ALL ON FUNCTION public.create_listing_with_media(JSONB, JSONB) FROM PUBLIC, anon, authenticated;
GRANT EXECUTE ON FUNCTION public.create_listing_with_media(JSONB, JSONB) TO service_role;
-- Owner-only listing form drafts.
CREATE TABLE IF NOT EXISTS public.listing_drafts (
    id SERIAL PRIMARY KEY,
    user_id INT NOT NULL REFERENCES public.users(id) ON DELETE CASCADE,
    fields JSONB NOT NULL
);
CREATE INDEX IF NOT EXISTS listing_drafts_owner_idx ON public.listing_drafts (user_id, id DESC);
ALTER TABLE public.listing_drafts ENABLE ROW LEVEL SECURITY;
REVOKE ALL ON TABLE public.listing_drafts FROM PUBLIC, anon, authenticated;
GRANT SELECT, INSERT, UPDATE, DELETE ON TABLE public.listing_drafts TO service_role;
GRANT USAGE ON SEQUENCE public.listing_drafts_id_seq TO service_role;

CREATE OR REPLACE FUNCTION public.publish_listing_draft(p_draft_id INT, p_product JSONB, p_media JSONB)
RETURNS JSONB
LANGUAGE plpgsql
SECURITY INVOKER
SET search_path = ''
AS $$
BEGIN
    DELETE FROM public.listing_drafts
    WHERE id = p_draft_id AND user_id = (p_product->>'user_id')::INT;
    IF NOT FOUND THEN
        RAISE EXCEPTION 'Listing draft not found.' USING ERRCODE = 'PT404';
    END IF;

    RETURN public.create_listing_with_media(p_product, p_media);
END;
$$;

REVOKE ALL ON FUNCTION public.publish_listing_draft(INT, JSONB, JSONB) FROM PUBLIC, anon, authenticated;
GRANT EXECUTE ON FUNCTION public.publish_listing_draft(INT, JSONB, JSONB) TO service_role;


-- 8. ADMIN MODERATION (see supabase_admin_moderation_migration.sql for existing databases)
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
CREATE INDEX IF NOT EXISTS idx_moderation_actions_admin_id
    ON public.moderation_actions (admin_id);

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

REVOKE ALL ON FUNCTION chat_private.require_visible_listing() FROM PUBLIC, anon, authenticated;

-- Trigger: require_visible_listing
-- Blocks new chat conversations on listings that have been hidden by moderation.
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

REVOKE ALL ON FUNCTION chat_private.require_active_sender() FROM PUBLIC, anon, authenticated;

-- Trigger: require_active_sender
-- Prevents suspended or banned users from inserting new chat messages.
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
-- Exception Handling: converts report check and reporter foreign key failures into PT422/PT403 errors.
EXCEPTION
    WHEN check_violation THEN
        RAISE EXCEPTION 'Invalid report.' USING ERRCODE = 'PT422';
    WHEN foreign_key_violation THEN
        RAISE EXCEPTION 'Your account cannot file a report.' USING ERRCODE = 'PT403';
END;
$$;

-- Function with Exception Handling: public.apply_moderation_action
-- Applies an admin moderation decision and catches concurrent report-close conflicts and check violations.
CREATE OR REPLACE FUNCTION public.apply_moderation_action(
    p_admin INT, p_action TEXT, p_target INT, p_report INT, p_note TEXT
) RETURNS JSONB LANGUAGE plpgsql SET search_path = '' AS $$
DECLARE
    report public.moderation_reports%ROWTYPE;
    target_id INT := p_target;
    target_status TEXT;
    target_role TEXT;
    action_id INT;
    failed_constraint TEXT;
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
-- Exception Handling: catches concurrent duplicate report resolution and check constraint violations.
EXCEPTION
    WHEN unique_violation THEN
        GET STACKED DIAGNOSTICS failed_constraint = CONSTRAINT_NAME;
        IF failed_constraint = 'moderation_actions_report_id_key' THEN
            RAISE EXCEPTION 'This report has already been closed.' USING ERRCODE = 'PT409';
        END IF;
        RAISE;
    WHEN check_violation THEN
        RAISE EXCEPTION 'Invalid moderation action.' USING ERRCODE = 'PT422';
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

-- 9. MODERATION INTEGRITY (see supabase_moderation_integrity_migration.sql for existing databases)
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

-- Trigger: require_active_listing_seller
-- Prevents suspended or banned accounts from publishing new product listings.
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

-- Trigger: check_moderation_report_submission
-- Blocks duplicate open reports for the same target and enforces per-user report rate limits.
DROP TRIGGER IF EXISTS check_moderation_report_submission ON public.moderation_reports;
CREATE TRIGGER check_moderation_report_submission BEFORE INSERT ON public.moderation_reports
    FOR EACH ROW EXECUTE FUNCTION public.check_moderation_report_submission();

-- 10. REPORTER ROLES (see supabase_non_admin_reporting_migration.sql for existing databases)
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

-- Trigger: block_admin_report_submission
-- Prevents administrator accounts from submitting moderation reports.
DROP TRIGGER IF EXISTS block_admin_report_submission ON public.moderation_reports;
CREATE TRIGGER block_admin_report_submission BEFORE INSERT ON public.moderation_reports
    FOR EACH ROW EXECUTE FUNCTION public.require_non_admin_reporter();

-- 11. PRIVATE OFFERS (see supabase_offers_migration.sql for existing databases)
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
-- Trigger: close_deleted_listing_offers
-- Closes open pending offers automatically when their associated product listing is deleted.
DROP TRIGGER IF EXISTS close_deleted_listing_offers ON public.products;
CREATE TRIGGER close_deleted_listing_offers BEFORE DELETE ON public.products
    FOR EACH ROW EXECUTE FUNCTION offers_private.close_deleted_listing_offers();

DROP FUNCTION IF EXISTS public.offers_inbox(INT, INT, INT);

DROP FUNCTION IF EXISTS public.offers_inbox(INT, INT, INT, INT);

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

REVOKE ALL ON FUNCTION public.offers_inbox(INT, INT, INT, INT, BOOLEAN, TEXT) FROM PUBLIC, anon, authenticated;
REVOKE ALL ON FUNCTION public.offer_write(INT, TEXT, INT, INT, INT, TEXT, UUID) FROM PUBLIC, anon, authenticated;
GRANT EXECUTE ON FUNCTION public.offers_inbox(INT, INT, INT, INT, BOOLEAN, TEXT) TO service_role;
REVOKE ALL ON FUNCTION public.offers_listing_groups(INT, INT, TEXT) FROM PUBLIC, anon, authenticated;
GRANT EXECUTE ON FUNCTION public.offers_listing_groups(INT, INT, TEXT) TO service_role;
GRANT EXECUTE ON FUNCTION public.offer_write(INT, TEXT, INT, INT, INT, TEXT, UUID) TO service_role;

-- 12. OFFER CHAT MESSAGES (see supabase_offer_chat_links_migration.sql for existing databases)
DO $$
BEGIN
    IF NOT EXISTS (
        SELECT 1 FROM pg_constraint
        WHERE conrelid = 'chat_private.messages'::regclass AND conname = 'chat_messages_offer_id_fkey'
    ) THEN
        ALTER TABLE chat_private.messages ADD CONSTRAINT chat_messages_offer_id_fkey
            FOREIGN KEY (offer_id) REFERENCES offers_private.offers(id) ON DELETE SET NULL;
    END IF;
END;
$$;
CREATE INDEX IF NOT EXISTS chat_messages_offer_id_idx
    ON chat_private.messages (offer_id) WHERE offer_id IS NOT NULL;

CREATE OR REPLACE FUNCTION offers_private.send_offer_message()
RETURNS TRIGGER
LANGUAGE plpgsql SECURITY DEFINER SET search_path = ''
AS $$
DECLARE
    thread_id UUID;
    sender INT;
    recipient INT;
    price TEXT := '₱' || to_char(NEW.amount, 'FM9,999,999,990.00');
    message_body TEXT;
BEGIN
    IF TG_OP = 'UPDATE' THEN
        recipient := NEW.proposer_id;
        sender := CASE WHEN recipient = NEW.buyer_id THEN NEW.seller_id ELSE NEW.buyer_id END;
        message_body := 'I accepted your offer of ' || price || '. The listing is reserved.';
    ELSE
        sender := NEW.proposer_id;
        recipient := CASE WHEN sender = NEW.buyer_id THEN NEW.seller_id ELSE NEW.buyer_id END;
        message_body := format('I made %s of %s.',
            CASE WHEN NEW.previous_offer_id IS NULL THEN 'an offer' ELSE 'a counteroffer' END, price);
    END IF;

    INSERT INTO chat_private.conversations (product_id, listing_title, buyer_id, seller_id)
    VALUES (NEW.product_id, NEW.listing_title, NEW.buyer_id, NEW.seller_id)
    ON CONFLICT (product_id, buyer_id, seller_id) DO NOTHING;

    -- Match chat_send's conversation lock to preserve message order.
    SELECT c.id INTO STRICT thread_id
    FROM chat_private.conversations AS c
    WHERE c.product_id = NEW.product_id AND c.buyer_id = NEW.buyer_id AND c.seller_id = NEW.seller_id
    FOR NO KEY UPDATE;

    INSERT INTO chat_private.messages (conversation_id, sender_id, receiver_id, client_message_id, body, offer_id)
    VALUES (thread_id, sender, recipient, gen_random_uuid(), message_body, NEW.id);

    RETURN NEW;
END;
$$;

REVOKE ALL ON FUNCTION offers_private.send_offer_message() FROM PUBLIC, anon, authenticated, service_role;
-- Trigger: send_offer_message
-- Posts an automatic chat message whenever a new offer or counteroffer is inserted.
DROP TRIGGER IF EXISTS send_offer_message ON offers_private.offers;
CREATE TRIGGER send_offer_message AFTER INSERT ON offers_private.offers
    FOR EACH ROW EXECUTE FUNCTION offers_private.send_offer_message();

-- Trigger: send_accepted_offer_message
-- Posts an automatic chat message when a pending offer transitions to Accepted.
DROP TRIGGER IF EXISTS send_accepted_offer_message ON offers_private.offers;
CREATE TRIGGER send_accepted_offer_message AFTER UPDATE OF status ON offers_private.offers
    FOR EACH ROW WHEN (OLD.status = 'Pending' AND NEW.status = 'Accepted')
    EXECUTE FUNCTION offers_private.send_offer_message();

-- 13. LISTING RESERVATIONS (see supabase_listing_reservations_migration.sql for existing databases)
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

-- Trigger: clear_listing_reservation
-- Removes the listing reservation when a product is no longer reserved, changes owner, or starts deletion.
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

-- Trigger: assign_accepted_offer_reservation
-- Assigns or updates the listing's buyer reservation automatically when a pending offer is accepted.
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
-- View: public.visible_marketplace_listings
-- Lists active marketplace products joined with their category name, excluding deleted and moderated listings.
CREATE OR REPLACE VIEW public.visible_marketplace_listings
WITH (security_invoker = true) AS
SELECT
    listing.id,
    listing.title,
    listing.price,
    listing.status,
    COALESCE(category.name, 'Other') AS category_name
FROM public.products AS listing
LEFT JOIN public.categories AS category ON category.id = listing.category_id
WHERE listing.deletion_started_at IS NULL AND listing.moderated_at IS NULL;

REVOKE ALL ON public.visible_marketplace_listings FROM PUBLIC, anon, authenticated;
GRANT SELECT ON public.visible_marketplace_listings TO anon, authenticated, service_role;

-- View: public.category_inventory_summary
-- Summarizes visible marketplace listing counts and average price per category.
CREATE OR REPLACE VIEW public.category_inventory_summary
WITH (security_invoker = true) AS
SELECT
    category.id,
    category.name,
    category.slug,
    count(listing.id)::INT AS total_listings,
    count(listing.id) FILTER (WHERE listing.status = 'Available')::INT AS available_listings,
    count(listing.id) FILTER (WHERE listing.status = 'Reserved')::INT AS reserved_listings,
    count(listing.id) FILTER (WHERE listing.status = 'Sold')::INT AS sold_listings,
    ROUND(AVG(listing.price), 2) AS avg_price
FROM public.categories AS category
LEFT JOIN public.products AS listing
    ON listing.category_id = category.id
    AND listing.deletion_started_at IS NULL
    AND listing.moderated_at IS NULL
GROUP BY category.id, category.name, category.slug;

REVOKE ALL ON public.category_inventory_summary FROM PUBLIC, anon, authenticated;
GRANT SELECT ON public.category_inventory_summary TO anon, authenticated, service_role;

-- View: public.active_seller_profiles
-- Exposes active seller profile fields and listing counts without private account credentials.
CREATE OR REPLACE VIEW public.active_seller_profiles
WITH (security_invoker = true) AS
SELECT
    u.id,
    u.name,
    u.profile_photo_path,
    r.name AS role_name,
    count(p.id)::INT AS active_listing_count,
    count(p.id) FILTER (WHERE p.status = 'Available')::INT AS available_listing_count,
    count(p.id) FILTER (WHERE p.status = 'Sold')::INT AS sold_listing_count
FROM public.users AS u
JOIN public.roles AS r ON r.id = u.role_id
LEFT JOIN public.products AS p
    ON p.user_id = u.id
    AND p.deletion_started_at IS NULL
    AND p.moderated_at IS NULL
WHERE u.account_status = 'Active'
GROUP BY u.id, u.name, u.profile_photo_path, r.name;

REVOKE ALL ON public.active_seller_profiles FROM PUBLIC, anon, authenticated;
GRANT SELECT ON public.active_seller_profiles TO service_role;

-- View: public.open_moderation_queue
-- Lists unresolved moderation reports joined with the reporter name for admin review.
CREATE OR REPLACE VIEW public.open_moderation_queue
WITH (security_invoker = true) AS
SELECT
    report.id AS report_id,
    report.kind,
    report.target_id,
    report.target_label,
    report.reason,
    report.reporter_id,
    reporter.name AS reporter_name,
    report.created_at
FROM public.moderation_reports AS report
JOIN public.users AS reporter ON reporter.id = report.reporter_id
WHERE NOT EXISTS (
    SELECT 1
    FROM public.moderation_actions AS action
    WHERE action.report_id = report.id
);

REVOKE ALL ON public.open_moderation_queue FROM PUBLIC, anon, authenticated;
GRANT SELECT ON public.open_moderation_queue TO service_role;

-- Admin dashboard pages.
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
            'activeListings', (SELECT count(*) FROM public.visible_marketplace_listings
                WHERE status IN ('Available', 'Reserved')),
            'openReports', (SELECT count(*) FROM public.open_moderation_queue)
        ));
    END IF;

    RETURN result;
END;
$$;

REVOKE ALL ON FUNCTION public.admin_moderation_page(INT, TEXT, INT, TEXT, TEXT, INT, BOOLEAN)
    FROM PUBLIC, anon, authenticated;
GRANT EXECUTE ON FUNCTION public.admin_moderation_page(INT, TEXT, INT, TEXT, TEXT, INT, BOOLEAN)
    TO service_role;

-- PASSWORD RECOVERY
CREATE TABLE IF NOT EXISTS public.password_reset_challenges (
    id UUID PRIMARY KEY,
    user_id INT NOT NULL REFERENCES public.users(id) ON DELETE CASCADE,
    session_version INT NOT NULL,
    code_digest TEXT NOT NULL,
    expires_at TIMESTAMPTZ NOT NULL,
    failed_attempts SMALLINT NOT NULL DEFAULT 0
        CONSTRAINT password_reset_challenges_failed_attempts_check CHECK (failed_attempts >= 0)
);

CREATE INDEX IF NOT EXISTS password_reset_challenges_user_idx
    ON public.password_reset_challenges (user_id);
CREATE INDEX IF NOT EXISTS password_reset_challenges_expiry_idx
    ON public.password_reset_challenges (expires_at);

ALTER TABLE public.password_reset_challenges ENABLE ROW LEVEL SECURITY;
REVOKE ALL ON TABLE public.password_reset_challenges FROM PUBLIC, anon, authenticated;
GRANT SELECT, INSERT, UPDATE, DELETE ON TABLE public.password_reset_challenges TO service_role;

CREATE OR REPLACE FUNCTION public.issue_password_reset(
    p_challenge_id UUID,
    p_email TEXT,
    p_ip_key TEXT,
    p_code_digest TEXT
)
RETURNS JSONB
LANGUAGE plpgsql
SET search_path = ''
AS $$
DECLARE
    v_email TEXT := lower(btrim(p_email));
    v_user public.users%ROWTYPE;
    v_now TIMESTAMPTZ;
BEGIN
    PERFORM registration_private.prune();
    PERFORM pg_advisory_xact_lock(hashtextextended('password-reset:send:ip:' || p_ip_key, 0));
    PERFORM pg_advisory_xact_lock(hashtextextended('password-reset:send:email:' || v_email, 0));
    v_now := clock_timestamp();

    IF greatest(
        registration_private.rate_wait('reset_send_email', v_email, v_now, interval '60 seconds', 1),
        registration_private.rate_wait('reset_send_email', v_email, v_now, interval '1 hour', 5),
        registration_private.rate_wait('reset_send_ip', p_ip_key, v_now, interval '1 hour', 30)
    ) > 0 THEN
        RETURN jsonb_build_object('status', 'rate_limited');
    END IF;

    -- Count requests for unknown addresses too.
    INSERT INTO public.registration_rate_events (scope, identifier, attempted_at)
    VALUES ('reset_send_email', v_email, v_now), ('reset_send_ip', p_ip_key, v_now);

    SELECT * INTO v_user FROM public.users
    WHERE lower(email) = v_email AND account_status IN ('Active', 'Suspended')
    ORDER BY (email = btrim(p_email)) DESC, id
    LIMIT 1 FOR UPDATE;
    IF NOT FOUND THEN
        RETURN jsonb_build_object('status', 'accepted');
    END IF;

    DELETE FROM public.password_reset_challenges
    WHERE id IN (
        SELECT id FROM public.password_reset_challenges
        WHERE expires_at <= v_now ORDER BY expires_at LIMIT 100 FOR UPDATE SKIP LOCKED
    );

    INSERT INTO public.password_reset_challenges (id, user_id, session_version, code_digest, expires_at)
    VALUES (p_challenge_id, v_user.id, v_user.session_version, p_code_digest, clock_timestamp() + interval '10 minutes');

    RETURN jsonb_build_object('status', 'accepted', 'email', v_user.email);
END;
$$;

CREATE OR REPLACE FUNCTION public.complete_password_reset(
    p_challenge_id UUID,
    p_ip_key TEXT,
    p_code_digest TEXT,
    p_password_hash TEXT
)
RETURNS JSONB
LANGUAGE plpgsql
SET search_path = ''
AS $$
DECLARE
    v_user_id INT;
    v_session_version INT;
    v_challenge public.password_reset_challenges%ROWTYPE;
    v_now TIMESTAMPTZ;
BEGIN
    PERFORM pg_advisory_xact_lock(hashtextextended('password-reset:verify:ip:' || p_ip_key, 0));
    v_now := clock_timestamp();
    IF registration_private.rate_wait('reset_verify_ip', p_ip_key, v_now, interval '10 minutes', 30) > 0 THEN
        RETURN jsonb_build_object('status', 'rate_limited');
    END IF;

    INSERT INTO public.registration_rate_events (scope, identifier, attempted_at)
    VALUES ('reset_verify_ip', p_ip_key, v_now);

    SELECT user_id INTO v_user_id FROM public.password_reset_challenges WHERE id = p_challenge_id;
    IF NOT FOUND THEN
        RETURN jsonb_build_object('status', 'invalid');
    END IF;

    -- Lock the user first so concurrent resets for the same account serialize.
    SELECT session_version INTO v_session_version FROM public.users
    WHERE id = v_user_id AND account_status IN ('Active', 'Suspended')
    FOR UPDATE;
    IF NOT FOUND THEN
        RETURN jsonb_build_object('status', 'invalid');
    END IF;

    SELECT * INTO v_challenge FROM public.password_reset_challenges WHERE id = p_challenge_id FOR UPDATE;
    IF NOT FOUND OR v_challenge.expires_at <= clock_timestamp()
        OR v_challenge.session_version <> v_session_version OR v_challenge.failed_attempts >= 5 THEN
        RETURN jsonb_build_object('status', 'invalid');
    END IF;

    IF v_challenge.code_digest IS DISTINCT FROM p_code_digest THEN
        UPDATE public.password_reset_challenges SET failed_attempts = failed_attempts + 1
        WHERE id = p_challenge_id;
        RETURN jsonb_build_object('status', 'invalid');
    END IF;

    UPDATE public.users SET password = p_password_hash, session_version = session_version + 1
    WHERE id = v_user_id;
    DELETE FROM public.password_reset_challenges WHERE user_id = v_user_id;

    RETURN jsonb_build_object('status', 'reset');
END;
$$;

REVOKE ALL ON FUNCTION public.issue_password_reset(UUID, TEXT, TEXT, TEXT),
    public.complete_password_reset(UUID, TEXT, TEXT, TEXT) FROM PUBLIC, anon, authenticated;
GRANT EXECUTE ON FUNCTION public.issue_password_reset(UUID, TEXT, TEXT, TEXT),
    public.complete_password_reset(UUID, TEXT, TEXT, TEXT) TO service_role;

-- Account-owned marketplace searches.
CREATE TABLE IF NOT EXISTS public.saved_searches (
    id SERIAL PRIMARY KEY,
    user_id INT NOT NULL REFERENCES public.users(id) ON DELETE CASCADE,
    filters JSONB NOT NULL
);
CREATE INDEX IF NOT EXISTS saved_searches_owner_idx ON public.saved_searches (user_id, id DESC);
ALTER TABLE public.saved_searches ENABLE ROW LEVEL SECURITY;
REVOKE ALL ON TABLE public.saved_searches FROM PUBLIC, anon, authenticated;
GRANT SELECT, INSERT, DELETE ON TABLE public.saved_searches TO service_role;
GRANT USAGE ON SEQUENCE public.saved_searches_id_seq TO service_role;

-- Maintenance stored procedures (database administration tasks)
CREATE SCHEMA IF NOT EXISTS maintenance_private;
REVOKE ALL ON SCHEMA maintenance_private FROM PUBLIC, anon, authenticated, service_role;

-- Stored Procedure: maintenance_private.summarize_moderation_queue
-- Summarizes open moderation reports by type from public.open_moderation_queue into a session temp table.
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

    INSERT INTO pg_temp.moderation_queue_summary (
        report_type, open_reports, oldest_open_report_at
    )
    SELECT q.kind, count(*), min(q.created_at)
    FROM public.open_moderation_queue AS q
    GROUP BY q.kind;
END;
$$;

-- Stored Procedure with Exception Handling: maintenance_private.preview_expired_registration_challenges
-- Previews expired signup verification records up to the given cutoff timestamp without deleting them.
CREATE OR REPLACE PROCEDURE maintenance_private.preview_expired_registration_challenges(
    IN cutoff TIMESTAMPTZ
)
LANGUAGE plpgsql
SET search_path = ''
AS $$
DECLARE
    expired_count BIGINT;
    err_detail TEXT;
BEGIN
    IF cutoff IS NULL THEN
        RAISE EXCEPTION 'Cutoff timestamp is required.' USING ERRCODE = 'null_value_not_allowed';
    END IF;

    CREATE TEMP TABLE IF NOT EXISTS registration_cleanup_results (
        action TEXT,
        issued_at TIMESTAMPTZ,
        expires_at TIMESTAMPTZ
    ) ON COMMIT DROP;

    TRUNCATE pg_temp.registration_cleanup_results;

    INSERT INTO pg_temp.registration_cleanup_results (action, issued_at, expires_at)
    SELECT 'would delete', issued_at, expires_at
    FROM public.pending_registrations
    WHERE expires_at <= cutoff
      AND expires_at <= statement_timestamp();

    GET DIAGNOSTICS expired_count = ROW_COUNT;
    RAISE NOTICE 'Expired signup verification records: %', expired_count;
-- Exception Handling: rejects NULL cutoff timestamps cleanly and reports unexpected runtime failures.
EXCEPTION
    WHEN null_value_not_allowed THEN
        RAISE EXCEPTION 'Cutoff timestamp is required for expired registration preview.' USING ERRCODE = 'PT422';
    WHEN OTHERS THEN
        GET STACKED DIAGNOSTICS err_detail = MESSAGE_TEXT;
        RAISE EXCEPTION 'Expired registration preview failed: %', err_detail;
END;
$$;

-- Stored Procedure: maintenance_private.purge_expired_registration_challenges
-- Deletes expired signup verification records and returns the count of deleted rows.
CREATE OR REPLACE PROCEDURE maintenance_private.purge_expired_registration_challenges(
    OUT deleted_count INTEGER
)
LANGUAGE plpgsql
SET search_path = ''
AS $$
BEGIN
    DELETE FROM public.pending_registrations
    WHERE expires_at <= statement_timestamp();

    GET DIAGNOSTICS deleted_count = ROW_COUNT;
END;
$$;

REVOKE ALL ON PROCEDURE maintenance_private.summarize_moderation_queue()
    FROM PUBLIC, anon, authenticated, service_role;
REVOKE ALL ON PROCEDURE maintenance_private.preview_expired_registration_challenges(TIMESTAMPTZ)
    FROM PUBLIC, anon, authenticated, service_role;
REVOKE ALL ON PROCEDURE maintenance_private.purge_expired_registration_challenges()
    FROM PUBLIC, anon, authenticated, service_role;

-- Admin Maintenance RPC: public.admin_run_maintenance
-- Exposes the maintenance_private stored procedures and category summary view strictly to active admins.
CREATE OR REPLACE FUNCTION public.admin_run_maintenance(p_admin INT, p_action TEXT)
RETURNS JSONB
LANGUAGE plpgsql
SECURITY DEFINER
SET search_path = ''
AS $$
DECLARE
    v_deleted INTEGER := 0;
    v_moderation_queue JSONB;
    v_expired_registrations JSONB;
    v_category_inventory JSONB;
BEGIN
    IF NOT EXISTS (
        SELECT 1 FROM public.users AS u JOIN public.roles AS r ON r.id = u.role_id
        WHERE u.id = p_admin AND u.account_status = 'Active' AND r.name = 'admin'
    ) THEN
        RAISE EXCEPTION 'Administrator access is required.' USING ERRCODE = 'PT403';
    END IF;

    IF p_action IS NULL OR p_action NOT IN ('overview', 'purge_expired_registrations') THEN
        RAISE EXCEPTION 'Invalid maintenance action.' USING ERRCODE = 'PT422';
    END IF;

    IF p_action = 'purge_expired_registrations' THEN
        CALL maintenance_private.purge_expired_registration_challenges(v_deleted);
    END IF;

    CALL maintenance_private.summarize_moderation_queue();
    SELECT COALESCE(
        jsonb_agg(jsonb_build_object(
            'report_type', report_type,
            'open_reports', open_reports,
            'oldest_open_report_at', oldest_open_report_at
        ) ORDER BY report_type),
        '[]'::JSONB
    ) INTO v_moderation_queue
    FROM pg_temp.moderation_queue_summary;

    CALL maintenance_private.preview_expired_registration_challenges(statement_timestamp());
    SELECT COALESCE(
        jsonb_agg(jsonb_build_object(
            'action', action,
            'issued_at', issued_at,
            'expires_at', expires_at
        ) ORDER BY expires_at),
        '[]'::JSONB
    ) INTO v_expired_registrations
    FROM pg_temp.registration_cleanup_results;

    SELECT COALESCE(
        jsonb_agg(jsonb_build_object(
            'id', id,
            'name', name,
            'slug', slug,
            'total_listings', total_listings,
            'available_listings', available_listings,
            'reserved_listings', reserved_listings,
            'sold_listings', sold_listings,
            'avg_price', avg_price
        ) ORDER BY id),
        '[]'::JSONB
    ) INTO v_category_inventory
    FROM public.category_inventory_summary;

    RETURN jsonb_build_object(
        'deleted_count', v_deleted,
        'moderation_queue', v_moderation_queue,
        'expired_registrations', v_expired_registrations,
        'category_inventory', v_category_inventory
    );
END;
$$;

REVOKE ALL ON FUNCTION public.admin_run_maintenance(INT, TEXT) FROM PUBLIC, anon, authenticated;
GRANT EXECUTE ON FUNCTION public.admin_run_maintenance(INT, TEXT) TO service_role;

NOTIFY pgrst, 'reload schema';

COMMIT;
