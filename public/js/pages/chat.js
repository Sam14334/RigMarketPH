/**
 * @file public/js/pages/chat.js
 * @job Private buyer-seller messaging inbox, conversation threads, composer, and live polling
 * @dedicated-to `public/chat.php` (`body[data-page="chat"]`)
 *
 * Manages:
 * - Strict messaging viewer verification (`data-chat-viewer-id`), cross-tab session-change
 *   invalidation (`storage` event), and private DOM teardown on `pagehide`/`pageshow`
 * - Paginated conversation inbox (`chat_inbox`), active thread highlighting, and listing-context
 *   lookup (`chat_listing_context`) when starting a chat from a listing page
 * - Message history rendering (`chat_thread`), loading older messages, smart scroll preservation,
 *   and CSRF-protected idempotent sending with retry (`chat_send` + `client_message_id`)
 * - 5-second background polling paused while the tab is hidden (`visibilitychange`) and
 *   refreshed immediately when the window regains focus
 */

import { request, SESSION_CHANGE_KEY, generateClientId } from '../core/api.js';
import { initReportDialog } from './report.js';
import { updateNavigation } from '../components/navigation.js?v=20261207-2';

/**
 * Initializes the private messaging application on `chat.php`.
 */
export async function initChat() {
    const { chatCsrf, chatViewerId } = document.body.dataset;
    const params = new URLSearchParams(window.location.search);
    let conversationId = params.get('conversation')?.toLowerCase() ?? null;
    const listingId = params.get('id');
    const invalidTarget = listingId !== null && conversationId !== null;

    const $private = $('#chat-private');
    const $sessionState = $('#chat-session-state');
    const $sessionStatus = $('#chat-session-status');
    const $sessionRetry = $('#chat-session-retry');
    const $inbox = $('#chat-list');
    const $inboxStatus = $('#chat-inbox-status');
    const $inboxRetry = $('#chat-inbox-retry');
    const $inboxOlder = $('#chat-inbox-older');
    const $empty = $('#chat-empty');
    const $threadStatus = $('#chat-thread-status');
    const $threadRetry = $('#chat-thread-retry');
    const $reopenListing = $('#chat-reopen-listing');
    const $main = $('#chat-main');
    const $peer = $('#chat-peer-name');
    const $reportUser = $('#report-chat-user-btn');
    initReportDialog($reportUser[0], () => active?.canSubmitReports && conversationId ? { conversationId } : null);
    const $listingLink = $('#chat-product-link');
    const $listingTitle = $('#chat-listing-title');
    const $messages = $('#chat-messages');
    const $history = $('#chat-history');
    const historyPane = $history[0];
    const $historyOlder = $('#chat-history-older');
    const $historyStatus = $('#chat-history-status');
    const $input = $('#chat-input');
    const $send = $('#chat-form button[type="submit"]');
    const $composeStatus = $('#chat-compose-status');

    let inboxItems = new Map();
    const messages = new Map();
    let inboxBeforeId = null;
    let oldestId = null;
    let latestId = null;
    let initialThreadLoaded = false;
    let hasOlder = false;
    let draftTarget = null;
    let draft = '';
    let pending = null;
    let composerReady = false;
    let active = null;
    let pollTimer;
    let stopped = false;

    function clearPrivate() {
        stopped = true;
        clearTimeout(pollTimer);
        const previous = active;
        active = null;
        previous?.controller.abort();
        $private.addClass('hidden');
        $sessionState.removeClass('hidden');
        $sessionStatus.text('Checking your messaging session…');
        $sessionRetry.addClass('hidden');
        $input.val('').prop('disabled', true);
        $send.prop('disabled', true);
        draft = '';
        draftTarget = null;
        pending = null;
        inboxItems.clear();
        messages.clear();
        $inbox.add($messages).add($peer).add($listingTitle).add($listingLink).empty();
        $listingLink.add($reopenListing).removeAttr('href');
        $composeStatus.empty();
    }

    function invalidate() {
        clearPrivate();
        window.location.reload();
    }

    function recoverable(scope, error) {
        if (active !== scope) return false;
        if (error.status === 401 || error.status === 403) {
            invalidate();
            return false;
        }
        return true;
    }

    async function checkViewer(scope) {
        const { user } = await request('session', { cache: 'no-store', signal: scope.controller.signal });
        if (active !== scope) return null;
        if (String(user?.id) !== chatViewerId) {
            invalidate();
            return null;
        }
        scope.canSubmitReports = user.role !== 'admin';
        $reportUser.toggleClass('hidden', !scope.canSubmitReports || !conversationId);
        return user;
    }

    async function chatRequest(scope, action, { headers = {}, ...options } = {}) {
        const result = await request(action, {
            ...options,
            headers: { ...headers, 'X-Chat-Viewer-ID': chatViewerId },
            cache: 'no-store',
            signal: scope.controller.signal,
        });
        return result.data;
    }

    function renderInbox() {
        $inbox.empty();
        for (const item of inboxItems.values()) {
            const link = $('<a class="block p-3 rounded bg-slate-700/60 hover:bg-slate-700">')
                .attr('href', 'chat.php?conversation=' + encodeURIComponent(item.conversation_id))
                .append(
                    $('<span class="block text-sm font-semibold truncate">').text(item.peer_name),
                    $('<span class="block text-xs text-slate-300 truncate">').text(item.listing_title)
                );
            if (item.conversation_id === conversationId) {
                link.attr('aria-current', 'page').addClass('border-l-4 border-brand');
            }
            $inbox.append($('<li>').append(link));
        }
        $inboxStatus.text(inboxItems.size ? '' : 'No conversations yet.');
        $inboxOlder.toggleClass('hidden', !inboxBeforeId);
    }

    async function loadInbox(scope, beforeId = null, quiet = false) {
        if (quiet && scope.inboxLoading) return;
        const requestId = (scope.inboxRequest ?? 0) + 1;
        scope.inboxRequest = requestId;
        scope.inboxLoading = true;
        $inboxOlder.prop('disabled', true);
        if (!quiet) {
            $inboxRetry.addClass('hidden');
            if (!beforeId) $inboxStatus.text('Loading your conversations…');
        }
        try {
            const query = beforeId ? { before_id: beforeId } : {};
            const data = await chatRequest(scope, 'chat_inbox', { query });
            if (active !== scope || scope.inboxRequest !== requestId) return;
            if (quiet && scope.inboxPaged) {
                const refreshed = new Map(data.items.map(item => [item.conversation_id, item]));
                for (const [id, item] of inboxItems) {
                    if (!refreshed.has(id)) refreshed.set(id, item);
                }
                inboxItems = refreshed;
            } else {
                if (!beforeId) {
                    inboxItems.clear();
                    scope.inboxPaged = false;
                }
                for (const item of data.items) inboxItems.set(item.conversation_id, item);
            }
            if (!quiet || !scope.inboxPaged) inboxBeforeId = data.next_before_id;
            if (beforeId) scope.inboxPaged = true;
            $inboxRetry.addClass('hidden');
            renderInbox();
        } catch (error) {
            if (scope.inboxRequest !== requestId || !recoverable(scope, error)) return;
            if (quiet) return;
            if (!beforeId) {
                inboxItems.clear();
                inboxBeforeId = null;
                renderInbox();
            }
            $inboxStatus.text(beforeId ? 'Could not load older conversations.' : 'Could not load your conversations.');
            $inboxRetry.toggleClass('hidden', Boolean(beforeId));
        } finally {
            if (active === scope && scope.inboxRequest === requestId) {
                scope.inboxLoading = false;
                $inboxOlder.prop('disabled', false);
            }
        }
    }

    function renderHeader(context) {
        $peer.text(context.peer_name);
        $reportUser.toggleClass('hidden', !active?.canSubmitReports || !context.conversation_id);
        $listingLink.text(context.listing_title).toggleClass('hidden', !context.product_id);
        $listingTitle.text(context.listing_title).toggleClass('hidden', Boolean(context.product_id));
        if (context.product_id) {
            $listingLink.attr('href', 'details.php?id=' + context.product_id);
        } else {
            $listingLink.removeAttr('href');
        }
    }

    function renderComposer(scope) {
        const canSend = composerReady && active === scope && scope.revealed;
        $input.prop({ disabled: !canSend, readOnly: Boolean(pending) });
        $send.prop('disabled', !canSend || Boolean(scope.sending))
            .text(scope.sending ? 'Sending…' : pending ? 'Retry send' : 'Send');
        if (canSend && $input.val() !== draft) $input.val(draft);
    }

    function mergeMessages(items, scroll = 'follow') {
        let changed = false;
        for (const item of items) {
            if (messages.has(item.id)) continue;
            messages.set(item.id, item);
            changed = true;
        }
        if (!changed) return;
        const previousTop = historyPane.scrollTop;
        const previousHeight = historyPane.scrollHeight;
        const nearBottom = previousHeight - previousTop - historyPane.clientHeight < 80;
        const entries = Array.from(messages.values()).sort((a, b) => a.id - b.id);
        $messages.empty().append(entries.map(message =>
            $('<li class="flex">').addClass(message.is_mine ? 'justify-end' : 'justify-start').append(
                $('<p class="max-w-[85%] min-w-0 whitespace-pre-wrap break-words rounded-xl px-3 py-2 text-sm">')
                    .addClass(message.is_mine ? 'bg-brand text-white' : 'bg-slate-800 border border-slate-700')
                    .text(message.body)
            )
        ));
        if (scroll === 'bottom' || (scroll === 'follow' && nearBottom)) {
            historyPane.scrollTop = historyPane.scrollHeight;
        } else if (scroll === 'preserve') {
            historyPane.scrollTop = previousTop + historyPane.scrollHeight - previousHeight;
        } else {
            historyPane.scrollTop = previousTop;
        }
    }

    function selectConversation(id) {
        conversationId = id;
        draftTarget = null;
        window.history.replaceState(null, '', 'chat.php?conversation=' + encodeURIComponent(id));
        if (inboxItems.size) renderInbox();
    }

    function showThread() {
        $empty.addClass('hidden');
        $main.removeClass('hidden');
        composerReady = true;
        renderComposer(active);
    }

    function showThreadStatus(message, retry = false) {
        composerReady = false;
        $input.val('').prop('disabled', true);
        $send.prop('disabled', true);
        $main.addClass('hidden');
        $empty.removeClass('hidden');
        $threadStatus.text(message);
        $threadRetry.toggleClass('hidden', !retry);
        $reopenListing.addClass('hidden').removeAttr('href');
    }

    function showUnavailable(listing) {
        showThreadStatus(listing ? 'This listing is unavailable for messaging.' : 'This conversation is unavailable.');
        if (listing && /^[1-9]\d{0,9}$/.test(listingId)) {
            $reopenListing.attr('href', 'details.php?id=' + listingId).removeClass('hidden');
        }
    }

    function threadQuery(cursor = {}) {
        return { conversation_id: conversationId, ...cursor };
    }

    function schedulePoll(scope) {
        clearTimeout(pollTimer);
        if (!document.hidden) pollTimer = setTimeout(() => pollChat(scope), 5000);
    }

    async function catchUp(scope) {
        let more;
        do {
            const afterId = latestId;
            const query = threadQuery(afterId ? { after_id: afterId } : {});
            const data = await chatRequest(scope, 'chat_thread', { query });
            if (active !== scope) return;
            renderHeader(data.conversation);
            mergeMessages(data.messages);
            latestId = data.messages.at(-1)?.id ?? latestId;
            more = Boolean(afterId && data.has_more && latestId > afterId);
        } while (more);
        $historyStatus.text(messages.size ? '' : 'No messages yet.');
    }

    async function pollChat(scope) {
        if (active !== scope || !scope.revealed || scope.polling || document.hidden) return;
        clearTimeout(pollTimer);
        scope.polling = true;
        const readingThread = initialThreadLoaded && composerReady;
        try {
            if (readingThread) await catchUp(scope);
            else await checkViewer(scope);
        } catch (error) {
            if (!recoverable(scope, error) || !readingThread) return;
            if (error.status === 404) {
                showUnavailable(false);
            } else {
                $historyStatus.text('Could not check for new messages. Retrying…');
            }
        } finally {
            scope.polling = false;
            if (active === scope) schedulePoll(scope);
        }
    }

    async function loadTarget(scope, quiet = false) {
        if (invalidTarget) {
            showThreadStatus('Open one listing or conversation at a time.');
            return;
        }
        if (conversationId === null && listingId === null) {
            showThreadStatus('Select a conversation or start one from a listing.');
            return;
        }
        if (!quiet) showThreadStatus(scope.revealed ? 'Loading conversation…' : '');
        try {
            if (initialThreadLoaded) {
                await catchUp(scope);
                if (active !== scope) return;
                $historyOlder.prop('disabled', false);
                showThread();
                return;
            }
            if (conversationId === null) {
                const context = await chatRequest(scope, 'chat_listing_context', { query: { product_id: listingId } });
                if (active !== scope || (quiet && (conversationId !== null || scope.sending))) return;
                if (draftTarget && context.expected_seller_id !== draftTarget.expected_seller_id) {
                    showUnavailable(true);
                    return;
                }
                if (!draftTarget && context.conversation_id) {
                    selectConversation(context.conversation_id);
                } else {
                    draftTarget ??= { product_id: context.product_id, expected_seller_id: context.expected_seller_id };
                    renderHeader(context);
                    $historyStatus.text('No messages yet.');
                    showThread();
                    return;
                }
            }

            const data = await chatRequest(scope, 'chat_thread', { query: threadQuery() });
            if (active !== scope) return;
            initialThreadLoaded = true;
            oldestId = data.messages[0]?.id ?? null;
            latestId = data.messages.at(-1)?.id ?? null;
            hasOlder = data.has_more;
            $historyOlder.toggleClass('hidden', !hasOlder).prop('disabled', false);
            renderHeader(data.conversation);
            $historyStatus.text(data.messages.length ? '' : 'No messages yet.');
            showThread();
            mergeMessages(data.messages, 'bottom');
        } catch (error) {
            if (!recoverable(scope, error)) return;
            if (quiet && (conversationId !== null || scope.sending)) return;
            if (error.status === 404 || error.status === 422) {
                showUnavailable(conversationId === null);
            } else if (!quiet) {
                showThreadStatus('Could not load this conversation.', true);
            }
        }
    }

    async function loadOlder(scope) {
        $historyOlder.prop('disabled', true);
        try {
            const data = await chatRequest(scope, 'chat_thread', { query: threadQuery({ before_id: oldestId }) });
            if (active !== scope || !composerReady) return;
            oldestId = data.messages[0]?.id ?? oldestId;
            hasOlder = data.has_more;
            $historyOlder.toggleClass('hidden', !hasOlder);
            $historyStatus.text('');
            mergeMessages(data.messages, 'preserve');
        } catch (error) {
            if (recoverable(scope, error)) $historyStatus.text('Could not load older messages.');
        } finally {
            if (active === scope) $historyOlder.prop('disabled', false);
        }
    }

    async function sendMessage(scope) {
        if (!pending) {
            const body = draft.replace(/^\p{White_Space}+|\p{White_Space}+$/gu, '');
            if (!body || [...body].length > 2000 || body.includes('\0')) {
                $composeStatus.text('Enter a message of 1 to 2,000 characters.');
                return;
            }
            const target = draftTarget ?? { conversation_id: conversationId };
            pending = { ...target, body, client_message_id: generateClientId() };
        }

        scope.sending = true;
        $composeStatus.text('');
        renderComposer(scope);
        try {
            const result = await chatRequest(scope, 'chat_send', {
                method: 'POST',
                headers: { 'Content-Type': 'application/json', 'X-CSRF-Token': chatCsrf },
                body: JSON.stringify(pending),
            });
            if (active !== scope) return;
            pending = null;
            draft = '';
            $input.val('');
            if (draftTarget) {
                selectConversation(result.conversation_id);
                await Promise.all([loadInbox(scope), loadTarget(scope)]);
            } else {
                mergeMessages([result.message], 'bottom');
                // Only thread pages advance the polling cursor.
                void pollChat(scope);
            }
        } catch (error) {
            if (active === scope && error.code === 'account_suspended') {
                pending = null;
                $composeStatus.text(error.message);
                return;
            }
            if (!recoverable(scope, error)) return;
            if (error.status === 404) {
                showUnavailable(Boolean(draftTarget));
            } else if (error.status >= 400 && error.status < 500) {
                pending = null;
                $composeStatus.text('Could not send this message. Check it and try again.');
            } else {
                $composeStatus.text('Message delivery could not be confirmed. Retry to send the same message.');
            }
        } finally {
            scope.sending = false;
            if (active === scope) renderComposer(scope);
        }
    }

    async function resume() {
        if (document.hidden || stopped || active) return;
        const scope = { controller: new AbortController(), revealed: false };
        active = scope;
        $sessionRetry.addClass('hidden');
        $sessionStatus.text('Checking your messaging session…');
        try {
            if (!await checkViewer(scope)) return;
            $sessionStatus.text(conversationId !== null || listingId !== null
                ? 'Loading conversation and inbox…' : 'Loading your conversations…');
            await Promise.all([loadInbox(scope), loadTarget(scope)]);
            if (active !== scope) return;
            const user = await checkViewer(scope);
            if (!user) return;
            updateNavigation(user);
            scope.revealed = true;
            $private.removeClass('hidden');
            $sessionState.addClass('hidden');
            historyPane.scrollTop = historyPane.scrollHeight;
            renderComposer(scope);
            schedulePoll(scope);
        } catch (error) {
            if (!recoverable(scope, error)) return;
            active = null;
            $sessionStatus.text('Could not verify your messaging session.');
            $sessionRetry.removeClass('hidden');
        }
    }

    $sessionRetry.on('click', resume);
    $inboxRetry.on('click', () => { if (active) void loadInbox(active); });
    $inboxOlder.on('click', () => { if (active && inboxBeforeId) void loadInbox(active, inboxBeforeId); });
    $threadRetry.on('click', () => { if (active) void loadTarget(active); });
    $historyOlder.on('click', () => { if (active && hasOlder) void loadOlder(active); });
    $input.on('input', () => { draft = $input.val(); });
    $('#chat-form').on('submit', event => {
        event.preventDefault();
        if (active && composerReady && !active.sending) void sendMessage(active);
    });

    function refresh() {
        if (document.hidden) return;
        if (!active) {
            void resume();
        } else if (active.revealed) {
            void loadInbox(active, null, true);
            if (draftTarget && composerReady && !active.sending) void loadTarget(active, true);
            void pollChat(active);
        }
    }

    document.addEventListener('visibilitychange', () => {
        if (document.hidden) clearTimeout(pollTimer);
        else refresh();
    });
    window.addEventListener('focus', refresh);
    window.addEventListener('storage', event => {
        const scope = active;
        if (scope && event.key === SESSION_CHANGE_KEY && event.newValue) {
            checkViewer(scope).catch(error => recoverable(scope, error));
        }
    });
    window.addEventListener('pagehide', clearPrivate);
    window.addEventListener('pageshow', event => {
        if (event.persisted) window.location.reload();
    });

    await resume();
}
