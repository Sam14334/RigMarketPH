<?php
require_once dirname(__DIR__) . '/app/layout.php';
$pageTitle = 'Admin Dashboard';
$activePage = 'admin.php';
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <?php page_head($pageTitle); ?>
</head>
<body data-page="admin" class="bg-slate-900 text-slate-100 font-sans flex flex-col min-h-screen">

    <!-- navbar -->
    <?php site_navigation($activePage); ?>

    <main class="container mx-auto px-4 py-8 max-w-6xl flex-grow">
        <!-- Header -->
        <div class="flex flex-col sm:flex-row sm:items-center sm:justify-between gap-3 mb-6">
            <div>
                <div class="inline-flex items-center gap-2 text-xs font-bold uppercase tracking-wider text-brand bg-brand/10 border border-brand/30 px-2.5 py-1 rounded-full mb-2">
                    <i class="fas fa-shield-halved"></i>
                    <span>Admin Access Only</span>
                </div>
                <h1 class="text-2xl md:text-3xl font-bold text-white">Admin Dashboard</h1>
                <p class="text-sm text-slate-400 mt-1">Monitor marketplace activity, moderate users and listings, and resolve support tickets.</p>
            </div>
            <div class="text-xs text-slate-400 bg-slate-800 border border-slate-700 rounded-lg px-3.5 py-2 self-start sm:self-center">
                <i class="fas fa-circle text-emerald-400 text-[8px] mr-1.5"></i>System Status: <span class="text-slate-200 font-semibold">Operational</span>
            </div>
        </div>

        <!-- Top Summary Cards -->
        <section class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-4 gap-4 mb-8" aria-label="Marketplace Summary">
            <div class="bg-slate-800 border border-slate-700 rounded-xl p-5 flex items-center justify-between shadow-sm">
                <div>
                    <p class="text-xs font-semibold uppercase tracking-wider text-slate-400">Total Users</p>
                    <p id="admin-stat-users" class="text-3xl font-extrabold text-white mt-1">0</p>
                </div>
                <div class="w-12 h-12 rounded-lg bg-sky-500/15 border border-sky-500/30 text-sky-400 flex items-center justify-center text-xl">
                    <i class="fas fa-users"></i>
                </div>
            </div>

            <div class="bg-slate-800 border border-slate-700 rounded-xl p-5 flex items-center justify-between shadow-sm">
                <div>
                    <p class="text-xs font-semibold uppercase tracking-wider text-slate-400">Active Listings</p>
                    <p id="admin-stat-active" class="text-3xl font-extrabold text-white mt-1">0</p>
                </div>
                <div class="w-12 h-12 rounded-lg bg-emerald-500/15 border border-emerald-500/30 text-emerald-400 flex items-center justify-center text-xl">
                    <i class="fas fa-tags"></i>
                </div>
            </div>

            <div class="bg-slate-800 border border-slate-700 rounded-xl p-5 flex items-center justify-between shadow-sm">
                <div>
                    <p class="text-xs font-semibold uppercase tracking-wider text-slate-400">Sold Items</p>
                    <p id="admin-stat-sold" class="text-3xl font-extrabold text-white mt-1">0</p>
                </div>
                <div class="w-12 h-12 rounded-lg bg-brand/15 border border-brand/30 text-brand flex items-center justify-center text-xl">
                    <i class="fas fa-check-double"></i>
                </div>
            </div>

            <div class="bg-slate-800 border border-slate-700 rounded-xl p-5 flex items-center justify-between shadow-sm">
                <div>
                    <p class="text-xs font-semibold uppercase tracking-wider text-slate-400">Open Support Tickets</p>
                    <p id="admin-stat-tickets" class="text-3xl font-extrabold text-white mt-1">0</p>
                </div>
                <div class="w-12 h-12 rounded-lg bg-amber-500/15 border border-amber-500/30 text-amber-400 flex items-center justify-center text-xl">
                    <i class="fas fa-headset"></i>
                </div>
            </div>
        </section>

        <!-- Action Feedback Toast -->
        <div id="admin-toast" class="hidden mb-5 px-4 py-3 rounded-lg border text-sm font-medium flex items-center justify-between">
            <div class="flex items-center gap-2.5">
                <i id="admin-toast-icon" class="fas fa-check-circle"></i>
                <span id="admin-toast-text"></span>
            </div>
            <button type="button" id="admin-toast-close" class="text-slate-400 hover:text-white transition" aria-label="Dismiss notification">
                <i class="fas fa-times"></i>
            </button>
        </div>

        <!-- Tabs Navigation -->
        <div class="bg-slate-800 border border-slate-700 rounded-xl overflow-hidden shadow-md">
            <div class="flex flex-wrap border-b border-slate-700 bg-slate-900/60 px-2 pt-2 gap-1" role="tablist">
                <button type="button" data-admin-tab="users" class="admin-tab-btn px-5 py-3 text-sm font-bold rounded-t-lg border-b-2 border-brand text-white bg-slate-800 transition inline-flex items-center gap-2">
                    <i class="fas fa-user-shield text-brand"></i>
                    <span>Users</span>
                    <span id="badge-users-count" class="text-xs bg-slate-700 text-slate-200 px-2 py-0.5 rounded-full">0</span>
                </button>
                <button type="button" data-admin-tab="listings" class="admin-tab-btn px-5 py-3 text-sm font-bold rounded-t-lg border-b-2 border-transparent text-slate-400 hover:text-white transition inline-flex items-center gap-2">
                    <i class="fas fa-microchip"></i>
                    <span>Listings</span>
                    <span id="badge-listings-count" class="text-xs bg-slate-700 text-slate-200 px-2 py-0.5 rounded-full">0</span>
                </button>
                <button type="button" data-admin-tab="tickets" class="admin-tab-btn px-5 py-3 text-sm font-bold rounded-t-lg border-b-2 border-transparent text-slate-400 hover:text-white transition inline-flex items-center gap-2">
                    <i class="fas fa-life-ring"></i>
                    <span>Support Tickets</span>
                    <span id="badge-tickets-count" class="text-xs bg-slate-700 text-slate-200 px-2 py-0.5 rounded-full">0</span>
                </button>
            </div>

            <!-- USERS TAB PANEL -->
            <div id="panel-users" class="admin-tab-panel p-5">
                <div class="flex flex-col sm:flex-row sm:items-center justify-between gap-3 mb-4">
                    <h2 class="text-lg font-bold text-white">Registered Users</h2>
                    <div class="relative w-full sm:w-64">
                        <i class="fas fa-search text-slate-400 text-xs absolute left-3 top-1/2 -translate-y-1/2"></i>
                        <input type="text" id="admin-users-search" placeholder="Search name or email..." class="w-full bg-slate-900 border border-slate-700 rounded-lg pl-8 pr-3 py-2 text-sm text-white placeholder-slate-400 focus:outline-none focus:border-brand">
                    </div>
                </div>
                <div class="overflow-x-auto rounded-lg border border-slate-700">
                    <table class="w-full text-left border-collapse min-w-[640px]">
                        <thead class="bg-slate-900 text-xs uppercase tracking-wider text-slate-400">
                            <tr>
                                <th class="py-3 px-4">User</th>
                                <th class="py-3 px-4">Email</th>
                                <th class="py-3 px-4">Role</th>
                                <th class="py-3 px-4">Status</th>
                                <th class="py-3 px-4 text-right">Action</th>
                            </tr>
                        </thead>
                        <tbody id="admin-users-tbody" class="divide-y divide-slate-700 text-sm"></tbody>
                    </table>
                </div>
            </div>

            <!-- LISTINGS TAB PANEL -->
            <div id="panel-listings" class="admin-tab-panel p-5 hidden">
                <div class="flex flex-col sm:flex-row sm:items-center justify-between gap-3 mb-4">
                    <h2 class="text-lg font-bold text-white">Marketplace Listings</h2>
                    <div class="relative w-full sm:w-64">
                        <i class="fas fa-search text-slate-400 text-xs absolute left-3 top-1/2 -translate-y-1/2"></i>
                        <input type="text" id="admin-listings-search" placeholder="Search title or seller..." class="w-full bg-slate-900 border border-slate-700 rounded-lg pl-8 pr-3 py-2 text-sm text-white placeholder-slate-400 focus:outline-none focus:border-brand">
                    </div>
                </div>
                <div class="overflow-x-auto rounded-lg border border-slate-700">
                    <table class="w-full text-left border-collapse min-w-[700px]">
                        <thead class="bg-slate-900 text-xs uppercase tracking-wider text-slate-400">
                            <tr>
                                <th class="py-3 px-4">Listing</th>
                                <th class="py-3 px-4">Seller</th>
                                <th class="py-3 px-4">Price</th>
                                <th class="py-3 px-4">Status</th>
                                <th class="py-3 px-4 text-right">Moderation</th>
                            </tr>
                        </thead>
                        <tbody id="admin-listings-tbody" class="divide-y divide-slate-700 text-sm"></tbody>
                    </table>
                </div>
            </div>

            <!-- SUPPORT TICKETS TAB PANEL -->
            <div id="panel-tickets" class="admin-tab-panel p-5 hidden">
                <div class="flex flex-col sm:flex-row sm:items-center justify-between gap-3 mb-4">
                    <h2 class="text-lg font-bold text-white">Support Tickets (Contact Us)</h2>
                    <select id="admin-tickets-filter" class="bg-slate-900 border border-slate-700 rounded-lg px-3 py-2 text-sm text-white focus:outline-none focus:border-brand w-full sm:w-48">
                        <option value="All">All Statuses</option>
                        <option value="Open">Open</option>
                        <option value="In Progress">In Progress</option>
                        <option value="Resolved">Resolved</option>
                    </select>
                </div>
                <div id="admin-tickets-list" class="space-y-3"></div>
            </div>
        </div>
    </main>

    <!-- Remove Listing Confirmation Modal -->
    <div id="admin-remove-modal" class="fixed inset-0 z-50 hidden items-center justify-center bg-slate-950/80 backdrop-blur-sm p-4" role="dialog" aria-modal="true" aria-labelledby="admin-remove-title">
        <div class="bg-slate-800 border border-slate-700 rounded-xl max-w-md w-full p-6 shadow-2xl">
            <h2 id="admin-remove-title" class="text-lg font-bold text-white flex items-center gap-2">
                <i class="fas fa-triangle-exclamation text-red-400"></i>
                <span>Remove Listing?</span>
            </h2>
            <p class="text-sm text-slate-300 mt-2 leading-relaxed">
                Are you sure you want to remove <span id="admin-remove-item-name" class="font-semibold text-white">this listing</span> for moderation?
            </p>
            <div class="mt-6 flex flex-col-reverse sm:flex-row sm:justify-end gap-2.5">
                <button type="button" id="admin-cancel-remove" class="px-4 py-2 rounded-lg bg-slate-700 hover:bg-slate-600 text-slate-200 font-semibold text-sm transition">Cancel</button>
                <button type="button" id="admin-confirm-remove" class="px-4 py-2 rounded-lg bg-red-600 hover:bg-red-700 text-white font-semibold text-sm transition">Remove Listing</button>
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

            const priceFmt = new Intl.NumberFormat('en-PH', { maximumFractionDigits: 2 });

            // Sample admin datasets — replace with backend admin API endpoints later
            let users = [
                { id: 1, name: 'Samia Cruz', email: 'samia@rigmarket.ph', role: 'Admin', status: 'Active' },
                { id: 2, name: 'Nayan Reyes', email: 'nayan@rigmarket.ph', role: 'Admin', status: 'Active' },
                { id: 3, name: 'Earl Mendoza', email: 'earl.mendoza@gmail.com', role: 'User', status: 'Active' },
                { id: 4, name: 'Carlo Bautista', email: 'carlo.builds@gmail.com', role: 'User', status: 'Active' },
                { id: 5, name: 'Kev_GPUDeals', email: 'kevdeals99@outlook.com', role: 'User', status: 'Banned' }
            ];

            let listings = [
                { id: 101, title: 'ASUS Dual RTX 3060 Ti OC 8GB GDDR6', seller: 'Earl Mendoza', price: 15500, status: 'Available', image: 'https://images.unsplash.com/photo-1591488320449-011701bb6704?auto=format&fit=crop&w=200&q=80' },
                { id: 102, title: 'AMD Ryzen 7 5700X3D (Tray + Cooler)', seller: 'Earl Mendoza', price: 11200, status: 'Reserved', image: 'https://images.unsplash.com/photo-1555617981-dac3880eac6e?auto=format&fit=crop&w=200&q=80' },
                { id: 103, title: 'Wooting 60HE Mechanical Keyboard', seller: 'Carlo Bautista', price: 10500, status: 'Available', image: 'https://images.unsplash.com/photo-1587829741301-dc798b83add3?auto=format&fit=crop&w=200&q=80' },
                { id: 104, title: 'Nvidia RTX 2060 Super 8GB', seller: 'Carlo Bautista', price: 9500, status: 'Sold', image: 'https://images.unsplash.com/photo-1587202372775-e229f172b9d7?auto=format&fit=crop&w=200&q=80' },
                { id: 105, title: 'LG UltraGear 27GP850 1440p 165Hz', seller: 'Kev_GPUDeals', price: 13000, status: 'Sold', image: 'https://images.unsplash.com/photo-1527443224154-c4a3942d3acf?auto=format&fit=crop&w=200&q=80' }
            ];

            let tickets = [
                { id: 401, name: 'Miguel Tan', email: 'miguel.tan@gmail.com', category: 'Report a Listing or Seller', issue: 'Misleading Price or Description', message: 'Listing #105 was posted as brand new but photos show opened seal and scratches.', status: 'Open', date: 'Nov 30, 2026' },
                { id: 402, name: 'Trisha Villanueva', email: 'trisha.v@yahoo.com', category: 'Account & Security', issue: 'Cannot Log In or Reset Password', message: 'Verification email took over 10 minutes to arrive; requesting assistance.', status: 'In Progress', date: 'Nov 29, 2026' },
                { id: 403, name: 'Jerome Dizon', email: 'jdizon@pup.edu.ph', category: 'General Inquiry / Feedback', issue: 'Feature Suggestion', message: 'Would love a filter specifically for AM4 vs AM5 motherboards!', status: 'Resolved', date: 'Nov 27, 2026' }
            ];

            let userSearch = '';
            let listingSearch = '';
            let ticketStatusFilter = 'All';
            let pendingRemoveId = null;

            function escapeHtml(str) {
                return String(str ?? '').replace(/[&<>"']/g, c => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c]));
            }

            function showToast(message, tone = 'success') {
                const $toast = $('#admin-toast');
                const cls = tone === 'danger'
                    ? 'bg-red-900/40 border-red-500/50 text-red-200'
                    : 'bg-emerald-900/40 border-emerald-500/50 text-emerald-200';
                $toast
                    .removeClass('hidden bg-red-900/40 border-red-500/50 text-red-200 bg-emerald-900/40 border-emerald-500/50 text-emerald-200')
                    .addClass(cls);
                $('#admin-toast-icon').attr('class', tone === 'danger' ? 'fas fa-ban text-red-400' : 'fas fa-check-circle text-emerald-400');
                $('#admin-toast-text').text(message);
            }

            function updateSummary() {
                const activeListings = listings.filter(l => l.status === 'Available' || l.status === 'Reserved').length;
                const soldItems = listings.filter(l => l.status === 'Sold').length;
                const openTickets = tickets.filter(t => t.status === 'Open').length;

                $('#admin-stat-users').text(users.length);
                $('#admin-stat-active').text(activeListings);
                $('#admin-stat-sold').text(soldItems);
                $('#admin-stat-tickets').text(openTickets);

                $('#badge-users-count').text(users.length);
                $('#badge-listings-count').text(listings.length);
                $('#badge-tickets-count').text(tickets.length);
            }

            function renderUsers() {
                const filtered = users.filter(u =>
                    !userSearch
                    || u.name.toLowerCase().includes(userSearch)
                    || u.email.toLowerCase().includes(userSearch)
                );

                const $tbody = $('#admin-users-tbody');
                if (filtered.length === 0) {
                    $tbody.html('<tr><td colspan="5" class="py-8 text-center text-slate-400">No users match your search.</td></tr>');
                    return;
                }

                $tbody.html(filtered.map(u => {
                    const roleBadge = u.role === 'Admin'
                        ? 'bg-brand/20 text-brand border border-brand/40'
                        : 'bg-slate-700 text-slate-200 border border-slate-600';
                    const statusBadge = u.status === 'Active'
                        ? 'bg-emerald-500/20 text-emerald-300 border border-emerald-500/40'
                        : 'bg-red-500/20 text-red-300 border border-red-500/40';
                    const isBanned = u.status === 'Banned';

                    return `
                        <tr class="hover:bg-slate-900/50 transition">
                            <td class="py-3.5 px-4 font-semibold text-white">${escapeHtml(u.name)}</td>
                            <td class="py-3.5 px-4 text-slate-300">${escapeHtml(u.email)}</td>
                            <td class="py-3.5 px-4">
                                <span class="px-2.5 py-0.5 rounded-full text-xs font-bold ${roleBadge}">${escapeHtml(u.role)}</span>
                            </td>
                            <td class="py-3.5 px-4">
                                <span class="px-2.5 py-0.5 rounded-full text-xs font-bold ${statusBadge}">${escapeHtml(u.status)}</span>
                            </td>
                            <td class="py-3.5 px-4 text-right">
                                ${u.role === 'Admin'
                                    ? '<span class="text-xs text-slate-500 italic">Protected</span>'
                                    : `<button type="button" class="toggle-ban-btn px-3 py-1.5 rounded-lg text-xs font-bold transition ${isBanned ? 'bg-emerald-600 hover:bg-emerald-700 text-white' : 'bg-red-600/20 hover:bg-red-600 text-red-300 hover:text-white border border-red-500/40'}" data-id="${u.id}">
                                           ${isBanned ? '<i class="fas fa-unlock mr-1"></i>Unban' : '<i class="fas fa-ban mr-1"></i>Ban'}
                                       </button>`
                                }
                            </td>
                        </tr>
                    `;
                }).join(''));
            }

            function renderListings() {
                const filtered = listings.filter(l =>
                    !listingSearch
                    || l.title.toLowerCase().includes(listingSearch)
                    || l.seller.toLowerCase().includes(listingSearch)
                );

                const $tbody = $('#admin-listings-tbody');
                if (filtered.length === 0) {
                    $tbody.html('<tr><td colspan="5" class="py-8 text-center text-slate-400">No listings match your search.</td></tr>');
                    return;
                }

                $tbody.html(filtered.map(l => {
                    let statusBadge = 'bg-emerald-500/20 text-emerald-300 border border-emerald-500/40';
                    if (l.status === 'Reserved') statusBadge = 'bg-amber-500/20 text-amber-300 border border-amber-500/40';
                    if (l.status === 'Sold') statusBadge = 'bg-red-500/20 text-red-300 border border-red-500/40';

                    return `
                        <tr class="hover:bg-slate-900/50 transition">
                            <td class="py-3 px-4">
                                <div class="flex items-center gap-3">
                                    <img src="${escapeHtml(l.image)}" alt="${escapeHtml(l.title)}" class="w-11 h-11 rounded-lg object-cover bg-slate-700 flex-shrink-0">
                                    <span class="font-semibold text-white line-clamp-1">${escapeHtml(l.title)}</span>
                                </div>
                            </td>
                            <td class="py-3 px-4 text-slate-300">${escapeHtml(l.seller)}</td>
                            <td class="py-3 px-4 font-bold text-white">&#8369; ${escapeHtml(priceFmt.format(l.price))}</td>
                            <td class="py-3 px-4">
                                <span class="px-2.5 py-0.5 rounded-full text-xs font-bold ${statusBadge}">${escapeHtml(l.status)}</span>
                            </td>
                            <td class="py-3 px-4 text-right">
                                <button type="button" class="remove-listing-btn px-3 py-1.5 rounded-lg text-xs font-bold bg-red-600/20 hover:bg-red-600 text-red-300 hover:text-white border border-red-500/40 transition" data-id="${l.id}">
                                    <i class="fas fa-trash-alt mr-1"></i>Remove
                                </button>
                            </td>
                        </tr>
                    `;
                }).join(''));
            }

            function renderTickets() {
                const filtered = tickets.filter(t => ticketStatusFilter === 'All' || t.status === ticketStatusFilter);
                const $list = $('#admin-tickets-list');

                if (filtered.length === 0) {
                    $list.html('<p class="text-sm text-slate-400 text-center py-8 bg-slate-900/50 rounded-lg border border-slate-700">No support tickets in this status.</p>');
                    return;
                }

                $list.html(filtered.map(t => {
                    let badge = 'bg-amber-500/20 text-amber-300 border border-amber-500/40';
                    if (t.status === 'In Progress') badge = 'bg-sky-500/20 text-sky-300 border border-sky-500/40';
                    if (t.status === 'Resolved') badge = 'bg-emerald-500/20 text-emerald-300 border border-emerald-500/40';

                    return `
                        <article class="bg-slate-900 border border-slate-700 rounded-xl p-4 flex flex-col md:flex-row md:items-start justify-between gap-4">
                            <div class="space-y-1.5 flex-grow">
                                <div class="flex flex-wrap items-center gap-2">
                                    <span class="text-xs font-bold text-slate-400">#${t.id}</span>
                                    <span class="px-2.5 py-0.5 rounded-full text-[11px] font-bold ${badge}">${escapeHtml(t.status)}</span>
                                    <span class="text-xs font-semibold text-brand">${escapeHtml(t.category)}</span>
                                    <span class="text-xs text-slate-400">&bull; ${escapeHtml(t.issue)}</span>
                                </div>
                                <p class="text-sm text-slate-200 leading-relaxed">${escapeHtml(t.message)}</p>
                                <p class="text-xs text-slate-400">
                                    From <span class="text-slate-200 font-medium">${escapeHtml(t.name)}</span> (${escapeHtml(t.email)}) &bull; ${escapeHtml(t.date)}
                                </p>
                            </div>
                            <div class="flex items-center gap-2 flex-shrink-0">
                                <label for="ticket-status-${t.id}" class="text-xs text-slate-400 font-semibold">Status:</label>
                                <select id="ticket-status-${t.id}" class="ticket-status-select bg-slate-800 border border-slate-600 text-white text-xs font-semibold rounded-lg px-3 py-2 focus:outline-none focus:border-brand cursor-pointer" data-id="${t.id}">
                                    <option value="Open" ${t.status === 'Open' ? 'selected' : ''}>Open</option>
                                    <option value="In Progress" ${t.status === 'In Progress' ? 'selected' : ''}>In Progress</option>
                                    <option value="Resolved" ${t.status === 'Resolved' ? 'selected' : ''}>Resolved</option>
                                </select>
                            </div>
                        </article>
                    `;
                }).join(''));
            }

            function renderAll() {
                updateSummary();
                renderUsers();
                renderListings();
                renderTickets();
            }

            function closeRemoveModal() {
                pendingRemoveId = null;
                $('#admin-remove-modal').addClass('hidden').removeClass('flex');
            }

            $(function () {
                renderAll();

                // Tab switching
                $('.admin-tab-btn').on('click', function () {
                    const tab = $(this).data('admin-tab');
                    $('.admin-tab-btn')
                        .removeClass('border-brand text-white bg-slate-800')
                        .addClass('border-transparent text-slate-400 hover:text-white');
                    $('.admin-tab-btn i').removeClass('text-brand');

                    $(this)
                        .addClass('border-brand text-white bg-slate-800')
                        .removeClass('border-transparent text-slate-400 hover:text-white');
                    $(this).find('i').addClass('text-brand');

                    $('.admin-tab-panel').addClass('hidden');
                    $('#panel-' + tab).removeClass('hidden');
                });

                // Search & Filters
                $('#admin-users-search').on('input', function () {
                    userSearch = ($(this).val() || '').trim().toLowerCase();
                    renderUsers();
                });

                $('#admin-listings-search').on('input', function () {
                    listingSearch = ($(this).val() || '').trim().toLowerCase();
                    renderListings();
                });

                $('#admin-tickets-filter').on('change', function () {
                    ticketStatusFilter = $(this).val();
                    renderTickets();
                });

                // Ban / Unban user
                $('#admin-users-tbody').on('click', '.toggle-ban-btn', function () {
                    const id = Number($(this).data('id'));
                    const user = users.find(u => u.id === id);
                    if (!user) return;
                    user.status = user.status === 'Banned' ? 'Active' : 'Banned';
                    renderAll();
                    showToast(`${user.name} is now ${user.status}.`, user.status === 'Banned' ? 'danger' : 'success');
                });

                // Remove listing modal
                $('#admin-listings-tbody').on('click', '.remove-listing-btn', function () {
                    const id = Number($(this).data('id'));
                    const listing = listings.find(l => l.id === id);
                    if (!listing) return;
                    pendingRemoveId = id;
                    $('#admin-remove-item-name').text(`"${listing.title}"`);
                    $('#admin-remove-modal').removeClass('hidden').addClass('flex');
                });

                $('#admin-cancel-remove').on('click', closeRemoveModal);
                $('#admin-remove-modal').on('click', function (e) {
                    if (e.target === this) closeRemoveModal();
                });
                $('#admin-confirm-remove').on('click', function () {
                    if (pendingRemoveId === null) return;
                    const item = listings.find(l => l.id === pendingRemoveId);
                    listings = listings.filter(l => l.id !== pendingRemoveId);
                    closeRemoveModal();
                    renderAll();
                    if (item) showToast(`Removed listing "${item.title}".`, 'danger');
                });

                // Update ticket status
                $('#admin-tickets-list').on('change', '.ticket-status-select', function () {
                    const id = Number($(this).data('id'));
                    const status = $(this).val();
                    const ticket = tickets.find(t => t.id === id);
                    if (!ticket) return;
                    ticket.status = status;
                    renderAll();
                    showToast(`Ticket #${ticket.id} marked as ${status}.`);
                });

                $('#admin-toast-close').on('click', function () {
                    $('#admin-toast').addClass('hidden');
                });
            });
        })();
    </script>
</body>
</html>
