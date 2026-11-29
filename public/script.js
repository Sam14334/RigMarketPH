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
        // Condition badge colors tuned for dark product cards
        let condBadgeClass = "bg-slate-700 text-slate-300";
        if (product.condition === "Brand New") condBadgeClass = "bg-emerald-500/15 text-emerald-300 border border-emerald-500/30";
        if (product.condition === "Like New") condBadgeClass = "bg-sky-500/15 text-sky-300 border border-sky-500/30";

        let statusBadge = "";
        if (product.status === "Sold") {
            statusBadge = `<div class="absolute inset-0 bg-slate-800/70 flex items-center justify-center z-10">
                              <span class="bg-red-600 text-white font-black uppercase text-xl px-4 py-2 rounded-lg transform -rotate-12 shadow-lg tracking-widest border-2 border-red-700">SOLD</span>
                           </div>`;
        } else if (product.status === "Pending") {
            statusBadge = `<div class="absolute top-2 left-2 bg-yellow-500 text-slate-900 text-xs px-2 py-1 rounded shadow font-bold z-10 uppercase tracking-wide">Pending</div>`;
        }

        // Stagger each card's slide-up entrance by 35ms when a grid updates
        const safeIndex = (typeof index === 'number' && !isNaN(index)) ? index : 0;
        const delayStyle = `style="animation-delay: ${(safeIndex % CATALOG_PAGE_SIZE) * 35}ms;"`;

        return `
            <a href="details.php?id=${escapeHtml(product.id)}" ${delayStyle} class="listing-card-animate bg-slate-800 border border-slate-700 rounded-lg overflow-hidden hover:shadow-xl hover:border-brand hover:-translate-y-1 transition-all duration-200 flex flex-col relative group cursor-pointer block">
                ${statusBadge}
                <div class="relative overflow-hidden">
                    <img ${product.image ? `src="${escapeHtml(product.image)}"` : ''} alt="${escapeHtml(product.title)}" loading="lazy" width="400" height="192" onerror="this.onerror=null;this.removeAttribute('src');this.classList.add('bg-slate-700');" class="w-full h-48 object-cover bg-slate-700 group-hover:scale-105 transition-transform duration-300">
                    <span class="absolute top-2 right-2 bg-slate-900/90 text-white text-xs px-2 py-1 rounded shadow">${escapeHtml(product.category)}</span>
                </div>
                <div class="p-4 flex-grow flex flex-col">
                    <h3 class="font-bold text-white mb-1 truncate text-lg group-hover:text-brand transition-colors" title="${escapeHtml(product.title)}">${escapeHtml(product.title)}</h3>
                    <p class="text-xs text-slate-400 mb-3 italic h-8 overflow-hidden line-clamp-2" title="${escapeHtml(product.specs)}">${escapeHtml(product.specs)}</p>
                    <p class="text-white font-bold text-xl mb-4">${escapeHtml(formatPrice(product.price))}</p>
                    <div class="flex justify-between items-center text-xs text-slate-400 mt-auto pt-3 border-t border-slate-700">
                        <span class="${condBadgeClass} px-2 py-1 rounded font-medium">${escapeHtml(product.condition)}</span>
                        <span><i class="fas fa-map-marker-alt text-red-500"></i> ${escapeHtml(product.location)}</span>
                    </div>
                </div>
            </a>`;
    }

    // Home page

    async function initHome() {
        const $grid = $('#recent-listings-grid');
        const [productsResult, categories] = await Promise.all([
            loadProducts().then(products => ({ products })).catch(() => ({ products: [], failed: true })),
            loadCategories().catch(() => [])
        ]);
        const { products, failed } = productsResult;

        categoryNames(categories, products).forEach(name => {
            $('<button type="button" class="home-category-btn inline-block px-5 py-2 border border-slate-600 rounded-full text-slate-300 hover:border-brand hover:text-brand transition focus:outline-none">')
                .attr('data-category', name).text(name).appendTo('#home-categories');
        });
        let currentCategory = 'All';
        let searchQuery = '';
        let searchLocation = '';

        let renderRecentListings = function () {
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
        };

        renderRecentListings();
        $grid.attr('aria-busy', 'false');

        let categoryTransitionTimeout = null;

        // Fresh Listings grid: fade out current cards, swap in new ones, then let them slide up
        function animateGridUpdate() {
            if (categoryTransitionTimeout) clearTimeout(categoryTransitionTimeout);

            $grid.css({
                'transition': 'opacity 0.16s ease-out, transform 0.16s ease-out',
                'opacity': '0',
                'transform': 'translateY(10px)'
            });

            categoryTransitionTimeout = setTimeout(() => {
                renderRecentListings();
                $grid.css({ 'transition': 'none', 'opacity': '1', 'transform': 'translateY(0)' });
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

        // custom animated location dropdown
        const $customLocBtn = $('#custom-location-btn');
        const $customLocMenu = $('#custom-location-menu');
        const $customLocArrow = $('#custom-location-arrow');
        const $customLocLabel = $('#custom-location-selected-text');
        const $nativeLocSelect = $('#home-location-select');

        function openLocationDropdown() {
            $customLocMenu.removeClass('opacity-0 invisible -translate-y-2 pointer-events-none')
                .addClass('opacity-100 visible translate-y-0 pointer-events-auto');
            $customLocArrow.addClass('rotate-180 text-brand').removeClass('text-slate-400');
        }

        function closeLocationDropdown() {
            $customLocMenu.addClass('opacity-0 invisible -translate-y-2 pointer-events-none')
                .removeClass('opacity-100 visible translate-y-0 pointer-events-auto');
            $customLocArrow.removeClass('rotate-180 text-brand').addClass('text-slate-400');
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

            $('.custom-location-option').removeClass('bg-slate-700/50 text-white font-medium').addClass('text-slate-300');
            $('.custom-location-option .check-icon').addClass('hidden');

            $(this).addClass('bg-slate-700/50 text-white font-medium').removeClass('text-slate-300');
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

            // reset category to all
            currentCategory = 'All';
            $('.home-category-btn').removeClass('active-category border-brand text-brand').addClass('border-slate-600 text-slate-300');
            $('.home-category-btn[data-category="All"]').addClass('active-category border-brand text-brand').removeClass('border-slate-600 text-slate-300');

            // update title
            if (searchQuery || searchLocation) {
                let tags = [];
                if (searchQuery) tags.push(`"${$('#home-search-input').val().trim()}"`);
                if (searchLocation) tags.push(`Location: ${$('#home-location-select option:selected').text()}`);
                $('#fresh-listings-title').text(`Search Results for ${tags.join(', ')}`);
            } else {
                $('#fresh-listings-title').text('Fresh Listings');
            }

            // Animate Fresh Listings grid with the new search results
            animateGridUpdate();

            // scroll to results
            $('html, body').animate({ scrollTop: $('#recent-listings-grid').offset().top - 120 }, 250);
        });

        // Floating "Go to Top" button (bottom-right of index.php): show after scrolling past the search bar
        const $backToTopBtn = $('#back-to-top');
        const $searchForm = $('#search-form');

        if ($backToTopBtn.length && $searchForm.length) {
            const checkSearchVisibility = function() {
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
            $backToTopBtn.on('click', function(e) {
                e.preventDefault();
                $('html, body').animate({ scrollTop: 0 }, 400);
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

        const status = product.status || 'Available';
        const statusClasses = { Available: 'bg-green-500', Pending: 'bg-yellow-500', Sold: 'bg-red-600' };
        $('#detail-status').text(status).addClass(statusClasses[status] || 'bg-slate-800 text-white');
        renderGallery(product);
        $('#details-container').removeClass('hidden');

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

    function renderChat(user, product, id) {
        const seller = product.seller_name || product.sellerName || 'Seller';
        const initial = seller.charAt(0).toUpperCase();
        $('#chat-empty').addClass('hidden');
        $('#chat-main').removeClass('hidden');
        $('#chat-seller-name').text(seller);
        $('#chat-seller-initial').text(initial);
        $('#chat-product-title').text(product.title);
        $('#chat-product-price').text(formatPrice(product.price));
        if (product.image) $('#chat-product-img').attr('src', product.image);
        $('#chat-product-link').attr('href', 'details.php?id=' + id);

        const messages = $('#chat-messages');
        messages.append($('<div class="flex justify-start">').append(
            $('<p class="text-sm bg-slate-800 border border-slate-700 text-white rounded-2xl rounded-tl-none px-4 py-2 max-w-[75%] shadow-sm">')
                .text('Hi ' + user.name.split(' ')[0] + ', regarding the ' + product.title + ', are you interested?')
        ));
        $('#chat-list').append($('<div class="p-3 bg-slate-700/80 border-l-4 border-brand flex items-center space-x-3 mb-1 rounded-r">').append(
            $('<div class="w-10 h-10 bg-brand text-white rounded-full flex items-center justify-center font-bold flex-shrink-0">').text(initial),
            $('<div class="flex-grow overflow-hidden">').append(
                $('<h4 class="font-bold text-sm text-white truncate">').text(seller),
                $('<p class="text-xs text-slate-300 truncate">').text(product.title)
            )
        ));

        $('#chat-form').on('submit', event => {
            event.preventDefault();
            const input = $('#chat-input');
            const message = input.val().trim();
            if (!message) return;

            messages.append($('<div class="flex justify-end mt-4">').append(
                $('<p class="text-sm bg-brand text-white rounded-2xl rounded-tr-none px-4 py-2 max-w-[75%] shadow-sm">').text(message)
            ));
            input.val('');
            messages[0].scrollTop = messages[0].scrollHeight;
        });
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
            $('#chat-list').append($('<p class="text-sm text-slate-400 p-4 text-center">').text('No active conversations.'));
        }
    }

    // Navigation and page startup

    function updateNavigation(user) {
        if (!user) return;

        const desktop = $('<div class="flex items-center space-x-4">').append(
            $('<a href="listing.php" class="bg-brand text-white px-4 py-2 rounded font-semibold hover:bg-brandDark transition"><i class="fas fa-plus-circle mr-1"></i> Make a Listing</a>'),
            $('<span class="text-slate-300 font-semibold"><i class="fas fa-user-circle text-brand mr-1"></i></span>')
                .append(document.createTextNode(user.name)),
            logoutForm('text-slate-400 hover:text-red-600 px-3 py-2 font-medium transition')
        );
        $('#desktop-menu a[href="login.php"]').replaceWith(desktop);
        $('#mobile-menu a[href="login.php"]').replaceWith(
            $('<a href="listing.php" class="block py-1 text-blue-400 font-semibold"><i class="fas fa-plus-circle mr-1"></i> Make a Listing</a>'),
            logoutForm('block py-1 text-red-600 w-full text-left font-semibold')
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

        $('#mobile-menu-btn').on('click', () => $('#mobile-menu').slideToggle('fast'));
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
