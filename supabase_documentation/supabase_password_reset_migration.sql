-- Run on databases that already have signup verification and account moderation.
BEGIN;

-- PASSWORD RECOVERY
CREATE TABLE IF NOT EXISTS public.password_reset_challenges (
    id UUID PRIMARY KEY,
    user_id INT NOT NULL REFERENCES public.users(id) ON DELETE CASCADE,
    session_version INT NOT NULL,
    code_digest TEXT NOT NULL,
    expires_at TIMESTAMPTZ NOT NULL,
    failed_attempts SMALLINT NOT NULL DEFAULT 0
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

NOTIFY pgrst, 'reload schema';

COMMIT;
