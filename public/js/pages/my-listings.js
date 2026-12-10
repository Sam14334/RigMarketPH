/**
 * @file public/js/pages/my-listings.js
 * @job Seller's "My Listings" dashboard (pagination, status changes, and deletion)
 * @dedicated-to `public/my_listings.php` (`body[data-page="my-listings"]`)
 *
 * Manages:
 * - Paginated fetching of the signed-in seller's listings (`api.php?action=my_listings`)
 * - Inline listing status updates (`Available`, `Reserved`, `Sold`) via `set_listing_status`
 * - Listing deletion (`delete_listing`) with confirmation dialog and "Retry delete" recovery
 *   when cloud media cleanup is still pending
 */

import { request, listingMutation } from '../core/api.js';
import { LISTING_STATUSES, formatPrice, listingStatus } from '../core/catalog.js?v=20261211-1';

/**
 * Initializes the seller listings management view on `my_listings.php`.
 */
export async function initMyListings() {
    const $items = $('#my-listings-items');
    const $status = $('#my-listings-status');
    const $error = $('#my-listings-error');
    const $previous = $('#my-listings-previous');
    const $next = $('#my-listings-next');
    const $filters = $('#my-listings-filters');
    let filter = window.location.hash === '#drafts' ? 'Draft' : '';
    let page = 1;
    let requestedPage = 1;
    let hasMore = false;
    let pageRequest;

    function showError(message = '') {
        $error.text(message).toggleClass('hidden', !message);
    }

    function deleteButton(listing, $row, pending, draft = false) {
        return $('<button type="button" data-listing-delete class="text-red-300 hover:underline disabled:opacity-50">')
            .text(pending ? 'Retry delete' : 'Delete')
            .on('click', async function () {
                const prompt = draft ? 'Delete this draft?' : 'Delete this listing and its media? Private conversations and messages will be kept.';
                if (!pending && !window.confirm(prompt)) return;

                $row.find('select, button').prop('disabled', true);
                showError();
                $status.text('Deleting listing…');
                try {
                    const { data } = await listingMutation(draft ? 'delete_listing_draft' : 'delete_listing', { id: listing.id });
                    await loadPage(requestedPage);
                    if ($error.text()) return;
                    if (data.cleanup_pending) {
                        $status.text(filter ? 'Listing hidden. Open All to retry deletion.'
                            : 'Listing hidden. Retry delete to finish removing its media.');
                    } else {
                        $status.text(draft ? 'Draft deleted.' : 'Listing deleted.');
                    }
                } catch (error) {
                    await loadPage(requestedPage);
                    $row.find('select, button').prop('disabled', false);
                    showError(error.message);
                }
            });
    }

    function renderDraft(draft) {
        const $row = $('<li class="seller-listing-card">').append(
            $('<div class="seller-listing-meta">').append(
                $('<span class="seller-listing-status">').text('Draft'),
                $('<h2 class="font-semibold text-white">').text(draft.title || 'Untitled draft')
            )
        );
        return $row.append($('<div class="seller-listing-actions text-sm">').append(
            $('<a class="text-brand hover:underline">').attr('href', 'listing.php?draft=' + draft.id).text('Edit draft'),
            deleteButton(draft, $row, false, true)
        ));
    }

    function renderListing(listing) {
        let status = listingStatus(listing.status);
        const $badge = $('<span class="seller-listing-status">').text(status).attr('data-status', status);
        const $cover = $('<div class="seller-listing-cover" aria-hidden="true">')
            .append($('<i class="fas fa-image">'));
        if (listing.image) {
            $cover.append($('<img alt="" loading="lazy">')
                .one('error', function () { this.remove(); })
                .attr('src', listing.image));
        }
        const $row = $('<li class="seller-listing-card">')
            .attr('data-listing-id', listing.id)
            .append($cover, $('<div class="seller-listing-meta">').append(
                $badge,
                $('<h2 class="font-semibold text-white">').text(listing.title),
                $('<p class="font-bold text-white">').text(formatPrice(listing.price)),
                $('<p class="text-sm text-slate-300">').text([listing.condition, listing.location].filter(Boolean).join(' · '))
            ));
        if (listing.moderated_at || listing.deletion_started_at) {
            const removed = Boolean(listing.moderated_at);
            $badge.text(removed ? 'Removed by a moderator' : 'Deletion pending').attr('data-status', 'Attention');
            if (!removed) $row.append($('<div class="seller-listing-actions">').append(deleteButton(listing, $row, true)));
            return $row;
        }

        const $delete = deleteButton(listing, $row, false);
        const $select = $('<select class="bg-slate-700 border border-slate-600 rounded px-2 py-1.5 disabled:opacity-50">')
            .attr({ 'data-listing-status': '', 'aria-label': 'Status for ' + listing.title });
        const reservationUrl = 'details.php?' + new URLSearchParams({ id: listing.id, reserve: '1' });
        LISTING_STATUSES.forEach(value => $('<option>').val(value).text(value).appendTo($select));
        $select.val(status).on('change', async function () {
            if ($select.val() === 'Reserved' && status !== 'Sold') {
                $select.val(status);
                window.location.assign(reservationUrl);
                return;
            }
            $select.add($delete).prop('disabled', true);
            showError();
            $status.text('');
            try {
                const result = await listingMutation('set_listing_status', { id: listing.id, status: $select.val() });
                status = result.data.status;
                await loadPage(requestedPage);
                if (!$error.text()) {
                    $status.text(status === 'Reserved' ? 'Listing reserved. Use Manage reservation to assign a buyer.'
                        : 'Listing marked ' + status + '.');
                }
            } catch (error) {
                showError(error.message);
            } finally {
                $select.val(status).add($delete).prop('disabled', false);
            }
        });

        return $row.append($('<div class="seller-listing-actions text-sm">').append(
            $select,
            $('<a class="text-slate-300 hover:underline">').attr('href', 'details.php?id=' + listing.id).text('View'),
            $('<a class="text-slate-300 hover:underline">').attr('href', 'offers.php?product_id=' + listing.id).text('Offers'),
            $('<a class="text-brand hover:underline">').attr('href', 'listing.php?edit=' + listing.id).text('Edit'),
            status === 'Reserved' ? $('<a class="text-slate-300 hover:underline">').attr('href', reservationUrl).text('Manage reservation') : null,
            $delete
        ));
    }

    async function loadPage(targetPage) {
        requestedPage = targetPage;
        pageRequest?.abort();
        const controller = new AbortController();
        pageRequest = controller;
        showError();
        $status.text('Loading your listings…');
        $items.attr('aria-busy', 'true');
        $previous.add($next).prop('disabled', true);
        try {
            const query = { page: targetPage };
            const drafts = filter === 'Draft';
            if (filter && !drafts) query.status = filter;
            const result = await request(drafts ? 'listing_drafts' : 'my_listings', { query, signal: controller.signal });
            if (pageRequest !== controller) return;
            if (!result.data.length && targetPage > 1) {
                return await loadPage(targetPage - 1);
            }
            page = targetPage;
            hasMore = result.has_more;
            $items.empty().append(result.data.map(drafts ? renderDraft : renderListing));
            const emptyMessage = drafts ? 'You have no drafts.' : (filter ? 'No listings with this status.' : 'You have no listings yet.');
            $status.text(result.data.length ? '' : emptyMessage);
            $('#my-listings-pagination').toggleClass('hidden', page === 1 && !hasMore);
            $('#my-listings-page').text('Page ' + page);
        } catch (error) {
            if (pageRequest !== controller) return;
            $status.text('');
            showError(error.message);
        } finally {
            if (pageRequest === controller) {
                $items.attr('aria-busy', 'false');
                $previous.prop('disabled', page === 1);
                $next.prop('disabled', !hasMore);
            }
        }
    }

    $filters.on('click', '[data-status]', function () {
        if (filter === this.dataset.status) return;
        filter = this.dataset.status;
        page = 1;
        hasMore = false;
        $filters.find('[data-status]').attr('aria-pressed', 'false');
        this.setAttribute('aria-pressed', 'true');
        $items.empty();
        $('#my-listings-pagination').addClass('hidden');
        void loadPage(1);
    });
    $previous.on('click', () => loadPage(page - 1));
    $next.on('click', () => loadPage(page + 1));
    $filters.find('[data-status]').each(function () {
        this.setAttribute('aria-pressed', String(this.dataset.status === filter));
    });
    await loadPage(page);
}
