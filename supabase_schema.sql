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

-- 6. MESSAGES TABLE (Buyer-Seller Inquiries / Chat)
CREATE TABLE IF NOT EXISTS public.messages (
    id SERIAL PRIMARY KEY,
    product_id INT REFERENCES public.products(id) ON DELETE CASCADE,
    sender_name VARCHAR(100) NOT NULL,
    message TEXT NOT NULL,
    created_at TIMESTAMPTZ NOT NULL DEFAULT NOW()
);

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
ALTER TABLE public.messages ENABLE ROW LEVEL SECURITY;

-- Private data and writes go through the PHP server.
REVOKE ALL ON TABLE public.roles FROM PUBLIC, anon, authenticated;
GRANT SELECT ON TABLE public.roles TO service_role;
REVOKE ALL ON TABLE public.users, public.products, public.listing_images, public.inquiries, public.messages
    FROM PUBLIC, anon, authenticated;
GRANT SELECT, INSERT, UPDATE ON TABLE public.users TO service_role;
GRANT SELECT, INSERT, UPDATE, DELETE ON TABLE public.products, public.listing_images, public.inquiries, public.messages
    TO service_role;
GRANT USAGE ON SEQUENCE public.users_id_seq, public.products_id_seq, public.listing_images_id_seq,
    public.inquiries_id_seq, public.messages_id_seq TO service_role;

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
DROP POLICY IF EXISTS "Public read messages" ON public.messages;
DROP POLICY IF EXISTS "Public insert products" ON public.products;
DROP POLICY IF EXISTS "Public update products" ON public.products;
DROP POLICY IF EXISTS "Public insert listing_images" ON public.listing_images;
DROP POLICY IF EXISTS "Public insert inquiries" ON public.inquiries;
DROP POLICY IF EXISTS "Public insert messages" ON public.messages;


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
