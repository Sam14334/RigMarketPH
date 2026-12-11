BEGIN;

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
EXCEPTION
    WHEN foreign_key_violation THEN
        GET STACKED DIAGNOSTICS failed_constraint = CONSTRAINT_NAME;
        IF failed_constraint = 'products_category_id_fkey' THEN
            RAISE EXCEPTION 'The selected listing category no longer exists.' USING ERRCODE = 'PT422';
        END IF;
        RAISE;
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

NOTIFY pgrst, 'reload schema';

COMMIT;
