import { request } from '../core/api.js';
import { generateProductCard } from '../core/catalog.js?v=20261211-1';
import { avatarContents } from '../components/avatar.js';

export async function initSeller() {
    const id = new URLSearchParams(window.location.search).get('id');
    const $profile = $('#seller-profile');
    const $avatar = $('#seller-avatar');
    const $status = $('#seller-status');
    const $error = $('#seller-error');
    const $listings = $('#seller-listings');
    const $more = $('#seller-more');
    const $retry = $('#seller-retry');
    let cursor = null;
    let loading = false;

    async function loadProfile(beforeId = null) {
        if (loading) return;
        loading = true;
        $listings.attr('aria-busy', 'true');
        $more.prop('disabled', true);
        $retry.addClass('hidden');
        $error.empty().addClass('hidden');
        $status.text(beforeId === null ? 'Loading seller profile…' : 'Loading more listings…');

        try {
            const query = { id };
            if (beforeId !== null) query.before_id = beforeId;
            const { data } = await request('seller_profile', { query });
            const { name, photo_url: photoUrl } = data.seller;
            $('#seller-name').text(name);
            $avatar.html(avatarContents(name, photoUrl));
            $profile.add('#seller-listings-heading').removeClass('hidden');
            document.title = 'RigMarket PH - ' + name;

            if (beforeId === null) $listings.empty();
            $listings.append(data.listings.map(generateProductCard).join(''));
            cursor = data.next_before_id;
            $more.toggleClass('hidden', cursor === null);
            $status.text(data.listings.length ? '' : 'No more listings to show.');
        } catch (error) {
            $status.text('');
            if (error.status === 404 || error.status === 422) {
                $profile.add('#seller-listings-heading').addClass('hidden');
                $listings.empty();
                $more.addClass('hidden');
                $error.text('Seller profile unavailable.').removeClass('hidden');
            } else {
                $error.text(error.message).removeClass('hidden');
                if (beforeId === null) $retry.removeClass('hidden');
            }
        } finally {
            loading = false;
            $listings.attr('aria-busy', 'false');
            $more.prop('disabled', false);
        }
    }

    $more.on('click', () => loadProfile(cursor));
    $retry.on('click', () => loadProfile());
    await loadProfile();
}
