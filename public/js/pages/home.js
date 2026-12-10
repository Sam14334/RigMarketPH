/**
 * @file public/js/pages/home.js
 * @job Home page fresh listings feed, category pill filtering, hero search, and back-to-top button
 * @dedicated-to `public/index.php` (`body[data-page="index"]`)
 *
 * Manages:
 * - Fetching catalog listings & categories and rendering category pill buttons (`#home-categories`)
 * - Rendering up to 12 fresh listings into `#recent-listings-grid` with animated transitions
 * - Hero search form submission (`#search-form`, `#home-search-input`, `#home-location-input`)
 * - Floating "Back to Top" button (`#back-to-top`) visibility on scroll and smooth scroll-to-top
 */

import {
    CATALOG_PAGE_SIZE,
    loadProducts,
    loadCategories,
    categoryNames,
    matchesSearch,
    generateProductCard,
} from '../core/catalog.js?v=20261210-2';

/**
 * Initializes the home page catalog feed, category filter bar, search, and back-to-top button.
 */
export async function initHome() {
    const $grid = $('#recent-listings-grid');
    const [productsResult, categories] = await Promise.all([
        loadProducts().then(products => ({ products })).catch(() => ({ products: [], failed: true })),
        loadCategories().catch(() => []),
    ]);
    const { products, failed } = productsResult;

    categoryNames(categories, products).forEach(name => {
        $('<button type="button" class="home-category-btn inline-block px-5 py-2 border border-slate-600 rounded-full text-slate-300 hover:border-brand hover:text-brand transition focus:outline-none">')
            .attr('data-category', name).text(name).appendTo('#home-categories');
    });

    let currentCategory = 'All';
    let searchQuery = '';
    let searchLocation = '';

    function renderRecentListings() {
        if (failed) {
            $grid.text('Listings could not be loaded. Please try again.');
            return;
        }

        const recent = products.filter(product => (currentCategory === 'All' || product.category === currentCategory)
            && matchesSearch(product, searchQuery, searchLocation)).slice(0, CATALOG_PAGE_SIZE);
        if (recent.length > 0) {
            $('#recent-listings-grid').html(recent.map(generateProductCard).join(''));
        } else {
            $('#recent-listings-grid').html('<div class="listing-card-animate text-slate-400 col-span-full text-center py-12"><i class="fas fa-search text-4xl mb-3 block text-slate-500"></i><p class="text-lg font-semibold">No listings found</p><p class="text-sm text-slate-500">Try searching with different keywords or location.</p></div>');
        }
    }

    renderRecentListings();
    $grid.attr('aria-busy', 'false');

    let categoryTransitionTimeout = null;

    // Fresh Listings grid: fade out current cards, swap in new ones, then let them slide up
    function animateGridUpdate() {
        if (categoryTransitionTimeout) clearTimeout(categoryTransitionTimeout);

        $grid.css({
            transition: 'opacity 0.16s ease-out, transform 0.16s ease-out',
            opacity: '0',
            transform: 'translateY(10px)',
        });

        categoryTransitionTimeout = setTimeout(() => {
            renderRecentListings();
            $grid.css({ transition: 'none', opacity: '1', transform: 'translateY(0)' });
        }, 160);
    }

    // Category filter bar (index.php): highlight clicked pill and animate matching listings
    $('.home-category-btn').click(function () {
        const selectedCategory = $(this).attr('data-category');
        if (selectedCategory === currentCategory) return;

        $('.home-category-btn').removeClass('active-category border-brand text-brand').addClass('border-slate-600 text-slate-300');
        $(this).addClass('active-category border-brand text-brand').removeClass('border-slate-600 text-slate-300');

        currentCategory = selectedCategory;
        animateGridUpdate();
    });

    $('#search-form').submit(function (e) {
        e.preventDefault();
        searchQuery = ($('#home-search-input').val() || '').trim().toLowerCase();
        const rawLocation = ($('#home-location-input').val() || '').trim();
        searchLocation = rawLocation;

        // Reset category to All
        currentCategory = 'All';
        $('.home-category-btn').removeClass('active-category border-brand text-brand').addClass('border-slate-600 text-slate-300');
        $('.home-category-btn[data-category="All"]').addClass('active-category border-brand text-brand').removeClass('border-slate-600 text-slate-300');

        // Update section heading
        if (searchQuery || searchLocation) {
            const tags = [];
            if (searchQuery) tags.push(`"${$('#home-search-input').val().trim()}"`);
            if (searchLocation) tags.push(`Location: ${rawLocation}`);
            $('#fresh-listings-title').text(`Search Results for ${tags.join(', ')}`);
        } else {
            $('#fresh-listings-title').text('Fresh Listings');
        }

        // Animate Fresh Listings grid with the new search results
        animateGridUpdate();

        // Scroll to results
        $('html, body').animate({ scrollTop: $('#recent-listings-grid').offset().top - 120 }, 250);
    });

    // Floating "Go to Top" button (bottom-right of index.php): show after scrolling past the search bar
    const $backToTopBtn = $('#back-to-top');
    const $searchForm = $('#search-form');

    if ($backToTopBtn.length && $searchForm.length) {
        const checkSearchVisibility = function () {
            const isSearchHidden = $searchForm[0].getBoundingClientRect().bottom < 60;

            if (isSearchHidden) {
                $backToTopBtn.removeClass('opacity-0 translate-y-6 pointer-events-none')
                    .addClass('opacity-100 translate-y-0 pointer-events-auto');
            } else {
                $backToTopBtn.addClass('opacity-0 translate-y-6 pointer-events-none')
                    .removeClass('opacity-100 translate-y-0 pointer-events-auto');
            }
        };

        $(window).on('scroll resize', checkSearchVisibility);
        checkSearchVisibility();

        // Scroll smoothly back to the top when clicked
        $backToTopBtn.on('click', function (e) {
            e.preventDefault();
            $('html, body').animate({ scrollTop: 0 }, 400);
        });
    }
}
