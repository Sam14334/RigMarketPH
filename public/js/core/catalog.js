/**
 * @file public/js/core/catalog.js
 * @job Shared catalog data loaders, listing formatting, search filtering, and product card UI
 * @dedicated-to Catalog and listing pages (`public/index.php`, `public/products.php`,
 *               `public/details.php`, `public/listing.php`, `public/my_listings.php`)
 *
 * Manages:
 * - Catalog constants (`CATALOG_PAGE_SIZE`, `LISTING_STATUSES`)
 * - API loaders for all listings, categories, and single-listing details
 * - URL product ID parsing, PHP currency formatting (`₱`), and status normalization
 * - Keyword + location search matching across product metadata fields
 * - Reusable HTML product card generation with condition badges, video badges,
 *   Reserved/Sold overlays, and staggered reveal animation delays
 */

import { request, escapeHtml } from './api.js';
import { matchesLocation } from '../components/location-picker.js';
import { avatarMarkup } from '../components/avatar.js';

export const CATALOG_PAGE_SIZE = 12;
export const LISTING_STATUSES = ['Available', 'Reserved', 'Sold'];

const PRICE_FORMAT = new Intl.NumberFormat(undefined, { maximumFractionDigits: 2 });
const SEARCH_FIELDS = ['title', 'specs', 'description', 'brand', 'category'];

export const loadProducts = () => request('products').then(result => result.data);
export const loadCategories = () => request('categories').then(result => result.data);
export const loadProduct = id => request('product', { query: { id } }).then(result => result.data);

export function currentProductId() {
    const id = Number(new URLSearchParams(window.location.search).get('id'));
    return Number.isSafeInteger(id) && id > 0 ? id : null;
}

export function formatPrice(price) {
    return '₱ ' + PRICE_FORMAT.format(price);
}

export function listingStatus(status) {
    return status === 'Pending' ? 'Reserved' : (status || 'Available');
}

export function matchesSearch(product, query, location) {
    return matchesLocation(product.location, location)
        && (!query || SEARCH_FIELDS.some(field => (product[field] ?? '').toLowerCase().includes(query)));
}

export function categoryNames(categories, products) {
    return [...new Set([...categories.map(category => category.name), ...products.map(product => product.category)].filter(Boolean))];
}

/**
 * Generates the HTML markup for a single catalog product card.
 */
export function generateProductCard(product, index = 0) {
    // Condition badge colors tuned for dark product cards
    let condBadgeClass = 'bg-slate-700 text-slate-300';
    if (product.condition === 'Brand New') condBadgeClass = 'bg-emerald-500/15 text-emerald-300 border border-emerald-500/30';
    if (product.condition === 'Like New') condBadgeClass = 'bg-sky-500/15 text-sky-300 border border-sky-500/30';

    let statusBadge = '';
    const status = listingStatus(product.status);
    if (status === 'Sold') {
        statusBadge = `<div class="absolute inset-0 bg-slate-800/70 flex items-center justify-center z-10">
                          <span class="bg-red-600 text-white font-black uppercase text-xl px-4 py-2 rounded-lg transform -rotate-12 shadow-lg tracking-widest border-2 border-red-700">SOLD</span>
                       </div>`;
    } else if (status === 'Reserved') {
        statusBadge = `<div class="absolute top-2 left-2 bg-yellow-500 text-slate-900 text-xs px-2 py-1 rounded shadow font-bold z-10 uppercase tracking-wide">Reserved</div>`;
    }

    // Stagger each card's slide-up entrance by 35ms when a grid updates
    const safeIndex = (typeof index === 'number' && !isNaN(index)) ? index : 0;
    const delayStyle = `style="animation-delay: ${(safeIndex % CATALOG_PAGE_SIZE) * 35}ms;"`;

    const videoBadge = product.has_video
        ? '<span class="absolute bottom-2 left-2 bg-slate-900/90 text-white text-[11px] px-2 py-0.5 rounded shadow flex items-center gap-1 font-medium"><i class="fas fa-play text-brand text-[9px]"></i> Video</span>'
        : '';
    const seller = product.seller_name
        ? '<div class="flex items-center gap-2 mb-3 text-xs text-slate-300">'
            + avatarMarkup(product.seller_name, product.seller_photo_url)
            + '<span class="truncate">' + escapeHtml(product.seller_name) + '</span></div>'
        : '';

    return `
        <a href="details.php?id=${escapeHtml(product.id)}" ${delayStyle} class="listing-card-animate bg-slate-800 border border-slate-700 rounded-lg overflow-hidden hover:shadow-xl hover:border-brand hover:-translate-y-1 transition-all duration-200 flex flex-col relative group cursor-pointer block">
            ${statusBadge}
            <div class="relative overflow-hidden">
                <img ${product.image ? `src="${escapeHtml(product.image)}"` : ''} alt="${escapeHtml(product.title)}" loading="lazy" width="400" height="192" onerror="this.onerror=null;this.removeAttribute('src');this.classList.add('bg-slate-700');" class="w-full h-48 object-cover bg-slate-700 group-hover:scale-105 transition-transform duration-300">
                ${videoBadge}
                <span class="absolute top-2 right-2 bg-slate-900/90 text-white text-xs px-2 py-1 rounded shadow">${escapeHtml(product.category)}</span>
            </div>
            <div class="p-4 flex-grow flex flex-col">
                <h3 class="font-bold text-white mb-1 truncate text-lg group-hover:text-brand transition-colors" title="${escapeHtml(product.title)}">${escapeHtml(product.title)}</h3>
                <p class="text-xs text-slate-400 mb-3 italic h-8 overflow-hidden line-clamp-2" title="${escapeHtml(product.specs)}">${escapeHtml(product.specs)}</p>
                <div class="flex flex-wrap items-center gap-2 mb-4">
                    <p class="text-white font-bold text-xl">${escapeHtml(formatPrice(product.price))}</p>
                    ${product.negotiable === true ? '<span class="rounded bg-slate-700 px-2 py-1 text-xs font-semibold text-slate-200">Negotiable</span>' : ''}
                </div>
                ${seller}
                <div class="flex justify-between items-center text-xs text-slate-400 mt-auto pt-3 border-t border-slate-700">
                    <span class="${condBadgeClass} px-2 py-1 rounded font-medium">${escapeHtml(product.condition)}</span>
                    <span><i class="fas fa-map-marker-alt text-red-500"></i> ${escapeHtml(product.location)}</span>
                </div>
            </div>
        </a>`;
}
