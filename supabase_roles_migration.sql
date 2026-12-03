-- Normalize roles on existing databases. Apply with the PHP update that reads
-- users.role_id through the roles relationship.

BEGIN;

CREATE TABLE IF NOT EXISTS public.roles (
    id INT PRIMARY KEY,
    name VARCHAR(20) NOT NULL UNIQUE
);

INSERT INTO public.roles (id, name) VALUES
(1, 'user'),
(2, 'admin')
ON CONFLICT (id) DO UPDATE SET name = EXCLUDED.name;

ALTER TABLE public.roles ENABLE ROW LEVEL SECURITY;
REVOKE ALL ON TABLE public.roles FROM PUBLIC, anon, authenticated;
GRANT SELECT ON TABLE public.roles TO service_role;

ALTER TABLE public.users ADD COLUMN IF NOT EXISTS role_id INT;

DO $$
BEGIN
    IF EXISTS (
        SELECT 1 FROM information_schema.columns
        WHERE table_schema = 'public' AND table_name = 'users' AND column_name = 'role'
    ) THEN
        UPDATE public.users
        SET role_id = (
            SELECT id FROM public.roles WHERE name = COALESCE(users.role, 'user')
        );
    ELSE
        UPDATE public.users SET role_id = 1 WHERE role_id IS NULL;
    END IF;
END;
$$;

ALTER TABLE public.users
    ALTER COLUMN role_id SET DEFAULT 1,
    ALTER COLUMN role_id SET NOT NULL,
    DROP CONSTRAINT IF EXISTS users_role_id_fkey,
    ADD CONSTRAINT users_role_id_fkey FOREIGN KEY (role_id) REFERENCES public.roles(id),
    DROP COLUMN IF EXISTS role;

NOTIFY pgrst, 'reload schema';

COMMIT;
