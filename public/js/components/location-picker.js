/**
 * @file public/js/components/location-picker.js
 * @job Philippine city/region combobox widget and location search matching
 * @dedicated-to Pages with `[data-location-picker]` (`public/index.php`, `public/products.php`,
 *               `public/listing.php`) and catalog location filtering (`core/catalog.js`)
 *
 * Manages:
 * - Accent-insensitive location normalization and matching (including Metro Manila / NCR cities
 *   and "City, Province" pairs)
 * - Reading the `PH_CITIES` JSON payload (`#ph-cities-data`) rendered by `app/layout.php`
 * - Interactive searchable dropdown pickers with keyboard navigation (ArrowUp/Down, Enter,
 *   Escape), animated option reveals, clear button, toggle button, and outside-click dismissal
 */

const NCR_CITIES = [
    'caloocan', 'las pinas', 'makati', 'malabon', 'mandaluyong', 'manila',
    'marikina', 'muntinlupa', 'navotas', 'paranaque', 'pasay', 'pasig',
    'pateros', 'quezon city', 'san juan', 'taguig', 'valenzuela',
];

/**
 * Normalizes a location string for case- and diacritic-insensitive matching.
 */
export function normalizeLocationText(value) {
    return String(value ?? '')
        .toLowerCase()
        .normalize('NFD')
        .replace(/[\u0300-\u036f]/g, '')
        .replace(/,/g, ' ')
        .replace(/\s+/g, ' ')
        .trim();
}

/**
 * Returns true if a listing's location matches the user's selected city/region filter.
 */
export function matchesLocation(productLocation, selectedLocation) {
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

/**
 * Initializes all `[data-location-picker]` comboboxes on the current page.
 */
export function initLocationPickers() {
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
        const isAnimatedMenu = $menu.attr('data-animated-menu') === 'true';

        function syncClearBtn() {
            const hasVal = ($input.val() || '').trim().length > 0;
            $clear.toggleClass('hidden', !hasVal);
        }

        function renderOptions(queryText, animateReveal = false) {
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
                    .append($('<span>').text(opt.label));
                if (isSelected) {
                    $item.append($('<i class="fas fa-check text-xs text-brand flex-shrink-0">'));
                }
                if (animateReveal && isAnimatedMenu && idx < 4) {
                    $item.addClass('location-option-reveal').css('animation-delay', (idx * 35) + 'ms');
                }
                $menu.append($item);
            });
        }

        function openMenu(filterText) {
            const wasOpen = isOpen;
            renderOptions(filterText ?? $input.val(), !wasOpen);
            if (isAnimatedMenu) {
                if (!wasOpen && $menu[0]) {
                    $menu[0].scrollTop = 0;
                }
                $menu.removeClass('hidden').addClass('location-menu-open');
            } else {
                $menu.removeClass('hidden');
            }
            $input.attr('aria-expanded', 'true');
            $arrow.addClass('rotate-180 text-brand').removeClass('text-slate-400');
            isOpen = true;
        }

        function closeMenu() {
            if (!isOpen) return;
            if (isAnimatedMenu) {
                $menu.removeClass('location-menu-open');
            } else {
                $menu.addClass('hidden');
            }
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
            if (!isOpen) {
                openMenu($input.val());
            }
        });

        $input.on('input', function () {
            syncClearBtn();
            openMenu($input.val());
        });
        $input.on('change', syncClearBtn);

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
                openMenu('');
                $input.focus();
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
