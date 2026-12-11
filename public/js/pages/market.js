/**
 * @file public/js/pages/market.js
 * @job Marketplace catalog browsing, sidebar filters, custom sort dropdown, and pagination
 * @dedicated-to `public/products.php` (`body[data-page="products"]`)
 *
 * Manages:
 * - Mobile sidebar filter drawer toggle (`#filter-toggle-btn` -> `#sidebar-filters`)
 * - Populating dynamic Category (`#category-filters`) and Brand (`#brand-filters`) checkboxes
 * - Pre-filling keyword search from `?search=` URL query parameters
 * - Multi-criteria filtering (category, condition, brand, min/max price, keyword, location)
 * - Sorting (newest, price low-to-high, price high-to-low) via the custom animated dropdown
 *   (`#custom-sort-wrapper`) synced with hidden `#sort-select`
 * - Paginated grid rendering (`#products-grid`, `#pagination-controls`) with reduced-motion
 *   aware fade/slide transitions
 */

import {
    CATALOG_PAGE_SIZE,
    loadProducts,
    loadCategories,
    categoryNames,
    formatPrice,
    matchesSearch,
    generateProductCard,
} from '../core/catalog.js?v=20261211-1';
import { getSession, request } from '../core/api.js';

function renderFilters(selector, className, values) {
    const $container = $(selector);
    values.forEach(value => {
        $('<label class="market-filter-option">')
            .append($('<input type="checkbox">').addClass(className).val(value), $('<span>').text(value))
            .appendTo($container);
    });
}

/**
 * Initializes the marketplace catalog page on `products.php`.
 */
export async function initMarket() {
    const sidebar = document.getElementById('sidebar-filters');
    $('#filter-toggle-btn').on('click', function () {
        const collapsed = sidebar.classList.toggle('hidden');
        this.setAttribute('aria-expanded', String(!collapsed));
    });

    const minPriceInput = document.getElementById('min-price');
    const maxPriceInput = document.getElementById('max-price');
    const priceError = document.getElementById('market-price-error');
    const $priceInputs = $([minPriceInput, maxPriceInput]);

    function clampPrice(input) {
        if (input.validity.rangeUnderflow) input.value = input.min;
        if (input.validity.rangeOverflow) input.value = input.max;
    }

    $priceInputs.on('input', function () {
        clampPrice(this);
    });

    const $grid = $('#products-grid');
    const [products, categories] = await Promise.all([
        loadProducts().catch(() => null),
        loadCategories().catch(() => []),
    ]);
    if (!products) {
        $grid.text('Listings could not be loaded. Please try again.');
        return;
    }

    renderFilters('#category-filters', 'filter-category', categoryNames(categories, products));
    const brands = [...new Set(products.map(product => product.brand).filter(Boolean))].sort();
    renderFilters('#brand-filters', 'filter-brand', brands);
    const filterGroups = [
        ['categories', 'filter-category', '#category-filters'],
        ['conditions', 'filter-condition', '#condition-filters'],
        ['brands', 'filter-brand', '#brand-filters'],
    ];

    let currentPage = 1;
    let filteredData = [];
    let filterTransitionTimeout = null;

    // Pre-fill search if provided in the URL
    const urlParamsMarket = new URLSearchParams(window.location.search);
    if (urlParamsMarket.get('search')) {
        $('#market-search-input').val(urlParamsMarket.get('search'));
    }

    function readFilters() {
        clampPrice(minPriceInput);
        clampPrice(maxPriceInput);
        const minPrice = minPriceInput.value === '' ? null : minPriceInput.valueAsNumber;
        const maxPrice = maxPriceInput.value === '' ? null : maxPriceInput.valueAsNumber;
        const invalidInput = input => input.validity.badInput || input.validity.stepMismatch;
        const reversedRange = (minPrice ?? 0) > (maxPrice ?? Infinity);
        minPriceInput.setAttribute('aria-invalid', String(invalidInput(minPriceInput) || reversedRange));
        maxPriceInput.setAttribute('aria-invalid', String(invalidInput(maxPriceInput) || reversedRange));
        const priceMessage = invalidInput(minPriceInput) || invalidInput(maxPriceInput)
            ? 'Enter a price with up to two decimal places.'
            : reversedRange ? 'Maximum price must be at least the minimum.' : '';
        if (priceError.textContent !== priceMessage) priceError.textContent = priceMessage;
        if (priceMessage) return null;

        const filters = {
            keyword: $('#market-search-input').val().trim(),
            location: $('#market-location-input').val().trim(),
            sort: $('#sort-select').val(),
            minPrice,
            maxPrice,
        };
        for (const [field, className] of filterGroups) {
            filters[field] = $('.' + className + ':checked').map((_, input) => input.value).get();
        }
        return filters;
    }

    function renderFilteredProducts() {
        const filters = readFilters();
        if (!filters) return;
        const searchQuery = filters.keyword.toLowerCase();
        const searchLocation = filters.location;
        const minPrice = filters.minPrice ?? 0;
        const maxPrice = filters.maxPrice ?? Infinity;

        filteredData = products.filter(p => {
            const catMatch = filters.categories.length === 0 || filters.categories.includes(p.category);
            const condMatch = filters.conditions.length === 0 || filters.conditions.includes(p.condition);
            const brandMatch = filters.brands.length === 0 || filters.brands.includes(p.brand);
            const priceMatch = p.price >= minPrice && p.price <= maxPrice;

            return catMatch && condMatch && brandMatch && priceMatch && matchesSearch(p, searchQuery, searchLocation);
        });

        const sortType = filters.sort;
        if (sortType === 'price-asc') {
            filteredData.sort((a, b) => a.price - b.price);
        } else if (sortType === 'price-desc') {
            filteredData.sort((a, b) => b.price - a.price);
        } else {
            filteredData.sort((a, b) => (Date.parse(b.created_at) || 0) - (Date.parse(a.created_at) || 0) || b.id - a.id);
        }

        const totalPages = Math.ceil(filteredData.length / CATALOG_PAGE_SIZE) || 1;
        if (currentPage > totalPages) currentPage = totalPages;

        const startIndex = (currentPage - 1) * CATALOG_PAGE_SIZE;
        const paginatedItems = filteredData.slice(startIndex, startIndex + CATALOG_PAGE_SIZE);

        if (paginatedItems.length > 0) {
            $grid.html(paginatedItems.map(generateProductCard).join(''));
        } else {
            $grid.html('<div class="listing-card-animate text-slate-400 col-span-full text-center py-16"><i class="fas fa-search text-5xl mb-4 block text-slate-500"></i><p class="text-xl font-bold text-slate-300">No products match your criteria</p><p class="text-sm text-slate-500 mt-1">Try clearing or adjusting your search keywords, location, or sidebar filters.</p></div>');
        }

        let resultTitle = `All Results (${filteredData.length} items)`;
        if (searchQuery || searchLocation) {
            const tags = [];
            if (searchQuery) tags.push(`"${searchQuery}"`);
            if (searchLocation) tags.push(`Location: ${searchLocation}`);
            resultTitle = `Search Results for ${tags.join(', ')} (${filteredData.length} found)`;
        }
        $('#market-results-title').text(resultTitle);

        renderPaginationControls(totalPages);
    }

    function animateMarketGridUpdate() {
        if (filterTransitionTimeout) clearTimeout(filterTransitionTimeout);

        if (window.matchMedia('(prefers-reduced-motion: reduce)').matches) {
            renderFilteredProducts();
            return;
        }

        $grid.css({
            transition: 'opacity 0.16s ease-out, transform 0.16s ease-out',
            opacity: '0',
            transform: 'translateY(8px)',
        });

        filterTransitionTimeout = setTimeout(() => {
            renderFilteredProducts();
            $grid.css({ transition: 'none', opacity: '1', transform: 'translateY(0)' });
        }, 160);
    }

    function renderPaginationControls(totalPages) {
        let paginationHtml = '';

        if (currentPage > 1) {
            paginationHtml += `<button class="pagination-btn px-4 py-2 border rounded text-slate-300 bg-slate-800 hover:bg-slate-700" data-page="${currentPage - 1}">&laquo; Prev</button>`;
        } else {
            paginationHtml += '<button class="px-4 py-2 border rounded text-gray-400 bg-slate-800 cursor-not-allowed" disabled>&laquo; Prev</button>';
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
            paginationHtml += '<button class="px-4 py-2 border rounded text-gray-400 bg-slate-800 cursor-not-allowed" disabled>Next &raquo;</button>';
        }

        $('#pagination-controls').html(paginationHtml);
    }

    $(document).on('click', '.pagination-btn', function () {
        currentPage = parseInt($(this).attr('data-page'), 10);
        animateMarketGridUpdate();
        $('html, body').animate({ scrollTop: $('#products-grid').offset().top - 100 }, 200);
    });

    renderFilteredProducts();

    // Custom animated sort dropdown synced with hidden #sort-select
    const $sortWrapper = $('#custom-sort-wrapper');
    const $sortSelect = $('#sort-select');
    const $sortBtn = $('#custom-sort-btn');
    const $sortLabel = $('#custom-sort-label');
    const $sortArrow = $('#custom-sort-arrow');
    const $sortMenu = $('#custom-sort-menu');

    if ($sortWrapper.length && $sortMenu.length) {
        const sortOptions = $sortSelect.find('option').map(function () {
            return { value: $(this).val(), label: $(this).text() };
        }).get();
        let sortOpen = false;
        let sortActiveIndex = -1;

        function renderSortOptions(animateReveal = false) {
            const currentVal = $sortSelect.val();
            $sortMenu.empty();
            sortOptions.forEach((opt, idx) => {
                const isSelected = opt.value === currentVal;
                const $item = $('<div>')
                    .attr({ role: 'option', 'data-value': opt.value, 'data-index': idx, 'aria-selected': isSelected ? 'true' : 'false' })
                    .addClass('sort-option px-4 py-2 text-sm cursor-pointer flex items-center justify-between gap-4 transition-colors '
                        + (isSelected ? 'bg-slate-700/70 text-white font-medium' : 'text-slate-300 hover:bg-slate-700/80 hover:text-white'))
                    .append($('<span>').text(opt.label));
                if (isSelected) {
                    $item.append($('<i class="fas fa-check text-xs text-brand flex-shrink-0">'));
                }
                if (animateReveal) {
                    $item.addClass('sort-option-reveal').css('animation-delay', (idx * 35) + 'ms');
                }
                $sortMenu.append($item);
            });
            sortActiveIndex = Math.max(0, sortOptions.findIndex(o => o.value === currentVal));
        }

        function openSortMenu() {
            if (sortOpen) return;
            renderSortOptions(true);
            $sortMenu.addClass('sort-menu-open');
            $sortBtn.addClass('sort-btn-open').attr('aria-expanded', 'true');
            $sortArrow.addClass('rotate-180 text-brand').removeClass('text-slate-400');
            sortOpen = true;
        }

        function closeSortMenu() {
            if (!sortOpen) return;
            $sortMenu.removeClass('sort-menu-open');
            $sortBtn.removeClass('sort-btn-open').attr('aria-expanded', 'false');
            $sortArrow.removeClass('rotate-180 text-brand').addClass('text-slate-400');
            sortOpen = false;
        }

        function highlightSortOption(index) {
            const $items = $sortMenu.find('.sort-option');
            if (!$items.length) return;
            sortActiveIndex = (index + $items.length) % $items.length;
            $items.removeClass('bg-brand/20 text-white');
            $items.eq(sortActiveIndex).addClass('bg-brand/20 text-white');
        }

        function selectSortOption(opt) {
            if (!opt) return;
            const changed = $sortSelect.val() !== opt.value;
            closeSortMenu();
            if (changed) {
                $sortSelect.val(opt.value).trigger('change');
            }
        }

        $sortSelect.on('change', function () {
            $sortLabel.text($sortSelect.find(':selected').text());
            closeSortMenu();
        });

        $sortBtn.on('click', function (e) {
            e.stopPropagation();
            if (sortOpen) {
                closeSortMenu();
            } else {
                openSortMenu();
            }
        });

        $sortBtn.on('keydown', function (e) {
            if (e.key === 'ArrowDown') {
                e.preventDefault();
                if (!sortOpen) {
                    openSortMenu();
                } else {
                    highlightSortOption(sortActiveIndex + 1);
                }
            } else if (e.key === 'ArrowUp') {
                e.preventDefault();
                if (!sortOpen) {
                    openSortMenu();
                } else {
                    highlightSortOption(sortActiveIndex - 1);
                }
            } else if (e.key === 'Enter' || e.key === ' ') {
                if (sortOpen && sortActiveIndex >= 0 && sortOptions[sortActiveIndex]) {
                    e.preventDefault();
                    selectSortOption(sortOptions[sortActiveIndex]);
                } else if (!sortOpen && e.key === ' ') {
                    e.preventDefault();
                    openSortMenu();
                }
            } else if (e.key === 'Escape') {
                closeSortMenu();
            }
        });

        $sortMenu.on('click', '.sort-option', function (e) {
            e.stopPropagation();
            const idx = Number($(this).attr('data-index'));
            selectSortOption(sortOptions[idx]);
        });

        $(document).on('click', function (e) {
            if (!$(e.target).closest($sortWrapper).length) {
                closeSortMenu();
            }
        });

        $(document).on('keydown', function (e) {
            if (e.key === 'Escape' && sortOpen) {
                closeSortMenu();
            }
        });
    }

    $(document).on('change', '.filter-category, .filter-condition, .filter-brand, #sort-select', function () {
        currentPage = 1;
        animateMarketGridUpdate();
    });

    $('#market-location-input').on('change', function () {
        currentPage = 1;
        animateMarketGridUpdate();
    }).on('input', function () {
        currentPage = 1;
        renderFilteredProducts();
    });

    $('#min-price, #max-price, #market-search-input').on('input', function () {
        currentPage = 1;
        renderFilteredProducts();
    });

    $('#market-search-form').submit(function (e) {
        e.preventDefault();
        currentPage = 1;
        animateMarketGridUpdate();
    });

    if (!await getSession()) return;

    const $savedList = $('#market-saved-search-list');
    const $savedStatus = $('#market-saved-search-status');
    const $save = $('#save-market-search');
    $('#market-saved-searches').removeClass('hidden');
    $savedStatus.text('Loading saved searches…');
    let savedSearches;
    try {
        savedSearches = await request('saved_searches');
        $savedStatus.text('');
    } catch (error) {
        $savedStatus.text(error.message);
        return;
    }

    function savedSearchMutation(action, body) {
        return request(action, {
            method: 'POST',
            headers: { 'Content-Type': 'application/json', 'X-CSRF-Token': savedSearches.token },
            body: JSON.stringify(body),
        });
    }

    function applySavedFilters(filters) {
        $('#market-search-input').val(filters.keyword);
        const $location = $('#market-location-input').val(filters.location);
        minPriceInput.value = filters.minPrice ?? '';
        maxPriceInput.value = filters.maxPrice ?? '';
        for (const [field, className, container] of filterGroups) {
            const existing = $('.' + className).map((_, input) => input.value).get();
            renderFilters(container, className, filters[field].filter(value => !existing.includes(value)));
            $('.' + className).each(function () {
                this.checked = filters[field].includes(this.value);
            });
        }
        $sortSelect.val(filters.sort).trigger('change');
        $location.trigger('change');
        $savedStatus.text('Saved search applied.');
    }

    function renderSavedSearches() {
        $savedList.empty();
        if (!savedSearches.data.length) {
            $savedList.append($('<li>').text('No saved searches yet.'));
        }
        for (const saved of savedSearches.data) {
            const { keyword, location, categories, conditions, brands, minPrice, maxPrice, sort } = saved.filters;
            const label = [
                keyword, location, ...categories, ...conditions, ...brands,
                minPrice !== null ? 'Min ' + formatPrice(minPrice) : '',
                maxPrice !== null ? 'Max ' + formatPrice(maxPrice) : '',
                sort === 'price-asc' ? 'Low to high' : sort === 'price-desc' ? 'High to low' : '',
            ].filter(Boolean).join(' · ') || 'All listings';
            const $apply = $('<button type="button" class="text-left text-brand hover:underline">')
                .text(label).on('click', () => applySavedFilters(saved.filters));
            const $remove = $('<button type="button" class="text-slate-300 hover:underline">').text('Remove')
                .attr('aria-label', 'Remove saved search: ' + label)
                .on('click', async function () {
                    $remove.prop('disabled', true);
                    try {
                        await savedSearchMutation('delete_saved_search', { id: saved.id });
                        savedSearches.data = savedSearches.data.filter(item => item.id !== saved.id);
                        renderSavedSearches();
                        $savedStatus.text('Saved search removed.');
                    } catch (error) {
                        $savedStatus.text(error.message);
                        $remove.prop('disabled', false);
                    }
                });
            $savedList.append($('<li class="flex items-start justify-between gap-3">').append($apply, $remove));
        }
    }

    renderSavedSearches();
    $save.prop('disabled', false).on('click', async function () {
        const filters = readFilters();
        if (!filters) {
            $savedStatus.text('Correct the price range before saving.');
            return;
        }
        $save.prop('disabled', true);
        try {
            const { data } = await savedSearchMutation('save_search', filters);
            savedSearches.data.unshift(data);
            renderSavedSearches();
            $savedStatus.text('Search saved.');
        } catch (error) {
            $savedStatus.text(error.message);
        } finally {
            $save.prop('disabled', false);
        }
    });
}
