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

        /* Category filter bar: hide horizontal scrollbar while keeping swipe/scroll working */
        .hide-scrollbar::-webkit-scrollbar {
            display: none;
        }

        /* Global page defaults: brand-red text highlight, smooth scrolling, and visible keyboard focus */
        ::selection { background: #D2232A; color: #fff; }
        html { scroll-behavior: smooth; }
        a:focus-visible, button:focus-visible, input:focus-visible {
            outline: 2px solid #D2232A;
            outline-offset: 3px;
            border-radius: 6px;
        }

        /* Category filter pills: keep the selected pill solid red with white text on hover and focus */
        .home-category-btn { min-height: 40px; }
        .home-category-btn.active-category,
        .home-category-btn.active-category:hover,
        .home-category-btn.active-category:focus-visible {
            background-color: #D2232A;
            border-color: #D2232A;
            color: #fff;
        }

        /* Hero banner text: balanced line wrapping and tighter heading letter spacing */
        .hero-title { text-wrap: balance; letter-spacing: -0.02em; }
        .hero-sub { text-wrap: pretty; }

        /* Fresh Listings loading state: shimmer animation on placeholder cards before products load */
        .skeleton-card { background: #1e293b; border: 1px solid #334155; border-radius: 0.5rem; overflow: hidden; }
        .skeleton-block { background: linear-gradient(90deg, #273449 0%, #334155 50%, #273449 100%); background-size: 200% 100%; animation: skeletonShimmer 1.4s linear infinite; }
        @keyframes skeletonShimmer { to { background-position: -200% 0; } }

        /* Fresh Listings product cards: fade and slide up when filtering or loading */
        @keyframes listingFadeSlideUp {
            0% {
                opacity: 0;
                transform: translateY(18px);
            }
            100% {
                opacity: 1;
                transform: translateY(0);
            }
        }
        .listing-card-animate {
            animation: listingFadeSlideUp 0.35s cubic-bezier(0.16, 1, 0.3, 1) backwards;
            will-change: transform, opacity;
        }

        /* Location dropdown: show exactly 4 items (4 x 40px + 12px padding + 2px border) with smooth fade reveal */
        #home-location-menu {
            background-color: #1e293b;
            max-height: 174px;
            opacity: 0;
            visibility: hidden;
            transform: translateY(-6px);
            pointer-events: none;
            transition: opacity 0.2s ease-out, transform 0.2s ease-out, visibility 0.2s ease-out;
        }
        #home-location-menu.location-menu-open {
            opacity: 1;
            visibility: visible;
            transform: translateY(0);
            pointer-events: auto;
        }
        #home-location-menu .location-option {
            height: 40px;
            box-sizing: border-box;
        }
        #home-location-menu .location-option > span {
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
        #home-location-menu.location-menu-open .location-option.location-option-reveal {
            animation: locationOptionFadeIn 0.22s cubic-bezier(0.16, 1, 0.3, 1) backwards;
        }

        /* Accessibility: disable animations and smooth scrolling if the user prefers reduced motion */
        @media (prefers-reduced-motion: reduce) {
            html { scroll-behavior: auto; }
            .listing-card-animate, .skeleton-block, #home-location-menu .location-option.location-option-reveal { animation: none !important; }
            * { transition-duration: 0.01ms !important; }
        }
    </style>
</head>
<body data-page="index" class="bg-slate-900 text-slate-100 font-sans">
    <!-- Top navigation bar (stays pinned to top while scrolling) -->
    <?php site_navigation($activePage ?? ''); ?>

    <!-- Hero banner: main title, subtitle, and search + location bar -->
    <header class="relative bg-slate-900 text-white py-24 px-4 z-30">
        <div class="absolute inset-0 z-0 overflow-hidden pointer-events-none">
            <?php if ($heroImage !== null): ?>
                <img src="<?= escape($heroImage) ?>" alt="PC Gaming Setup" class="w-full h-full object-cover opacity-30">
            <?php endif; ?>
            <div class="absolute inset-0 bg-gradient-to-t from-slate-900 via-transparent to-transparent"></div>
        </div>

        <div class="container mx-auto max-w-4xl text-center relative z-10">
            <h1 class="hero-title text-4xl md:text-6xl font-extrabold mb-4 text-white drop-shadow-md">Find & Sell PC Parts Locally</h1>
            <p class="hero-sub text-lg md:text-xl text-slate-200 mb-10 drop-shadow max-w-2xl mx-auto">The trusted P2P classifieds for the Philippine PC building and gaming community.</p>
            
            <form id="search-form" class="flex flex-col md:flex-row bg-slate-800/90 backdrop-blur-md rounded-lg shadow-2xl p-1 border border-slate-700 relative z-30">
                <div class="flex-grow flex items-center px-4 py-3 md:border-r border-slate-700">
                    <i class="fas fa-search text-gray-400 mr-3"></i>
                    <input id="home-search-input" type="text" placeholder="Search for RTX 3060, Keyboards..." class="w-full focus:outline-none bg-transparent text-white placeholder-gray-400">
                </div>
                <div class="relative flex-grow flex items-center px-4 py-3 md:border-r border-slate-700 mt-2 md:mt-0" id="custom-location-wrapper" data-location-picker data-include-all="true" data-include-regions="true">
                    <i class="fas fa-map-marker-alt text-brand mr-3 flex-shrink-0"></i>
                    <input type="text" autocomplete="off" id="home-location-input" placeholder="All Locations (type a city...)" role="combobox" aria-autocomplete="list" aria-expanded="false" aria-controls="home-location-menu" class="w-full focus:outline-none bg-transparent text-white placeholder-slate-300 pr-12">
                    <button type="button" data-location-clear aria-label="Clear location" class="hidden absolute right-10 top-1/2 -translate-y-1/2 text-slate-400 hover:text-white p-1 focus:outline-none">
                        <i class="fas fa-times text-xs"></i>
                    </button>
                    <button type="button" data-location-toggle aria-label="Toggle Philippine cities list" class="absolute right-3 top-1/2 -translate-y-1/2 text-slate-400 hover:text-brand p-1 focus:outline-none">
                        <i class="fas fa-chevron-down text-xs transition-transform duration-200" data-location-arrow></i>
                    </button>
                    <div id="home-location-menu" data-location-menu data-animated-menu="true" role="listbox" class="custom-scrollbar absolute left-0 right-0 top-full mt-2 bg-slate-800 border border-slate-700 rounded-lg shadow-2xl py-1.5 z-50 overflow-y-auto text-left" style="scrollbar-width: thin; scrollbar-color: #475569 #1e293b;"></div>
                </div>
                <button type="submit" class="bg-brand hover:bg-brandDark text-white font-bold py-3 px-8 mt-2 md:mt-0 rounded-md transition w-full md:w-auto shadow-lg">
                    Search
                </button>
            </form>
        </div>
    </header>

    <!-- Fresh Listings section: category filter pills and product card grid -->
    <section class="py-10 bg-slate-900 border-t border-slate-800 relative z-10">
        <div class="container mx-auto px-4">
            <div class="flex justify-between items-end mb-4">
                <h2 id="fresh-listings-title" class="text-2xl font-bold text-white">Fresh Listings</h2>
                <a href="products.php" class="text-brand hover:underline font-semibold">View All <i class="fas fa-arrow-right text-sm"></i></a>
            </div>

            <!-- Category filter bar: horizontally scrollable pills that filter the grid below -->
            <div class="flex gap-3 overflow-x-auto pb-4 mb-4 hide-scrollbar whitespace-nowrap" id="home-categories" style="scrollbar-width: none; -ms-overflow-style: none;">
                <button data-category="All" class="home-category-btn active-category inline-block px-5 py-2 border border-brand text-brand rounded-full transition focus:outline-none">All</button>
            </div>
            
            <div id="recent-listings-grid" class="grid grid-cols-1 sm:grid-cols-2 md:grid-cols-3 lg:grid-cols-4 gap-6" aria-live="polite" aria-busy="true">
                <?php for ($i = 0; $i < 4; $i++): ?>
                <div class="skeleton-card" aria-hidden="true">
                    <div class="skeleton-block h-48"></div>
                    <div class="p-4 space-y-3">
                        <div class="skeleton-block h-5 rounded w-3/4"></div>
                        <div class="skeleton-block h-3 rounded w-full"></div>
                        <div class="skeleton-block h-6 rounded w-1/3"></div>
                        <div class="skeleton-block h-4 rounded w-full mt-4"></div>
                    </div>
                </div>
                <?php endfor; ?>
            </div>
        </div>
    </section>

    <!-- Floating "Back to top" button: appears in the bottom-right after scrolling past the search bar -->
    <button id="back-to-top" aria-label="Go to top" class="fixed bottom-6 right-6 z-40 bg-brand hover:bg-brandDark text-white w-12 h-12 rounded-full flex items-center justify-center shadow-xl hover:shadow-2xl transition-all duration-300 ease-out opacity-0 translate-y-6 pointer-events-none hover:scale-110 active:scale-95 focus:outline-none">
        <i class="fas fa-arrow-up text-lg"></i>
    </button>

    <!-- Site footer -->
    <footer class="bg-slate-800 text-slate-400 py-8 border-t border-slate-700">
        <div class="container mx-auto px-4 text-center md:text-left flex flex-col md:flex-row justify-between items-center">
            <div class="mb-4 md:mb-0">
                <a href="index.php" class="text-xl font-bold text-white tracking-tight">
                    <i class="fas fa-microchip mr-1"></i>RigMarketPH
                </a>
                <p class="text-sm mt-2">Connecting Filipino PC enthusiasts since 2024.</p>
            </div>
            <div class="space-x-4 text-sm">
                <a href="#" class="hover:text-white transition">Terms of Service</a>
                <a href="#" class="hover:text-white transition">Privacy Policy</a>
                <a href="about.php" class="hover:text-white transition">About Us</a>
            </div>
        </div>
    </footer>

    <!-- Scripts: jQuery and main app script (loads products, handles search/category filters, and scroll button) -->
    <?php site_scripts(); ?>
</body>
</html>

