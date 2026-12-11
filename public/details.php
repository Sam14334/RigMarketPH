<?php
require_once dirname(__DIR__) . '/app/layout.php';
require_once dirname(__DIR__) . '/app/offer_dialog.php';
require_once dirname(__DIR__) . '/app/reservation_dialog.php';
$pageTitle = 'Listing Details';
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <?php page_head($pageTitle); ?>
    <style>
        #detail-media-stage {
            position: relative;
            isolation: isolate;
            overflow: hidden;
        }
        #detail-image-backdrop {
            position: absolute;
            inset: -24px;
            width: calc(100% + 48px);
            height: calc(100% + 48px);
            object-fit: cover;
            filter: blur(24px) brightness(0.65);
            pointer-events: none;
        }
        #detail-image,
        #detail-video {
            position: relative;
            z-index: 1;
        }
        #detail-image {
            object-fit: contain;
        }
    </style>
</head>
<body data-page="details" class="bg-slate-900 text-slate-100 font-sans flex flex-col min-h-screen">

    <!-- navbar -->
    <?php site_navigation($activePage ?? ''); ?>

    <main class="container mx-auto px-4 py-8 max-w-6xl flex-grow">
        <a href="products.php" class="inline-block mb-6 text-brand hover:underline font-semibold">
            <i class="fas fa-arrow-left mr-1"></i> Back to Listings
        </a>

        <!-- product details card -->
        <div id="details-container" class="bg-slate-800 rounded-xl shadow-md border border-slate-700 overflow-hidden flex flex-col md:flex-row hidden">
            <div id="detail-media-column" class="md:w-1/2 bg-slate-900 flex flex-col border-r border-slate-700">
                <div id="detail-media-stage" class="flex-grow flex items-center justify-center bg-slate-950/60 min-h-[300px]">
                    <img id="detail-image-backdrop" alt="" class="hidden">
                    <img id="detail-image" alt="Product Image" class="w-full h-full max-h-[500px]">
                    <video id="detail-video" controls playsinline preload="metadata" class="hidden w-full max-h-[500px] bg-black"></video>
                </div>
            </div>
            
            <div class="md:w-1/2 p-6 md:p-10 flex flex-col">
                <div class="flex justify-between items-start mb-3">
                    <div class="flex items-center space-x-2">
                        <span id="detail-category" class="text-xs text-slate-300 font-bold uppercase tracking-wider bg-slate-700 px-2 py-1 rounded"></span>
                        <span id="detail-date" class="text-xs text-slate-400 font-medium"></span>
                    </div>
                    <span id="detail-status" class="px-3 py-1 rounded-full text-xs font-bold text-white shadow-sm"></span>
                </div>
                
                <h1 id="detail-title" class="text-3xl md:text-4xl font-bold text-white mb-2 leading-tight"></h1>
                <div class="flex flex-wrap items-center gap-3 mb-6">
                    <p id="detail-price" class="text-3xl font-extrabold text-brand"></p>
                    <span id="detail-negotiable" class="hidden rounded bg-slate-700 px-2 py-1 text-xs font-semibold text-slate-200">Negotiable</span>
                </div>

                <section id="listing-reservation" aria-label="Listing reservation" class="hidden mb-4">
                    <p id="listing-reservation-summary" class="hidden text-sm font-semibold text-yellow-300" role="status"></p>
                    <button id="manage-reservation" type="button"
                            class="hidden mt-2 px-3 py-2 rounded-lg border border-slate-600 text-sm font-semibold hover:bg-slate-700"></button>
                    <p id="listing-reservation-feedback" class="mt-2 text-sm text-slate-300" role="status"></p>
                </section>

                <section id="listing-offers-panel" aria-labelledby="listing-offers-heading"
                         class="hidden bg-slate-900 border border-slate-700 rounded-xl p-4 mb-6">
                    <div class="flex flex-wrap items-center justify-between gap-3">
                        <h2 id="listing-offers-heading" class="text-lg font-bold text-white">Offers</h2>
                        <button id="make-offer" type="button"
                                class="hidden bg-brand hover:bg-brandDark text-white rounded-lg px-4 py-3 font-bold">
                            Make an offer
                        </button>
                        <a id="offer-login" href="login.php"
                           class="hidden bg-brand hover:bg-brandDark text-white rounded-lg px-4 py-3 font-bold">
                            Sign in to make an offer
                        </a>
                    </div>
                    <ul id="listing-offers-items" class="space-y-2"></ul>
                    <p id="listing-offers-preview-status" class="text-sm text-slate-300" role="status"></p>
                    <p id="listing-offer-status" class="text-sm text-green-300" role="status"></p>
                    <a id="listing-offers-link" href="offers.php" class="hidden mt-3 inline-block text-sm text-slate-300 underline hover:text-white">
                        View all offers
                    </a>
                </section>

                <div class="mb-6">
                    <h3 class="text-lg font-bold border-b border-slate-700 pb-2 mb-3 text-slate-200">Specifications</h3>
                    <p id="detail-specs" class="text-slate-300 leading-relaxed text-sm mb-4"></p>
                    
                    <h3 class="text-md font-bold text-slate-200 mb-2">Description / Notes</h3>
                    <p id="detail-description" class="text-slate-400 leading-relaxed text-sm italic bg-slate-900 p-3 rounded border border-slate-700"></p>
                </div>

                <div class="grid grid-cols-2 gap-4 mb-8">
                    <div class="bg-slate-900 p-4 rounded-lg border border-slate-700">
                        <span class="block text-xs text-slate-400 uppercase tracking-wide font-bold mb-1">Condition</span>
                        <span id="detail-condition" class="font-bold text-white text-lg"></span>
                    </div>
                    <div class="bg-slate-900 p-4 rounded-lg border border-slate-700">
                        <span class="block text-xs text-slate-400 uppercase tracking-wide font-bold mb-1">Brand</span>
                        <span id="detail-brand" class="font-bold text-white text-lg"></span>
                    </div>
                </div>

                <div class="mt-auto bg-slate-900 border border-slate-700 rounded-xl p-5 flex flex-col space-y-4">
                    <div class="flex items-center justify-between">
                        <div>
                            <p class="text-xs text-slate-400 uppercase font-bold tracking-wide mb-1">Listed by</p>
                            <p class="font-bold text-white text-lg flex items-center">
                                <span id="detail-seller-avatar" class="rm-user-avatar rm-avatar rm-avatar-seller mr-2" aria-hidden="true"></span>
                                <span id="detail-seller"></span>
                            </p>
                            <a id="detail-seller-profile" class="hidden text-sm text-slate-300 underline hover:text-white">View seller profile</a>
                            <p id="detail-location" class="text-sm text-slate-400 mt-2 flex items-center font-medium">
                                <i class="fas fa-map-marker-alt text-red-500 mr-2"></i> <span></span>
                            </p>
                        </div>
                        <a id="chat-seller-btn" href="chat.php" class="bg-brand text-white px-6 py-3 rounded-lg font-bold hover:bg-brandDark transition shadow-md flex items-center">
                            <i class="fas fa-comment-dots mr-2" aria-hidden="true"></i> Message seller
                        </a>
                    </div>
                    <button id="report-listing-btn" type="button" class="hidden self-start text-sm text-slate-300 hover:text-white">
                        <i class="fas fa-flag mr-1" aria-hidden="true"></i> Report listing or seller
                    </button>
                    <p id="marketplace-report-status" class="text-sm text-slate-300" role="status"></p>
                </div>
            </div>
        </div>

        <!-- related listings -->
        <section id="similar-listings-section" class="mt-12 hidden">
            <div id="similar-group" class="mb-12">
                <div class="flex justify-between items-end mb-6 pb-3 border-b border-slate-800">
                    <div>
                        <h2 class="text-2xl font-bold text-white flex items-center">
                            <i class="fas fa-tags text-brand mr-2 text-xl"></i> Similar Listings
                        </h2>
                        <p class="text-sm text-slate-400 mt-1">More products in <span id="similar-category-name" class="text-brand font-semibold"></span></p>
                    </div>
                    <a href="products.php" class="text-brand hover:underline font-semibold text-sm">View More <i class="fas fa-arrow-right text-xs"></i></a>
                </div>
                <div id="similar-listings-grid" class="grid grid-cols-1 sm:grid-cols-2 md:grid-cols-3 lg:grid-cols-4 gap-6"></div>
            </div>

            <div id="other-group">
                <div class="flex justify-between items-end mb-6 pb-3 border-b border-slate-800">
                    <div>
                        <h2 class="text-2xl font-bold text-white flex items-center">
                            <i class="fas fa-fire text-brand mr-2 text-xl"></i> Other Listings You May Like
                        </h2>
                        <p class="text-sm text-slate-400 mt-1">Popular hardware and components across the marketplace</p>
                    </div>
                    <a href="products.php" class="text-brand hover:underline font-semibold text-sm">Browse All <i class="fas fa-arrow-right text-xs"></i></a>
                </div>
                <div id="other-listings-grid" class="grid grid-cols-1 sm:grid-cols-2 md:grid-cols-3 lg:grid-cols-4 gap-6"></div>
            </div>
        </section>
        
        <!-- error state -->
        <div id="details-error" class="text-center py-20 hidden">
            <h2 class="text-2xl font-bold text-slate-400">Listing not found.</h2>
            <p class="text-slate-500 mt-2">The item may have been removed or the ID is invalid.</p>
            <a href="products.php" class="inline-block mt-4 bg-brand text-white px-6 py-2 rounded font-bold hover:bg-brandDark">Browse Market</a>
        </div>
    </main>

    <!-- footer -->
    <?php site_footer(); ?>

    <?php marketplace_report_dialog(); ?>
    <?php marketplace_offer_dialog(); ?>
    <?php marketplace_reservation_dialog(); ?>

    <!-- scripts -->
    <?php site_scripts(); ?>
</body>
</html>
