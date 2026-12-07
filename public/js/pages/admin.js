/**
 * @file public/js/pages/admin.js
 * @job Admin Dashboard UI controller (KPIs, Reports & Support Queue, User Management, Listings Moderation)
 * @dedicated-to `public/admin.php` (`body[data-page="admin"]`)
 *
 * Manages (Frontend UI/UX Preview — ready for backend API wiring):
 * - Operational KPI summary cards (`FR-19` / `UC-10`) with click-to-jump tab routing
 * - Sliding tab pill indicator across `Reports & Tickets`, `Users`, and `Listings` (`FR-15`)
 * - Report review modal & Admin Flow decisions: Dismiss, Remove Listing, Warn/Suspend User, Ban (`FR-16`, `FR-18`, `UC-08`)
 * - Animated Contact Support ticket status dropdowns (`Open`, `In Progress`, `Resolved`)
 * - User search, filtering, account inspection modal, and Suspend / Ban / Restore actions (`FR-17`, `UC-09`)
 * - Listing moderation table with destructive confirmation modal (`FR-18`)
 */

import { escapeHtml } from '../core/api.js';
import { formatPrice } from '../core/catalog.js';

function createInitialState() {
    return {
        users: [
            { id: 1, name: 'Samia Cruz', email: 'samia@rigmarket.ph', role: 'Admin', status: 'Active', joined: 'Jan 12, 2026', warnings: 0, note: '' },
            { id: 2, name: 'Nayan Reyes', email: 'nayan@rigmarket.ph', role: 'Admin', status: 'Active', joined: 'Jan 14, 2026', warnings: 0, note: '' },
            { id: 3, name: 'James Earl', email: 'james.earl@gmail.com', role: 'User', status: 'Active', joined: 'Mar 04, 2026', warnings: 0, note: '' },
            { id: 4, name: 'Carlo Bautista', email: 'carlo.builds@gmail.com', role: 'User', status: 'Active', joined: 'Apr 19, 2026', warnings: 1, note: 'Reminder issued for duplicate keyboard listing.' },
            { id: 5, name: 'Marco De Leon', email: 'marco.techph@yahoo.com', role: 'User', status: 'Suspended', joined: 'Jun 08, 2026', warnings: 2, note: '7-day suspension for meetup no-show report.' },
            { id: 6, name: 'Kev_GPUDeals', email: 'kevdeals99@outlook.com', role: 'User', status: 'Banned', joined: 'Aug 21, 2026', warnings: 3, note: 'Permanent ban for counterfeit GPU photos.' },
        ],
        listings: [
            { id: 101, userId: 3, title: 'ASUS Dual RTX 3060 Ti OC 8GB GDDR6', category: 'Graphics Cards (GPU)', location: 'Quezon City', seller: 'James Earl', price: 15500, status: 'Available', image: 'https://images.unsplash.com/photo-1591488320449-011701bb6704?auto=format&fit=crop&w=200&q=80' },
            { id: 102, userId: 3, title: 'AMD Ryzen 7 5700X3D (Tray + Cooler)', category: 'Processors', location: 'Makati City', seller: 'James Earl', price: 11200, status: 'Reserved', image: 'https://images.unsplash.com/photo-1555617981-dac3880eac6e?auto=format&fit=crop&w=200&q=80' },
            { id: 103, userId: 4, title: 'Wooting 60HE Mechanical Keyboard', category: 'Peripherals', location: 'Pasig City', seller: 'Carlo Bautista', price: 10500, status: 'Available', image: 'https://images.unsplash.com/photo-1587829741301-dc798b83add3?auto=format&fit=crop&w=200&q=80' },
            { id: 104, userId: 4, title: 'Nvidia RTX 2060 Super 8GB', category: 'Graphics Cards (GPU)', location: 'Biñan, Laguna', seller: 'Carlo Bautista', price: 9500, status: 'Sold', image: 'https://images.unsplash.com/photo-1587202372775-e229f172b9d7?auto=format&fit=crop&w=200&q=80' },
            { id: 105, userId: 5, title: 'LG UltraGear 27GP850 27" 1440p 165Hz', category: 'Monitors', location: 'Manila', seller: 'Marco De Leon', price: 13000, status: 'Available', image: 'https://images.unsplash.com/photo-1527443224154-c4a3942d3acf?auto=format&fit=crop&w=200&q=80' },
            { id: 106, userId: 6, title: 'Sealed RTX 4090 Founders (Rush Sale)', category: 'Graphics Cards (GPU)', location: 'Cavite', seller: 'Kev_GPUDeals', price: 24000, status: 'Sold', image: 'https://images.unsplash.com/photo-1591488320449-011701bb6704?auto=format&fit=crop&w=200&q=80' },
        ],
        reports: [
            {
                id: 'RPT-204',
                kind: 'listing_report',
                status: 'Open',
                category: 'Misleading Price or Description',
                reporter: 'Miguel Tan',
                reporterEmail: 'miguel.tan@gmail.com',
                date: 'Dec 07, 2026',
                message: 'Listing claims unit is brand new sealed, but seller admitted in chat that the monitor was used for 8 months with minor stand scratches.',
                targetListingId: 105,
                targetUserId: 5,
                decisionNote: '',
            },
            {
                id: 'RPT-203',
                kind: 'user_report',
                status: 'Open',
                category: 'Suspicious Seller or Phishing',
                reporter: 'Trisha Villanueva',
                reporterEmail: 'trisha.v@yahoo.com',
                date: 'Dec 06, 2026',
                message: 'Seller pushed to move off-platform immediately and asked for full GCash downpayment before sending any timestamped GPU benchmark video.',
                targetListingId: null,
                targetUserId: 4,
                decisionNote: '',
            },
            {
                id: 'TKT-402',
                kind: 'support_ticket',
                status: 'In Progress',
                category: 'Account & Security',
                issue: 'Cannot Log In or Reset Password',
                reporter: 'Paolo Reyes',
                reporterEmail: 'paolo.reyes@gmail.com',
                date: 'Dec 05, 2026',
                message: 'My email verification code took several minutes to arrive and expired before I could enter it. Requesting help confirming my account.',
                targetListingId: null,
                targetUserId: null,
                decisionNote: '',
            },
            {
                id: 'TKT-401',
                kind: 'support_ticket',
                status: 'Resolved',
                category: 'General Inquiry / Feedback',
                issue: 'Feature Suggestion',
                reporter: 'Jerome Dizon',
                reporterEmail: 'jdizon@pup.edu.ph',
                date: 'Dec 02, 2026',
                message: 'Love the new city dropdown! Would be great to also filter motherboards by AM4 / AM5 socket in the future.',
                targetListingId: null,
                targetUserId: null,
                decisionNote: '',
            },
        ],
    };
}

function statusBadgeHtml(status) {
    const map = {
        Active: 'adm-badge-emerald',
        Available: 'adm-badge-emerald',
        Resolved: 'adm-badge-emerald',
        Suspended: 'adm-badge-amber',
        Reserved: 'adm-badge-amber',
        Open: 'adm-badge-amber',
        'In Progress': 'adm-badge-sky',
        Banned: 'adm-badge-red',
        Sold: 'adm-badge-red',
        Dismissed: 'adm-badge-slate',
    };
    const cls = map[status] || 'adm-badge-slate';
    return `<span class="adm-badge ${cls}"><span class="adm-badge-dot" aria-hidden="true"></span>${escapeHtml(status)}</span>`;
}

function reportKindLabel(kind) {
    if (kind === 'listing_report') return { text: 'Listing Report', cls: 'adm-badge-brand', icon: 'fa-tag' };
    if (kind === 'user_report') return { text: 'User Report', cls: 'adm-badge-amber', icon: 'fa-user-xmark' };
    return { text: 'Support Ticket', cls: 'adm-badge-sky', icon: 'fa-envelope' };
}

/**
 * Initializes the Admin Dashboard UI on `public/admin.php`.
 */
export function initAdmin() {
    let state = createInitialState();
    let activeTab = 'reports';
    let reportStatusFilter = 'All';
    let reportSearch = '';
    let userStatusFilter = 'All';
    let userSearch = '';
    let listingStatusFilter = 'All';
    let listingSearch = '';
    let pendingConfirmAction = null;

    const $tabBar = $('.adm-tab-bar');
    const $tabPill = $('#adm-tab-pill');
    const $toast = $('#adm-toast');

    function showToast(message, tone = 'success') {
        $toast
            .removeClass('hidden adm-toast-success adm-toast-warning adm-toast-danger')
            .addClass(`adm-toast-${tone}`);
        const iconMap = {
            success: 'fas fa-check-circle text-emerald-400',
            warning: 'fas fa-exclamation-triangle text-amber-400',
            danger: 'fas fa-ban text-red-400',
        };
        $('#adm-toast-icon').attr('class', iconMap[tone] || iconMap.success);
        $('#adm-toast-text').text(message);
    }

    function openModal(id) {
        $('#' + id).addClass('adm-modal-open');
    }

    function closeModal(id) {
        $('#' + id).removeClass('adm-modal-open');
        if (id === 'adm-confirm-modal') {
            pendingConfirmAction = null;
            $('#adm-confirm-reason').val('');
        }
    }

    function closeAllTicketDropdowns() {
        $('.adm-select-menu').removeClass('adm-select-menu-open');
        $('.adm-select-btn').removeClass('adm-select-open').attr('aria-expanded', 'false');
        $('.adm-select-btn [data-select-arrow]').removeClass('rotate-180 text-brand');
    }

    function positionTabPill(animate = true) {
        const $activeBtn = $tabBar.find('.adm-tab-btn.adm-tab-active');
        if (!$activeBtn.length || !$tabPill.length) return;
        if (!animate) $tabPill.css('transition', 'none');
        $tabPill.css({
            transform: `translateX(${$activeBtn[0].offsetLeft}px)`,
            width: `${$activeBtn[0].offsetWidth}px`,
        });
        if (!animate && $tabPill[0]) {
            void $tabPill[0].offsetWidth;
            $tabPill.css('transition', '');
        }
    }

    function setActiveTab(tabName) {
        activeTab = tabName;
        closeAllTicketDropdowns();
        $('.adm-tab-btn').removeClass('adm-tab-active').attr('aria-selected', 'false');
        const $targetBtn = $(`.adm-tab-btn[data-adm-tab="${tabName}"]`).addClass('adm-tab-active').attr('aria-selected', 'true');
        positionTabPill(true);

        $('.adm-panel').addClass('hidden').removeClass('adm-panel-enter');
        const $panel = $(`#adm-panel-${tabName}`).removeClass('hidden');
        void $panel[0]?.offsetWidth;
        $panel.addClass('adm-panel-enter');
        if ($targetBtn.length) $targetBtn[0].scrollIntoView({ behavior: 'smooth', inline: 'nearest', block: 'nearest' });
    }

    function updateKpis() {
        const totalUsers = state.users.length;
        const restrictedUsers = state.users.filter(u => u.status === 'Suspended' || u.status === 'Banned').length;
        const activeListings = state.listings.filter(l => l.status === 'Available' || l.status === 'Reserved').length;
        const reservedListings = state.listings.filter(l => l.status === 'Reserved').length;
        const soldListings = state.listings.filter(l => l.status === 'Sold').length;
        const openReports = state.reports.filter(r => r.status === 'Open' || r.status === 'In Progress').length;
        const pendingReportsOnly = state.reports.filter(r => r.status === 'Open').length;

        $('#adm-kpi-users').text(totalUsers);
        $('#adm-kpi-users-sub').text(restrictedUsers ? `${restrictedUsers} suspended or banned` : 'All accounts in good standing');
        $('#adm-kpi-active').text(activeListings);
        $('#adm-kpi-active-sub').text(`${reservedListings} currently reserved`);
        $('#adm-kpi-sold').text(soldListings);
        $('#adm-kpi-open-reports').text(openReports);
        $('#adm-kpi-reports-sub').text(pendingReportsOnly ? `${pendingReportsOnly} new open` : 'Queue up to date');

        $('#adm-count-reports').text(openReports);
        $('#adm-count-users').text(totalUsers);
        $('#adm-count-listings').text(state.listings.length);
    }

    function renderReports() {
        const q = reportSearch.trim().toLowerCase();
        const filtered = state.reports.filter(r => {
            const matchesStatus = reportStatusFilter === 'All' || r.status === reportStatusFilter;
            const matchesText = !q
                || r.id.toLowerCase().includes(q)
                || r.category.toLowerCase().includes(q)
                || (r.issue || '').toLowerCase().includes(q)
                || r.reporter.toLowerCase().includes(q)
                || r.message.toLowerCase().includes(q);
            return matchesStatus && matchesText;
        });

        const $list = $('#adm-reports-list');
        if (!filtered.length) {
            $list.html(`
                <div class="adm-empty-state">
                    <i class="fas fa-check-circle text-3xl text-emerald-400/80 mb-2 block" aria-hidden="true"></i>
                    <p class="text-base font-bold text-slate-200">No reports or tickets in this view</p>
                    <p class="text-xs text-slate-400 mt-1">Switch status filters or clear your search query to view other items.</p>
                </div>
            `);
            return;
        }

        $list.html(filtered.map(r => {
            const kindMeta = reportKindLabel(r.kind);
            const targetListing = r.targetListingId ? state.listings.find(l => l.id === r.targetListingId) : null;
            const targetUser = r.targetUserId ? state.users.find(u => u.id === r.targetUserId) : null;

            let targetChipHtml = '';
            if (r.kind === 'listing_report') {
                if (targetListing) {
                    targetChipHtml = `
                        <div class="adm-target-chip">
                            <img src="${escapeHtml(targetListing.image)}" alt="" class="adm-target-thumb" onerror="this.style.display='none';">
                            <div>
                                <span class="font-semibold text-white block leading-tight">${escapeHtml(targetListing.title)}</span>
                                <span class="text-xs text-slate-400">Seller: ${escapeHtml(targetListing.seller)} &bull; ${escapeHtml(formatPrice(targetListing.price))}</span>
                            </div>
                        </div>
                    `;
                } else {
                    targetChipHtml = `<div class="adm-target-chip text-slate-400"><i class="fas fa-trash-alt text-red-400 text-xs"></i><span>Target listing has been removed</span></div>`;
                }
            } else if (r.kind === 'user_report' && targetUser) {
                targetChipHtml = `
                    <div class="adm-target-chip">
                        <span class="rm-user-avatar" aria-hidden="true">${escapeHtml(targetUser.name.charAt(0).toUpperCase())}</span>
                        <div>
                            <span class="font-semibold text-white block leading-tight">${escapeHtml(targetUser.name)}</span>
                            <span class="text-xs text-slate-400">${escapeHtml(targetUser.email)} &bull; Status: ${escapeHtml(targetUser.status)}</span>
                        </div>
                    </div>
                `;
            }

            let actionsHtml = '';
            if (r.kind === 'support_ticket') {
                const ticketStatuses = ['Open', 'In Progress', 'Resolved'];
                actionsHtml = `
                    <div class="adm-select-wrap" data-ticket-dropdown="${escapeHtml(r.id)}">
                        <button type="button" class="adm-select-btn" aria-haspopup="listbox" aria-expanded="false">
                            <span>${escapeHtml(r.status)}</span>
                            <i class="fas fa-chevron-down text-xs text-slate-400 transition-transform duration-200" data-select-arrow aria-hidden="true"></i>
                        </button>
                        <div class="adm-select-menu" role="listbox">
                            ${ticketStatuses.map(st => `
                                <div class="adm-select-opt" role="option" data-ticket-id="${escapeHtml(r.id)}" data-ticket-status="${escapeHtml(st)}">
                                    <span>${escapeHtml(st)}</span>
                                    ${st === r.status ? '<i class="fas fa-check text-xs text-brand" aria-hidden="true"></i>' : ''}
                                </div>
                            `).join('')}
                        </div>
                    </div>
                `;
            } else {
                const isClosed = r.status === 'Resolved' || r.status === 'Dismissed';
                actionsHtml = `
                    <button type="button" class="adm-btn ${isClosed ? 'adm-btn-neutral' : 'adm-btn-brand'} adm-review-report-btn" data-report-id="${escapeHtml(r.id)}">
                        <i class="fas fa-gavel text-xs" aria-hidden="true"></i>
                        <span>${isClosed ? 'View Record' : 'Review & Decide'}</span>
                    </button>
                    ${!isClosed ? `
                        <button type="button" class="adm-btn adm-btn-neutral adm-quick-dismiss-btn" data-report-id="${escapeHtml(r.id)}">
                            <span>Dismiss</span>
                        </button>
                    ` : ''}
                `;
            }

            return `
                <article class="adm-report-card">
                    <div class="flex-grow min-w-0">
                        <div class="flex flex-wrap items-center gap-2 mb-2">
                            <span class="text-xs font-bold text-slate-400 adm-tabular">${escapeHtml(r.id)}</span>
                            ${statusBadgeHtml(r.status)}
                            <span class="adm-badge ${kindMeta.cls}"><i class="fas ${kindMeta.icon} text-[10px]" aria-hidden="true"></i>${escapeHtml(kindMeta.text)}</span>
                            <span class="text-xs text-slate-400">&bull; ${escapeHtml(r.date)}</span>
                        </div>
                        <h3 class="text-sm font-bold text-white mb-1">${escapeHtml(r.category)}${r.issue ? ` &mdash; <span class="text-slate-300 font-medium">${escapeHtml(r.issue)}</span>` : ''}</h3>
                        <p class="text-sm text-slate-300 leading-relaxed">${escapeHtml(r.message)}</p>
                        ${targetChipHtml}
                        ${r.decisionNote ? `<p class="text-xs text-emerald-300 mt-2"><i class="fas fa-note-sticky mr-1" aria-hidden="true"></i>Decision: ${escapeHtml(r.decisionNote)}</p>` : ''}
                        <p class="text-xs text-slate-400 mt-2">Submitted by <span class="text-slate-200 font-medium">${escapeHtml(r.reporter)}</span> (${escapeHtml(r.reporterEmail)})</p>
                    </div>
                    <div class="adm-card-actions">${actionsHtml}</div>
                </article>
            `;
        }).join(''));
    }

    function renderUsers() {
        const q = userSearch.trim().toLowerCase();
        const filtered = state.users.filter(u => {
            const matchesStatus = userStatusFilter === 'All' || u.status === userStatusFilter;
            const matchesText = !q || u.name.toLowerCase().includes(q) || u.email.toLowerCase().includes(q);
            return matchesStatus && matchesText;
        });

        const $tbody = $('#adm-users-tbody');
        if (!filtered.length) {
            $tbody.html('<tr><td colspan="6" class="text-center py-10 text-slate-400">No users match your current search or filter.</td></tr>');
            return;
        }

        $tbody.html(filtered.map(u => {
            const userListingsCount = state.listings.filter(l => l.userId === u.id).length;
            const roleBadge = u.role === 'Admin'
                ? '<span class="adm-badge adm-badge-brand">Admin</span>'
                : '<span class="adm-badge adm-badge-slate">User</span>';

            let actionBtns = `
                <button type="button" class="adm-btn adm-btn-neutral adm-inspect-user-btn" data-user-id="${u.id}">
                    <i class="fas fa-eye text-xs" aria-hidden="true"></i><span>Inspect</span>
                </button>
            `;

            if (u.role === 'Admin') {
                actionBtns += '<span class="text-xs text-slate-500 italic px-2">Protected</span>';
            } else if (u.status === 'Active') {
                actionBtns += `
                    <button type="button" class="adm-btn adm-btn-amber adm-suspend-user-btn" data-user-id="${u.id}">Suspend</button>
                    <button type="button" class="adm-btn adm-btn-danger adm-ban-user-btn" data-user-id="${u.id}">Ban</button>
                `;
            } else if (u.status === 'Suspended') {
                actionBtns += `
                    <button type="button" class="adm-btn adm-btn-success adm-restore-user-btn" data-user-id="${u.id}">Restore</button>
                    <button type="button" class="adm-btn adm-btn-danger adm-ban-user-btn" data-user-id="${u.id}">Ban</button>
                `;
            } else {
                actionBtns += `
                    <button type="button" class="adm-btn adm-btn-success adm-restore-user-btn" data-user-id="${u.id}">Unban</button>
                `;
            }

            return `
                <tr>
                    <td>
                        <div class="flex items-center gap-2.5">
                            <span class="rm-user-avatar" aria-hidden="true">${escapeHtml(u.name.charAt(0).toUpperCase())}</span>
                            <div>
                                <div class="font-semibold text-white leading-tight">${escapeHtml(u.name)}</div>
                                <div class="text-xs text-slate-400">Joined ${escapeHtml(u.joined)}</div>
                            </div>
                        </div>
                    </td>
                    <td>${escapeHtml(u.email)}</td>
                    <td>${roleBadge}</td>
                    <td class="adm-tabular font-semibold text-white">${userListingsCount}</td>
                    <td>${statusBadgeHtml(u.status)}</td>
                    <td class="text-right">
                        <div class="inline-flex items-center justify-end gap-1.5 flex-wrap">${actionBtns}</div>
                    </td>
                </tr>
            `;
        }).join(''));
    }

    function renderListings() {
        const q = listingSearch.trim().toLowerCase();
        const filtered = state.listings.filter(l => {
            const matchesStatus = listingStatusFilter === 'All' || l.status === listingStatusFilter;
            const matchesText = !q
                || l.title.toLowerCase().includes(q)
                || l.seller.toLowerCase().includes(q)
                || l.location.toLowerCase().includes(q)
                || l.category.toLowerCase().includes(q);
            return matchesStatus && matchesText;
        });

        const $tbody = $('#adm-listings-tbody');
        if (!filtered.length) {
            $tbody.html('<tr><td colspan="5" class="text-center py-10 text-slate-400">No listings match your current search or filter.</td></tr>');
            return;
        }

        $tbody.html(filtered.map(l => `
            <tr>
                <td>
                    <div class="flex items-center gap-3">
                        <div class="w-11 h-11 rounded-lg bg-slate-700 overflow-hidden flex items-center justify-center flex-shrink-0">
                            <img src="${escapeHtml(l.image)}" alt="" class="w-full h-full object-cover" onerror="this.style.display='none';">
                        </div>
                        <div class="min-w-0">
                            <a href="details.php?id=${l.id}" class="font-semibold text-white hover:text-brand transition-colors block truncate max-w-xs" title="${escapeHtml(l.title)}">${escapeHtml(l.title)}</a>
                            <span class="text-xs text-slate-400">${escapeHtml(l.category)} &bull; ${escapeHtml(l.location)}</span>
                        </div>
                    </div>
                </td>
                <td class="text-slate-200">${escapeHtml(l.seller)}</td>
                <td class="font-bold text-white adm-tabular">${escapeHtml(formatPrice(l.price))}</td>
                <td>${statusBadgeHtml(l.status)}</td>
                <td class="text-right">
                    <button type="button" class="adm-btn adm-btn-danger adm-remove-listing-btn" data-listing-id="${l.id}">
                        <i class="fas fa-trash-alt text-xs" aria-hidden="true"></i><span>Remove</span>
                    </button>
                </td>
            </tr>
        `).join(''));
    }

    function renderAll() {
        updateKpis();
        renderReports();
        renderUsers();
        renderListings();
    }

    function openConfirmModal({ heading, message, confirmLabel, confirmClass = 'adm-btn-danger', onConfirm }) {
        $('#adm-confirm-heading').text(heading);
        $('#adm-confirm-message').text(message);
        $('#adm-confirm-submit').attr('class', `adm-btn ${confirmClass}`).text(confirmLabel);
        $('#adm-confirm-reason').val('');
        pendingConfirmAction = onConfirm;
        openModal('adm-confirm-modal');
    }

    function openUserInspector(userId) {
        const user = state.users.find(u => u.id === userId);
        if (!user) return;
        const userListings = state.listings.filter(l => l.userId === user.id);

        $('#adm-user-modal-title').text(`Account Details — ${user.name}`);
        $('#adm-user-modal-body').html(`
            <div class="flex items-center gap-3 p-3.5 rounded-lg bg-slate-900 border border-slate-700">
                <span class="rm-user-avatar" style="width:40px;height:40px;font-size:1rem;">${escapeHtml(user.name.charAt(0).toUpperCase())}</span>
                <div class="min-w-0 flex-grow">
                    <div class="flex items-center gap-2 flex-wrap">
                        <h3 class="font-bold text-white">${escapeHtml(user.name)}</h3>
                        ${statusBadgeHtml(user.status)}
                    </div>
                    <p class="text-xs text-slate-400 mt-0.5">${escapeHtml(user.email)} &bull; Role: ${escapeHtml(user.role)} &bull; Joined ${escapeHtml(user.joined)}</p>
                </div>
            </div>

            <div class="grid grid-cols-2 gap-3">
                <div class="p-3 rounded-lg bg-slate-900 border border-slate-700">
                    <span class="text-xs text-slate-400 block">Posted Listings</span>
                    <span class="text-xl font-bold text-white adm-tabular">${userListings.length}</span>
                </div>
                <div class="p-3 rounded-lg bg-slate-900 border border-slate-700">
                    <span class="text-xs text-slate-400 block">Recorded Warnings</span>
                    <span class="text-xl font-bold text-white adm-tabular">${user.warnings}</span>
                </div>
            </div>

            ${user.note ? `<div class="p-3 rounded-lg bg-slate-900 border border-slate-700 text-xs text-slate-300"><strong class="text-slate-200 block mb-1">Latest Moderation Note:</strong>${escapeHtml(user.note)}</div>` : ''}

            <div>
                <h4 class="text-xs font-bold uppercase tracking-wider text-slate-400 mb-2">Listing Activity</h4>
                ${userListings.length ? `
                    <div class="space-y-2">
                        ${userListings.map(l => `
                            <div class="p-2.5 rounded-lg bg-slate-900 border border-slate-700 flex items-center justify-between gap-2 text-xs">
                                <span class="font-semibold text-white truncate">${escapeHtml(l.title)}</span>
                                <div class="flex items-center gap-2 flex-shrink-0">
                                    <span class="text-slate-300 adm-tabular">${escapeHtml(formatPrice(l.price))}</span>
                                    ${statusBadgeHtml(l.status)}
                                </div>
                            </div>
                        `).join('')}
                    </div>
                ` : '<p class="text-xs text-slate-400">No active or past listings on record.</p>'}
            </div>
        `);

        let footerHtml = '<button type="button" data-close-modal="adm-user-modal" class="adm-btn adm-btn-neutral">Close</button>';
        if (user.role !== 'Admin') {
            if (user.status !== 'Active') {
                footerHtml = `<button type="button" class="adm-btn adm-btn-success adm-modal-user-action" data-user-id="${user.id}" data-action="Active">Restore Account</button>` + footerHtml;
            }
            if (user.status !== 'Suspended') {
                footerHtml = `<button type="button" class="adm-btn adm-btn-amber adm-modal-user-action" data-user-id="${user.id}" data-action="Suspended">Suspend User</button>` + footerHtml;
            }
            if (user.status !== 'Banned') {
                footerHtml = `<button type="button" class="adm-btn adm-btn-danger adm-modal-user-action" data-user-id="${user.id}" data-action="Banned">Ban Account</button>` + footerHtml;
            }
        }
        $('#adm-user-modal-footer').html(footerHtml);
        openModal('adm-user-modal');
    }

    function openReportModal(reportId) {
        const report = state.reports.find(r => r.id === reportId);
        if (!report) return;
        const targetListing = report.targetListingId ? state.listings.find(l => l.id === report.targetListingId) : null;
        const targetUser = report.targetUserId ? state.users.find(u => u.id === report.targetUserId) : null;

        $('#adm-report-modal-title').text(`Review ${report.id}`);
        $('#adm-report-modal-body').html(`
            <div class="flex flex-wrap items-center gap-2">
                ${statusBadgeHtml(report.status)}
                <span class="text-xs font-semibold text-brand">${escapeHtml(report.category)}</span>
                <span class="text-xs text-slate-400">&bull; ${escapeHtml(report.date)}</span>
            </div>
            <div class="p-3.5 rounded-lg bg-slate-900 border border-slate-700 text-sm text-slate-200 leading-relaxed">
                ${escapeHtml(report.message)}
                <p class="text-xs text-slate-400 mt-2">Reported by ${escapeHtml(report.reporter)} (${escapeHtml(report.reporterEmail)})</p>
            </div>
            ${targetListing ? `
                <div class="p-3 rounded-lg bg-slate-900 border border-slate-700">
                    <span class="text-xs font-bold uppercase tracking-wider text-slate-400 block mb-1.5">Reported Listing</span>
                    <div class="flex items-center gap-3">
                        <img src="${escapeHtml(targetListing.image)}" alt="" class="w-11 h-11 rounded-lg object-cover bg-slate-700" onerror="this.style.display='none';">
                        <div>
                            <p class="text-sm font-bold text-white">${escapeHtml(targetListing.title)}</p>
                            <p class="text-xs text-slate-400">Seller: ${escapeHtml(targetListing.seller)} &bull; ${escapeHtml(formatPrice(targetListing.price))}</p>
                        </div>
                    </div>
                </div>
            ` : ''}
            ${targetUser ? `
                <div class="p-3 rounded-lg bg-slate-900 border border-slate-700 flex items-center justify-between gap-2">
                    <div>
                        <span class="text-xs font-bold uppercase tracking-wider text-slate-400 block">Related Account</span>
                        <p class="text-sm font-bold text-white mt-0.5">${escapeHtml(targetUser.name)} <span class="text-xs font-normal text-slate-400">(${escapeHtml(targetUser.email)})</span></p>
                    </div>
                    ${statusBadgeHtml(targetUser.status)}
                </div>
            ` : ''}
            <div>
                <label for="adm-report-decision-note" class="block text-xs font-bold uppercase tracking-wider text-slate-400 mb-1.5">Decision Note (Optional)</label>
                <textarea id="adm-report-decision-note" class="adm-textarea" placeholder="Record why this report was dismissed or acted upon…">${escapeHtml(report.decisionNote || '')}</textarea>
            </div>
        `);

        const buttons = [
            `<button type="button" class="adm-btn adm-btn-neutral adm-report-decision-btn" data-report-id="${escapeHtml(report.id)}" data-decision="dismiss">Dismiss Report</button>`,
        ];
        if (targetListing) {
            buttons.push(`<button type="button" class="adm-btn adm-btn-danger adm-report-decision-btn" data-report-id="${escapeHtml(report.id)}" data-decision="remove_listing">Remove Listing</button>`);
        }
        if (targetUser && targetUser.role !== 'Admin') {
            buttons.push(`<button type="button" class="adm-btn adm-btn-amber adm-report-decision-btn" data-report-id="${escapeHtml(report.id)}" data-decision="suspend_user">Warn / Suspend User</button>`);
            buttons.push(`<button type="button" class="adm-btn adm-btn-danger adm-report-decision-btn" data-report-id="${escapeHtml(report.id)}" data-decision="ban_user">Ban Account</button>`);
        }
        $('#adm-report-modal-footer').html(buttons.join(''));
        openModal('adm-report-modal');
    }

    // Bind events
    $('.adm-tab-btn').on('click', function () {
        setActiveTab($(this).attr('data-adm-tab'));
    });

    $('.adm-kpi-card').on('click', function () {
        const tab = $(this).attr('data-jump-tab');
        const filter = $(this).attr('data-jump-filter');
        if (tab) setActiveTab(tab);
        if (tab === 'listings' && filter) {
            listingStatusFilter = filter;
            $('#adm-listing-status-filters .adm-pill-btn').removeClass('adm-pill-active');
            $(`#adm-listing-status-filters .adm-pill-btn[data-listing-status="${filter}"]`).addClass('adm-pill-active');
            renderListings();
        } else if (tab === 'reports' && filter) {
            reportStatusFilter = filter;
            $('#adm-report-status-filters .adm-pill-btn').removeClass('adm-pill-active');
            $(`#adm-report-status-filters .adm-pill-btn[data-report-status="${filter}"]`).addClass('adm-pill-active');
            renderReports();
        }
    });

    $('#adm-report-status-filters').on('click', '.adm-pill-btn', function () {
        reportStatusFilter = $(this).attr('data-report-status');
        $('#adm-report-status-filters .adm-pill-btn').removeClass('adm-pill-active');
        $(this).addClass('adm-pill-active');
        renderReports();
    });
    $('#adm-reports-search').on('input', function () {
        reportSearch = $(this).val() || '';
        renderReports();
    });

    $('#adm-user-status-filters').on('click', '.adm-pill-btn', function () {
        userStatusFilter = $(this).attr('data-user-status');
        $('#adm-user-status-filters .adm-pill-btn').removeClass('adm-pill-active');
        $(this).addClass('adm-pill-active');
        renderUsers();
    });
    $('#adm-users-search').on('input', function () {
        userSearch = $(this).val() || '';
        renderUsers();
    });

    $('#adm-listing-status-filters').on('click', '.adm-pill-btn', function () {
        listingStatusFilter = $(this).attr('data-listing-status');
        $('#adm-listing-status-filters .adm-pill-btn').removeClass('adm-pill-active');
        $(this).addClass('adm-pill-active');
        renderListings();
    });
    $('#adm-listings-search').on('input', function () {
        listingSearch = $(this).val() || '';
        renderListings();
    });

    // Animated ticket status dropdown
    $('#adm-reports-list').on('click', '.adm-select-btn', function (e) {
        e.stopPropagation();
        const $wrap = $(this).closest('.adm-select-wrap');
        const $menu = $wrap.find('.adm-select-menu');
        const wasOpen = $menu.hasClass('adm-select-menu-open');
        closeAllTicketDropdowns();
        if (!wasOpen) {
            $menu.addClass('adm-select-menu-open');
            $(this).addClass('adm-select-open').attr('aria-expanded', 'true');
            $(this).find('[data-select-arrow]').addClass('rotate-180 text-brand');
        }
    });

    $('#adm-reports-list').on('click', '.adm-select-opt', function (e) {
        e.stopPropagation();
        const id = $(this).attr('data-ticket-id');
        const nextStatus = $(this).attr('data-ticket-status');
        const ticket = state.reports.find(r => r.id === id);
        closeAllTicketDropdowns();
        if (!ticket || ticket.status === nextStatus) return;
        ticket.status = nextStatus;
        renderAll();
        showToast(`Support ticket ${ticket.id} marked as ${nextStatus}.`, 'success');
    });

    // Report review & quick dismiss
    $('#adm-reports-list').on('click', '.adm-review-report-btn', function () {
        openReportModal($(this).attr('data-report-id'));
    });

    $('#adm-reports-list').on('click', '.adm-quick-dismiss-btn', function () {
        const id = $(this).attr('data-report-id');
        const report = state.reports.find(r => r.id === id);
        if (!report) return;
        report.status = 'Dismissed';
        report.decisionNote = 'Dismissed after review.';
        renderAll();
        showToast(`Report ${report.id} dismissed.`, 'warning');
    });

    $('#adm-report-modal-footer').on('click', '.adm-report-decision-btn', function () {
        const id = $(this).attr('data-report-id');
        const decision = $(this).attr('data-decision');
        const note = ($('#adm-report-decision-note').val() || '').trim();
        const report = state.reports.find(r => r.id === id);
        if (!report) return;

        if (decision === 'dismiss') {
            report.status = 'Dismissed';
            report.decisionNote = note || 'Dismissed — no policy violation found.';
            closeModal('adm-report-modal');
            renderAll();
            showToast(`Report ${report.id} dismissed.`, 'warning');
            return;
        }

        if (decision === 'remove_listing' && report.targetListingId) {
            const target = state.listings.find(l => l.id === report.targetListingId);
            state.listings = state.listings.filter(l => l.id !== report.targetListingId);
            report.status = 'Resolved';
            report.decisionNote = note || `Removed listing "${target?.title || '#' + report.targetListingId}".`;
            closeModal('adm-report-modal');
            renderAll();
            showToast(`Removed reported listing and resolved ${report.id}.`, 'danger');
            return;
        }

        if ((decision === 'suspend_user' || decision === 'ban_user') && report.targetUserId) {
            const user = state.users.find(u => u.id === report.targetUserId);
            if (user && user.role !== 'Admin') {
                user.status = decision === 'ban_user' ? 'Banned' : 'Suspended';
                user.warnings += 1;
                user.note = note || `Actioned via report ${report.id}.`;
                report.status = 'Resolved';
                report.decisionNote = note || `${user.name} marked as ${user.status}.`;
                closeModal('adm-report-modal');
                renderAll();
                showToast(`${user.name} is now ${user.status} (${report.id} resolved).`, decision === 'ban_user' ? 'danger' : 'warning');
            }
        }
    });

    // Users table & inspector actions
    $('#adm-users-tbody').on('click', '.adm-inspect-user-btn', function () {
        openUserInspector(Number($(this).attr('data-user-id')));
    });

    $('#adm-users-tbody').on('click', '.adm-suspend-user-btn', function () {
        const user = state.users.find(u => u.id === Number($(this).attr('data-user-id')));
        if (!user) return;
        openConfirmModal({
            heading: `Suspend ${user.name}?`,
            message: 'Suspending this account temporarily restricts posting listings and messaging until an admin restores access.',
            confirmLabel: 'Suspend User',
            confirmClass: 'adm-btn-amber',
            onConfirm: reason => {
                user.status = 'Suspended';
                user.warnings += 1;
                if (reason) user.note = reason;
                renderAll();
                showToast(`${user.name} has been suspended.`, 'warning');
            },
        });
    });

    $('#adm-users-tbody').on('click', '.adm-ban-user-btn', function () {
        const user = state.users.find(u => u.id === Number($(this).attr('data-user-id')));
        if (!user) return;
        openConfirmModal({
            heading: `Ban ${user.name}?`,
            message: 'Banning this account blocks login and marketplace access. You can unban the user later from this table if needed.',
            confirmLabel: 'Ban Account',
            confirmClass: 'adm-btn-danger',
            onConfirm: reason => {
                user.status = 'Banned';
                user.warnings += 1;
                if (reason) user.note = reason;
                renderAll();
                showToast(`${user.name} has been banned.`, 'danger');
            },
        });
    });

    $('#adm-users-tbody').on('click', '.adm-restore-user-btn', function () {
        const user = state.users.find(u => u.id === Number($(this).attr('data-user-id')));
        if (!user) return;
        user.status = 'Active';
        renderAll();
        showToast(`${user.name}'s account has been restored to Active.`, 'success');
    });

    $('#adm-user-modal-footer').on('click', '.adm-modal-user-action', function () {
        const user = state.users.find(u => u.id === Number($(this).attr('data-user-id')));
        const nextStatus = $(this).attr('data-action');
        if (!user || !nextStatus) return;
        user.status = nextStatus;
        if (nextStatus !== 'Active') user.warnings += 1;
        closeModal('adm-user-modal');
        renderAll();
        showToast(`${user.name} status updated to ${nextStatus}.`, nextStatus === 'Active' ? 'success' : (nextStatus === 'Banned' ? 'danger' : 'warning'));
    });

    // Listings moderation remove
    $('#adm-listings-tbody').on('click', '.adm-remove-listing-btn', function () {
        const listing = state.listings.find(l => l.id === Number($(this).attr('data-listing-id')));
        if (!listing) return;
        openConfirmModal({
            heading: 'Remove Listing?',
            message: `Remove "${listing.title}" posted by ${listing.seller}? The listing will be taken down from the marketplace.`,
            confirmLabel: 'Remove Listing',
            confirmClass: 'adm-btn-danger',
            onConfirm: () => {
                state.listings = state.listings.filter(l => l.id !== listing.id);
                renderAll();
                showToast(`Removed listing "${listing.title}".`, 'danger');
            },
        });
    });

    // Confirm modal submit
    $('#adm-confirm-submit').on('click', function () {
        const reason = ($('#adm-confirm-reason').val() || '').trim();
        const action = pendingConfirmAction;
        closeModal('adm-confirm-modal');
        if (typeof action === 'function') action(reason);
    });

    // Modal close controls & Escape key
    $(document).on('click', '[data-close-modal]', function () {
        closeModal($(this).attr('data-close-modal'));
    });
    $('.adm-modal-backdrop').on('click', function (e) {
        if (e.target === this) closeModal(this.id);
    });
    $(document).on('click', function (e) {
        if (!$(e.target).closest('.adm-select-wrap').length) closeAllTicketDropdowns();
    });
    $(document).on('keydown', function (e) {
        if (e.key === 'Escape') {
            closeAllTicketDropdowns();
            closeModal('adm-confirm-modal');
            closeModal('adm-report-modal');
            closeModal('adm-user-modal');
        }
    });

    $('#adm-toast-close').on('click', () => $toast.addClass('hidden'));

    $('#adm-reset-demo').on('click', function () {
        state = createInitialState();
        reportStatusFilter = 'All';
        userStatusFilter = 'All';
        listingStatusFilter = 'All';
        reportSearch = '';
        userSearch = '';
        listingSearch = '';
        $('#adm-reports-search, #adm-users-search, #adm-listings-search').val('');
        $('.adm-filter-pills').each(function () {
            $(this).find('.adm-pill-btn').removeClass('adm-pill-active').first().addClass('adm-pill-active');
        });
        renderAll();
        showToast('Sample admin data restored.', 'success');
    });

    $(window).on('resize', () => positionTabPill(false));

    renderAll();
    requestAnimationFrame(() => positionTabPill(false));
}
