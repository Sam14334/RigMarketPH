BEGIN;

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

NOTIFY pgrst, 'reload schema';

COMMIT;
