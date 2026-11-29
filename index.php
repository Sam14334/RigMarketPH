<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>RigMarket PH - Home</title>
    
    <script src="https://cdn.tailwindcss.com"></script>
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.0.0/css/all.min.css" />

    <script>
        tailwind.config = {
            theme: {
                extend: {
                    colors: { brand: '#D2232A', brandDark: '#A81C21', brandLight: '#FCECEC' }
                }
            }
        }
    </script>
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

        /* Accessibility: disable animations and smooth scrolling if the user prefers reduced motion */
        @media (prefers-reduced-motion: reduce) {
            html { scroll-behavior: auto; }
            .listing-card-animate, .skeleton-block { animation: none !important; }
            * { transition-duration: 0.01ms !important; }
        }
    </style>
</head>
<body class="bg-slate-900 text-slate-100 font-sans">
    <!-- Top navigation bar (stays pinned to top while scrolling) -->
    <nav class="bg-slate-900 text-white border-b border-slate-800 sticky top-0 z-50 shadow-sm">
        <div class="container mx-auto px-4 py-3 flex justify-between items-center">
            <a href="index.php" class="text-2xl font-bold text-brand tracking-tight">
                <i class="fas fa-microchip mr-2"></i>RigMarket<span class="text-white">PH</span>
            </a>
            
            <div class="hidden md:flex space-x-6 items-center">
                <a href="index.php" class="text-brand font-semibold">Home</a>
                <a href="products.php" class="text-slate-300 hover:text-brand transition font-medium">Browse Market</a>
                <a href="about.php" class="text-slate-300 hover:text-brand transition font-medium">About Us</a>
                <a href="contact.php" class="text-slate-300 hover:text-brand transition font-medium">Contact</a>
                <a href="login.php" class="bg-brand hover:bg-brandDark text-white px-5 py-2 rounded font-semibold transition shadow-sm"><i class="fas fa-user mr-1"></i> Login / Register</a>
            </div>

            <button id="mobile-menu-btn" class="md:hidden text-2xl focus:outline-none">
                <i class="fas fa-bars"></i>
            </button>
        </div>

        <!-- Mobile navigation drawer (shown on small screens via hamburger button) -->
        <div id="mobile-menu" class="hidden md:hidden bg-slate-800 border-t border-slate-700 shadow-lg">
            <div class="flex flex-col px-4 py-2 space-y-3">
                <a href="index.php" class="text-brand font-semibold block py-1">Home</a>
                <a href="products.php" class="block py-1 hover:text-brand text-slate-300">Browse Market</a>
                <a href="about.php" class="block py-1 hover:text-brand text-slate-300">About Us</a>
                <a href="contact.php" class="block py-1 hover:text-brand text-slate-300">Contact</a>
                <a href="login.php" class="block py-1 text-brand font-semibold"><i class="fas fa-user mr-1"></i> Login / Register</a>
            </div>
        </div>
    </nav>

    <!-- Hero banner: main title, subtitle, and search + location bar -->
    <header class="relative bg-slate-900 text-white py-24 px-4 z-30">
        <div class="absolute inset-0 z-0 overflow-hidden pointer-events-none">
            <img src="https://bwtggiazgqmcwxxrzswl.supabase.co/storage/v1/object/public/website-images/GIGABYTE%20GAMING%20A16.jpg" alt="PC Gaming Setup" class="w-full h-full object-cover opacity-30">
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
                <div class="relative flex-grow flex items-center px-4 py-3 md:border-r border-slate-700 mt-2 md:mt-0" id="custom-location-wrapper">
                    <!-- Location bar: hidden <select> kept in sync with the custom dropdown for search filtering -->
                    <select id="home-location-select" class="hidden">
                        <option value="" selected>All Locations</option>
                        <option value="metro manila">Metro Manila</option>
                        <option value="quezon city">Quezon City</option>
                        <option value="makati">Makati City</option>
                        <option value="pasig">Pasig City</option>
                        <option value="taguig">Taguig</option>
                        <option value="manila">Manila</option>
                        <option value="binan">Bi&ntilde;an, Laguna</option>
                        <option value="cavite">Cavite</option>
                        <option value="muntinlupa">Muntinlupa</option>
                        <option value="san pedro">San Pedro</option>
                        <option value="cebu">Cebu</option>
                        <option value="davao">Davao</option>
                    </select>

                    <!-- Location bar: button that shows the currently picked city and opens the list -->
                    <button type="button" id="custom-location-btn" class="w-full flex items-center justify-between text-left focus:outline-none bg-transparent text-white cursor-pointer select-none group">
                        <span class="flex items-center truncate">
                            <i class="fas fa-map-marker-alt text-brand mr-3 transition-transform duration-200 group-hover:scale-110"></i>
                            <span id="custom-location-selected-text" class="text-white truncate">All Locations</span>
                        </span>
                        <i id="custom-location-arrow" class="fas fa-chevron-down text-xs text-slate-400 ml-2 transition-transform duration-300 ease-in-out"></i>
                    </button>

                    <!-- Location bar: scrollable city dropdown list (shows 4 items at a time) -->
                    <div id="custom-location-menu" class="custom-scrollbar absolute left-0 right-0 top-full mt-2 bg-slate-800/98 backdrop-blur-md border border-slate-700 rounded-lg shadow-2xl py-1.5 z-50 transition-all duration-200 ease-out origin-top opacity-0 invisible -translate-y-2 pointer-events-none max-h-[172px] overflow-y-auto" style="scrollbar-width: thin; scrollbar-color: #475569 #1e293b;">
                        <div class="custom-location-option px-4 py-2.5 text-sm text-white hover:bg-slate-700/80 hover:text-brand cursor-pointer flex items-center justify-between transition-colors font-medium bg-slate-700/50" data-value="" data-text="All Locations">
                            <span>All Locations</span>
                            <i class="fas fa-check text-xs text-brand check-icon"></i>
                        </div>
                        <div class="custom-location-option px-4 py-2.5 text-sm text-slate-300 hover:bg-slate-700/80 hover:text-brand cursor-pointer flex items-center justify-between transition-colors" data-value="metro manila" data-text="Metro Manila">
                            <span>Metro Manila</span>
                            <i class="fas fa-check text-xs text-brand check-icon hidden"></i>
                        </div>
                        <div class="custom-location-option px-4 py-2.5 text-sm text-slate-300 hover:bg-slate-700/80 hover:text-brand cursor-pointer flex items-center justify-between transition-colors" data-value="quezon city" data-text="Quezon City">
                            <span>Quezon City</span>
                            <i class="fas fa-check text-xs text-brand check-icon hidden"></i>
                        </div>
                        <div class="custom-location-option px-4 py-2.5 text-sm text-slate-300 hover:bg-slate-700/80 hover:text-brand cursor-pointer flex items-center justify-between transition-colors" data-value="makati" data-text="Makati City">
                            <span>Makati City</span>
                            <i class="fas fa-check text-xs text-brand check-icon hidden"></i>
                        </div>
                        <div class="custom-location-option px-4 py-2.5 text-sm text-slate-300 hover:bg-slate-700/80 hover:text-brand cursor-pointer flex items-center justify-between transition-colors" data-value="pasig" data-text="Pasig City">
                            <span>Pasig City</span>
                            <i class="fas fa-check text-xs text-brand check-icon hidden"></i>
                        </div>
                        <div class="custom-location-option px-4 py-2.5 text-sm text-slate-300 hover:bg-slate-700/80 hover:text-brand cursor-pointer flex items-center justify-between transition-colors" data-value="taguig" data-text="Taguig">
                            <span>Taguig</span>
                            <i class="fas fa-check text-xs text-brand check-icon hidden"></i>
                        </div>
                        <div class="custom-location-option px-4 py-2.5 text-sm text-slate-300 hover:bg-slate-700/80 hover:text-brand cursor-pointer flex items-center justify-between transition-colors" data-value="manila" data-text="Manila">
                            <span>Manila</span>
                            <i class="fas fa-check text-xs text-brand check-icon hidden"></i>
                        </div>
                        <div class="custom-location-option px-4 py-2.5 text-sm text-slate-300 hover:bg-slate-700/80 hover:text-brand cursor-pointer flex items-center justify-between transition-colors" data-value="binan" data-text="Bi&ntilde;an, Laguna">
                            <span>Bi&ntilde;an, Laguna</span>
                            <i class="fas fa-check text-xs text-brand check-icon hidden"></i>
                        </div>
                        <div class="custom-location-option px-4 py-2.5 text-sm text-slate-300 hover:bg-slate-700/80 hover:text-brand cursor-pointer flex items-center justify-between transition-colors" data-value="cavite" data-text="Cavite">
                            <span>Cavite</span>
                            <i class="fas fa-check text-xs text-brand check-icon hidden"></i>
                        </div>
                        <div class="custom-location-option px-4 py-2.5 text-sm text-slate-300 hover:bg-slate-700/80 hover:text-brand cursor-pointer flex items-center justify-between transition-colors" data-value="muntinlupa" data-text="Muntinlupa">
                            <span>Muntinlupa</span>
                            <i class="fas fa-check text-xs text-brand check-icon hidden"></i>
                        </div>
                        <div class="custom-location-option px-4 py-2.5 text-sm text-slate-300 hover:bg-slate-700/80 hover:text-brand cursor-pointer flex items-center justify-between transition-colors" data-value="san pedro" data-text="San Pedro">
                            <span>San Pedro</span>
                            <i class="fas fa-check text-xs text-brand check-icon hidden"></i>
                        </div>
                        <div class="custom-location-option px-4 py-2.5 text-sm text-slate-300 hover:bg-slate-700/80 hover:text-brand cursor-pointer flex items-center justify-between transition-colors" data-value="cebu" data-text="Cebu">
                            <span>Cebu</span>
                            <i class="fas fa-check text-xs text-brand check-icon hidden"></i>
                        </div>
                        <div class="custom-location-option px-4 py-2.5 text-sm text-slate-300 hover:bg-slate-700/80 hover:text-brand cursor-pointer flex items-center justify-between transition-colors" data-value="davao" data-text="Davao">
                            <span>Davao</span>
                            <i class="fas fa-check text-xs text-brand check-icon hidden"></i>
                        </div>
                    </div>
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
            <div class="flex gap-3 overflow-x-auto pb-4 mb-4 hide-scrollbar whitespace-nowrap" style="scrollbar-width: none; -ms-overflow-style: none;">
                <button data-category="All" class="home-category-btn active-category inline-block px-5 py-2 border border-brand text-brand rounded-full transition focus:outline-none">All</button>
                <button data-category="Processors" class="home-category-btn inline-block px-5 py-2 border border-slate-600 rounded-full text-slate-300 hover:border-brand hover:text-brand transition focus:outline-none">Processors</button>
                <button data-category="Graphics Cards (GPU)" class="home-category-btn inline-block px-5 py-2 border border-slate-600 rounded-full text-slate-300 hover:border-brand hover:text-brand transition focus:outline-none">GPUs</button>
                <button data-category="Laptops" class="home-category-btn inline-block px-5 py-2 border border-slate-600 rounded-full text-slate-300 hover:border-brand hover:text-brand transition focus:outline-none">Laptops</button>
                <button data-category="Monitors" class="home-category-btn inline-block px-5 py-2 border border-slate-600 rounded-full text-slate-300 hover:border-brand hover:text-brand transition focus:outline-none">Monitors</button>
                <button data-category="Peripherals" class="home-category-btn inline-block px-5 py-2 border border-slate-600 rounded-full text-slate-300 hover:border-brand hover:text-brand transition focus:outline-none">Peripherals</button>
                <button data-category="Full Rigs" class="home-category-btn inline-block px-5 py-2 border border-slate-600 rounded-full text-slate-300 hover:border-brand hover:text-brand transition focus:outline-none">Full Rigs</button>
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
    <script src="https://code.jquery.com/jquery-3.7.1.min.js"></script>
    <script src="script.js"></script>
</body>
</html>

