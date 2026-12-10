/**
 * @file public/js/pages/listing-edit.js
 * @job Edit existing seller listing form
 * @dedicated-to `public/listing.php?edit=<id>` (`body[data-page="edit-listing"]`)
 *
 * Manages:
 * - Loading the seller's owned listing (`owned_listing`) and categories in parallel
 * - Pre-filling `#listing-form` fields (title, category, price, condition, location,
 *   specs, description) and unlocking `#listing-edit-fields`
 * - Submitting CSRF-protected `update_listing` changes and redirecting to `my_listings.php`
 */

import { request, listingMutation } from '../core/api.js';
import { loadCategories } from '../core/catalog.js?v=20261211-1';

/**
 * Initializes the edit-listing form on `listing.php?edit=<id>`.
 */
export async function initEditListing() {
    const $form = $('#listing-form');
    const $submit = $form.find('button[type="submit"]');
    const $status = $('#listing-edit-status');
    const $error = $('#listing-edit-error');
    const $category = $('#post-category');
    const $condition = $('#post-condition');
    const id = Number(document.body.dataset.listingId);
    const fields = {
        title: '#post-title',
        category_id: '#post-category',
        price: '#post-price',
        condition: '#post-condition',
        location: '#post-location',
        specs: '#post-specs',
        description: '#post-description',
    };

    try {
        const [{ data: listing }, categories] = await Promise.all([
            request('owned_listing', { query: { id } }),
            loadCategories(),
        ]);
        if (!categories.length) throw new Error('Listing categories are unavailable.');
        categories.forEach(category => $('<option>').val(category.id).text(category.name).appendTo($category));
        if (!$condition.find('option').toArray().some(option => option.value === listing.condition)) {
            $('<option>').val(listing.condition).text(listing.condition).appendTo($condition);
        }
        Object.entries(fields).forEach(([field, selector]) => $(selector).val(listing[field] ?? ''));
        $('#post-negotiable').prop('checked', listing.negotiable === true);
        $category.prop('disabled', false);
        $('#listing-edit-fields').prop('disabled', false);
        $submit.prop('disabled', false);
        $status.text('');
    } catch (error) {
        $status.text('');
        $error.text(error.message).removeClass('hidden');
        return;
    }

    $form.on('submit', async function (event) {
        event.preventDefault();
        if ($submit.prop('disabled')) return;
        $submit.prop('disabled', true);
        $status.text('Saving changes…');
        $error.text('').addClass('hidden');
        const payload = { id };
        Object.entries(fields).forEach(([field, selector]) => {
            payload[field] = String($(selector).val() ?? '').trim();
        });
        payload.negotiable = $('#post-negotiable').prop('checked');
        try {
            await listingMutation('update_listing', payload);
            window.location.href = 'my_listings.php';
        } catch (error) {
            $status.text('');
            $error.text(error.message).removeClass('hidden');
            $submit.prop('disabled', false);
        }
    });
}
