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
    price NUMERIC(12, 2) NOT NULL,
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
REVOKE ALL ON TABLE public.users, public.products, public.listing_images, public.inquiries
    FROM PUBLIC, anon, authenticated;
GRANT SELECT, INSERT, UPDATE ON TABLE public.users TO service_role;
GRANT SELECT, INSERT, UPDATE, DELETE ON TABLE public.products, public.listing_images, public.inquiries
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

-- Publish the listing and its gallery in the same transaction.
CREATE OR REPLACE FUNCTION public.create_listing_with_media(p_product JSONB, p_media JSONB)
RETURNS JSONB
LANGUAGE plpgsql
SECURITY INVOKER
SET search_path = ''
AS $$
DECLARE
    saved_product public.products%ROWTYPE;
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
        user_id, title, price, category_id, condition, location, specs, description, image, seller_name, date_posted
    )
    SELECT user_id, title, price, category_id, condition, location, specs, description, image, seller_name, date_posted
    FROM jsonb_populate_record(NULL::public.products, p_product)
    RETURNING * INTO saved_product;

    INSERT INTO public.listing_images (
        product_id, image_url, storage_path, media_type, is_primary, display_order, alt_text
    )
    SELECT saved_product.id, image_url, storage_path, media_type, is_primary, display_order, alt_text
    FROM jsonb_populate_recordset(NULL::public.listing_images, p_media);

    RETURN to_jsonb(saved_product);
END;
$$;

REVOKE ALL ON FUNCTION public.create_listing_with_media(JSONB, JSONB) FROM PUBLIC, anon, authenticated;
GRANT EXECUTE ON FUNCTION public.create_listing_with_media(JSONB, JSONB) TO service_role;

COMMIT;
