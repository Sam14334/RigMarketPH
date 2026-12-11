<?php
require_once dirname(__DIR__) . '/app/layout.php';
$pageTitle = 'Browse Products';
require_once dirname(__DIR__) . '/app/data.php';
$activePage = 'products.php';
$marketPriceLimit = MARKET_PRICE_LIMIT;
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <?php page_head($pageTitle); ?>
    <link rel="stylesheet" href="assets/market-filters.css?v=<?= (int) filemtime(__DIR__ . '/assets/market-filters.css') ?>">
    <style>
        /* Location dropdown bar: custom dark scrollbar for the city list */
        .custom-scrollbar::-webkit-scrollbar {
            width: 7px;
        }
        .custom-scrollbar::-webkit-scrollbar-track {
            background: #0f172a;
            border-radius: 6px;
        }
        .custom-scrollbar::-webkit-scrollbar-thumb {
            background: #475569;
            border-radius: 6px;
        }
        .custom-scrollbar::-webkit-scrollbar-thumb:hover {
            background: #D2232A;
        }

        /* Location dropdown: show exactly 4 items (4 x 40px + 12px padding + 2px border) with smooth fade reveal */
        #market-location-menu {
            background-color: #1e293b;
            max-height: 174px;
            opacity: 0;
            visibility: hidden;
            transform: translateY(-6px);
            pointer-events: none;
            transition: opacity 0.2s ease-out, transform 0.2s ease-out, visibility 0.2s ease-out;
        }
        #market-location-menu.location-menu-open {
            opacity: 1;
            visibility: visible;
            transform: translateY(0);
            pointer-events: auto;
        }
        #market-location-menu .location-option {
            height: 40px;
            box-sizing: border-box;
        }
        #market-location-menu .location-option > span {
            overflow: hidden;
            text-overflow: ellipsis;
            white-space: nowrap;
            padding-right: 0.5rem;
        }
        @keyframes locationOptionFadeIn {
            from {
                opacity: 0;
                transform: translateY(-4px);
            }
            to {
                opacity: 1;
                transform: translateY(0);
            }
        }
        #market-location-menu.location-menu-open .location-option.location-option-reveal {
            animation: locationOptionFadeIn 0.22s cubic-bezier(0.16, 1, 0.3, 1) backwards;
        }

        /* Sort dropdown: smooth fade + slide reveal synced with hidden #sort-select */
        #custom-sort-btn {
            min-width: 210px;
        }
        #custom-sort-btn:focus-visible,
        #custom-sort-btn.sort-btn-open {
            border-color: #D2232A;
        }
        #custom-sort-menu {
            position: absolute;
            right: 0;
            top: 100%;
            margin-top: 0.5rem;
            min-width: 100%;
            width: max-content;
            background-color: #1e293b;
            z-index: 40;
            opacity: 0;
            visibility: hidden;
            transform: translateY(-6px);
            pointer-events: none;
            transition: opacity 0.2s ease-out, transform 0.2s ease-out, visibility 0.2s ease-out;
        }
        #custom-sort-menu.sort-menu-open {
            opacity: 1;
            visibility: visible;
            transform: translateY(0);
            pointer-events: auto;
        }
        #custom-sort-menu .sort-option {
            height: 40px;
            box-sizing: border-box;
            white-space: nowrap;
        }
        #custom-sort-menu.sort-menu-open .sort-option.sort-option-reveal {
            animation: locationOptionFadeIn 0.22s cubic-bezier(0.16, 1, 0.3, 1) backwards;
        }

        /* Product cards: fade and slide up when filtering or paginating */
        @keyframes listingFadeSlideUp {
            0% {
                opacity: 0;
                transform: translateY(14px);
            }
            100% {
                opacity: 1;
                transform: translateY(0);
            }
        }
        .listing-card-animate {
            animation: listingFadeSlideUp 0.32s cubic-bezier(0.16, 1, 0.3, 1) backwards;
            will-change: transform, opacity;
        }

        @media (prefers-reduced-motion: reduce) {
            .listing-card-animate, #market-location-menu .location-option.location-option-reveal, #custom-sort-menu .sort-option.sort-option-reveal { animation: none !important; }
            * { transition-duration: 0.01ms !important; }
        }
    </style>
</head>
<body data-page="products" class="bg-slate-900 text-slate-100 font-sans flex flex-col min-h-screen">

    <!-- navbar -->
    <?php site_navigation($activePage ?? ''); ?>

    <div class="container mx-auto px-4 py-8 flex-grow">
        <!-- search bar -->
        <div class="mb-8">
            <form id="market-search-form" class="flex flex-col md:flex-row bg-slate-800 border border-slate-700 rounded-lg overflow-visible shadow-lg p-1 relative z-30">
                <div class="flex-grow flex items-center px-4 py-3 md:border-r border-slate-700">
                    <i class="fas fa-search text-gray-400 mr-3"></i>
                    <input id="market-search-input" type="text" placeholder="Search for RTX 3060, Keyboards, Monitors..." class="w-full focus:outline-none bg-transparent text-white placeholder-gray-400">
                </div>
                <div class="relative flex-grow flex items-center px-4 py-3 md:border-r border-slate-700 mt-2 md:mt-0" data-location-picker data-include-all="true" data-include-regions="true">
                    <i class="fas fa-map-marker-alt text-brand mr-3 flex-shrink-0"></i>
                    <input type="text" autocomplete="off" id="market-location-input" placeholder="All Locations (type a city...)" role="combobox" aria-autocomplete="list" aria-expanded="false" aria-controls="market-location-menu" class="w-full focus:outline-none bg-transparent text-white placeholder-slate-300 pr-12">
                    <button type="button" data-location-clear aria-label="Clear location" class="hidden absolute right-10 top-1/2 -translate-y-1/2 text-slate-400 hover:text-white p-1 focus:outline-none">
                        <i class="fas fa-times text-xs"></i>
                    </button>
                    <button type="button" data-location-toggle aria-label="Toggle Philippine cities list" class="absolute right-3 top-1/2 -translate-y-1/2 text-slate-400 hover:text-brand p-1 focus:outline-none">
                        <i class="fas fa-chevron-down text-xs transition-transform duration-200" data-location-arrow></i>
                    </button>
                    <div id="market-location-menu" data-location-menu data-animated-menu="true" role="listbox" class="custom-scrollbar absolute left-0 right-0 top-full mt-2 bg-slate-800 border border-slate-700 rounded-lg shadow-2xl py-1.5 z-50 overflow-y-auto text-left" style="scrollbar-width: thin; scrollbar-color: #475569 #1e293b;"></div>
                </div>
                <button type="submit" class="bg-brand hover:bg-brandDark text-white font-bold py-3 px-8 mt-2 md:mt-0 rounded-md transition w-full md:w-auto shadow-md">
                    Search
                </button>
            </form>
            <div id="market-saved-searches" class="hidden mt-3 text-sm">
                <div class="flex flex-wrap items-start gap-3">
                    <button type="button" id="save-market-search" disabled class="border border-slate-600 rounded px-3 py-2 font-semibold hover:bg-slate-700 disabled:opacity-50">Save search</button>
                    <details class="border border-slate-600 rounded px-3 py-2 max-w-full">
                        <summary class="cursor-pointer font-semibold">Saved searches</summary>
                        <ul id="market-saved-search-list" class="mt-2 space-y-2"></ul>
                    </details>
                </div>
                <p id="market-saved-search-status" class="mt-2 text-slate-300" role="status"></p>
            </div>
        </div>

        <div class="flex flex-col md:flex-row gap-6">
            <button type="button" id="filter-toggle-btn" class="market-filter-toggle md:hidden" aria-controls="sidebar-filters" aria-expanded="false">
                <i class="fas fa-sliders-h mr-2" aria-hidden="true"></i> Filters
            </button>

        <!-- sidebar filters -->
        <aside id="sidebar-filters" class="market-filters hidden md:block w-full md:w-1/4" aria-labelledby="market-filters-title">
            <h2 id="market-filters-title" class="market-filters-title">
                <i class="fas fa-sliders-h" aria-hidden="true"></i>
                Filters
            </h2>

            <section class="market-filter-group" aria-labelledby="market-category-title">
                <h3 id="market-category-title">Category</h3>
                <div id="category-filters" class="market-filter-options"></div>
            </section>

            <section class="market-filter-group" aria-labelledby="market-price-title">
                <h3 id="market-price-title">Price range</h3>
                <div class="market-price-fields">
                    <label for="min-price">
                        Min
                        <span class="market-price-input">
                            <span aria-hidden="true">₱</span>
                            <input type="number" id="min-price" min="0" max="<?= $marketPriceLimit ?>" step="0.01" inputmode="decimal"
                                aria-describedby="market-price-error" placeholder="0">
                        </span>
                    </label>
                    <label for="max-price">
                        Max
                        <span class="market-price-input">
                            <span aria-hidden="true">₱</span>
                            <input type="number" id="max-price" min="0" max="<?= $marketPriceLimit ?>" step="0.01" inputmode="decimal"
                                aria-describedby="market-price-error" placeholder="Any">
                        </span>
                    </label>
                </div>
                <p id="market-price-error" class="market-price-error" role="status"></p>
            </section>

            <section class="market-filter-group" aria-labelledby="market-condition-title">
                <h3 id="market-condition-title">Condition</h3>
                <div id="condition-filters" class="market-filter-options">
                    <?php foreach (CONDITIONS as $condition): ?>
                        <label class="market-filter-option">
                            <input type="checkbox" class="filter-condition" value="<?= escape($condition) ?>">
                            <span><?= escape($condition) ?></span>
                        </label>
                    <?php endforeach; ?>
                </div>
            </section>

            <section class="market-filter-group" aria-labelledby="market-brand-title">
                <h3 id="market-brand-title">Brands</h3>
                <div id="brand-filters" class="market-filter-options"></div>
            </section>
        </aside>

        <!-- product listings -->
        <main class="w-full md:w-3/4">
            <div class="flex justify-between items-center mb-6">
                <h1 id="market-results-title" class="text-2xl font-bold text-white">All Results</h1>
                <div id="custom-sort-wrapper" class="relative">
                    <select id="sort-select" class="hidden" aria-hidden="true" tabindex="-1">
                        <option value="newest">Sort by: Newest</option>
                        <option value="price-asc">Sort by: Price (Low to High)</option>
                        <option value="price-desc">Sort by: Price (High to Low)</option>
                    </select>
                    <button type="button" id="custom-sort-btn" aria-haspopup="listbox" aria-expanded="false" aria-controls="custom-sort-menu" class="bg-slate-700 text-white border border-slate-600 rounded px-3 py-2 text-sm flex items-center justify-between gap-3 cursor-pointer focus:outline-none transition-colors">
                        <span id="custom-sort-label">Sort by: Newest</span>
                        <i id="custom-sort-arrow" class="fas fa-chevron-down text-xs text-slate-400 transition-transform duration-200"></i>
                    </button>
                    <div id="custom-sort-menu" role="listbox" class="border border-slate-700 rounded-lg shadow-2xl py-1.5 text-left"></div>
                </div>
            </div>

            <div id="products-grid" class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-3 gap-6"></div>
            
            <!-- pagination -->
            <div id="pagination-controls" class="mt-10 flex justify-center space-x-2 flex-wrap gap-y-2"></div>
        </main>
    </div>
    </div>

    <!-- footer -->
    <footer class="bg-slate-800 text-slate-400 py-8 border-t border-slate-700 mt-auto">
        <div class="container mx-auto px-4 text-center md:text-left flex flex-col md:flex-row justify-between items-center">
            <div class="mb-4 md:mb-0">
                <?php site_brand(); ?>
            </div>
            <div class="space-x-4 text-sm">
                <a href="about.php" class="hover:text-white transition">About Us</a>
            </div>
        </div>
    </footer>

    <!-- scripts -->
    <?php site_scripts(); ?>
</body>
</html>
