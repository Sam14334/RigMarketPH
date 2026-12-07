-- Assign the RigMarketPH seed listings to test user 1 and remove test listing 31.
-- Run against the Supabase project bwtggiazgqmcwxxrzswl.

BEGIN;

DO $$
DECLARE
    seed_owner_id CONSTANT INT := 1;
    test_listing_id CONSTANT INT := 31;
    test_image_pattern CONSTANT TEXT := 'https://gitsupport.co.uk/%';
    test_listing RECORD;
    assigned_count INT;
    deleted_count INT := 0;
BEGIN
    PERFORM id FROM public.users WHERE id = seed_owner_id FOR KEY SHARE;
    IF NOT FOUND THEN
        RAISE EXCEPTION 'Seed owner ID must identify an existing user.';
    END IF;

    PERFORM id FROM public.products WHERE id BETWEEN 1 AND 29 ORDER BY id FOR UPDATE;

    SELECT id, title, image INTO test_listing
    FROM public.products WHERE id = test_listing_id FOR UPDATE;

    IF FOUND THEN
        IF test_listing.title IS DISTINCT FROM 'asfasfasdf'
            OR COALESCE(test_listing.image, '') NOT LIKE test_image_pattern THEN
            RAISE EXCEPTION 'Product 31 does not match the reviewed test listing.';
        END IF;

        PERFORM id FROM public.listing_images WHERE product_id = test_listing_id FOR UPDATE;

        IF EXISTS (
            SELECT 1 FROM public.listing_images
            WHERE product_id = test_listing_id
                AND (COALESCE(storage_path, '') <> '' OR COALESCE(image_url, '') NOT LIKE test_image_pattern)
        ) THEN
            RAISE EXCEPTION 'Product 31 has unexpected gallery media.';
        END IF;

        IF EXISTS (SELECT 1 FROM public.messages WHERE product_id = test_listing_id) THEN
            RAISE EXCEPTION 'Product 31 has linked messages.';
        END IF;
    END IF;

    UPDATE public.products
    SET user_id = seed_owner_id
    WHERE id BETWEEN 1 AND 29 AND user_id IS NULL;
    GET DIAGNOSTICS assigned_count = ROW_COUNT;

    IF test_listing.id IS NOT NULL THEN
        DELETE FROM public.products WHERE id = test_listing_id;
        GET DIAGNOSTICS deleted_count = ROW_COUNT;
    END IF;

    RAISE NOTICE 'Assigned % seed listings and deleted % test listing.', assigned_count, deleted_count;
END;
$$;

COMMIT;
