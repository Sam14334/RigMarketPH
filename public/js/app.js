/**
 * @file public/js/app.js
 * @job Application entry point, global UI bootstrap, session notices, and page router
 * @dedicated-to Loaded on every page via `site_scripts()` in `app/layout.php`
 *
 * Manages:
 * - Cross-tab login/logout sync broadcast (`?login=success` / `?logout=success` via localStorage)
 * - Dismissible "Successfully signed in!" toast banner on login redirect
 * - Initializing global navigation (`components/navigation.js`) and Philippine location pickers
 *   (`components/location-picker.js`)
 * - Fetching the active session to hydrate the navigation bar (skipped on `chat`, where
 *   `pages/chat.js` updates navigation after strict viewer verification)
 * - Dynamically loading and starting only the dedicated page module matching `body[data-page]`
 */

import { getSession, SESSION_CHANGE_KEY, generateClientId } from './core/api.js';
import { initNavigation, updateNavigation, syncGuestNavigation } from './components/navigation.js?v=20261210-3';
import { initLocationPickers } from './components/location-picker.js?v=20261211-1';
import { initAvatarFallbacks } from './components/avatar.js';

/**
 * Maps `body[data-page]` identifiers to their dedicated lazy-loaded page initializer.
 */
const PAGE_LOADERS = {
    index: () => import('./pages/home.js?v=20261211-1').then(m => m.initHome()),
    products: () => import('./pages/market.js?v=20261211-2').then(m => m.initMarket()),
    details: () => import('./pages/details.js?v=20261211-1').then(m => m.initDetails()),
    seller: () => import('./pages/seller.js?v=20261211-1').then(m => m.initSeller()),
    listing: () => import('./pages/listing-create.js?v=20261211-1').then(m => m.initListing()),
    'my-listings': () => import('./pages/my-listings.js?v=20261211-1').then(m => m.initMyListings()),
    offers: () => import('./pages/offers.js?v=20261210-2').then(m => m.initOffers()),
    'edit-listing': () => import('./pages/listing-edit.js?v=20261211-1').then(m => m.initEditListing()),
    contact: () => import('./pages/contact.js').then(m => m.initContact()),
    chat: () => import('./pages/chat.js?v=20261210-3').then(m => m.initChat()),
    login: () => import('./pages/auth.js?v=20261207-2').then(m => m.initAuth()),
    profile: () => import('./pages/profile.js').then(m => m.initProfile()),
    admin: () => import('./pages/admin.js?v=20261210-7').then(m => m.initAdmin()),
};

function handleAuthQueryNotices() {
    const params = new URLSearchParams(window.location.search);

    if (params.get('login') === 'success' || params.get('logout') === 'success') {
        try {
            localStorage.setItem(SESSION_CHANGE_KEY, generateClientId());
        } catch {
            // Chat still checks the session on its next refresh if storage is unavailable.
        }
        if (params.get('logout') === 'success') {
            syncGuestNavigation();
            params.delete('logout');
            const url = new URL(window.location.href);
            url.search = params;
            window.history.replaceState(window.history.state, '', url);
        }
    }

    if (params.get('login') === 'success') {
        params.delete('login');
        const cleanUrl = new URL(window.location.href);
        cleanUrl.search = params;
        window.history.replaceState(window.history.state, '', cleanUrl);

        const notice = $('<div class="bg-green-500 text-white text-center py-2 font-bold shadow-md relative z-[60]">Successfully signed in!</div>');
        notice.append(
            $('<button type="button" aria-label="Dismiss" class="absolute right-4 top-2"><i class="fas fa-times"></i></button>')
                .on('click', () => notice.slideUp())
        );
        $('body').prepend(notice);
        setTimeout(() => notice.slideUp(), 3000);
    }
}

$(function () {
    initAvatarFallbacks();
    handleAuthQueryNotices();
    initNavigation();
    initLocationPickers();

    const page = document.body.dataset.page;
    if (page !== 'chat') {
        getSession().then(user => (user ? updateNavigation(user) : syncGuestNavigation()));
    }

    const loadPage = PAGE_LOADERS[page];
    if (loadPage) {
        Promise.resolve(loadPage()).catch(error => console.error(error));
    }
});
