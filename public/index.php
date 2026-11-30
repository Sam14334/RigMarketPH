<?php
require_once dirname(__DIR__) . '/app/layout.php';
$pageTitle = 'Home';
require_once dirname(__DIR__) . '/app/data.php';
require_once dirname(__DIR__) . '/app/db.php';
$heroImage = env('HOME_HERO_IMAGE_URL');
$activePage = 'index.php';
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <?php page_head($pageTitle); ?>
    <style>
        /* Location dropdown bar: themed dark scrollbar */
        .custom-scrollbar::-webkit-scrollbar { width: 6px; }
        .custom-scrollbar::-webkit-scrollbar-track { background: #0B1120; border-radius: 6px; }
        .custom-scrollbar::-webkit-scrollbar-thumb { background: #334155; border-radius: 6px; }
        .custom-scrollbar::-webkit-scrollbar-thumb:hover { background: #D2232A; }

        /* Category filter bar: hide horizontal scrollbar while keeping swipe/scroll working */
        .hide-scrollbar::-webkit-scrollbar { display: none; }

        /* Hero typography polish */
        .hero-title { text-wrap: balance; letter-spacing: -0.025em; }
        .hero-sub { text-wrap: pretty; }

        /* Category pills: clear active state with accessible minimum height */
        .home-category-btn { min-height: 40px; }
        .home-category-btn.active-category,
        .home-category-btn.active-category:hover,
        .home-category-btn.active-category:focus-visible {
            background-color: #D2232A;
            border-color: #D2232A;
            color: #FFFFFF;
        }

        /* Skeleton cards matching final product card geometry */
        .skeleton-card { background: #131C31; border: 1px solid #1E293B; border-radius: 0.75rem; overflow: hidden; }
        .skeleton-block {
            background: linear-gradient(90deg, #1E293B 0%, #293548 50%, #1E293B 100%);
            background-size: 200% 100%;
            animation: skeletonShimmer 1.4s linear infinite;
        }
        @keyframes skeletonShimmer { to { background-position: -200% 0; } }

        /* Subtle, cancellable grid entrance when filtering */
        @keyframes listingFadeSlideUp {
            0% { opacity: 0; transform: translateY(10px); }
            100% { opacity: 1; transform: translateY(0); }
        }
        .listing-card-animate {
            animation: listingFadeSlideUp 0.26s cubic-bezier(0.23, 1, 0.32, 1) backwards;
        }
    </style>
</head>
<body data-page="index" class="bg-canvas text-slate-100 font-sans flex flex-col min-h-screen">
    <!-- Top navigation bar -->
    <?php site_navigation($activePage ?? ''); ?>

    <!-- Hero section: left-aligned marketplace command bar on desktop -->
    <header class="relative bg-canvas border-b border-slate-800/90 pt-14 pb-16 md:pt-20 md:pb-20 px-4 z-30">
        <div class="absolute inset-0 z-0 overflow-hidden pointer-events-none">
            <?php if ($heroImage !== null): ?>
                <img src="<?= escape($heroImage) ?>" alt="" aria-hidden="true" class="w-full h-full object-cover opacity-20">
            <?php endif; ?>
            <div class="absolute inset-0 bg-gradient-to-b from-canvas/40 via-canvas/85 to-canvas"></div>
        </div>

        <div class="container mx-auto max-w-6xl relative z-10">
            <div class="grid grid-cols-1 lg:grid-cols-12 gap-8 lg:gap-10 items-end">
                <div class="lg:col-span-8">
                    <h1 class="hero-title font-display text-4xl sm:text-5xl lg:text-[3.25rem] font-bold text-white leading-[1.08] mb-4">
                        Find and sell PC parts locally.
                    </h1>
                    <p class="hero-sub text-base sm:text-lg text-slate-300 max-w-2xl leading-relaxed">
                        Peer-to-peer classifieds for Filipino PC builders, gamers, and creators. Search tested GPUs, processors, peripherals, and full rigs near your city.
                    </p>
                </div>
                <div class="lg:col-span-4 lg:flex lg:justify-end">
                    <div class="flex flex-wrap items-center gap-3">
                        <a href="listing.php" class="inline-flex items-center gap-2 bg-surface hover:bg-slate-800 text-white border border-slate-700 hover:border-brand/60 px-4 py-2.5 rounded-lg text-sm font-semibold transition-colors">
                            <i class="fas fa-plus text-brand text-xs" aria-hidden="true"></i>
                            <span>Post a Listing</span>
                        </a>
                        <a href="products.php" class="inline-flex items-center gap-2 text-slate-300 hover:text-white px-3 py-2.5 rounded-lg text-sm font-medium transition-colors">
                            <span>Browse all parts</span>
                            <i class="fas fa-chevron-right text-[11px] text-slate-500" aria-hidden="true"></i>
                        </a>
                    </div>
                </div>
            </div>

            <!-- Primary Search & City Dock -->
            <form id="search-form" class="mt-8 bg-surface border border-slate-700/90 rounded-xl p-2 flex flex-col md:flex-row gap-2 relative z-30 shadow-xl shadow-black/30">
                <label for="home-search-input" class="sr-only">Search PC parts</label>
                <div class="flex-grow flex items-center px-3.5 py-2.5 rounded-lg bg-canvas/70 border border-slate-800 focus-within:border-brand transition-colors">
                    <i class="fas fa-search text-slate-400 mr-3 text-sm" aria-hidden="true"></i>
                    <input id="home-search-input" type="text" placeholder="Search RTX 3060, Ryzen 5, mechanical keyboards..." class="w-full focus:outline-none bg-transparent text-white placeholder-slate-400 text-sm sm:text-base">
                </div>

                <div class="relative md:w-64 lg:w-72 flex items-center px-3.5 py-2.5 rounded-lg bg-canvas/70 border border-slate-800 focus-within:border-brand transition-colors" id="custom-location-wrapper">
                    <!-- Hidden native select kept in sync for search filtering -->
                    <select id="home-location-select" class="hidden" aria-hidden="true" tabindex="-1">
                        <?php foreach (LOCATIONS as $value => $label): ?>
                            <option value="<?= escape($value) ?>"><?= escape($label) ?></option>
                        <?php endforeach; ?>
                    </select>

                    <!-- Custom accessible location trigger -->
                    <button type="button" id="custom-location-btn" aria-haspopup="listbox" aria-expanded="false" aria-controls="custom-location-menu" class="w-full flex items-center justify-between text-left focus:outline-none bg-transparent text-white cursor-pointer select-none group">
                        <span class="flex items-center truncate text-sm sm:text-base">
                            <i class="fas fa-map-marker-alt text-brand mr-2.5 text-sm" aria-hidden="true"></i>
                            <span id="custom-location-selected-text" class="text-white truncate">All Locations</span>
                        </span>
                        <i id="custom-location-arrow" class="fas fa-chevron-down text-xs text-slate-400 ml-2 transition-transform duration-200 ease-out" aria-hidden="true"></i>
                    </button>

                    <!-- Scrollable city list -->
                    <div id="custom-location-menu" role="listbox" class="custom-scrollbar absolute left-0 right-0 top-full mt-2 bg-surface border border-slate-700 rounded-lg shadow-2xl py-1.5 z-50 transition-all duration-150 ease-out origin-top opacity-0 invisible -translate-y-1.5 pointer-events-none max-h-52 overflow-y-auto" style="scrollbar-width: thin; scrollbar-color: #334155 #0B1120;">
                        <?php foreach (LOCATIONS as $value => $label): ?>
                            <button type="button" role="option" class="custom-location-option w-full text-left px-3.5 py-2 text-sm hover:bg-slate-800 hover:text-white cursor-pointer flex items-center justify-between transition-colors <?= $value === '' ? 'text-white font-medium bg-slate-800/80' : 'text-slate-300' ?>" data-value="<?= escape($value) ?>" data-text="<?= escape($label) ?>">
                                <span><?= escape($label) ?></span>
                                <i class="fas fa-check text-xs text-brand check-icon <?= $value === '' ? '' : 'hidden' ?>" aria-hidden="true"></i>
                            </button>
                        <?php endforeach; ?>
                    </div>
                </div>

                <button type="submit" class="bg-brand hover:bg-brandDark active:scale-[0.99] text-white font-semibold py-3 px-7 rounded-lg transition-all w-full md:w-auto cursor-pointer whitespace-nowrap">
                    Search Parts
                </button>
            </form>

            <!-- Quick hardware search suggestions (reduces typing friction) -->
            <div class="mt-4 flex flex-wrap items-center gap-2 text-xs">
                <span class="text-slate-400 mr-1">Popular searches:</span>
                <?php foreach (['RTX', 'Ryzen', 'Keyboard', 'SSD', 'Laptop'] as $term): ?>
                    <button type="button" class="quick-search-chip px-3 py-1.5 rounded-full bg-surface border border-slate-800 hover:border-slate-600 text-slate-300 hover:text-white transition-colors cursor-pointer" data-term="<?= escape($term) ?>">
                        <?= escape($term) ?>
                    </button>
                <?php endforeach; ?>
            </div>
        </div>
    </header>

    <!-- Fresh Listings showcase -->
    <main class="flex-grow">
        <section class="py-10 md:py-12 relative z-10">
            <div class="container mx-auto max-w-6xl px-4">
                <div class="flex flex-col sm:flex-row sm:items-end justify-between gap-3 mb-6">
                    <div>
                        <h2 id="fresh-listings-title" class="font-display text-2xl sm:text-3xl font-bold text-white tracking-tight">Fresh Listings</h2>
                        <p id="fresh-listings-subtitle" class="text-sm text-slate-400 mt-1">Recently posted hardware from verified community sellers across the Philippines.</p>
                    </div>
                    <div class="flex items-center gap-4">
                        <span id="fresh-listings-count" class="text-xs font-medium text-slate-400 tabular-nums hidden"></span>
                        <a href="products.php" class="text-sm text-brand hover:text-white font-semibold transition-colors inline-flex items-center gap-1.5 whitespace-nowrap">
                            <span>View all listings</span>
                            <i class="fas fa-arrow-right text-xs" aria-hidden="true"></i>
                        </a>
                    </div>
                </div>

                <!-- Category filter pills -->
                <div class="flex gap-2 overflow-x-auto pb-4 mb-5 hide-scrollbar whitespace-nowrap" id="home-categories" role="tablist" aria-label="Filter by hardware category" style="scrollbar-width: none; -ms-overflow-style: none;">
                    <button type="button" data-category="All" class="home-category-btn active-category inline-flex items-center px-4 py-2 border border-brand text-white text-sm font-semibold rounded-full transition-colors cursor-pointer focus:outline-none">All</button>
                </div>

                <!-- Listings grid -->
                <div id="recent-listings-grid" class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-4 gap-5" aria-live="polite" aria-busy="true">
                    <?php for ($i = 0; $i < 8; $i++): ?>
                    <div class="skeleton-card" aria-hidden="true">
                        <div class="skeleton-block h-44"></div>
                        <div class="p-4 space-y-3">
                            <div class="skeleton-block h-4 rounded w-4/5"></div>
                            <div class="skeleton-block h-3 rounded w-full"></div>
                            <div class="skeleton-block h-6 rounded w-2/5"></div>
                            <div class="pt-3 border-t border-slate-800 flex justify-between">
                                <div class="skeleton-block h-5 rounded-full w-20"></div>
                                <div class="skeleton-block h-4 rounded w-24"></div>
                            </div>
                        </div>
                    </div>
                    <?php endfor; ?>
                </div>
            </div>
        </section>

        <!-- Quiet seller & safety strip -->
        <section class="py-10 border-t border-slate-800/90 bg-surface/40">
            <div class="container mx-auto max-w-6xl px-4">
                <div class="bg-surface border border-slate-800 rounded-xl p-6 md:p-8 flex flex-col md:flex-row md:items-center justify-between gap-6">
                    <div class="max-w-xl">
                        <h2 class="font-display text-xl sm:text-2xl font-bold text-white tracking-tight">Upgrading your build?</h2>
                        <p class="text-sm text-slate-300 mt-2 leading-relaxed">
                            Turn your spare GPU, motherboard, or monitor into upgrade funds. Arrange public meetups or trusted local shipping directly with buyers.
                        </p>
                    </div>
                    <div class="flex flex-wrap items-center gap-3 flex-shrink-0">
                        <a href="about.php" class="px-4 py-2.5 rounded-lg border border-slate-700 hover:border-slate-500 text-slate-200 hover:text-white text-sm font-semibold transition-colors">
                            Read Safety Guide
                        </a>
                        <a href="listing.php" class="px-5 py-2.5 rounded-lg bg-brand hover:bg-brandDark text-white text-sm font-semibold transition-colors inline-flex items-center gap-2">
                            <i class="fas fa-tag text-xs" aria-hidden="true"></i>
                            <span>List a Part</span>
                        </a>
                    </div>
                </div>
            </div>
        </section>
    </main>

    <!-- Floating Back to Top button -->
    <button type="button" id="back-to-top" aria-label="Scroll back to top" class="fixed bottom-6 right-6 z-40 bg-brand hover:bg-brandDark text-white w-11 h-11 rounded-full flex items-center justify-center shadow-lg transition-all duration-200 ease-out opacity-0 translate-y-4 pointer-events-none cursor-pointer">
        <i class="fas fa-arrow-up text-sm" aria-hidden="true"></i>
    </button>

    <!-- Site footer -->
    <footer class="bg-canvas text-slate-400 py-8 border-t border-slate-800/90 mt-auto">
        <div class="container mx-auto max-w-6xl px-4 flex flex-col md:flex-row justify-between items-center gap-4 text-center md:text-left">
            <div>
                <a href="index.php" class="font-display text-lg font-bold text-white tracking-tight inline-flex items-center gap-2">
                    <i class="fas fa-microchip text-brand text-sm" aria-hidden="true"></i>
                    <span>RigMarket<span class="text-brand">PH</span></span>
                </a>
                <p class="text-xs text-slate-400 mt-1">Peer-to-peer PC parts marketplace for the Philippine tech community.</p>
            </div>
            <nav aria-label="Footer links" class="flex flex-wrap justify-center gap-x-5 gap-y-2 text-sm">
                <a href="products.php" class="hover:text-white transition-colors">Browse Market</a>
                <a href="my-listings.php" class="hover:text-white transition-colors">My Listings</a>
                <a href="about.php" class="hover:text-white transition-colors">Safety &amp; About</a>
                <a href="contact.php" class="hover:text-white transition-colors">Contact Support</a>
            </nav>
        </div>
    </footer>

    <!-- Scripts -->
    <?php site_scripts(); ?>
</body>
</html>
