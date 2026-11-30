<?php
require_once dirname(__DIR__) . '/app/layout.php';
$pageTitle = 'Listing Details';
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <?php page_head($pageTitle); ?>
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
            <div class="md:w-1/2 bg-slate-900 flex items-center justify-center border-r border-slate-700">
                <img id="detail-image" alt="Product Image" class="w-full h-full object-cover max-h-[500px]">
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
                <p id="detail-price" class="text-3xl font-extrabold text-brand mb-6"></p>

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
                    <div>
                        <p class="text-xs text-slate-400 uppercase font-bold tracking-wide mb-1">Listed by</p>
                        <p class="font-bold text-white text-lg flex items-center">
                            <i class="fas fa-user-circle text-brand mr-2 text-2xl"></i> <span id="detail-seller"></span>
                        </p>
                        <p class="text-xs text-slate-500 mt-1">Joined 2024 &bull; 100% Positive Feedback</p>
                        <p id="detail-location" class="text-sm text-slate-400 mt-2 flex items-center font-medium">
                            <i class="fas fa-map-marker-alt text-red-500 mr-2"></i> <span></span>
                        </p>
                    </div>
                    <div class="grid grid-cols-1 sm:grid-cols-2 gap-2.5 pt-1">
                        <button type="button" id="make-offer-btn" class="w-full bg-slate-800 hover:bg-slate-700 text-white border border-slate-600 hover:border-brand px-4 py-3 rounded-lg font-bold transition shadow-sm flex items-center justify-center gap-2">
                            <i class="fas fa-handshake text-brand"></i>
                            <span>Make an Offer</span>
                        </button>
                        <button type="button" id="chat-seller-btn" class="w-full bg-brand text-white px-4 py-3 rounded-lg font-bold hover:bg-brandDark transition shadow-md flex items-center justify-center gap-2">
                            <i class="fas fa-comment-dots"></i>
                            <span>Chat Seller</span>
                        </button>
                    </div>
                </div>
            </div>
        </div>

        <!-- Offers Section (incoming & sent offers for sellers/buyers) -->
        <section id="offers-section" class="mt-8 bg-slate-800 rounded-xl shadow-md border border-slate-700 p-6 hidden">
            <div class="flex flex-col sm:flex-row sm:items-center justify-between gap-3 pb-4 mb-5 border-b border-slate-700">
                <div>
                    <h2 class="text-xl font-bold text-white flex items-center gap-2">
                        <i class="fas fa-hand-holding-dollar text-brand"></i>
                        <span>Offers</span>
                    </h2>
                    <p class="text-xs text-slate-400 mt-1">Review incoming buyer offers or manage offers you've sent on this item.</p>
                </div>
                <div class="inline-flex bg-slate-900 border border-slate-700 rounded-lg p-1 self-start sm:self-auto" role="tablist">
                    <button type="button" data-offers-tab="incoming" class="offers-tab-btn px-3.5 py-1.5 rounded-md text-xs font-semibold bg-brand text-white transition">Incoming (Seller)</button>
                    <button type="button" data-offers-tab="sent" class="offers-tab-btn px-3.5 py-1.5 rounded-md text-xs font-semibold text-slate-300 hover:text-white transition">My Offers (Buyer)</button>
                </div>
            </div>

            <div id="offers-feedback" class="hidden mb-4 px-4 py-2.5 rounded-lg border text-xs font-medium"></div>
            <div id="offers-list" class="space-y-3"></div>
        </section>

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

    <!-- Make an Offer Modal -->
    <div id="make-offer-modal" class="fixed inset-0 z-50 hidden items-center justify-center bg-slate-950/80 backdrop-blur-sm p-4" role="dialog" aria-modal="true" aria-labelledby="offer-modal-title">
        <div class="bg-slate-800 border border-slate-700 rounded-xl max-w-md w-full overflow-hidden shadow-2xl">
            <div class="px-6 py-4 border-b border-slate-700 flex items-center justify-between">
                <h2 id="offer-modal-title" class="text-lg font-bold text-white flex items-center gap-2">
                    <i class="fas fa-handshake text-brand"></i>
                    <span>Make an Offer</span>
                </h2>
                <button type="button" id="close-offer-modal" class="text-slate-400 hover:text-white transition" aria-label="Close modal">
                    <i class="fas fa-times text-lg"></i>
                </button>
            </div>
            <form id="make-offer-form" class="p-6 space-y-4">
                <div class="bg-slate-900 border border-slate-700 rounded-lg p-3.5">
                    <p id="offer-item-title" class="font-bold text-white text-sm line-clamp-1">Item Title</p>
                    <p class="text-xs text-slate-400 mt-1">Asking Price: <span id="offer-asking-price" class="font-bold text-brand">&#8369; 0</span></p>
                </div>

                <div>
                    <label for="offer-amount-input" class="block text-sm font-bold text-slate-300 mb-1">Your Offer Price (&#8369;)</label>
                    <div class="relative">
                        <span class="absolute left-3 top-1/2 -translate-y-1/2 text-slate-400 font-bold">&#8369;</span>
                        <input id="offer-amount-input" name="offer_price" type="number" min="1" step="1" required placeholder="Enter your offer amount" class="w-full bg-slate-700 text-white border border-slate-600 rounded-lg pl-8 pr-3 py-2.5 focus:outline-none focus:border-brand focus:ring-1 focus:ring-brand">
                    </div>
                </div>

                <div>
                    <label for="offer-note-input" class="block text-sm font-bold text-slate-300 mb-1">Short Note <span class="text-slate-500 font-normal">(Optional)</span></label>
                    <textarea id="offer-note-input" name="note" rows="3" maxlength="250" placeholder="e.g. Can do cash meetup at SM North EDSA this weekend." class="w-full bg-slate-700 text-white border border-slate-600 rounded-lg p-2.5 text-sm focus:outline-none focus:border-brand focus:ring-1 focus:ring-brand"></textarea>
                </div>

                <div class="pt-2 flex flex-col-reverse sm:flex-row sm:justify-end gap-2.5">
                    <button type="button" id="cancel-offer-btn" class="px-4 py-2.5 rounded-lg bg-slate-700 hover:bg-slate-600 text-slate-200 font-semibold text-sm transition">
                        Cancel
                    </button>
                    <button type="submit" class="px-5 py-2.5 rounded-lg bg-brand hover:bg-brandDark text-white font-bold text-sm transition shadow-md inline-flex items-center justify-center gap-2">
                        <i class="fas fa-paper-plane text-xs"></i>
                        <span>Send Offer</span>
                    </button>
                </div>
            </form>
        </div>
    </div>

    <!-- footer -->
    <?php site_footer(); ?>

    <!-- scripts -->
    <?php site_scripts(); ?>
    <script>
        (function () {
            'use strict';

            const priceFmt = new Intl.NumberFormat('en-PH', { maximumFractionDigits: 2 });
            let activeProduct = null;
            let activeTab = 'incoming';

            // Sample offers for UI preview — replace with live API endpoints later
            let offers = [
                { id: 1, direction: 'incoming', buyer: 'Mark Santos', amount: 0, note: 'Can pick up today around QC, cash on hand.', status: 'Pending', time: '25 mins ago' },
                { id: 2, direction: 'incoming', buyer: 'Paolo Reyes', amount: 0, note: 'Interested if still available with box.', status: 'Accepted', time: '2 hours ago' },
                { id: 3, direction: 'incoming', buyer: 'Jessa Lim', amount: 0, note: 'Swap + cash or straight cash?', status: 'Declined', time: 'Yesterday' },
                { id: 4, direction: 'sent', buyer: 'You', amount: 0, note: 'Can do meetup this Saturday afternoon.', status: 'Pending', time: '10 mins ago' }
            ];

            function escapeHtml(str) {
                return String(str ?? '').replace(/[&<>"']/g, c => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c]));
            }

            function offerBadgeClass(status) {
                if (status === 'Accepted') return 'bg-emerald-500/20 text-emerald-300 border border-emerald-500/40';
                if (status === 'Declined') return 'bg-red-500/20 text-red-300 border border-red-500/40';
                return 'bg-amber-500/20 text-amber-300 border border-amber-500/40';
            }

            function showOfferFeedback(message) {
                $('#offers-feedback')
                    .removeClass('hidden')
                    .addClass('bg-emerald-900/40 border-emerald-500/50 text-emerald-200')
                    .text(message);
            }

            function renderOffers() {
                const list = offers.filter(o => o.direction === activeTab);
                const $container = $('#offers-list');

                if (list.length === 0) {
                    $container.html('<p class="text-sm text-slate-400 text-center py-6 bg-slate-900/50 rounded-lg border border-slate-700">No offers in this view yet.</p>');
                    return;
                }

                $container.html(list.map(offer => {
                    let actionsHtml = '';
                    if (offer.direction === 'incoming' && offer.status === 'Pending') {
                        actionsHtml = `
                            <div class="flex items-center gap-2">
                                <button type="button" class="offer-action-btn px-3 py-1.5 rounded-lg bg-emerald-600 hover:bg-emerald-700 text-white text-xs font-bold transition" data-id="${offer.id}" data-action="Accepted">Accept</button>
                                <button type="button" class="offer-action-btn px-3 py-1.5 rounded-lg bg-slate-700 hover:bg-red-600 text-slate-200 hover:text-white text-xs font-bold transition" data-id="${offer.id}" data-action="Declined">Decline</button>
                            </div>`;
                    } else if (offer.direction === 'sent' && offer.status === 'Pending') {
                        actionsHtml = `
                            <button type="button" class="offer-withdraw-btn px-3 py-1.5 rounded-lg bg-slate-700 hover:bg-red-600 text-slate-200 hover:text-white text-xs font-bold transition" data-id="${offer.id}">Withdraw</button>`;
                    }

                    return `
                        <div class="bg-slate-900 border border-slate-700 rounded-lg p-4 flex flex-col sm:flex-row sm:items-center justify-between gap-3">
                            <div class="space-y-1">
                                <div class="flex flex-wrap items-center gap-2">
                                    <span class="font-extrabold text-white text-lg">&#8369; ${escapeHtml(priceFmt.format(offer.amount))}</span>
                                    <span class="px-2.5 py-0.5 rounded-full text-[11px] font-bold ${offerBadgeClass(offer.status)}">${escapeHtml(offer.status)}</span>
                                    <span class="text-xs text-slate-400">&bull; ${escapeHtml(offer.buyer)} &bull; ${escapeHtml(offer.time)}</span>
                                </div>
                                ${offer.note ? `<p class="text-xs text-slate-300 leading-relaxed">"${escapeHtml(offer.note)}"</p>` : ''}
                            </div>
                            <div class="flex-shrink-0">${actionsHtml}</div>
                        </div>
                    `;
                }).join(''));
            }

            function openOfferModal() {
                if (activeProduct) {
                    $('#offer-item-title').text(activeProduct.title);
                    $('#offer-asking-price').text('₱ ' + priceFmt.format(activeProduct.price));
                    const suggested = Math.max(1, Math.round(Number(activeProduct.price) * 0.9));
                    $('#offer-amount-input').attr('placeholder', 'e.g. ' + suggested);
                }
                $('#make-offer-modal').removeClass('hidden').addClass('flex');
                setTimeout(() => $('#offer-amount-input').trigger('focus'), 50);
            }

            function closeOfferModal() {
                $('#make-offer-modal').addClass('hidden').removeClass('flex');
            }

            $(document).on('rigmarket:productLoaded', function (_e, product) {
                activeProduct = product;
                const basePrice = Number(product.price) || 10000;
                offers[0].amount = Math.max(1, Math.round(basePrice * 0.92));
                offers[1].amount = Math.max(1, Math.round(basePrice * 0.95));
                offers[2].amount = Math.max(1, Math.round(basePrice * 0.80));
                offers[3].amount = Math.max(1, Math.round(basePrice * 0.90));
                renderOffers();
            });

            $(function () {
                $('#make-offer-btn').on('click', openOfferModal);
                $('#close-offer-modal, #cancel-offer-btn').on('click', closeOfferModal);
                $('#make-offer-modal').on('click', function (e) {
                    if (e.target === this) closeOfferModal();
                });
                $(document).on('keydown', function (e) {
                    if (e.key === 'Escape') closeOfferModal();
                });

                $('.offers-tab-btn').on('click', function () {
                    activeTab = $(this).data('offers-tab');
                    $('.offers-tab-btn').removeClass('bg-brand text-white').addClass('text-slate-300 hover:text-white');
                    $(this).addClass('bg-brand text-white').removeClass('text-slate-300 hover:text-white');
                    renderOffers();
                });

                $('#make-offer-form').on('submit', function (e) {
                    e.preventDefault();
                    const amount = Number($('#offer-amount-input').val());
                    const note = ($('#offer-note-input').val() || '').trim();
                    if (!amount || amount <= 0) return;

                    offers.unshift({
                        id: Date.now(),
                        direction: 'sent',
                        buyer: 'You',
                        amount,
                        note,
                        status: 'Pending',
                        time: 'Just now'
                    });
                    this.reset();
                    closeOfferModal();

                    // Switch to My Offers tab so the user immediately sees their sent offer
                    activeTab = 'sent';
                    $('.offers-tab-btn').removeClass('bg-brand text-white').addClass('text-slate-300 hover:text-white');
                    $('.offers-tab-btn[data-offers-tab="sent"]').addClass('bg-brand text-white').removeClass('text-slate-300 hover:text-white');
                    renderOffers();
                    showOfferFeedback(`Your offer of ₱ ${priceFmt.format(amount)} has been sent! (UI preview)`);
                });

                $('#offers-list').on('click', '.offer-action-btn', function () {
                    const id = Number($(this).data('id'));
                    const action = $(this).data('action');
                    const offer = offers.find(o => o.id === id);
                    if (!offer) return;
                    offer.status = action;
                    renderOffers();
                    showOfferFeedback(`Offer from ${offer.buyer} marked as ${action}.`);
                });

                $('#offers-list').on('click', '.offer-withdraw-btn', function () {
                    const id = Number($(this).data('id'));
                    offers = offers.filter(o => o.id !== id);
                    renderOffers();
                    showOfferFeedback('Your offer has been withdrawn.');
                });
            });
        })();
    </script>
</body>
</html>
