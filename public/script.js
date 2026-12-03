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
    const LISTING_STATUSES = ['Available', 'Reserved', 'Sold'];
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

    function listingStatus(status) {
        return status === 'Pending' ? 'Reserved' : (status || 'Available');
    }

    const NCR_CITIES = [
        'caloocan', 'las pinas', 'makati', 'malabon', 'mandaluyong', 'manila',
        'marikina', 'muntinlupa', 'navotas', 'paranaque', 'pasay', 'pasig',
        'pateros', 'quezon city', 'san juan', 'taguig', 'valenzuela'
    ];

    function normalizeLocationText(value) {
        return String(value ?? '')
            .toLowerCase()
            .normalize('NFD')
            .replace(/[\u0300-\u036f]/g, '')
            .replace(/,/g, ' ')
            .replace(/\s+/g, ' ')
            .trim();
    }

    function matchesLocation(productLocation, selectedLocation) {
        const searchNorm = normalizeLocationText(selectedLocation);
        if (!searchNorm) return true;

        const productNorm = normalizeLocationText(productLocation);
        if (!productNorm) return false;
        if (productNorm.includes(searchNorm)) return true;

        if (searchNorm === 'metro manila') {
            return NCR_CITIES.some(city => productNorm.includes(city));
        }

        const parts = String(selectedLocation).split(',').map(p => normalizeLocationText(p)).filter(Boolean);
        if (parts.length >= 2) {
            const [cityPart, provincePart] = parts;
            const cityBase = cityPart.replace(/\s+city$/, '');
            const cityMatches = productNorm.includes(cityPart) || (cityBase.length >= 4 && productNorm.includes(cityBase));
            if (!cityMatches) return false;

            const prodParts = String(productLocation ?? '').split(',').map(p => normalizeLocationText(p)).filter(Boolean);
            if (prodParts.length >= 2) {
                return prodParts.slice(1).join(' ').includes(provincePart);
            }
            return true;
        }

        return false;
    }

    function matchesSearch(product, query, location) {
        return matchesLocation(product.location, location)
            && (!query || SEARCH_FIELDS.some(field => (product[field] ?? '').toLowerCase().includes(query)));
    }

    function getPhilippineCities() {
        const el = document.getElementById('ph-cities-data');
        if (!el) return [];
        try {
            const parsed = JSON.parse(el.textContent || '[]');
            return Array.isArray(parsed) ? parsed : [];
        } catch {
            return [];
        }
    }

    function initLocationPickers() {
        const cities = getPhilippineCities();
        if (!cities.length) return;

        $('[data-location-picker]').each(function () {
            const $wrapper = $(this);
            const $input = $wrapper.find('input[role="combobox"]');
            const $menu = $wrapper.find('[data-location-menu]');
            const $toggle = $wrapper.find('[data-location-toggle]');
            const $clear = $wrapper.find('[data-location-clear]');
            const $arrow = $wrapper.find('[data-location-arrow]');
            const includeAll = $wrapper.attr('data-include-all') === 'true';
            const includeRegions = $wrapper.attr('data-include-regions') === 'true';

            const options = [];
            if (includeAll) options.push({ value: '', label: 'All Locations', search: 'all locations' });
            if (includeRegions) options.push({ value: 'Metro Manila', label: 'Metro Manila (All NCR Cities)', search: 'metro manila ncr' });
            cities.forEach(city => options.push({ value: city, label: city, search: normalizeLocationText(city) }));

            let isOpen = false;
            let activeIndex = -1;
            let filteredOptions = options;

            function syncClearBtn() {
                const hasVal = ($input.val() || '').trim().length > 0;
                $clear.toggleClass('hidden', !hasVal);
            }

            function renderOptions(queryText) {
                const q = normalizeLocationText(queryText);
                if (!q) {
                    filteredOptions = options;
                } else {
                    const starts = [];
                    const contains = [];
                    options.forEach(opt => {
                        if (opt.value === '') return;
                        if (opt.search.startsWith(q)) {
                            starts.push(opt);
                        } else if (opt.search.includes(q)) {
                            contains.push(opt);
                        }
                    });
                    filteredOptions = [...starts, ...contains];
                }

                activeIndex = -1;
                $menu.empty();

                if (!filteredOptions.length) {
                    $menu.append('<div class="px-4 py-3 text-sm text-slate-400 text-center">No matching Philippine city found</div>');
                    return;
                }

                const currentNorm = normalizeLocationText($input.val());
                filteredOptions.forEach((opt, idx) => {
                    const isSelected = (opt.value === '' && currentNorm === '')
                        || (opt.value !== '' && normalizeLocationText(opt.value) === currentNorm);
                    const $item = $('<div>')
                        .attr({ role: 'option', 'data-index': idx, 'aria-selected': isSelected ? 'true' : 'false' })
                        .addClass('location-option px-4 py-2 text-sm cursor-pointer flex items-center justify-between transition-colors '
                            + (isSelected ? 'bg-slate-700/70 text-white font-medium' : 'text-slate-300 hover:bg-slate-700/80 hover:text-white'))
                        .append($('<span>').text(opt.label))
                        .append($('<i class="fas fa-check text-xs text-brand">').toggleClass('hidden', !isSelected));
                    $menu.append($item);
                });
            }

            function openMenu(filterText) {
                renderOptions(filterText ?? $input.val());
                $menu.removeClass('hidden');
                $input.attr('aria-expanded', 'true');
                $arrow.addClass('rotate-180 text-brand').removeClass('text-slate-400');
                isOpen = true;
            }

            function closeMenu() {
                if (!isOpen) return;
                $menu.addClass('hidden');
                $input.attr('aria-expanded', 'false');
                $arrow.removeClass('rotate-180 text-brand').addClass('text-slate-400');
                isOpen = false;
                activeIndex = -1;
            }

            function selectOption(opt) {
                $input.val(opt.value);
                syncClearBtn();
                closeMenu();
                $input.trigger('change');
            }

            function highlightOption(index) {
                const $items = $menu.find('.location-option');
                if (!$items.length) return;
                activeIndex = (index + $items.length) % $items.length;
                $items.removeClass('bg-brand/20 text-white');
                const $active = $items.eq(activeIndex).addClass('bg-brand/20 text-white');
                $active[0]?.scrollIntoView({ block: 'nearest' });
            }

            $input.on('focus', function () {
                openMenu($input.val());
            });

            $input.on('input', function () {
                syncClearBtn();
                openMenu($input.val());
            });

            $input.on('keydown', function (e) {
                if (e.key === 'ArrowDown') {
                    e.preventDefault();
                    if (!isOpen) openMenu($input.val());
                    highlightOption(activeIndex + 1);
                } else if (e.key === 'ArrowUp') {
                    e.preventDefault();
                    if (!isOpen) openMenu($input.val());
                    highlightOption(activeIndex <= 0 ? filteredOptions.length - 1 : activeIndex - 1);
                } else if (e.key === 'Enter' && isOpen && activeIndex >= 0 && filteredOptions[activeIndex]) {
                    e.preventDefault();
                    selectOption(filteredOptions[activeIndex]);
                } else if (e.key === 'Escape') {
                    closeMenu();
                }
            });

            $menu.on('mousedown', '.location-option', function (e) {
                e.preventDefault();
                const idx = Number($(this).attr('data-index'));
                if (filteredOptions[idx]) {
                    selectOption(filteredOptions[idx]);
                }
            });

            $toggle.on('click', function (e) {
                e.preventDefault();
                e.stopPropagation();
                if (isOpen) {
                    closeMenu();
                } else {
                    $input.focus();
                    openMenu('');
                }
            });

            $clear.on('click', function (e) {
                e.preventDefault();
                e.stopPropagation();
                $input.val('');
                syncClearBtn();
                $input.trigger('input').trigger('change').focus();
            });

            $(document).on('click', function (e) {
                if (!$(e.target).closest($wrapper).length) {
                    closeMenu();
                }
            });

            syncClearBtn();
        });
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
        const status = listingStatus(product.status);
        if (status === "Sold") {
            statusBadge = `<div class="absolute inset-0 bg-slate-800/70 flex items-center justify-center z-10">
                              <span class="bg-red-600 text-white font-black uppercase text-xl px-4 py-2 rounded-lg transform -rotate-12 shadow-lg tracking-widest border-2 border-red-700">SOLD</span>
                           </div>`;
        } else if (status === "Reserved") {
            statusBadge = `<div class="absolute top-2 left-2 bg-yellow-500 text-slate-900 text-xs px-2 py-1 rounded shadow font-bold z-10 uppercase tracking-wide">Reserved</div>`;
        }

        // Stagger each card's slide-up entrance by 35ms when a grid updates
        const safeIndex = (typeof index === 'number' && !isNaN(index)) ? index : 0;
        const delayStyle = `style="animation-delay: ${(safeIndex % CATALOG_PAGE_SIZE) * 35}ms;"`;

        const videoBadge = product.has_video
            ? '<span class="absolute bottom-2 left-2 bg-slate-900/90 text-white text-[11px] px-2 py-0.5 rounded shadow flex items-center gap-1 font-medium"><i class="fas fa-play text-brand text-[9px]"></i> Video</span>'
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

        $('#search-form').submit(function (e) {
            e.preventDefault();
            searchQuery = ($('#home-search-input').val() || '').trim().toLowerCase();
            const rawLocation = ($('#home-location-input').val() || '').trim();
            searchLocation = rawLocation;

            // reset category to all
            currentCategory = 'All';
            $('.home-category-btn').removeClass('active-category border-brand text-brand').addClass('border-slate-600 text-slate-300');
            $('.home-category-btn[data-category="All"]').addClass('active-category border-brand text-brand').removeClass('border-slate-600 text-slate-300');

            // update title
            if (searchQuery || searchLocation) {
                let tags = [];
                if (searchQuery) tags.push(`"${$('#home-search-input').val().trim()}"`);
                if (searchLocation) tags.push(`Location: ${rawLocation}`);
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
            let searchLocation = ($('#market-location-input').val() || '').trim();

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
                if (searchLocation) tags.push(`Location: ${searchLocation}`);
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
        $('.filter-category, .filter-condition, .filter-brand, #min-price, #max-price, #sort-select, #market-search-input, #market-location-input').on('change input', function () {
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
        const mediaItems = [...(product.listing_images ?? [])].sort((a, b) => {
            if (Boolean(a.is_primary) !== Boolean(b.is_primary)) {
                return a.is_primary ? -1 : 1;
            }
            return (a.display_order ?? 0) - (b.display_order ?? 0);
        });
        const mainImage = $('#detail-image').attr('alt', product.title);
        const mainVideo = $('#detail-video');
        const primaryItem = mediaItems.find(item => item.is_primary && (item.media_type || 'image') === 'image')
            || mediaItems.find(item => (item.media_type || 'image') === 'image');
        const initialImage = primaryItem?.image_url || product.image;

        function showImage(url) {
            if (mainVideo.length && mainVideo[0]) {
                mainVideo[0].pause();
                mainVideo.addClass('hidden');
            }
            if (url) mainImage.attr('src', url);
            mainImage.removeClass('hidden');
        }

        function showVideo(url) {
            mainImage.addClass('hidden');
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

        const status = listingStatus(product.status);
        const statusClasses = { Available: 'bg-green-500', Reserved: 'bg-yellow-500', Sold: 'bg-red-600' };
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

    const MAX_LISTING_IMAGES = 10;
    const MAX_LISTING_VIDEOS = 1;
    const MAX_IMAGE_BYTES = 5 * 1024 * 1024;
    const MAX_VIDEO_BYTES = 25 * 1024 * 1024;
    const IMAGE_MIMES = new Set(['image/jpeg', 'image/png', 'image/webp']);
    const VIDEO_MIMES = new Set(['video/mp4', 'video/webm']);

    function formatFileSize(bytes) {
        if (bytes >= 1024 * 1024) return (bytes / (1024 * 1024)).toFixed(1) + ' MB';
        return Math.max(1, Math.round(bytes / 1024)) + ' KB';
    }

    function uploadToSignedUrl(uploadUrl, file, onProgress) {
        return new Promise((resolve, reject) => {
            const xhr = new XMLHttpRequest();
            xhr.open('PUT', uploadUrl, true);
            xhr.setRequestHeader('Content-Type', file.type);
            xhr.upload.onprogress = event => {
                if (event.lengthComputable && typeof onProgress === 'function') {
                    onProgress(event.loaded, event.total);
                }
            };
            xhr.onload = () => {
                if (xhr.status >= 200 && xhr.status < 300) {
                    resolve();
                } else {
                    reject(new Error('Cloud upload failed (HTTP ' + xhr.status + ').'));
                }
            };
            xhr.onerror = () => reject(new Error('Network error while uploading ' + file.name + '.'));
            xhr.send(file);
        });
    }

    async function initListing() {
        const $form = $('#listing-form');
        const $category = $('#post-category');
        const $submit = $form.find('button[type="submit"]');
        const $dropzone = $('#media-dropzone');
        const $fileInput = $('#post-media');
        const $previews = $('#media-previews');
        const $mediaCount = $('#media-count');
        const $mediaError = $('#media-error');
        const $mediaHint = $('#media-hint');
        const $progressWrap = $('#upload-progress-wrap');
        const $progressBar = $('#upload-progress-bar');
        const $progressPct = $('#upload-progress-pct');
        const $progressLabel = $('#upload-progress-label');

        const selectedMedia = [];
        let nextMediaId = 1;

        function showMediaError(message) {
            if (!message) {
                $mediaError.addClass('hidden').text('');
            } else {
                $mediaError.removeClass('hidden').text(message);
            }
        }

        function ensureCoverImage() {
            const hasPrimary = selectedMedia.some(item => item.mediaType === 'image' && item.isPrimary);
            if (!hasPrimary) {
                const firstImage = selectedMedia.find(item => item.mediaType === 'image');
                if (firstImage) firstImage.isPrimary = true;
            }
        }

        function renderMediaPreviews() {
            ensureCoverImage();
            const imageCount = selectedMedia.filter(item => item.mediaType === 'image').length;
            const videoCount = selectedMedia.filter(item => item.mediaType === 'video').length;
            $mediaCount.text(`${imageCount}/${MAX_LISTING_IMAGES} photos • ${videoCount}/${MAX_LISTING_VIDEOS} video`);

            $previews.empty();
            if (selectedMedia.length === 0) {
                $previews.addClass('hidden');
                $mediaHint.addClass('hidden');
                return;
            }

            $previews.removeClass('hidden');
            $mediaHint.toggleClass('hidden', imageCount < 2);

            selectedMedia.forEach(item => {
                const isImage = item.mediaType === 'image';
                const $card = $('<div class="relative rounded-lg overflow-hidden border-2 bg-slate-900 group">')
                    .addClass(item.isPrimary ? 'border-brand' : 'border-slate-700');

                if (isImage) {
                    const $mediaBtn = $('<button type="button" class="block w-full text-left focus:outline-none" title="Set as cover photo">').append(
                        $('<img class="w-full h-28 object-cover block">').attr({ src: item.previewUrl, alt: item.file.name })
                    ).on('click', () => {
                        selectedMedia.forEach(m => { m.isPrimary = false; });
                        item.isPrimary = true;
                        renderMediaPreviews();
                    });
                    $card.append($mediaBtn);
                } else {
                    $card.append(
                        $('<div class="relative w-full h-28 bg-black flex items-center justify-center">').append(
                            $('<video class="w-full h-28 object-cover opacity-80" muted playsinline preload="metadata">').attr('src', item.previewUrl),
                            $('<span class="absolute inset-0 flex items-center justify-center pointer-events-none"><i class="fas fa-play-circle text-brand text-3xl drop-shadow"></i></span>')
                        )
                    );
                }

                if (item.isPrimary) {
                    $card.append('<span class="absolute top-1.5 left-1.5 bg-brand text-white text-[10px] font-bold px-2 py-0.5 rounded shadow uppercase tracking-wide"><i class="fas fa-star mr-1"></i>Cover</span>');
                } else if (!isImage) {
                    $card.append('<span class="absolute top-1.5 left-1.5 bg-slate-900/90 text-white text-[10px] font-bold px-2 py-0.5 rounded shadow uppercase tracking-wide">Video</span>');
                }

                const $removeBtn = $('<button type="button" aria-label="Remove file" class="absolute top-1.5 right-1.5 bg-slate-900/85 hover:bg-red-600 text-white w-6 h-6 rounded-full flex items-center justify-center text-xs transition shadow">&times;</button>')
                    .on('click', event => {
                        event.stopPropagation();
                        URL.revokeObjectURL(item.previewUrl);
                        const idx = selectedMedia.findIndex(m => m.id === item.id);
                        if (idx !== -1) selectedMedia.splice(idx, 1);
                        showMediaError('');
                        renderMediaPreviews();
                    });
                $card.append($removeBtn);

                $card.append(
                    $('<div class="px-2 py-1 bg-slate-800/90 text-[11px] text-slate-300 flex justify-between items-center gap-1">').append(
                        $('<span class="truncate">').text(item.file.name),
                        $('<span class="text-slate-400 flex-shrink-0">').text(formatFileSize(item.file.size))
                    )
                );

                $previews.append($card);
            });
        }

        function addFiles(fileList) {
            showMediaError('');
            const errors = [];

            for (const file of Array.from(fileList)) {
                const isImage = IMAGE_MIMES.has(file.type);
                const isVideo = VIDEO_MIMES.has(file.type);

                if (!isImage && !isVideo) {
                    errors.push(`${file.name}: unsupported format (use JPG, PNG, WebP, MP4, or WebM).`);
                    continue;
                }
                if (isImage) {
                    if (file.size > MAX_IMAGE_BYTES) {
                        errors.push(`${file.name}: exceeds 5 MB image limit.`);
                        continue;
                    }
                    const imageCount = selectedMedia.filter(m => m.mediaType === 'image').length;
                    if (imageCount >= MAX_LISTING_IMAGES) {
                        errors.push(`Maximum ${MAX_LISTING_IMAGES} photos allowed per listing.`);
                        continue;
                    }
                } else {
                    if (file.size > MAX_VIDEO_BYTES) {
                        errors.push(`${file.name}: exceeds 25 MB video limit.`);
                        continue;
                    }
                    const videoCount = selectedMedia.filter(m => m.mediaType === 'video').length;
                    if (videoCount >= MAX_LISTING_VIDEOS) {
                        errors.push(`Maximum ${MAX_LISTING_VIDEOS} video allowed per listing.`);
                        continue;
                    }
                }

                selectedMedia.push({
                    id: nextMediaId++,
                    file,
                    mediaType: isImage ? 'image' : 'video',
                    previewUrl: URL.createObjectURL(file),
                    isPrimary: false,
                });
            }

            if (errors.length > 0) {
                showMediaError(errors[0]);
            }
            renderMediaPreviews();
        }

        $dropzone.on('click', () => $fileInput.trigger('click'));
        $dropzone.on('keydown', event => {
            if (event.key === 'Enter' || event.key === ' ') {
                event.preventDefault();
                $fileInput.trigger('click');
            }
        });
        $fileInput.on('click', event => event.stopPropagation());
        $fileInput.on('change', function () {
            if (this.files && this.files.length > 0) {
                addFiles(this.files);
                this.value = '';
            }
        });

        $dropzone.on('dragenter dragover', event => {
            event.preventDefault();
            event.stopPropagation();
            $dropzone.addClass('border-brand bg-slate-800/80');
        });
        $dropzone.on('dragleave dragend', event => {
            event.preventDefault();
            event.stopPropagation();
            $dropzone.removeClass('border-brand bg-slate-800/80');
        });
        $dropzone.on('drop', event => {
            event.preventDefault();
            event.stopPropagation();
            $dropzone.removeClass('border-brand bg-slate-800/80');
            const files = event.originalEvent?.dataTransfer?.files;
            if (files && files.length > 0) {
                addFiles(files);
            }
        });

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
            showMediaError('');

            const hasPhoto = selectedMedia.some(item => item.mediaType === 'image');
            if (!hasPhoto) {
                showMediaError('Please add at least 1 photo for your listing cover.');
                $dropzone.focus();
                return;
            }

            $submit.prop('disabled', true).text('Preparing upload...');
            $progressWrap.removeClass('hidden');
            $progressBar.css('width', '0%');
            $progressPct.text('0%');
            $progressLabel.text('Preparing secure upload...');

            try {
                if (!await getSession()) {
                    alert('You must be logged in to post a listing!');
                    window.location.href = 'login.php';
                    return;
                }

                // Order: primary cover photo first, then remaining photos, then optional video
                const ordered = [
                    ...selectedMedia.filter(m => m.mediaType === 'image' && m.isPrimary),
                    ...selectedMedia.filter(m => m.mediaType === 'image' && !m.isPrimary),
                    ...selectedMedia.filter(m => m.mediaType === 'video'),
                ];

                const signRes = await request('sign_upload', {
                    method: 'POST',
                    headers: { 'Content-Type': 'application/json' },
                    body: JSON.stringify({
                        files: ordered.map(m => ({ type: m.file.type, size: m.file.size })),
                    }),
                });

                const uploads = signRes.uploads;
                const totalBytes = ordered.reduce((sum, item) => sum + item.file.size, 0) || 1;
                const loadedPerFile = new Array(ordered.length).fill(0);

                const updateProgress = () => {
                    const loaded = loadedPerFile.reduce((sum, n) => sum + n, 0);
                    const pct = Math.min(100, Math.round((loaded / totalBytes) * 100));
                    $progressBar.css('width', pct + '%');
                    $progressPct.text(pct + '%');
                };

                for (let i = 0; i < ordered.length; i++) {
                    $progressLabel.text(`Uploading ${i + 1} of ${ordered.length}: ${ordered[i].file.name}`);
                    await uploadToSignedUrl(uploads[i].upload_url, ordered[i].file, loaded => {
                        loadedPerFile[i] = loaded;
                        updateProgress();
                    });
                    loadedPerFile[i] = ordered[i].file.size;
                    updateProgress();
                }

                $progressLabel.text('Saving listing...');
                $submit.text('Saving Listing...');

                const payload = {
                    title: $('#post-title').val().trim(),
                    category_id: $('#post-category').val(),
                    price: parseInt($('#post-price').val(), 10),
                    condition: $('#post-condition').val(),
                    location: $('#post-location').val().trim(),
                    specs: $('#post-specs').val().trim(),
                    media: ordered.map((item, i) => ({
                        storage_path: uploads[i].storage_path,
                        media_type: uploads[i].media_type,
                        is_primary: item.isPrimary,
                    })),
                };

                const result = await request('create_listing', {
                    method: 'POST',
                    headers: { 'Content-Type': 'application/json' },
                    body: JSON.stringify(payload),
                });
                alert(result.message);
                window.location.href = 'products.php';
            } catch (error) {
                showMediaError(error.message || 'An error occurred while posting your listing. Please try again.');
                $progressWrap.addClass('hidden');
                $submit.prop('disabled', false).text('Post Listing');
            }
        });
    }

    // Listing management

    function listingMutation(action, data) {
        return request(action, {
            method: 'POST',
            headers: {
                'Content-Type': 'application/json',
                'X-CSRF-Token': document.body.dataset.listingCsrf,
            },
            body: JSON.stringify(data),
        });
    }

    async function initMyListings() {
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
                    if (!pending && !window.confirm('Delete this listing, its media, and any linked messages?')) return;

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

    async function initEditListing() {
        const $form = $('#listing-form');
        const $submit = $form.find('button[type="submit"]');
        const $status = $('#listing-edit-status');
        const $error = $('#listing-edit-error');
        const $category = $('#post-category');
        const $condition = $('#post-condition');
        const id = Number(document.body.dataset.listingId);
        const fields = {
            title: '#post-title', category_id: '#post-category', price: '#post-price', condition: '#post-condition',
            location: '#post-location', specs: '#post-specs', description: '#post-description',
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
            $('<a href="my_listings.php" class="text-slate-300 hover:text-brand transition font-medium whitespace-nowrap">My Listings</a>'),
            $('<span class="text-slate-300 font-semibold"><i class="fas fa-user-circle text-brand mr-1"></i></span>')
                .append(document.createTextNode(user.name)),
            logoutForm('text-slate-400 hover:text-red-600 px-3 py-2 font-medium transition')
        );
        const mobileLogin = $('#mobile-menu a[href="login.php"]');
        if (user.role === 'admin') {
            desktop.prepend($('<a href="admin.php" class="text-slate-300 hover:text-brand transition font-medium"><i class="fas fa-user-shield mr-1"></i> Admin</a>'));
            mobileLogin.before($('<a href="admin.php" class="block py-1 text-slate-300 hover:text-brand"><i class="fas fa-user-shield mr-1"></i> Admin</a>'));
        }
        $('#desktop-menu a[href="login.php"]').replaceWith(desktop);
        mobileLogin.replaceWith(
            $('<a href="listing.php" class="block py-1 text-blue-400 font-semibold"><i class="fas fa-plus-circle mr-1"></i> Make a Listing</a>'),
            $('<a href="my_listings.php" class="block py-1 text-slate-300 hover:text-brand">My Listings</a>'),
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

        $('[data-toggle-password]').on('click', function () {
            const $btn = $(this);
            const $input = $($btn.attr('data-toggle-password'));
            if (!$input.length) return;
            const showing = $input.attr('type') === 'text';
            $input.attr('type', showing ? 'password' : 'text');
            $btn.attr({
                'aria-label': showing ? 'Show password' : 'Hide password',
                'aria-pressed': showing ? 'false' : 'true'
            });
            $btn.find('i').toggleClass('fa-eye', showing).toggleClass('fa-eye-slash', !showing);
        });

        const $regForm = $('#register-form');
        const $regPassword = $('#reg-password');
        const $regConfirm = $('#reg-confirm-password');
        const $regFeedback = $('#reg-password-feedback');

        if ($regForm.length && $regPassword.length && $regConfirm.length) {
            function checkPasswordMatch() {
                const pwd = String($regPassword.val() ?? '');
                const confirm = String($regConfirm.val() ?? '');

                if (confirm === '') {
                    $regFeedback.addClass('hidden').text('');
                    $regConfirm.removeClass('border-red-500 border-green-500').addClass('border-slate-600');
                    $regConfirm[0].setCustomValidity('');
                    return true;
                }

                if (pwd === confirm) {
                    $regFeedback.removeClass('hidden text-red-400').addClass('text-green-400').text('Passwords match.');
                    $regConfirm.removeClass('border-slate-600 border-red-500').addClass('border-green-500');
                    $regConfirm[0].setCustomValidity('');
                    return true;
                }

                $regFeedback.removeClass('hidden text-green-400').addClass('text-red-400').text('Passwords do not match.');
                $regConfirm.removeClass('border-slate-600 border-green-500').addClass('border-red-500');
                $regConfirm[0].setCustomValidity('Passwords do not match.');
                return false;
            }

            $regPassword.on('input', checkPasswordMatch);
            $regConfirm.on('input', checkPasswordMatch);
            $regForm.on('submit', function (e) {
                if (!checkPasswordMatch()) {
                    e.preventDefault();
                    $regConfirm[0].reportValidity();
                    $regConfirm.focus();
                }
            });
        }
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
        initLocationPickers();
        getSession().then(updateNavigation);

        const pages = {
            index: initHome,
            products: initMarket,
            details: initDetails,
            listing: initListing,
            'my-listings': initMyListings,
            'edit-listing': initEditListing,
            contact: initContact,
            chat: initChat
        };
        const initPage = pages[document.body.dataset.page];
        if (initPage) {
            initPage().catch(error => console.error(error));
        }
    });
})();
