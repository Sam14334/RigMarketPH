/**
 * @file public/js/pages/details.js
 * @job Listing detail view, image/video gallery switcher, and related listings
 * @dedicated-to `public/details.php` (`body[data-page="details"]`)
 *
 * Manages:
 * - Fetching a single listing by URL `?id=` and displaying full specs, pricing, seller info,
 *   location, status badge, and "Chat Seller" link (`#chat-seller-btn`)
 * - Multi-media gallery (`#detail-image`, `#detail-video`, thumbnail strip in `#detail-media-column`)
 * - Loading and rendering related listings in the same category (`#similar-listings-grid`)
 *   and other categories (`#other-listings-grid`)
 */

import {
    loadProducts,
    loadProduct,
    currentProductId,
    formatPrice,
    listingStatus,
    generateProductCard,
} from '../core/catalog.js?v=20261211-1';
import { initReportDialog } from './report.js';
import { initListingOffer } from './offers.js?v=20261210-2';
import { avatarContents } from '../components/avatar.js';
import { getSession, request } from '../core/api.js';
import { initListingReservation } from '../components/reservation.js?v=20261210-2';

function renderGallery(product) {
    const mediaItems = [...(product.listing_images ?? [])].sort((a, b) => {
        if (Boolean(a.is_primary) !== Boolean(b.is_primary)) {
            return a.is_primary ? -1 : 1;
        }
        return (a.display_order ?? 0) - (b.display_order ?? 0);
    });
    const mainImage = $('#detail-image').attr('alt', product.title);
    const backdrop = $('#detail-image-backdrop');
    const mainVideo = $('#detail-video');
    const primaryItem = mediaItems.find(item => item.is_primary && (item.media_type || 'image') === 'image')
        || mediaItems.find(item => (item.media_type || 'image') === 'image');
    const initialImage = primaryItem?.image_url || product.image;

    function showImage(url) {
        if (mainVideo.length && mainVideo[0]) {
            mainVideo[0].pause();
            mainVideo.addClass('hidden');
        }
        if (url) {
            mainImage.attr('src', url);
            backdrop.attr('src', url).removeClass('hidden');
        }
        mainImage.removeClass('hidden');
    }

    function showVideo(url) {
        mainImage.add(backdrop).addClass('hidden');
        if (mainVideo.attr('src') !== url) {
            mainVideo.attr('src', url);
        }
        mainVideo.removeClass('hidden');
    }

    showImage(initialImage);
    if (mediaItems.length < 2) return;

    const strip = $('<div class="flex flex-wrap gap-2 p-3 w-full bg-slate-950/80 justify-center border-t border-slate-700">');
    mediaItems.forEach((item, idx) => {
        const isVideo = (item.media_type || 'image') === 'video';
        const isInitial = (!isVideo && item.image_url === initialImage) || (idx === 0 && !initialImage);
        const thumb = $('<button type="button" class="relative rounded border-2 overflow-hidden transition focus:outline-none">')
            .addClass(isInitial ? 'border-brand' : 'border-slate-700 hover:border-brand');

        if (isVideo) {
            thumb.attr('aria-label', 'Play listing video').append(
                $('<div class="w-14 h-14 bg-slate-800 flex flex-col items-center justify-center text-white">').append(
                    $('<i class="fas fa-play-circle text-brand text-xl"></i>'),
                    $('<span class="text-[10px] font-semibold text-slate-300 mt-0.5">Video</span>')
                )
            );
        } else {
            thumb.append(
                $('<img class="w-14 h-14 object-cover block">').attr({ src: item.image_url, alt: item.alt_text || product.title })
            );
        }

        thumb.on('click', () => {
            strip.children().removeClass('border-brand').addClass('border-slate-700');
            thumb.addClass('border-brand').removeClass('border-slate-700');
            if (isVideo) {
                showVideo(item.image_url);
            } else {
                showImage(item.image_url);
            }
        });
        strip.append(thumb);
    });

    $('#detail-media-column').append(strip);
}

function renderRelated(products, product) {
    const relatedLimit = 4;
    const others = products.filter(item => String(item.id) !== String(product.id));
    const similar = others.filter(item => item.category === product.category).slice(0, relatedLimit);
    const different = others.filter(item => item.category !== product.category).slice(0, relatedLimit);

    $('#similar-category-name').text(product.category);
    if (similar.length) {
        $('#similar-listings-grid').html(similar.map(generateProductCard).join(''));
        $('#similar-group').removeClass('hidden');
    }
    if (different.length) {
        $('#other-listings-grid').html(different.map(generateProductCard).join(''));
        $('#other-group').removeClass('hidden');
    }
    if (similar.length || different.length) $('#similar-listings-section').removeClass('hidden');
}

/**
 * Initializes the product details page on `details.php`.
 */
export async function initDetails() {
    const id = currentProductId();
    const moderationView = new URLSearchParams(window.location.search).get('moderation') === '1';
    const product = id && await (moderationView
        ? request('admin_listing', { query: { id } }).then(result => result.data)
        : loadProduct(id)).catch(() => null);
    if (!product) {
        $('#details-error').removeClass('hidden');
        return;
    }

    $('#detail-title').text(product.title);
    $('#detail-price').text(formatPrice(product.price));
    $('#detail-negotiable').toggleClass('hidden', product.negotiable !== true);
    $('#detail-category').text(product.category);
    $('#detail-specs').text(product.specs);
    $('#detail-description').text(product.description || 'No additional details provided.');
    $('#detail-date').text('Posted on: ' + (product.date_posted || product.datePosted || 'Unknown date'));
    $('#detail-condition').text(product.condition);
    $('#detail-brand').text(product.brand || 'Other');
    const sellerName = product.seller_name || product.sellerName || 'Anonymous User';
    const sellerId = Number(product.user_id);
    $('#detail-seller-avatar').html(avatarContents(sellerName, product.seller_photo_url));
    $('#detail-seller').text(sellerName);
    if (!moderationView && Number.isSafeInteger(sellerId) && sellerId > 0) {
        const href = 'seller.php?id=' + sellerId;
        $('#detail-seller').replaceWith($('<a id="detail-seller" class="hover:underline">').attr('href', href).text(sellerName));
        $('#detail-seller-profile').attr('href', href).removeClass('hidden');
    }
    $('#detail-location span').text(product.location);

    const statusClasses = { Available: 'bg-green-500', Reserved: 'bg-yellow-500', Sold: 'bg-red-600' };
    const renderStatus = value => {
        const status = listingStatus(value);
        $('#detail-status').text(status).removeClass(Object.values(statusClasses).join(' ') + ' bg-slate-800')
            .addClass(statusClasses[status] || 'bg-slate-800');
        if (status !== 'Available') $('#make-offer').addClass('hidden');
    };
    renderStatus(product.status);
    $('#chat-seller-btn').attr('href', 'chat.php?id=' + id);
    renderGallery(product);
    $('#details-container').removeClass('hidden');
    if (moderationView) {
        $('#chat-seller-btn').addClass('hidden');
        return;
    }
    void getSession().then(user => {
        initListingOffer(product, user);
        initListingReservation(product, user, {
            onStatusChange: renderStatus,
            openOnLoad: new URLSearchParams(window.location.search).get('reserve') === '1',
        });
        if (user?.role === 'admin') return;

        const reportButton = document.querySelector('#report-listing-btn');
        initReportDialog(reportButton, () => ({ listingId: product.id, sellerId: product.user_id }));
        reportButton.classList.remove('hidden');
    });

    const products = await loadProducts().catch(() => []);
    renderRelated(products, product);
}
