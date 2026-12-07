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
import { LISTING_STATUSES, formatPrice, listingStatus } from '../core/catalog.js';

/**
 * Initializes the seller listings management view on `my_listings.php`.
 */
export async function initMyListings() {
    const $items = $('#my-listings-items');
    const $status = $('#my-listings-status');
    const $error = $('#my-listings-error');
    const $previous = $('#my-listings-previous');
    const $next = $('#my-listings-next');
    let page = 1;
    let hasMore = false;

    function showError(message = '') {
        $error.text(message).toggleClass('hidden', !message);
    }

    function deleteButton(listing, $row, pending) {
        return $('<button type="button" data-listing-delete class="text-red-300 hover:underline disabled:opacity-50">')
            .text(pending ? 'Retry delete' : 'Delete')
            .on('click', async function () {
                if (!pending && !window.confirm('Delete this listing and its media? Private conversations and messages will be kept.')) return;

                $row.find('select, button').prop('disabled', true);
                showError();
                $status.text('Deleting listing…');
                try {
                    const { data } = await listingMutation('delete_listing', { id: listing.id });
                    if (data.cleanup_pending) {
                        $row.replaceWith(renderListing({ ...listing, deletion_started_at: true }));
                        $status.text('Listing hidden. Retry delete to finish removing its media.');
                        return;
                    }

                    $row.remove();
                    await loadPage(page);
                    if (!$error.text()) $status.text('Listing deleted.');
                } catch (error) {
                    await loadPage(page);
                    $row.find('select, button').prop('disabled', false);
                    showError(error.message);
                }
            });
    }

    function renderListing(listing) {
        const $row = $('<li class="bg-slate-800 border border-slate-700 rounded-lg p-4 flex flex-wrap justify-between items-center gap-3">')
            .attr('data-listing-id', listing.id)
            .append($('<div>').append(
                $('<h2 class="font-semibold text-white">').text(listing.title),
                $('<p class="text-sm text-slate-300">').text(formatPrice(listing.price))
            ));
        if (listing.moderated_at) {
            return $row.append($('<span class="text-yellow-300 text-sm">').text('Removed by a moderator'));
        }
        if (listing.deletion_started_at) {
            return $row.append($('<div class="flex flex-wrap items-center gap-3 text-sm">').append(
                $('<span class="text-yellow-300">').text('Deletion pending'),
                deleteButton(listing, $row, true)
            ));
        }

        let status = listingStatus(listing.status);
        const $delete = deleteButton(listing, $row, false);
        const $select = $('<select class="bg-slate-700 border border-slate-600 rounded px-2 py-1.5 disabled:opacity-50">')
            .attr({ 'data-listing-status': '', 'aria-label': 'Status for ' + listing.title });
        LISTING_STATUSES.forEach(value => $('<option>').val(value).text(value).appendTo($select));
        $select.val(status).on('change', async function () {
            $select.add($delete).prop('disabled', true);
            showError();
            $status.text('');
            try {
                const result = await listingMutation('set_listing_status', { id: listing.id, status: $select.val() });
                status = result.data.status;
                $status.text('Listing marked ' + status + '.');
            } catch (error) {
                showError(error.message);
            } finally {
                $select.val(status).add($delete).prop('disabled', false);
            }
        });

        return $row.append($('<div class="flex flex-wrap items-center gap-3 text-sm">').append(
            $select,
            $('<a class="text-slate-300 hover:underline">').attr('href', 'details.php?id=' + listing.id).text('View'),
            $('<a class="text-slate-300 hover:underline">').attr('href', 'offers.php?product_id=' + listing.id).text('Offers'),
            $('<a class="text-brand hover:underline">').attr('href', 'listing.php?edit=' + listing.id).text('Edit'),
            $delete
        ));
    }

    async function loadPage(targetPage) {
        showError();
        $status.text('Loading your listings…');
        $items.attr('aria-busy', 'true');
        $previous.add($next).prop('disabled', true);
        try {
            const result = await request('my_listings', { query: { page: targetPage } });
            if (!result.data.length && targetPage > 1) {
                return await loadPage(targetPage - 1);
            }
            page = targetPage;
            hasMore = result.has_more;
            $items.empty().append(result.data.map(renderListing));
            $status.text(result.data.length ? '' : 'You have no listings yet.');
            $('#my-listings-pagination').toggleClass('hidden', page === 1 && !hasMore);
            $('#my-listings-page').text('Page ' + page);
        } catch (error) {
            $status.text('');
            showError(error.message);
        } finally {
            $items.attr('aria-busy', 'false');
            $previous.prop('disabled', page === 1);
            $next.prop('disabled', !hasMore);
        }
    }

    $previous.on('click', () => loadPage(page - 1));
    $next.on('click', () => loadPage(page + 1));
    await loadPage(page);
}
