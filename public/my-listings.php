<?php
require_once dirname(__DIR__) . '/app/layout.php';
$pageTitle = 'My Listings';
$activePage = 'my-listings.php';
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <?php page_head($pageTitle); ?>
</head>
<body data-page="my-listings" class="bg-slate-900 text-slate-100 font-sans flex flex-col min-h-screen">

    <!-- navbar -->
    <?php site_navigation($activePage); ?>

    <main class="container mx-auto px-4 py-8 max-w-6xl flex-grow">
        <!-- Page Header -->
        <div class="flex flex-col sm:flex-row sm:items-center sm:justify-between gap-4 mb-6">
            <div>
                <h1 class="text-2xl md:text-3xl font-bold text-white flex items-center gap-2.5">
                    <i class="fas fa-boxes-stacked text-brand"></i>
                    <span>My Listings</span>
                </h1>
                <p class="text-sm text-slate-400 mt-1">Manage your posted PC parts, update item availability, or edit listing details.</p>
            </div>
            <div class="flex items-center gap-3">
                <button type="button" id="toggle-empty-preview" class="text-xs font-medium text-slate-400 hover:text-white border border-slate-700 hover:border-slate-500 px-3 py-2.5 rounded-lg transition" title="Preview the empty state layout">
                    <i class="fas fa-eye mr-1.5"></i><span>Preview Empty</span>
                </button>
                <a href="listing.php" class="bg-brand hover:bg-brandDark text-white font-semibold px-5 py-2.5 rounded-lg transition shadow-md inline-flex items-center gap-2">
                    <i class="fas fa-plus-circle"></i>
                    <span>Post a Listing</span>
                </a>
            </div>
        </div>

        <!-- Quick Stats Strip -->
        <div class="grid grid-cols-2 md:grid-cols-4 gap-3 mb-6">
            <div class="bg-slate-800 border border-slate-700 rounded-lg p-4">
                <p class="text-xs uppercase tracking-wider text-slate-400 font-semibold">Total Posted</p>
                <p id="stat-total" class="text-2xl font-bold text-white mt-1">0</p>
            </div>
            <div class="bg-slate-800 border border-slate-700 rounded-lg p-4">
                <p class="text-xs uppercase tracking-wider text-emerald-400 font-semibold">Available</p>
                <p id="stat-available" class="text-2xl font-bold text-white mt-1">0</p>
            </div>
            <div class="bg-slate-800 border border-slate-700 rounded-lg p-4">
                <p class="text-xs uppercase tracking-wider text-amber-400 font-semibold">Reserved</p>
                <p id="stat-reserved" class="text-2xl font-bold text-white mt-1">0</p>
            </div>
            <div class="bg-slate-800 border border-slate-700 rounded-lg p-4">
                <p class="text-xs uppercase tracking-wider text-red-400 font-semibold">Sold</p>
                <p id="stat-sold" class="text-2xl font-bold text-white mt-1">0</p>
            </div>
        </div>

        <!-- Status Filter Tabs & Search -->
        <div class="flex flex-col sm:flex-row sm:items-center justify-between gap-3 mb-6 pb-4 border-b border-slate-800">
            <div class="flex flex-wrap gap-2" id="my-listings-filter-tabs" role="tablist">
                <button type="button" data-status-filter="All" class="my-status-tab px-4 py-2 rounded-lg text-sm font-semibold bg-brand text-white transition">All</button>
                <button type="button" data-status-filter="Available" class="my-status-tab px-4 py-2 rounded-lg text-sm font-semibold bg-slate-800 text-slate-300 border border-slate-700 hover:border-emerald-500/50 hover:text-emerald-300 transition">Available</button>
                <button type="button" data-status-filter="Reserved" class="my-status-tab px-4 py-2 rounded-lg text-sm font-semibold bg-slate-800 text-slate-300 border border-slate-700 hover:border-amber-500/50 hover:text-amber-300 transition">Reserved</button>
                <button type="button" data-status-filter="Sold" class="my-status-tab px-4 py-2 rounded-lg text-sm font-semibold bg-slate-800 text-slate-300 border border-slate-700 hover:border-red-500/50 hover:text-red-300 transition">Sold</button>
            </div>
            <div class="relative w-full sm:w-64">
                <i class="fas fa-search text-slate-400 text-sm absolute left-3 top-1/2 -translate-y-1/2"></i>
                <input type="text" id="my-listings-search" placeholder="Search your listings..." class="w-full bg-slate-800 border border-slate-700 rounded-lg pl-9 pr-3 py-2 text-sm text-white placeholder-slate-400 focus:outline-none focus:border-brand">
            </div>
        </div>

        <!-- Inline Toast Banner -->
        <div id="my-listings-toast" class="hidden mb-5 px-4 py-3 rounded-lg border text-sm font-medium flex items-center justify-between">
            <div class="flex items-center gap-2.5">
                <i id="my-listings-toast-icon" class="fas fa-check-circle"></i>
                <span id="my-listings-toast-text"></span>
            </div>
            <button type="button" id="my-listings-toast-close" class="text-slate-400 hover:text-white transition" aria-label="Dismiss notification">
                <i class="fas fa-times"></i>
            </button>
        </div>

        <!-- Listings Grid -->
        <div id="my-listings-grid" class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-3 gap-6"></div>

        <!-- Empty State (no listings yet) -->
        <div id="my-listings-empty" class="hidden bg-slate-800/70 border border-dashed border-slate-700 rounded-xl p-10 md:p-14 text-center max-w-xl mx-auto my-8">
            <div class="w-16 h-16 bg-slate-900 border border-slate-700 rounded-full flex items-center justify-center mx-auto mb-5 text-brand text-2xl">
                <i class="fas fa-microchip"></i>
            </div>
            <h2 class="text-xl font-bold text-white mb-2">You haven't posted any listings yet</h2>
            <p class="text-sm text-slate-400 mb-6 leading-relaxed">
                Got spare GPUs, CPUs, RAM, or peripherals sitting on your desk? List them on RigMarket PH and connect with local Filipino builders.
            </p>
            <a href="listing.php" class="inline-flex items-center gap-2 bg-brand hover:bg-brandDark text-white font-semibold px-6 py-3 rounded-lg transition shadow-md">
                <i class="fas fa-plus-circle"></i>
                <span>Post a Listing</span>
            </a>
        </div>

        <!-- Filtered Empty State (listings exist, but none match current filter/search) -->
        <div id="my-listings-no-match" class="hidden text-center py-14 text-slate-400">
            <i class="fas fa-filter text-3xl text-slate-600 mb-3 block"></i>
            <p class="text-base font-semibold text-slate-300">No listings match this filter</p>
            <p class="text-sm text-slate-500 mt-1">Try switching status tabs or clearing your search query.</p>
        </div>
    </main>

    <!-- Delete Confirmation Modal -->
    <div id="delete-modal" class="fixed inset-0 z-50 hidden items-center justify-center bg-slate-950/80 backdrop-blur-sm p-4" role="dialog" aria-modal="true" aria-labelledby="delete-modal-title">
        <div class="bg-slate-800 border border-slate-700 rounded-xl max-w-md w-full p-6 shadow-2xl">
            <div class="flex items-start gap-4">
                <div class="w-11 h-11 rounded-full bg-red-500/15 border border-red-500/30 text-red-400 flex items-center justify-center flex-shrink-0">
                    <i class="fas fa-trash-alt text-lg"></i>
                </div>
                <div class="flex-grow">
                    <h2 id="delete-modal-title" class="text-lg font-bold text-white">Delete Listing?</h2>
                    <p class="text-sm text-slate-300 mt-1.5 leading-relaxed">
                        Are you sure you want to delete <span id="delete-modal-item-name" class="font-semibold text-white">this listing</span>? This action cannot be undone.
                    </p>
                </div>
            </div>
            <div class="mt-6 flex flex-col-reverse sm:flex-row sm:justify-end gap-2.5">
                <button type="button" id="cancel-delete-btn" class="px-4 py-2.5 rounded-lg bg-slate-700 hover:bg-slate-600 text-slate-200 font-semibold text-sm transition">
                    Cancel
                </button>
                <button type="button" id="confirm-delete-btn" class="px-4 py-2.5 rounded-lg bg-red-600 hover:bg-red-700 text-white font-semibold text-sm transition shadow-md inline-flex items-center justify-center gap-2">
                    <i class="fas fa-trash-alt text-xs"></i>
                    <span>Delete Listing</span>
                </button>
            </div>
        </div>
    </div>

    <!-- footer -->
    <?php site_footer(); ?>

    <!-- scripts -->
    <?php site_scripts(); ?>
    <script>
        (function () {
            'use strict';

            // Sample seller listings for UI preview — replace with live API fetch (e.g. api.php?action=my_listings)
            let listings = [
                {
                    id: 101,
                    title: 'ASUS Dual RTX 3060 Ti OC 8GB GDDR6',
                    category: 'Graphics Cards (GPU)',
                    price: 15500,
                    condition: 'Like New',
                    location: 'Quezon City',
                    status: 'Available',
                    datePosted: 'Nov 28, 2026',
                    offersCount: 2,
                    image: 'https://images.unsplash.com/photo-1591488320449-011701bb6704?auto=format&fit=crop&w=640&q=80'
                },
                {
                    id: 102,
                    title: 'AMD Ryzen 7 5700X3D (Tray + Cooler)',
                    category: 'Processors',
                    price: 11200,
                    condition: 'Slightly Used',
                    location: 'Makati City',
                    status: 'Reserved',
                    datePosted: 'Nov 25, 2026',
                    offersCount: 1,
                    image: 'https://images.unsplash.com/photo-1555617981-dac3880eac6e?auto=format&fit=crop&w=640&q=80'
                },
                {
                    id: 103,
                    title: 'Keychron Q1 Pro Wireless Mechanical Keyboard',
                    category: 'Peripherals',
                    price: 7800,
                    condition: 'Brand New',
                    location: 'Biñan, Laguna',
                    status: 'Available',
                    datePosted: 'Nov 22, 2026',
                    offersCount: 0,
                    image: 'https://images.unsplash.com/photo-1587829741301-dc798b83add3?auto=format&fit=crop&w=640&q=80'
                },
                {
                    id: 104,
                    title: 'LG UltraGear 27GP850 27" 1440p 165Hz Nano IPS',
                    category: 'Monitors',
                    price: 13000,
                    condition: 'Slightly Used',
                    location: 'Pasig City',
                    status: 'Sold',
                    datePosted: 'Nov 14, 2026',
                    offersCount: 3,
                    image: 'https://images.unsplash.com/photo-1527443224154-c4a3942d3acf?auto=format&fit=crop&w=640&q=80'
                }
            ];

            let activeStatusFilter = 'All';
            let searchTerm = '';
            let previewEmptyMode = false;
            let pendingDeleteId = null;

            const priceFmt = new Intl.NumberFormat('en-PH', { maximumFractionDigits: 2 });

            function escapeHtml(str) {
                return String(str ?? '').replace(/[&<>"']/g, c => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c]));
            }

            function statusBadgeClasses(status) {
                if (status === 'Available') return 'bg-emerald-500/20 text-emerald-300 border border-emerald-500/40';
                if (status === 'Reserved') return 'bg-amber-500/20 text-amber-300 border border-amber-500/40';
                return 'bg-red-500/20 text-red-300 border border-red-500/40';
            }

            function statusDotClasses(status) {
                if (status === 'Available') return 'bg-emerald-400';
                if (status === 'Reserved') return 'bg-amber-400';
                return 'bg-red-400';
            }

            function showToast(message, tone = 'success') {
                const $toast = $('#my-listings-toast');
                const styles = tone === 'danger'
                    ? 'bg-red-900/40 border-red-500/50 text-red-200'
                    : 'bg-emerald-900/40 border-emerald-500/50 text-emerald-200';
                $toast
                    .removeClass('hidden bg-red-900/40 border-red-500/50 text-red-200 bg-emerald-900/40 border-emerald-500/50 text-emerald-200')
                    .addClass(styles);
                $('#my-listings-toast-icon').attr('class', tone === 'danger' ? 'fas fa-trash-alt text-red-400' : 'fas fa-check-circle text-emerald-400');
                $('#my-listings-toast-text').text(message);
            }

            function updateStats(source) {
                $('#stat-total').text(source.length);
                $('#stat-available').text(source.filter(i => i.status === 'Available').length);
                $('#stat-reserved').text(source.filter(i => i.status === 'Reserved').length);
                $('#stat-sold').text(source.filter(i => i.status === 'Sold').length);
            }

            function renderListings() {
                const source = previewEmptyMode ? [] : listings;
                updateStats(source);

                const $grid = $('#my-listings-grid');
                const $empty = $('#my-listings-empty');
                const $noMatch = $('#my-listings-no-match');

                if (source.length === 0) {
                    $grid.empty().addClass('hidden');
                    $noMatch.addClass('hidden');
                    $empty.removeClass('hidden');
                    return;
                }

                $empty.addClass('hidden');
                const filtered = source.filter(item => {
                    const matchesStatus = activeStatusFilter === 'All' || item.status === activeStatusFilter;
                    const matchesText = !searchTerm
                        || item.title.toLowerCase().includes(searchTerm)
                        || item.location.toLowerCase().includes(searchTerm)
                        || item.category.toLowerCase().includes(searchTerm);
                    return matchesStatus && matchesText;
                });

                if (filtered.length === 0) {
                    $grid.empty().addClass('hidden');
                    $noMatch.removeClass('hidden');
                    return;
                }

                $noMatch.addClass('hidden');
                $grid.removeClass('hidden').html(filtered.map(item => `
                    <article class="bg-slate-800 border border-slate-700 rounded-xl overflow-hidden flex flex-col shadow-sm hover:border-slate-600 transition" data-listing-id="${item.id}">
                        <div class="relative h-48 bg-slate-900 overflow-hidden">
                            <img src="${escapeHtml(item.image)}" alt="${escapeHtml(item.title)}" class="w-full h-full object-cover ${item.status === 'Sold' ? 'opacity-60' : ''}" loading="lazy">
                            <span class="absolute top-3 left-3 inline-flex items-center gap-1.5 px-2.5 py-1 rounded-full text-xs font-bold backdrop-blur-md ${statusBadgeClasses(item.status)}">
                                <span class="w-1.5 h-1.5 rounded-full ${statusDotClasses(item.status)}"></span>
                                ${escapeHtml(item.status)}
                            </span>
                            <span class="absolute top-3 right-3 bg-slate-900/85 text-slate-200 text-xs px-2 py-1 rounded font-medium">${escapeHtml(item.category)}</span>
                        </div>

                        <div class="p-4 flex-grow flex flex-col">
                            <a href="details.php?id=${item.id}" class="font-bold text-white text-base leading-snug hover:text-brand transition line-clamp-2 mb-1" title="${escapeHtml(item.title)}">${escapeHtml(item.title)}</a>
                            <p class="text-xl font-extrabold text-white mb-2">&#8369; ${escapeHtml(priceFmt.format(item.price))}</p>

                            <div class="flex items-center justify-between text-xs text-slate-400 mb-4">
                                <span><i class="fas fa-map-marker-alt text-red-500 mr-1"></i>${escapeHtml(item.location)}</span>
                                <span>Posted ${escapeHtml(item.datePosted)}</span>
                            </div>

                            <!-- Quick Status Switcher -->
                            <div class="mt-auto pt-3 border-t border-slate-700 space-y-3">
                                <div class="flex items-center justify-between gap-2">
                                    <label for="status-select-${item.id}" class="text-xs font-semibold text-slate-400 uppercase tracking-wide">Status</label>
                                    <select id="status-select-${item.id}" class="listing-status-select bg-slate-900 border border-slate-600 text-white text-xs font-semibold rounded-md px-2.5 py-1.5 focus:outline-none focus:border-brand cursor-pointer" data-id="${item.id}">
                                        <option value="Available" ${item.status === 'Available' ? 'selected' : ''}>Available</option>
                                        <option value="Reserved" ${item.status === 'Reserved' ? 'selected' : ''}>Reserved</option>
                                        <option value="Sold" ${item.status === 'Sold' ? 'selected' : ''}>Sold</option>
                                    </select>
                                </div>

                                <div class="grid grid-cols-2 gap-2">
                                    <a href="edit-listing.php?id=${item.id}" class="inline-flex items-center justify-center gap-1.5 px-3 py-2 rounded-lg bg-slate-700 hover:bg-slate-600 text-white text-sm font-semibold transition">
                                        <i class="fas fa-pen-to-square text-xs"></i>
                                        <span>Edit</span>
                                    </a>
                                    <button type="button" class="delete-listing-btn inline-flex items-center justify-center gap-1.5 px-3 py-2 rounded-lg bg-red-600/15 hover:bg-red-600 text-red-300 hover:text-white border border-red-500/30 text-sm font-semibold transition" data-id="${item.id}">
                                        <i class="fas fa-trash-alt text-xs"></i>
                                        <span>Delete</span>
                                    </button>
                                </div>
                            </div>
                        </div>
                    </article>
                `).join(''));
            }

            function openDeleteModal(id) {
                const item = listings.find(l => l.id === id);
                if (!item) return;
                pendingDeleteId = id;
                $('#delete-modal-item-name').text(`"${item.title}"`);
                $('#delete-modal').removeClass('hidden').addClass('flex');
            }

            function closeDeleteModal() {
                pendingDeleteId = null;
                $('#delete-modal').addClass('hidden').removeClass('flex');
            }

            $(function () {
                renderListings();

                // Filter tabs
                $('.my-status-tab').on('click', function () {
                    activeStatusFilter = $(this).data('status-filter');
                    $('.my-status-tab')
                        .removeClass('bg-brand text-white')
                        .addClass('bg-slate-800 text-slate-300 border border-slate-700');
                    $(this)
                        .removeClass('bg-slate-800 text-slate-300 border border-slate-700')
                        .addClass('bg-brand text-white');
                    renderListings();
                });

                // Search input
                $('#my-listings-search').on('input', function () {
                    searchTerm = ($(this).val() || '').trim().toLowerCase();
                    renderListings();
                });

                // Status dropdown change
                $('#my-listings-grid').on('change', '.listing-status-select', function () {
                    const id = Number($(this).data('id'));
                    const newStatus = $(this).val();
                    const item = listings.find(l => l.id === id);
                    if (!item) return;
                    item.status = newStatus;
                    renderListings();
                    showToast(`Updated "${item.title}" status to ${newStatus}.`);
                });

                // Delete button opens confirmation modal
                $('#my-listings-grid').on('click', '.delete-listing-btn', function () {
                    openDeleteModal(Number($(this).data('id')));
                });

                $('#cancel-delete-btn').on('click', closeDeleteModal);
                $('#delete-modal').on('click', function (e) {
                    if (e.target === this) closeDeleteModal();
                });
                $(document).on('keydown', function (e) {
                    if (e.key === 'Escape' && pendingDeleteId !== null) closeDeleteModal();
                });

                $('#confirm-delete-btn').on('click', function () {
                    if (pendingDeleteId === null) return;
                    const item = listings.find(l => l.id === pendingDeleteId);
                    listings = listings.filter(l => l.id !== pendingDeleteId);
                    closeDeleteModal();
                    renderListings();
                    if (item) showToast(`Deleted "${item.title}" from your listings.`, 'danger');
                });

                $('#my-listings-toast-close').on('click', function () {
                    $('#my-listings-toast').addClass('hidden');
                });

                // Toggle empty state preview
                $('#toggle-empty-preview').on('click', function () {
                    previewEmptyMode = !previewEmptyMode;
                    $(this).find('span').text(previewEmptyMode ? 'Show Sample Items' : 'Preview Empty');
                    renderListings();
                });
            });
        })();
    </script>
</body>
</html>
