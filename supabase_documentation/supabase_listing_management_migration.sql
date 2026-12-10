-- Apply before deploying the listing management PHP and JavaScript.

BEGIN;

ALTER TABLE public.products ADD COLUMN IF NOT EXISTS deletion_started_at TIMESTAMPTZ;

UPDATE public.products SET status = 'Reserved' WHERE status = 'Pending';
UPDATE public.products SET status = 'Available' WHERE status IS NULL OR btrim(status) = '';

ALTER TABLE public.products
    ALTER COLUMN status SET DEFAULT 'Available',
    ALTER COLUMN status SET NOT NULL,
    DROP CONSTRAINT IF EXISTS products_status_check,
    ADD CONSTRAINT products_status_check CHECK (status IN ('Available', 'Reserved', 'Sold'));

DROP POLICY IF EXISTS "Public read products" ON public.products;
DROP POLICY IF EXISTS "Public read listing_images" ON public.listing_images;
DROP POLICY IF EXISTS "Public insert products" ON public.products;
DROP POLICY IF EXISTS "Public update products" ON public.products;
DROP POLICY IF EXISTS "Public insert listing_images" ON public.listing_images;

ALTER TABLE public.products ENABLE ROW LEVEL SECURITY;
ALTER TABLE public.listing_images ENABLE ROW LEVEL SECURITY;
REVOKE INSERT, UPDATE, DELETE, TRUNCATE ON TABLE public.products, public.listing_images FROM PUBLIC, anon, authenticated;
GRANT SELECT ON TABLE public.products, public.listing_images TO anon, authenticated;
GRANT SELECT, INSERT, UPDATE, DELETE ON TABLE public.products, public.listing_images TO service_role;
GRANT USAGE ON SEQUENCE public.products_id_seq, public.listing_images_id_seq TO service_role;

CREATE POLICY "Public read products" ON public.products FOR SELECT USING (deletion_started_at IS NULL);
CREATE POLICY "Public read listing_images" ON public.listing_images FOR SELECT USING (
    EXISTS (
        SELECT 1 FROM public.products
        WHERE products.id = listing_images.product_id AND products.deletion_started_at IS NULL
    )
);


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

NOTIFY pgrst, 'reload schema';

COMMIT;
