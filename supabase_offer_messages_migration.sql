-- Apply after the private chat and offers migrations.
BEGIN;

CREATE OR REPLACE FUNCTION offers_private.send_offer_message()
RETURNS TRIGGER
LANGUAGE plpgsql SECURITY DEFINER SET search_path = ''
AS $$
DECLARE
    thread_id UUID;
    message_body TEXT;
BEGIN
    INSERT INTO chat_private.conversations (product_id, listing_title, buyer_id, seller_id)
    VALUES (NEW.product_id, NEW.listing_title, NEW.buyer_id, NEW.seller_id)
    ON CONFLICT (product_id, buyer_id, seller_id) DO NOTHING;

    -- Match chat_send's conversation lock so concurrent messages are allocated
    -- and committed in order within this thread.
    SELECT c.id INTO STRICT thread_id
    FROM chat_private.conversations AS c
    WHERE c.product_id = NEW.product_id AND c.buyer_id = NEW.buyer_id AND c.seller_id = NEW.seller_id
    FOR NO KEY UPDATE;

    message_body := format(
        'I made %s of ₱%s. Open Offers to respond.',
        CASE WHEN NEW.previous_offer_id IS NULL THEN 'an offer' ELSE 'a counteroffer' END,
        to_char(NEW.amount, 'FM9,999,999,990.00')
    );
    INSERT INTO chat_private.messages (conversation_id, sender_id, receiver_id, client_message_id, body)
    VALUES (
        thread_id,
        NEW.proposer_id,
        CASE WHEN NEW.proposer_id = NEW.buyer_id THEN NEW.seller_id ELSE NEW.buyer_id END,
        gen_random_uuid(),
        message_body
    );

    RETURN NEW;
END;
$$;

REVOKE ALL ON FUNCTION offers_private.send_offer_message() FROM PUBLIC, anon, authenticated, service_role;
DROP TRIGGER IF EXISTS send_offer_message ON offers_private.offers;
-- Only new proposals send messages. Retries reuse the original offer row.
CREATE TRIGGER send_offer_message AFTER INSERT ON offers_private.offers
    FOR EACH ROW EXECUTE FUNCTION offers_private.send_offer_message();

COMMIT;
