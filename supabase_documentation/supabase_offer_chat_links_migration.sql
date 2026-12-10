-- Apply after the private chat and offers migrations.
BEGIN;

ALTER TABLE chat_private.messages ADD COLUMN IF NOT EXISTS offer_id INT;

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

-- Link legacy automatic messages only when the transaction timestamp, participants,
-- conversation and exact generated text identify one offer and one message.
WITH legacy_matches AS (
    SELECT m.id AS message_id, o.id AS offer_id,
           count(*) OVER (PARTITION BY m.id) AS matching_offers,
           count(*) OVER (PARTITION BY o.id) AS matching_messages
    FROM offers_private.offers AS o
    JOIN chat_private.conversations AS c
      ON c.product_id = o.product_id AND c.buyer_id = o.buyer_id AND c.seller_id = o.seller_id
    JOIN chat_private.messages AS m
      ON m.conversation_id = c.id AND m.created_at = o.created_at AND m.sender_id = o.proposer_id
      AND m.receiver_id = CASE WHEN o.proposer_id = o.buyer_id THEN o.seller_id ELSE o.buyer_id END
      AND m.body = format(
          'I made %s of ₱%s. Open Offers to respond.',
          CASE WHEN o.previous_offer_id IS NULL THEN 'an offer' ELSE 'a counteroffer' END,
          to_char(o.amount, 'FM9,999,999,990.00')
      )
    WHERE m.offer_id IS NULL
)
UPDATE chat_private.messages AS m SET offer_id = matched.offer_id
FROM legacy_matches AS matched
WHERE m.id = matched.message_id AND matched.matching_offers = 1 AND matched.matching_messages = 1;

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
DROP TRIGGER IF EXISTS send_offer_message ON offers_private.offers;
CREATE TRIGGER send_offer_message AFTER INSERT ON offers_private.offers
    FOR EACH ROW EXECUTE FUNCTION offers_private.send_offer_message();

DROP TRIGGER IF EXISTS send_accepted_offer_message ON offers_private.offers;
CREATE TRIGGER send_accepted_offer_message AFTER UPDATE OF status ON offers_private.offers
    FOR EACH ROW WHEN (OLD.status = 'Pending' AND NEW.status = 'Accepted')
    EXECUTE FUNCTION offers_private.send_offer_message();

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

DROP FUNCTION IF EXISTS public.offers_inbox(INT, INT, INT);

CREATE OR REPLACE FUNCTION public.offers_inbox(
    p_actor_id INT, p_product_id INT, p_before_id INT, p_offer_id INT DEFAULT NULL
)
RETURNS JSONB
LANGUAGE plpgsql STABLE SECURITY DEFINER SET search_path = ''
AS $$
DECLARE
    result JSONB;
BEGIN
    IF NOT EXISTS (SELECT 1 FROM public.users WHERE id = p_actor_id AND account_status = 'Active') THEN
        RETURN jsonb_build_object('ok', false, 'code', 'account_restricted');
    END IF;

    WITH page AS (
        SELECT o.id, p.id AS product_id, o.listing_title, o.amount::TEXT, o.status,
               o.created_at, o.previous_offer_id IS NOT NULL AS is_counter,
               o.buyer_id = p_actor_id AS is_buyer, o.proposer_id = p_actor_id AS is_proposer,
               CASE WHEN o.buyer_id = p_actor_id THEN seller.name ELSE buyer.name END AS peer_name,
               o.status = 'Pending' AND o.proposer_id <> p_actor_id AS can_respond,
               coalesce(p.status = 'Available' AND buyer.account_status = 'Active'
                        AND seller.account_status = 'Active', false) AS can_negotiate
        FROM offers_private.offers AS o
        JOIN public.users AS buyer ON buyer.id = o.buyer_id
        JOIN public.users AS seller ON seller.id = o.seller_id
        LEFT JOIN public.products AS p ON p.id = o.product_id AND p.user_id = o.seller_id
            AND p.deletion_started_at IS NULL AND p.moderated_at IS NULL
        WHERE p_actor_id IN (o.buyer_id, o.seller_id)
            AND (p_product_id IS NULL OR o.product_id = p_product_id)
            AND (p_before_id IS NULL OR o.id < p_before_id)
            AND (p_offer_id IS NULL OR o.id = p_offer_id)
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

REVOKE ALL ON FUNCTION public.offers_inbox(INT, INT, INT, INT) FROM PUBLIC, anon, authenticated;
GRANT EXECUTE ON FUNCTION public.offers_inbox(INT, INT, INT, INT) TO service_role;

NOTIFY pgrst, 'reload schema';
COMMIT;
