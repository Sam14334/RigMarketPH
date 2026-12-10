import { generateClientId, request, SESSION_CHANGE_KEY } from '../core/api.js';
import { formatPrice } from '../core/catalog.js?v=20261210-2';
import { avatarMarkup } from '../components/avatar.js';

function offerHeaders(viewer) {
    return { 'X-Offer-Viewer': viewer };
}

function offerStorageAvailable() {
    try {
        window.localStorage.getItem(SESSION_CHANGE_KEY);
        return true;
    } catch {
        return false;
    }
}

function formatOfferPrice(amount) {
    return '₱ ' + Number(amount).toLocaleString('en-PH', { minimumFractionDigits: 2, maximumFractionDigits: 2 });
}

function offerMutation(viewer, token, action, body) {
    return request(action, {
        method: 'POST',
        headers: {
            ...offerHeaders(viewer),
            'Content-Type': 'application/json',
            'X-CSRF-Token': token,
        },
        body: JSON.stringify(body),
    });
}

function offerDialog() {
    const dialog = document.querySelector('#offer-dialog');
    const form = document.querySelector('#offer-form');
    const amount = document.querySelector('#offer-amount');
    const cancel = document.querySelector('#offer-dialog-cancel');
    const submit = document.querySelector('#offer-dialog-submit');
    const error = document.querySelector('#offer-dialog-error');
    let save;
    let requestId;
    let requestedAmount;
    let busy = false;

    cancel.addEventListener('click', () => dialog.close());
    dialog.addEventListener('cancel', event => {
        if (busy) event.preventDefault();
    });
    form.addEventListener('submit', async event => {
        event.preventDefault();
        if (busy) return;
        const value = amount.value;
        if (Number(value) <= 0) {
            error.textContent = 'Enter a peso amount greater than zero.';
            amount.focus();
            return;
        }
        if (value !== requestedAmount) {
            requestId = generateClientId();
            requestedAmount = value;
        }

        error.textContent = '';
        busy = amount.disabled = submit.disabled = cancel.disabled = true;
        try {
            const destination = await save({ amount: value, request_id: requestId });
            dialog.close();
            destination.focus();
        } catch (failure) {
            error.textContent = failure.message;
        } finally {
            busy = amount.disabled = submit.disabled = cancel.disabled = false;
        }
    });

    return ({ title, context, label, onSubmit }) => {
        form.reset();
        requestedAmount = null;
        error.textContent = '';
        document.querySelector('#offer-dialog-title').textContent = title;
        document.querySelector('#offer-dialog-context').textContent = context;
        submit.textContent = label;
        save = onSubmit;
        dialog.showModal();
    };
}

export function initListingOffer(product, user) {
    if (!product.user_id) return;

    const eligibleListing = product.status === 'Available';
    const panel = document.querySelector('#listing-offers-panel');
    const login = document.querySelector('#offer-login');
    if (!user) {
        if (eligibleListing) {
            panel.classList.remove('hidden');
            login.classList.remove('hidden');
        }
        return;
    }
    if (user.account_status !== 'Active') return;

    const owner = Number(user.id) === Number(product.user_id);
    const viewer = String(user.id);
    const link = document.querySelector('#listing-offers-link');
    const items = document.querySelector('#listing-offers-items');
    const previewStatus = document.querySelector('#listing-offers-preview-status');
    const button = document.querySelector('#make-offer');
    const status = document.querySelector('#listing-offer-status');
    const dialog = document.querySelector('#offer-dialog');
    let previewRequest;
    let previewViewerCheck;
    let invalidated = false;

    link.href = 'offers.php?' + new URLSearchParams({ product_id: product.id, side: owner ? 'received' : 'sent' });
    link.classList.remove('hidden');
    panel.classList.remove('hidden');

    function clearPreview() {
        invalidated = true;
        previewRequest?.abort();
        previewViewerCheck?.abort();
        panel.classList.add('hidden');
        if (dialog.open) dialog.close();
        document.querySelector('#offer-form').reset();
        items.replaceChildren();
        previewStatus.textContent = '';
        status.textContent = '';
    }

    async function loadPreview() {
        previewRequest?.abort();
        const controller = new AbortController();
        previewRequest = controller;
        previewStatus.textContent = 'Loading offers…';
        try {
            const { data } = await request('offers_inbox', {
                query: { product_id: product.id },
                headers: offerHeaders(viewer),
                signal: controller.signal,
            });
            if (invalidated || previewRequest !== controller) return;
            items.replaceChildren(...data.slice(0, 3).map(renderPreviewOffer));
            previewStatus.textContent = data.length ? '' : 'No offers yet.';
            if (!owner && data.some(offer => offer.status === 'Pending')) button.classList.add('hidden');
        } catch (error) {
            if (invalidated || previewRequest !== controller) return;
            if (error.status === 401 || error.status === 403) clearPreview();
            else previewStatus.textContent = 'Recent offers could not be loaded.';
        }
    }

    function renderPreviewOffer(offer) {
        const row = document.createElement('li');
        const offerLink = document.createElement('a');
        offerLink.href = 'offers.php?offer_id=' + offer.id;
        offerLink.className = 'flex flex-wrap items-center justify-between gap-2 rounded-lg border border-slate-700 px-3 py-2 mt-2 hover:bg-slate-700';
        const amount = document.createElement('span');
        amount.className = 'font-bold text-white';
        amount.textContent = formatOfferPrice(offer.amount);
        const detail = document.createElement('span');
        detail.className = 'text-sm text-slate-300 break-words';
        detail.textContent = owner ? offer.peer_name + ' · ' + offer.status : offer.status;
        if (owner) {
            detail.classList.add('inline-flex', 'items-center', 'gap-2');
            $(detail).prepend(avatarMarkup(offer.peer_name, offer.photo_url));
        }
        offerLink.append(amount, detail);
        row.append(offerLink);
        return row;
    }

    window.addEventListener('storage', event => {
        if (event.key === SESSION_CHANGE_KEY) clearPreview();
    });
    window.addEventListener('pagehide', clearPreview);
    window.addEventListener('pageshow', event => {
        if (event.persisted) window.location.reload();
    });
    if (!offerStorageAvailable()) {
        function concealPreview(conceal) {
            for (const element of [panel, dialog]) {
                element.style.visibility = conceal ? 'hidden' : '';
                element.inert = conceal;
            }
        }
        document.addEventListener('visibilitychange', async () => {
            if (invalidated) return;
            previewViewerCheck?.abort();
            concealPreview(true);
            if (document.hidden) return;
            const controller = new AbortController();
            previewViewerCheck = controller;
            try {
                const { user: current } = await request('session', { cache: 'no-store', signal: controller.signal });
                if (invalidated || controller.signal.aborted) return;
                if (String(current?.id) !== viewer || current.account_status !== 'Active') clearPreview();
                else concealPreview(false);
            } catch {
                // Keep the private preview concealed until the viewer can be verified.
            } finally {
                if (previewViewerCheck === controller) previewViewerCheck = null;
            }
        });
    }
    void loadPreview();

    if (!eligibleListing || owner) return;
    const openDialog = offerDialog();
    let token;
    button.classList.remove('hidden');
    button.addEventListener('click', () => {
        openDialog({
            title: 'Make an offer',
            context: product.title + ' · Asking price ' + formatPrice(product.price),
            label: 'Send offer',
            onSubmit: async amount => {
                token ??= (await request('offer_token', { method: 'POST', headers: offerHeaders(viewer) })).token;
                await offerMutation(viewer, token, 'create_offer', {
                    product_id: product.id,
                    seller_id: product.user_id,
                    ...amount,
                });
                if (!invalidated) {
                    status.textContent = 'Offer sent. Check Offers for the seller’s response.';
                    button.classList.add('hidden');
                    void loadPreview();
                }
                return link;
            },
        });
    });
}

export function initOffers() {
    const { offerViewer: viewer, offerCsrf: token } = document.body.dataset;
    const params = new URLSearchParams(window.location.search);
    const productId = params.get('product_id');
    const history = params.get('history');
    let offerId = params.get('offer_id');
    const showListings = productId === null && offerId === null && history === null;
    const side = params.get('side') ?? (showListings ? 'received' : null);
    const $status = $('#offers-status');
    const $error = $('#offers-error');
    const $items = $('#offers-items');
    const $context = $('#offers-context');
    const $older = $('#offers-older');
    const $refresh = $('#offers-refresh');
    const openDialog = offerDialog();
    const dialog = document.querySelector('#offer-dialog');
    let cursor;
    let inboxRequest;
    let viewerCheck;
    let leaving = false;
    let saving = false;
    const storageAvailable = offerStorageAvailable();

    if (side === 'received' || side === 'sent') {
        $('#offers-views').find('[data-offer-side="' + side + '"]').attr('aria-current', 'page');
    }
    if (!showListings) {
        $('#offers-all').attr('href', 'offers.php?side=' + (side === 'sent' ? 'sent' : 'received')).removeClass('hidden');
    }
    if (showListings) $older.text('Load more listings');

    function clearRows() {
        $items.empty();
        $context.empty().addClass('hidden');
        cursor = null;
        $older.addClass('hidden');
    }

    function hideInbox() {
        leaving = true;
        viewerCheck?.abort();
        inboxRequest?.abort();
        inboxRequest = null;
        if (dialog.open) dialog.close();
        document.querySelector('#offer-form').reset();
        clearRows();
        $status.text('');
        $error.text('');
    }

    function concealOffers(conceal) {
        for (const element of [$context[0], $items[0], dialog]) {
            element.style.visibility = conceal ? 'hidden' : '';
            element.inert = conceal;
        }
    }

    async function verifyOfferViewer() {
        if (document.hidden || leaving || viewerCheck) return;
        if (!storageAvailable) concealOffers(true);
        const controller = new AbortController();
        viewerCheck = controller;
        try {
            const { user } = await request('session', { cache: 'no-store', signal: controller.signal });
            if (leaving || viewerCheck !== controller) return;
            if (String(user?.id) !== viewer || user.account_status !== 'Active') {
                hideInbox();
                window.location.reload();
                return;
            }
            if (!document.hidden) concealOffers(false);
        } catch {
            // In browsers without storage events, keep the contents covered until verified.
        } finally {
            if (viewerCheck === controller) viewerCheck = null;
        }
    }

    window.addEventListener('storage', event => {
        if (event.key === SESSION_CHANGE_KEY) {
            hideInbox();
            window.location.reload();
        }
    });
    document.addEventListener('visibilitychange', () => {
        if (document.hidden) {
            viewerCheck?.abort();
            viewerCheck = null;
            if (!storageAvailable) concealOffers(true);
        } else {
            void verifyOfferViewer();
        }
    });
    window.addEventListener('focus', verifyOfferViewer);
    window.addEventListener('pagehide', hideInbox);
    window.addEventListener('pageshow', event => {
        if (event.persisted) window.location.reload();
    });

    function reportError(error, inbox = false) {
        if (error.status === 401 || error.code === 'access_revoked' || (inbox && error.status === 403)) clearRows();
        $error.text(error.message);
    }

    async function loadOffers(append = false, confirmation = '') {
        if (leaving) return;
        inboxRequest?.abort();
        const controller = new AbortController();
        inboxRequest = controller;
        $items.attr('aria-busy', 'true');
        $items.find('button').add($older).add($refresh).prop('disabled', true);
        $error.text('');
        $status.text(showListings ? 'Loading listings with offers…' : 'Loading your offers…');
        try {
            const query = {};
            if (productId !== null) query.product_id = productId;
            if (offerId !== null) query.offer_id = offerId;
            if (history !== null) query.history = history;
            if (side !== null) query.side = side;
            if (append) query.before_id = cursor;
            const action = showListings ? 'offers_listing_groups' : 'offers_inbox';
            const result = await request(action, { query, headers: offerHeaders(viewer), signal: controller.signal });
            if (inboxRequest !== controller) return;
            if (!append) {
                $items.empty();
                const firstOffer = result.data[0];
                if (!side && firstOffer && !showListings) {
                    const offerSide = firstOffer.is_buyer ? 'sent' : 'received';
                    $('#offers-all').attr('href', 'offers.php?side=' + offerSide);
                }
                const heading = history === 'removed' ? 'Removed listings' : productId && firstOffer?.listing_title;
                $context.empty().toggleClass('hidden', !heading);
                if (heading && productId && firstOffer.product_id) {
                    $context.append($('<a class="hover:underline">').attr('href', 'details.php?id=' + firstOffer.product_id).text(heading));
                } else if (heading) {
                    $context.text(heading);
                }
            }
            $items.append(result.data.map(showListings ? renderListingGroup : renderOffer));
            cursor = result.next_before_id;
            $older.toggleClass('hidden', !cursor);
            const emptyMessage = showListings ? (side === 'sent' ? 'You haven’t made any offers yet.' : 'Your listings haven’t received any offers yet.')
                : offerId === null ? 'No offers to show.' : 'This offer is unavailable.';
            $status.text(confirmation || ($items.children().length ? '' : emptyMessage));
        } catch (error) {
            if (inboxRequest === controller) {
                $status.text(confirmation);
                reportError(error, true);
            }
        } finally {
            if (inboxRequest === controller) {
                inboxRequest = null;
                $items.attr('aria-busy', 'false');
                $items.find('button').add($older).add($refresh).prop('disabled', saving);
            }
        }
    }

    async function respond(action, offer, data, confirmation) {
        if (saving || inboxRequest) throw new Error('Wait for your offers to finish updating and try again.');
        saving = true;
        $items.find('button').add($older).add($refresh).prop('disabled', true);
        $error.text('');
        try {
            const result = await offerMutation(viewer, token, action, { offer_id: offer.id, ...data });
            if (!leaving && offerId !== null && action === 'counter_offer') {
                offerId = String(result.id);
                params.set('offer_id', offerId);
                window.history.replaceState(null, '', '?' + params);
            }
            await loadOffers(false, confirmation);
            return $status[0];
        } catch (error) {
            if (error.status === 401 || error.code === 'access_revoked') clearRows();
            throw error;
        } finally {
            saving = false;
            $items.find('button').add($older).add($refresh).prop('disabled', Boolean(inboxRequest));
        }
    }

    function renderListingGroup(group) {
        const cover = $('<span class="offer-group-cover" aria-hidden="true">')
            .append($('<i class="fas fa-tag">'));
        if (group.image) {
            cover.append($('<img alt="" loading="lazy">')
                .one('error', function () { this.remove(); }).attr('src', group.image));
        }
        const query = new URLSearchParams({ side });
        if (group.listing_id === null) query.set('history', 'removed');
        else query.set('product_id', group.listing_id);
        return $('<li>').append($('<a class="flex items-center gap-4 rounded-lg border border-slate-700 bg-slate-800 p-4 hover:bg-slate-700">')
            .attr('href', 'offers.php?' + query)
            .append(cover, $('<div class="flex-grow min-w-0">').append(
                $('<h2 class="font-bold text-white break-words">').text(group.listing_title),
                $('<p class="text-sm text-slate-300">').text(group.offer_count + (group.offer_count === 1 ? ' offer' : ' offers')),
            ), $('<i class="fas fa-chevron-right text-slate-400" aria-hidden="true">')));
    }

    function renderOffer(offer) {
        const title = offer.product_id
            ? $('<a class="hover:underline">').attr('href', 'details.php?id=' + offer.product_id).text(offer.listing_title)
            : $('<span>').text(offer.listing_title);
        const price = formatOfferPrice(offer.amount);
        const peer = (offer.is_buyer ? 'Seller · ' : 'Buyer · ') + offer.peer_name;
        const $peer = $('<span class="inline-flex items-center gap-2">')
            .append($(avatarMarkup(offer.peer_name, offer.photo_url)), $('<span>').text(peer));
        const heading = $('<h2 class="text-lg font-bold text-white break-words">');
        if (productId) heading.append($peer);
        else heading.append(title);
        let status = offer.status;
        if (status === 'Pending') {
            status = !offer.can_negotiate ? 'On hold' : (offer.can_respond ? 'Your response needed' : 'Awaiting response');
        }
        const $row = $('<li class="bg-slate-800 border border-slate-700 rounded-lg p-4">')
            .attr('data-offer-id', offer.id)
            .append(
                $('<div class="flex flex-wrap items-start justify-between gap-3">').append(
                    $('<div class="min-w-0">').append(
                        heading,
                        productId ? null : $('<p class="text-sm text-slate-300 break-words">').append($peer),
                    ),
                    $('<span class="rounded bg-slate-700 px-3 py-1 text-sm font-semibold">')
                        .text(status),
                ),
                $('<p class="mt-3 text-xl font-bold text-white">').text(price),
                $('<p class="text-sm text-slate-400">')
                    .text((offer.is_counter ? 'Counteroffer' : 'Offer') + (offer.is_proposer ? ' you sent' : ' you received')),
            );
        if (offerId !== null && offer.product_id) {
            $row.append($('<a class="inline-block mt-3 text-sm text-slate-300 hover:underline">')
                .attr('href', 'offers.php?' + new URLSearchParams({ product_id: offer.product_id, side: offer.is_buyer ? 'sent' : 'received' }))
                .text('View offers for this listing'));
        }
        if (offer.status !== 'Pending') return $row;

        const $actions = $('<div class="mt-4 flex flex-wrap gap-2">');
        const actionButton = (label, handler, classes = 'border border-slate-600') =>
            $('<button type="button" class="px-3 py-2 rounded text-sm font-semibold disabled:opacity-50">')
                .addClass(classes).text(label).on('click', handler);
        const change = (action, confirmation) => async () => {
            try {
                const destination = await respond(action, offer, {}, confirmation);
                destination.focus();
            } catch (error) {
                reportError(error);
            }
        };

        if (offer.can_respond && offer.can_negotiate) {
            $actions.append(
                actionButton('Accept', change('accept_offer', 'Offer accepted. The listing is reserved.'), 'bg-brand hover:bg-brandDark text-white'),
                actionButton('Counter', () => openDialog({
                    title: 'Make a counteroffer',
                    context: offer.listing_title + ' · Current offer ' + price,
                    label: 'Send counteroffer',
                    onSubmit: data => respond('counter_offer', offer, data, 'Counteroffer sent.'),
                })),
            );
        }
        if (offer.can_respond) {
            $actions.append(actionButton('Decline', change('decline_offer', 'Offer declined.')));
        }
        if (offer.is_buyer) {
            $actions.append(actionButton('Withdraw', change('withdraw_offer', 'Offer withdrawn.')));
        }
        if (!offer.can_negotiate) {
            $row.append($('<p class="mt-2 text-sm text-slate-400">').text('This offer is unavailable for acceptance or counteroffers.'));
        }
        return $actions.children().length ? $row.append($actions) : $row;
    }

    $refresh.on('click', () => {
        if (!storageAvailable) void verifyOfferViewer();
        void loadOffers();
    });
    $older.on('click', () => loadOffers(true));
    return loadOffers();
}
