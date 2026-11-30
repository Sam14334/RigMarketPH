(function () {
    'use strict';

    // Requests and session

    async function request(action, { query = {}, ...options } = {}) {
        const url = new URL('api.php', window.location.href);
        url.search = new URLSearchParams({ action, ...query });
        const response = await fetch(url, options);
        const result = await response.json();

        if (!response.ok || !result.ok) {
            throw new Error(result.message || 'The request could not be completed.');
        }

        return result;
    }

    let session;

    function getSession() {
        session ??= request('session').then(result => result.user).catch(() => null);
        return session;
    }

    // Shared catalog and product cards

    const CATALOG_PAGE_SIZE = 12;
    const PRICE_FORMAT = new Intl.NumberFormat(undefined, { maximumFractionDigits: 2 });
    const SEARCH_FIELDS = ['title', 'specs', 'description', 'brand', 'category'];

    const loadProducts = () => request('products').then(result => result.data);
    const loadCategories = () => request('categories').then(result => result.data);
    const loadProduct = id => request('product', { query: { id } }).then(result => result.data);

    function currentProductId() {
        const id = Number(new URLSearchParams(window.location.search).get('id'));
        return Number.isSafeInteger(id) && id > 0 ? id : null;
    }

    function formatPrice(price) {
        return '₱ ' + PRICE_FORMAT.format(price);
    }

    function matchesSearch(product, query, location) {
        const locationText = (product.location ?? '').toLowerCase().normalize('NFD').replace(/[\u0300-\u036f]/g, '');

        return (!location || locationText.includes(location))
            && (!query || SEARCH_FIELDS.some(field => (product[field] ?? '').toLowerCase().includes(query)));
    }

    function categoryNames(categories, products) {
        return [...new Set([...categories.map(category => category.name), ...products.map(product => product.category)].filter(Boolean))];
    }

    const HTML_ENTITIES = { '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' };

    function escapeHtml(value) {
        return String(value ?? '').replace(/[&<>"']/g, character => HTML_ENTITIES[character]);
    }

    function generateProductCard(product, index = 0) {
        // Condition badge colors tuned for high contrast on dark surface cards
        let condBadgeClass = "bg-slate-800 text-slate-300 border border-slate-700";
        if (product.condition === "Brand New") condBadgeClass = "bg-emerald-500/15 text-emerald-300 border border-emerald-500/35";
        if (product.condition === "Like New") condBadgeClass = "bg-sky-500/15 text-sky-300 border border-sky-500/35";
        if (product.condition === "Defective / Parts Only") condBadgeClass = "bg-amber-500/15 text-amber-300 border border-amber-500/35";

        let statusBadge = "";
        if (product.status === "Sold") {
            statusBadge = `<div class="absolute inset-0 bg-canvas/75 flex items-center justify-center z-10">
                              <span class="bg-red-600 text-white font-display font-bold uppercase text-sm px-3.5 py-1.5 rounded-lg tracking-widest border border-red-400/50 shadow-lg">SOLD</span>
                           </div>`;
        } else if (product.status === "Reserved" || product.status === "Pending") {
            statusBadge = `<div class="absolute top-2.5 left-2.5 bg-amber-500 text-slate-950 text-[11px] px-2.5 py-0.5 rounded-full font-bold z-10 uppercase tracking-wide">Reserved</div>`;
        }

        const safeIndex = (typeof index === 'number' && !isNaN(index)) ? index : 0;
        const delayStyle = `style="animation-delay: ${(safeIndex % CATALOG_PAGE_SIZE) * 28}ms;"`;
        const imageTag = product.image
            ? `<img src="${escapeHtml(product.image)}" alt="${escapeHtml(product.title)}" loading="lazy" width="400" height="192" onerror="this.style.display='none';" class="relative z-[1] w-full h-full object-cover group-hover:scale-[1.03] transition-transform duration-200 ease-out">`
            : '';

        return `
            <a href="details.php?id=${escapeHtml(product.id)}" ${delayStyle} class="listing-card-animate bg-surface border border-slate-800 rounded-xl overflow-hidden hover:border-brand/70 hover:-translate-y-0.5 transition-all duration-200 flex flex-col relative group cursor-pointer block">
                ${statusBadge}
                <div class="relative h-44 bg-slate-900 overflow-hidden flex items-center justify-center">
                    <div class="absolute inset-0 flex flex-col items-center justify-center text-slate-600 select-none" aria-hidden="true">
                        <i class="fas fa-microchip text-2xl mb-1.5"></i>
                        <span class="text-[11px] font-medium text-slate-500">No photo available</span>
                    </div>
                    ${imageTag}
                    <span class="absolute top-2.5 right-2.5 z-[2] bg-canvas/90 text-slate-200 border border-slate-700/80 text-[11px] font-medium px-2.5 py-0.5 rounded-full">${escapeHtml(product.category)}</span>
                </div>
                <div class="p-4 flex-grow flex flex-col">
                    <h3 class="font-display font-bold text-white mb-1 truncate text-base group-hover:text-brand transition-colors" title="${escapeHtml(product.title)}">${escapeHtml(product.title)}</h3>
                    <p class="text-xs text-slate-400 mb-3 min-h-[2rem] overflow-hidden line-clamp-2 leading-relaxed" title="${escapeHtml(product.specs)}">${escapeHtml(product.specs || 'Tap to view full hardware specs')}</p>
                    <p class="font-display text-white font-bold text-xl tabular-nums mb-3.5">${escapeHtml(formatPrice(product.price))}</p>
                    <div class="flex justify-between items-center gap-2 text-xs text-slate-400 mt-auto pt-3 border-t border-slate-800">
                        <span class="${condBadgeClass} px-2.5 py-0.5 rounded-full font-medium whitespace-nowrap">${escapeHtml(product.condition)}</span>
                        <span class="truncate" title="${escapeHtml(product.location)}"><i class="fas fa-map-marker-alt text-brand mr-1" aria-hidden="true"></i>${escapeHtml(product.location)}</span>
                    </div>
                </div>
            </a>`;
    }

    // Home page

    async function initHome() {
        const $grid = $('#recent-listings-grid');
        const $count = $('#fresh-listings-count');
        const [productsResult, categories] = await Promise.all([
            loadProducts().then(products => ({ products })).catch(() => ({ products: [], failed: true })),
            loadCategories().catch(() => [])
        ]);
        const { products, failed } = productsResult;

        categoryNames(categories, products).forEach(name => {
            $('<button type="button" class="home-category-btn inline-flex items-center px-4 py-2 border border-slate-700 rounded-full text-sm font-medium text-slate-300 bg-surface hover:border-slate-500 hover:text-white transition-colors cursor-pointer focus:outline-none">')
                .attr('data-category', name).text(name).appendTo('#home-categories');
        });
        let currentCategory = 'All';
        let searchQuery = '';
        let searchLocation = '';

        let renderRecentListings = function () {
            if (failed) {
                $count.addClass('hidden');
                $grid.html('<div class="col-span-full bg-surface border border-slate-800 rounded-xl p-10 text-center"><i class="fas fa-wifi text-2xl text-slate-500 mb-3 block" aria-hidden="true"></i><p class="font-display text-lg font-bold text-white">Listings could not be loaded</p><p class="text-sm text-slate-400 mt-1 mb-4">Check your connection and try reloading the page.</p><button type="button" onclick="window.location.reload()" class="bg-brand hover:bg-brandDark text-white text-sm font-semibold px-4 py-2 rounded-lg transition-colors">Reload Listings</button></div>');
                return;
            }

            const matched = products.filter(product => (currentCategory === 'All' || product.category === currentCategory)
                && matchesSearch(product, searchQuery, searchLocation));
            const recent = matched.slice(0, CATALOG_PAGE_SIZE);

            $count.text(`Showing ${recent.length} of ${matched.length} ${matched.length === 1 ? 'listing' : 'listings'}`).removeClass('hidden');

            if (recent.length > 0) {
                $grid.html(recent.map(generateProductCard).join(''));
            } else {
                $grid.html('<div class="col-span-full bg-surface border border-dashed border-slate-700 rounded-xl text-center py-12 px-4"><i class="fas fa-search text-3xl mb-3 block text-slate-500" aria-hidden="true"></i><p class="font-display text-lg font-bold text-white">No listings match your filter</p><p class="text-sm text-slate-400 mt-1 mb-5">Try another keyword, broaden your city, or reset filters.</p><button type="button" id="reset-home-search" class="bg-slate-800 hover:bg-slate-700 border border-slate-700 text-white text-sm font-semibold px-4 py-2 rounded-lg transition-colors cursor-pointer">Reset search</button></div>');
            }
        };

        renderRecentListings();
        $grid.attr('aria-busy', 'false');

        let categoryTransitionTimeout = null;

        function animateGridUpdate() {
            if (categoryTransitionTimeout) clearTimeout(categoryTransitionTimeout);

            $grid.css({
                'transition': 'opacity 0.14s ease-out',
                'opacity': '0'
            });

            categoryTransitionTimeout = setTimeout(() => {
                renderRecentListings();
                $grid.css({ 'transition': 'none', 'opacity': '1' });
            }, 140);
        }

        function setActiveCategoryPill(category) {
            currentCategory = category;
            $('.home-category-btn')
                .removeClass('active-category border-brand text-white')
                .addClass('border-slate-700 text-slate-300 bg-surface');
            $(`.home-category-btn[data-category="${CSS.escape(category)}"]`)
                .addClass('active-category border-brand text-white')
                .removeClass('border-slate-700 text-slate-300 bg-surface');
        }

        // Category filter bar
        $('#home-categories').on('click', '.home-category-btn', function () {
            const selectedCategory = $(this).attr('data-category');
            if (selectedCategory === currentCategory) return;

            setActiveCategoryPill(selectedCategory);
            animateGridUpdate();
        });

        // Quick popular search chips
        $('.quick-search-chip').on('click', function () {
            const term = $(this).attr('data-term') || '';
            $('#home-search-input').val(term);
            $('#search-form').trigger('submit');
        });

        // Reset search button inside empty state
        $grid.on('click', '#reset-home-search', function () {
            $('#home-search-input').val('');
            $('#home-location-select').val('');
            $('#custom-location-selected-text').text('All Locations');
            $('.custom-location-option').removeClass('bg-slate-800/80 text-white font-medium').addClass('text-slate-300');
            $('.custom-location-option .check-icon').addClass('hidden');
            $('.custom-location-option[data-value=""]').addClass('bg-slate-800/80 text-white font-medium').removeClass('text-slate-300').find('.check-icon').removeClass('hidden');
            searchQuery = '';
            searchLocation = '';
            setActiveCategoryPill('All');
            $('#fresh-listings-title').text('Fresh Listings');
            animateGridUpdate();
        });

        // Custom animated location dropdown
        const $customLocBtn = $('#custom-location-btn');
        const $customLocMenu = $('#custom-location-menu');
        const $customLocArrow = $('#custom-location-arrow');
        const $customLocLabel = $('#custom-location-selected-text');
        const $nativeLocSelect = $('#home-location-select');

        function openLocationDropdown() {
            $customLocMenu.removeClass('opacity-0 invisible -translate-y-1.5 pointer-events-none')
                .addClass('opacity-100 visible translate-y-0 pointer-events-auto');
            $customLocArrow.addClass('rotate-180 text-brand').removeClass('text-slate-400');
            $customLocBtn.attr('aria-expanded', 'true');
        }

        function closeLocationDropdown() {
            $customLocMenu.addClass('opacity-0 invisible -translate-y-1.5 pointer-events-none')
                .removeClass('opacity-100 visible translate-y-0 pointer-events-auto');
            $customLocArrow.removeClass('rotate-180 text-brand').addClass('text-slate-400');
            $customLocBtn.attr('aria-expanded', 'false');
        }

        $customLocBtn.on('click', function (e) {
            e.stopPropagation();
            if ($customLocMenu.hasClass('opacity-100')) {
                closeLocationDropdown();
            } else {
                openLocationDropdown();
            }
        });

        $('.custom-location-option').on('click', function (e) {
            e.stopPropagation();
            const val = $(this).attr('data-value') || '';
            const text = $(this).attr('data-text') || $(this).find('span').text();

            $customLocLabel.text(text);
            $nativeLocSelect.val(val).trigger('change');

            $('.custom-location-option').removeClass('bg-slate-800/80 text-white font-medium').addClass('text-slate-300');
            $('.custom-location-option .check-icon').addClass('hidden');

            $(this).addClass('bg-slate-800/80 text-white font-medium').removeClass('text-slate-300');
            $(this).find('.check-icon').removeClass('hidden');

            closeLocationDropdown();
        });

        $(document).on('click', function (e) {
            if (!$(e.target).closest('#custom-location-wrapper').length) {
                closeLocationDropdown();
            }
        });

        $(document).on('keydown', function (e) {
            if (e.key === 'Escape') {
                closeLocationDropdown();
            }
        });

        $('#search-form').submit(function (e) {
            e.preventDefault();
            searchQuery = ($('#home-search-input').val() || '').trim().toLowerCase();
            searchLocation = ($('#home-location-select').val() || '').trim().toLowerCase();

            setActiveCategoryPill('All');

            if (searchQuery || searchLocation) {
                let tags = [];
                if (searchQuery) tags.push(`"${$('#home-search-input').val().trim()}"`);
                if (searchLocation) tags.push($('#home-location-select option:selected').text());
                $('#fresh-listings-title').text(`Results for ${tags.join(' in ')}`);
            } else {
                $('#fresh-listings-title').text('Fresh Listings');
            }

            animateGridUpdate();

            $('html, body').animate({ scrollTop: $('#recent-listings-grid').offset().top - 120 }, 220);
        });

        // Floating Back to Top button
        const $backToTopBtn = $('#back-to-top');
        const $searchForm = $('#search-form');

        if ($backToTopBtn.length && $searchForm.length) {
            const checkSearchVisibility = function () {
                const isSearchHidden = $searchForm[0].getBoundingClientRect().bottom < 60;

                if (isSearchHidden) {
                    $backToTopBtn.removeClass('opacity-0 translate-y-4 pointer-events-none')
                        .addClass('opacity-100 translate-y-0 pointer-events-auto');
                } else {
                    $backToTopBtn.addClass('opacity-0 translate-y-4 pointer-events-none')
                        .removeClass('opacity-100 translate-y-0 pointer-events-auto');
                }
            };

            $(window).on('scroll resize', checkSearchVisibility);
            checkSearchVisibility();

            $backToTopBtn.on('click', function (e) {
                e.preventDefault();
                $('html, body').animate({ scrollTop: 0 }, 320);
            });
        }
    }

    // Marketplace

    function renderFilters(selector, className, values) {
        const $container = $(selector);
        values.forEach(value => {
            $('<label class="flex items-center">')
                .append($('<input type="checkbox" class="mr-2 rounded text-brand">').addClass(className).val(value))
                .append(document.createTextNode(' ' + value))
                .appendTo($container);
        });
    }

    async function initMarket() {
        const [products, categories] = await Promise.all([
            loadProducts().catch(() => null),
            loadCategories().catch(() => [])
        ]);
        if (!products) {
            $('#products-grid').text('Listings could not be loaded. Please try again.');
            return;
        }

        renderFilters('#category-filters', 'filter-category', categoryNames(categories, products));
        const brands = [...new Set(products.map(product => product.brand).filter(Boolean))].sort();
        renderFilters('#brand-filters', 'filter-brand', brands);
        let currentPage = 1;
        let filteredData = [];

        // pre-fill search if in url
        const urlParamsMarket = new URLSearchParams(window.location.search);
        if (urlParamsMarket.get('search')) {
            $('#market-search-input').val(urlParamsMarket.get('search'));
        }

        function renderFilteredProducts() {
            let selectedCategories = $('.filter-category:checked').map(function () { return $(this).val(); }).get();
            let selectedConditions = $('.filter-condition:checked').map(function () { return $(this).val(); }).get();
            let selectedBrands = $('.filter-brand:checked').map(function () { return $(this).val(); }).get();
            let minPrice = parseInt($('#min-price').val()) || 0;
            let maxPrice = Number($('#max-price').val() || Infinity);

            let searchQuery = ($('#market-search-input').val() || '').trim().toLowerCase();
            let searchLocation = ($('#market-location-select').val() || '').trim().toLowerCase();

            filteredData = products.filter(p => {
                let catMatch = selectedCategories.length === 0 || selectedCategories.includes(p.category);
                let condMatch = selectedConditions.length === 0 || selectedConditions.includes(p.condition);
                let brandMatch = selectedBrands.length === 0 || selectedBrands.includes(p.brand);
                let priceMatch = p.price >= minPrice && p.price <= maxPrice;

                return catMatch && condMatch && brandMatch && priceMatch && matchesSearch(p, searchQuery, searchLocation);
            });

            let sortType = $('#sort-select').val();
            if (sortType === 'price-asc') {
                filteredData.sort((a, b) => a.price - b.price);
            } else if (sortType === 'price-desc') {
                filteredData.sort((a, b) => b.price - a.price);
            } else {
                filteredData.sort((a, b) => b.id - a.id);
            }

            const totalPages = Math.ceil(filteredData.length / CATALOG_PAGE_SIZE) || 1;
            if (currentPage > totalPages) currentPage = totalPages;

            let startIndex = (currentPage - 1) * CATALOG_PAGE_SIZE;
            let paginatedItems = filteredData.slice(startIndex, startIndex + CATALOG_PAGE_SIZE);

            if (paginatedItems.length > 0) {
                $('#products-grid').html(paginatedItems.map(generateProductCard).join(''));
            } else {
                $('#products-grid').html('<div class="text-slate-400 col-span-full text-center py-16"><i class="fas fa-search text-5xl mb-4 block text-slate-500"></i><p class="text-xl font-bold text-slate-300">No products match your criteria</p><p class="text-sm text-slate-500 mt-1">Try clearing or adjusting your search keywords, location, or sidebar filters.</p></div>');
            }

            let resultTitle = `All Results (${filteredData.length} items)`;
            if (searchQuery || searchLocation) {
                let tags = [];
                if (searchQuery) tags.push(`"${searchQuery}"`);
                if (searchLocation) tags.push(`Location: ${$('#market-location-select option:selected').text()}`);
                resultTitle = `Search Results for ${tags.join(', ')} (${filteredData.length} found)`;
            }
            $('#market-results-title').text(resultTitle);

            renderPaginationControls(totalPages);
        }

        function renderPaginationControls(totalPages) {
            let paginationHtml = '';

            if (currentPage > 1) {
                paginationHtml += `<button class="pagination-btn px-4 py-2 border rounded text-slate-300 bg-slate-800 hover:bg-slate-700" data-page="${currentPage - 1}">&laquo; Prev</button>`;
            } else {
                paginationHtml += `<button class="px-4 py-2 border rounded text-gray-400 bg-slate-800 cursor-not-allowed" disabled>&laquo; Prev</button>`;
            }

            for (let i = 1; i <= totalPages; i++) {
                if (i === currentPage) {
                    paginationHtml += `<button class="px-4 py-2 border border-brand rounded bg-brand text-white font-bold">${i}</button>`;
                } else {
                    paginationHtml += `<button class="pagination-btn px-4 py-2 border rounded text-slate-300 bg-slate-800 hover:bg-slate-700" data-page="${i}">${i}</button>`;
                }
            }

            if (currentPage < totalPages) {
                paginationHtml += `<button class="pagination-btn px-4 py-2 border rounded text-slate-300 bg-slate-800 hover:bg-slate-700" data-page="${currentPage + 1}">Next &raquo;</button>`;
            } else {
                paginationHtml += `<button class="px-4 py-2 border rounded text-gray-400 bg-slate-800 cursor-not-allowed" disabled>Next &raquo;</button>`;
            }

            $('#pagination-controls').html(paginationHtml);
        }

        $(document).on('click', '.pagination-btn', function () {
            currentPage = parseInt($(this).attr('data-page'));
            renderFilteredProducts();
            $('html, body').animate({ scrollTop: $("#products-grid").offset().top - 100 }, 200);
        });

        renderFilteredProducts();
        $('.filter-category, .filter-condition, .filter-brand, #min-price, #max-price, #sort-select, #market-search-input, #market-location-select').on('change input', function () {
            currentPage = 1;
            renderFilteredProducts();
        });

        $('#market-search-form').submit(function (e) {
            e.preventDefault();
            currentPage = 1;
            renderFilteredProducts();
        });
    }

    // Listing details

    function renderGallery(product) {
        const images = [...(product.listing_images ?? [])].sort((a, b) => a.display_order - b.display_order);
        const mainImage = $('#detail-image').attr('alt', product.title);
        const primaryImage = images.find(image => image.is_primary)?.image_url;
        const initialImage = primaryImage || product.image || images[0]?.image_url;
        if (initialImage) mainImage.attr('src', initialImage);
        if (images.length < 2) return;

        const strip = $('<div class="flex flex-wrap gap-2 p-3 w-full bg-slate-950/70 justify-center border-t border-slate-700">');
        for (const image of images) {
            const thumb = $('<button type="button" class="rounded border-2 border-slate-700 hover:border-brand transition">').append(
                $('<img class="w-14 h-14 object-cover rounded">').attr({ src: image.image_url, alt: image.alt_text || product.title })
            ).on('click', () => {
                strip.children().removeClass('border-brand').addClass('border-slate-700');
                thumb.addClass('border-brand').removeClass('border-slate-700');
                mainImage.attr('src', image.image_url);
            });
            strip.append(thumb);
        }
        mainImage.after(strip);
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

    async function initDetails() {
        const id = currentProductId();
        const product = id && await loadProduct(id).catch(() => null);
        if (!product) {
            $('#details-error').removeClass('hidden');
            return;
        }

        $('#detail-title').text(product.title);
        $('#detail-price').text(formatPrice(product.price));
        $('#detail-category').text(product.category);
        $('#detail-specs').text(product.specs);
        $('#detail-description').text(product.description || 'No additional details provided.');
        $('#detail-date').text('Posted on: ' + (product.date_posted || product.datePosted || 'Unknown date'));
        $('#detail-condition').text(product.condition);
        $('#detail-brand').text(product.brand || 'Other');
        $('#detail-seller').text(product.seller_name || product.sellerName || 'Anonymous User');
        $('#detail-location span').text(product.location);

        const rawStatus = product.status || 'Available';
        const status = rawStatus === 'Pending' ? 'Reserved' : rawStatus;
        const statusClasses = {
            Available: 'bg-emerald-500/20 text-emerald-300 border border-emerald-500/40',
            Reserved: 'bg-amber-500/20 text-amber-300 border border-amber-500/40',
            Sold: 'bg-red-500/20 text-red-300 border border-red-500/40'
        };
        $('#detail-status').text(status).addClass(statusClasses[status] || 'bg-slate-700 text-white border border-slate-600');
        renderGallery(product);
        $('#details-container').removeClass('hidden');
        $('#offers-section').removeClass('hidden');
        $(document).trigger('rigmarket:productLoaded', [product]);

        $('#chat-seller-btn').on('click', async () => {
            if (!await getSession()) {
                alert('You must be logged in to chat with a seller!');
                window.location.href = 'login.php';
                return;
            }
            window.location.href = 'chat.php?id=' + id;
        });

        const products = await loadProducts().catch(() => []);
        renderRelated(products, product);
    }

    // New listings

    async function initListing() {
        const $form = $('#listing-form');
        const $category = $('#post-category');
        const $submit = $form.find('button[type="submit"]');
        const categories = await loadCategories().catch(() => []);

        if (categories.length === 0) {
            $category.find('option').text('Listing categories unavailable');
            return;
        }

        categories.forEach(category => {
            $('<option>').val(category.id).text(category.name).appendTo($category);
        });
        $category.prop('disabled', false);
        $submit.prop('disabled', false);

        $form.on('submit', async function (event) {
            event.preventDefault();
            $submit.prop('disabled', true).text('Posting Listing...');

            try {
                if (!await getSession()) {
                    alert('You must be logged in to post a listing!');
                    window.location.href = 'login.php';
                    return;
                }

                const result = await request('create_listing', { method: 'POST', body: new FormData(this) });
                alert(result.message);
                window.location.href = 'products.php';
            } catch (error) {
                alert(error.message || 'An error occurred while posting your listing. Please try again.');
                $submit.prop('disabled', false).text('Post Listing');
            }
        });
    }

    // Support form

    function fillSelect($select, items, placeholder) {
        $select.empty().append($('<option>').val('').text(placeholder));
        items.forEach(item => $('<option>').val(item).text(item).appendTo($select));
        $select.prop('disabled', items.length === 0);
    }

    function showAlert(success, message) {
        const successClasses = 'bg-green-900/40 border-green-500 text-green-300';
        const errorClasses = 'bg-red-900/40 border-red-500 text-red-300';
        $('#alert-box').removeClass(successClasses + ' ' + errorClasses + ' hidden')
            .addClass(success ? successClasses : errorClasses);
        $('#alert-icon').attr('class', success
            ? 'fas fa-check-circle text-lg text-green-400'
            : 'fas fa-exclamation-triangle text-lg text-red-400');
        $('#alert-message').text(message);
    }

    const supportData = (fields, signal) => request('support_data', {
        method: 'POST', body: new URLSearchParams(fields), signal
    });

    async function initContact() {
        const $category = $('#support-category');
        const $issue = $('#support-issue');
        const $alert = $('#alert-box');
        let activeRequest;

        $('#alert-close').on('click', () => $alert.addClass('hidden'));

        $category.on('change', async function () {
            activeRequest?.abort();
            const category = this.value;
            if (!category) {
                fillSelect($issue, [], 'Select category first');
                return;
            }

            const controller = new AbortController();
            activeRequest = controller;
            fillSelect($issue, [], 'Loading issues...');
            try {
                const { items } = await supportData({ type: 'issues', category }, controller.signal);
                if (!controller.signal.aborted) fillSelect($issue, items, 'Select Specific Issue...');
            } catch {
                if (!controller.signal.aborted) fillSelect($issue, [], 'Error loading issues');
            }
        });

        $('#contact-form').on('submit', async function (event) {
            event.preventDefault();
            if (!$issue.val()) {
                showAlert(false, 'Please select a specific issue.');
                return;
            }
            $alert.addClass('hidden');
            const $button = $('#submit-btn').prop('disabled', true);
            const $spinner = $('#submit-spinner').removeClass('hidden');
            const $text = $('#submit-text').text('Sending Message...');

            try {
                const result = await request('contact', { method: 'POST', body: new FormData(this) });
                activeRequest?.abort();
                this.reset();
                fillSelect($issue, [], 'Select category first');
                showAlert(true, result.message);
            } catch (error) {
                showAlert(false, error.message || 'Failed to connect to server. Please try again later.');
            } finally {
                $button.prop('disabled', false);
                $spinner.addClass('hidden');
                $text.text('Send Message');
            }
        });

        try {
            const { items } = await supportData({ type: 'categories' });
            fillSelect($category, items, 'Select Category...');
        } catch {
            fillSelect($category, [], 'Error loading categories');
        }
    }

    // Chat page

    function showMobileChatView(showConversation) {
        if (window.innerWidth >= 768) return;
        if (showConversation) {
            $('#chat-sidebar').addClass('hidden');
            $('#chat-main').removeClass('hidden').addClass('flex');
        } else {
            $('#chat-sidebar').removeClass('hidden');
            $('#chat-main').addClass('hidden').removeClass('flex');
        }
    }

    function appendMessageBubble(messagesEl, text, isOutgoing, timeLabel) {
        const align = isOutgoing ? 'justify-end' : 'justify-start';
        const bubbleClass = isOutgoing
            ? 'bg-brand text-white rounded-2xl rounded-tr-sm'
            : 'bg-slate-800 border border-slate-700 text-slate-100 rounded-2xl rounded-tl-sm';
        const timeAlign = isOutgoing ? 'text-right' : 'text-left';

        const $wrapper = $(`<div class="flex ${align}">`).append(
            $('<div class="max-w-[82%] sm:max-w-[75%]">').append(
                $(`<p class="text-sm ${bubbleClass} px-4 py-2.5 shadow-sm leading-relaxed">`).text(text),
                $(`<span class="block text-[10px] text-slate-500 mt-1 px-1 ${timeAlign}">`).text(timeLabel)
            )
        );
        messagesEl.append($wrapper);
        messagesEl[0].scrollTop = messagesEl[0].scrollHeight;
    }

    function renderChat(user, product, id) {
        const firstName = user.name.split(' ')[0];
        const seller = product.seller_name || product.sellerName || 'Seller';
        const nowLabel = new Date().toLocaleTimeString([], { hour: 'numeric', minute: '2-digit' });

        // Active listing conversation + sample threads for polished sidebar preview
        const conversations = [
            {
                id: 'product-' + id,
                productId: id,
                seller,
                title: product.title,
                price: product.price,
                image: product.image || '',
                lastMessage: `Hi ${firstName}, regarding the ${product.title}, are you interested?`,
                time: nowLabel,
                messages: [
                    { outgoing: false, text: `Hi ${firstName}, regarding the ${product.title}, are you interested?`, time: nowLabel }
                ]
            }
        ];

        let activeConvId = conversations[0].id;
        let searchFilter = '';

        function selectConversation(convId, openOnMobile = true) {
            const conv = conversations.find(c => c.id === convId);
            if (!conv) return;
            activeConvId = conv.id;

            const initial = conv.seller.charAt(0).toUpperCase();
            $('#chat-empty').addClass('hidden').removeClass('md:flex');
            $('#chat-main').removeClass('hidden').addClass('flex');
            $('#chat-seller-name').text(conv.seller);
            $('#chat-seller-initial').text(initial);
            $('#chat-product-title').text(conv.title);
            $('#chat-product-price').text(formatPrice(conv.price));
            if (conv.image) {
                $('#chat-product-img').attr('src', conv.image).removeClass('hidden');
            } else {
                $('#chat-product-img').removeAttr('src');
            }
            $('#chat-product-link').attr('href', 'details.php?id=' + conv.productId);

            const $messages = $('#chat-messages');
            $messages.html('<div class="flex justify-center mb-2"><span class="text-[11px] bg-slate-800 text-slate-400 border border-slate-700 px-3 py-1 rounded-full">Today</span></div>');
            conv.messages.forEach(msg => appendMessageBubble($messages, msg.text, msg.outgoing, msg.time));

            renderConversationList();
            if (openOnMobile) showMobileChatView(true);
        }

        function renderConversationList() {
            const $list = $('#chat-list').empty();
            const filtered = conversations.filter(c =>
                !searchFilter
                || c.seller.toLowerCase().includes(searchFilter)
                || c.title.toLowerCase().includes(searchFilter)
                || c.lastMessage.toLowerCase().includes(searchFilter)
            );
            $('#chat-count-badge').text(conversations.length);

            if (filtered.length === 0) {
                $list.append($('<p class="text-sm text-slate-400 p-4 text-center">').text('No matching conversations.'));
                return;
            }

            filtered.forEach(conv => {
                const isActive = conv.id === activeConvId;
                const initial = conv.seller.charAt(0).toUpperCase();
                const $card = $(`<button type="button" class="w-full text-left p-3 rounded-lg transition flex items-start gap-3 border ${isActive ? 'bg-slate-700/80 border-brand/60 border-l-4 border-l-brand' : 'bg-slate-900/40 border-transparent hover:bg-slate-700/40'}">`);

                const $avatar = $('<div class="w-10 h-10 bg-brand text-white rounded-full flex items-center justify-center font-bold text-sm flex-shrink-0">').text(initial);
                const $meta = $('<div class="flex-grow min-w-0">').append(
                    $('<div class="flex items-center justify-between gap-2">').append(
                        $('<h4 class="font-bold text-sm text-white truncate">').text(conv.seller),
                        $('<span class="text-[11px] text-slate-400 flex-shrink-0">').text(conv.time)
                    ),
                    $('<div class="flex items-center gap-1.5 mt-1">').append(
                        conv.image ? $('<img class="w-5 h-5 rounded object-cover flex-shrink-0 bg-slate-700">').attr({ src: conv.image, alt: conv.title }) : null,
                        $('<span class="text-xs text-brand font-medium truncate">').text(conv.title)
                    ),
                    $('<p class="text-xs text-slate-400 truncate mt-1">').text(conv.lastMessage)
                );

                $card.append($avatar, $meta).on('click', () => selectConversation(conv.id, true));
                $list.append($card);
            });
        }

        $('#chat-search-input').off('input').on('input', function () {
            searchFilter = ($(this).val() || '').trim().toLowerCase();
            renderConversationList();
        });

        $('#chat-mobile-back').off('click').on('click', () => showMobileChatView(false));

        $('#chat-form').off('submit').on('submit', event => {
            event.preventDefault();
            const $input = $('#chat-input');
            const message = $input.val().trim();
            if (!message) return;

            const time = new Date().toLocaleTimeString([], { hour: 'numeric', minute: '2-digit' });
            const conv = conversations.find(c => c.id === activeConvId);
            if (conv) {
                conv.messages.push({ outgoing: true, text: message, time });
                conv.lastMessage = 'You: ' + message;
                conv.time = time;
            }

            appendMessageBubble($('#chat-messages'), message, true, time);
            renderConversationList();
            $input.val('');
        });

        selectConversation(activeConvId, true);
    }

    async function initChat() {
        const user = await getSession();
        if (!user) {
            window.location.href = 'login.php';
            return;
        }

        const id = currentProductId();
        const product = id && await loadProduct(id).catch(() => null);
        if (product) {
            renderChat(user, product, id);
        } else {
            $('#chat-count-badge').text('0');
            $('#chat-list').append($('<p class="text-sm text-slate-400 p-4 text-center">').text('No active conversations.'));
        }
    }

    // Navigation and page startup

    function updateNavigation(user) {
        if (!user) return;

        const desktop = $('<div class="flex items-center gap-3 ml-3">').append(
            $('<a href="listing.php" class="bg-brand text-white px-4 py-2 rounded-lg text-sm font-semibold hover:bg-brandDark transition-colors inline-flex items-center gap-1.5"><i class="fas fa-plus-circle text-xs" aria-hidden="true"></i><span>Make a Listing</span></a>'),
            $('<span class="text-slate-200 text-sm font-semibold inline-flex items-center gap-1.5"><i class="fas fa-user-circle text-brand" aria-hidden="true"></i></span>')
                .append(document.createTextNode(user.name)),
            logoutForm('text-slate-400 hover:text-red-400 px-2.5 py-1.5 text-sm font-medium transition-colors')
        );
        $('#desktop-menu a[href="login.php"]').replaceWith(desktop);
        $('#mobile-menu a[href="login.php"]').replaceWith(
            $('<a href="listing.php" class="block text-center bg-brand hover:bg-brandDark text-white px-4 py-2.5 rounded-lg text-sm font-semibold transition-colors mb-2"><i class="fas fa-plus-circle mr-1.5 text-xs" aria-hidden="true"></i>Make a Listing</a>'),
            logoutForm('block text-center py-2 text-red-400 hover:text-red-300 w-full text-sm font-semibold transition-colors')
        );
    }

    function logoutForm(buttonClass) {
        return $('<form method="post" action="process.php">').append(
            $('<input type="hidden" name="action" value="logout">'),
            $('<button type="submit">').addClass(buttonClass).text('Logout')
        );
    }

    function initAuthTabs() {
        const activeClasses = 'text-brand border-b-2 border-brand bg-slate-800';
        const inactiveClasses = 'text-slate-400 hover:text-brand';

        $('#tab-login, #tab-register').on('click', function () {
            const tab = this.id === 'tab-login' ? 'login' : 'register';
            const otherTab = tab === 'login' ? 'register' : 'login';
            $('#' + otherTab + '-form').hide();
            $('#' + tab + '-form').fadeIn();
            $(this).addClass(activeClasses).removeClass(inactiveClasses);
            $('#tab-' + otherTab).removeClass(activeClasses).addClass(inactiveClasses);
        });
    }

    $(function () {
        const params = new URLSearchParams(window.location.search);
        if (params.get('login') === 'success') {
            const notice = $('<div class="bg-green-500 text-white text-center py-2 font-bold shadow-md relative z-[60]">Successfully signed in!</div>');
            notice.append($('<button type="button" aria-label="Dismiss" class="absolute right-4 top-2"><i class="fas fa-times"></i></button>')
                .on('click', () => notice.slideUp()));
            $('body').prepend(notice);
            setTimeout(() => notice.slideUp(), 3000);
        }

        $('#mobile-menu-btn').on('click', function () {
            const $btn = $(this);
            $('#mobile-menu').slideToggle('fast', function () {
                $btn.attr('aria-expanded', $(this).is(':visible') ? 'true' : 'false');
            });
        });
        $('#filter-toggle-btn').on('click', () => $('#sidebar-filters').slideToggle('fast'));
        initAuthTabs();
        getSession().then(updateNavigation);

        const pages = {
            index: initHome,
            products: initMarket,
            details: initDetails,
            listing: initListing,
            contact: initContact,
            chat: initChat
        };
        const initPage = pages[document.body.dataset.page];
        if (initPage) {
            initPage().catch(error => console.error(error));
        }
    });
})();
