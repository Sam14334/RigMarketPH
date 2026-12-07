/** Admin moderation screens for users, listings, and reports. */

import { escapeHtml, request } from '../core/api.js';
import { formatPrice } from '../core/catalog.js';

const decisions = {
    dismiss: 'Dismiss report',
    remove_listing: 'Remove listing',
    restore_listing: 'Restore listing',
    warn_user: 'Record warning',
    suspend_user: 'Suspend user',
    ban_user: 'Ban account',
    restore_user: 'Restore account',
};

function formatDate(value) {
    return value ? new Date(value).toLocaleString() : '';
}

function prepareModerationData(data) {
    return {
        users: data.users.map(user => ({
            ...user,
            joined: formatDate(user.joined),
            role: user.role === 'admin' ? 'Admin' : 'User',
        })),
        listings: data.listings.map(listing => ({
            ...listing,
            status: listing.hidden ? 'Hidden' : listing.status,
            seller: listing.seller || 'Unknown seller',
        })),
        reports: data.reports.map(report => ({
            ...report,
            id: String(report.id),
            status: !report.decision ? 'Open' : report.decision === 'dismiss' ? 'Dismissed' : 'Resolved',
            date: formatDate(report.date),
            category: report.targetLabel,
            targetListingId: report.kind === 'listing_report' ? report.targetId : null,
            targetUserId: report.kind === 'user_report' ? report.targetId : null,
        })),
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
        Hidden: 'adm-badge-slate',
        Banned: 'adm-badge-red',
        Sold: 'adm-badge-red',
        Dismissed: 'adm-badge-slate',
    };
    const cls = map[status] || 'adm-badge-slate';
    return `<span class="adm-badge ${cls}"><span class="adm-badge-dot" aria-hidden="true"></span>${escapeHtml(status)}</span>`;
}

function reportKindLabel(kind) {
    if (kind === 'listing_report') return { text: 'Listing Report', cls: 'adm-badge-brand', icon: 'fa-tag' };
    return { text: 'User Report', cls: 'adm-badge-amber', icon: 'fa-user-xmark' };
}

/**
 * Initializes the Admin Dashboard UI on `public/admin.php`.
 */
export function initAdmin() {
    let state = { users: [], listings: [], reports: [] };
    let actionPending = false;
    let dataCurrent = false;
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
    const tabOrder = ['reports', 'users', 'listings'];
    let activeTab = 'reports';

    function animateRegion($el, direction = 0) {
        if (!$el || !$el.length) return;
        const enterClass = direction > 0
            ? 'adm-panel-enter-right'
            : direction < 0
                ? 'adm-panel-enter-left'
                : 'adm-content-fade';
        $el.removeClass('adm-panel-enter-right adm-panel-enter-left adm-content-fade');
        void $el[0].offsetWidth;
        $el.addClass(enterClass);
    }

    function positionFilterSlider($group, animate = true) {
        if (!$group || !$group.length) return;
        const $active = $group.find('.adm-pill-btn.adm-pill-active');
        if (!$active.length || !$active[0].offsetWidth) return;
        let $slider = $group.children('.adm-filter-slider');
        if (!$slider.length) {
            $slider = $('<span class="adm-filter-slider" aria-hidden="true"></span>');
            $group.prepend($slider);
        }
        $group.addClass('adm-has-slider');
        if (!animate) $slider.css('transition', 'none');
        $slider.css({
            transform: `translate(${$active[0].offsetLeft}px, ${$active[0].offsetTop}px)`,
            width: `${$active[0].offsetWidth}px`,
            height: `${$active[0].offsetHeight}px`,
            opacity: '1',
        });
        if (!animate && $slider[0]) {
            void $slider[0].offsetWidth;
            $slider.css('transition', '');
        }
    }

    function positionVisibleFilterSliders(animate = false) {
        $('.adm-panel:not(.hidden) .adm-filter-pills').each(function () {
            positionFilterSlider($(this), animate);
        });
    }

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
        if (tabName === activeTab) return;
        const direction = tabOrder.indexOf(tabName) >= tabOrder.indexOf(activeTab) ? 1 : -1;
        activeTab = tabName;

        $('.adm-tab-btn').removeClass('adm-tab-active').attr('aria-selected', 'false');
        const $targetBtn = $(`.adm-tab-btn[data-adm-tab="${tabName}"]`).addClass('adm-tab-active').attr('aria-selected', 'true');
        positionTabPill(true);

        $('.adm-panel').addClass('hidden').removeClass('adm-panel-enter-right adm-panel-enter-left adm-content-fade');
        const $panel = $(`#adm-panel-${tabName}`).removeClass('hidden');
        animateRegion($panel, direction);
        requestAnimationFrame(() => positionVisibleFilterSliders(false));
        if ($targetBtn.length) $targetBtn[0].scrollIntoView({ behavior: 'smooth', inline: 'nearest', block: 'nearest' });
    }

    async function refreshModerationData() {
        dataCurrent = false;
        const $status = $('#adm-load-status').text('Loading moderation records…');
        try {
            const { data } = await request('admin_moderation_data');
            state = prepareModerationData(data);
            dataCurrent = true;
            renderAll();
            $status.text('');
            return true;
        } catch (error) {
            $('#adm-summary dd').text('—');
            $status.text(error.message + ' Reload the page to try again.');
            return false;
        }
    }

    async function saveModeration(decision, target, note = '') {
        if (actionPending || !dataCurrent) return false;
        actionPending = true;
        const $error = $(target.report_id ? '#adm-report-error' : '#adm-confirm-error').empty();
        const $buttons = $('#adm-confirm-submit, .adm-report-decision-btn').prop('disabled', true);
        try {
            await request('apply_moderation_action', {
                method: 'POST',
                headers: {
                    'Content-Type': 'application/json',
                    'X-CSRF-Token': document.body.dataset.adminCsrf,
                },
                body: JSON.stringify({ ...target, decision, note }),
            });
            const refreshed = await refreshModerationData();
            showToast(refreshed ? 'Moderation action saved.' : 'Action saved. Reload the page to see the updated records.', refreshed ? 'success' : 'warning');
            return true;
        } catch (error) {
            if (error.status === 409) await refreshModerationData();
            $error.text(error.message);
            return false;
        } finally {
            actionPending = false;
            $buttons.prop('disabled', false);
        }
    }

    function renderReports() {
        const q = reportSearch.trim().toLowerCase();
        const filtered = state.reports.filter(r => {
            const matchesStatus = reportStatusFilter === 'All' || r.status === reportStatusFilter;
            const matchesText = !q
                || r.id.toLowerCase().includes(q)
                || r.category.toLowerCase().includes(q)
                || r.reporter.toLowerCase().includes(q)
                || r.message.toLowerCase().includes(q);
            return matchesStatus && matchesText;
        });

        const $list = $('#adm-reports-list');
        if (!filtered.length) {
            $list.html(`
                <div class="adm-empty-state">
                    <i class="fas fa-check-circle text-3xl text-emerald-400/80 mb-2 block" aria-hidden="true"></i>
                    <p class="text-base font-bold text-slate-200">No reports in this view</p>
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
                            <div class="adm-listing-meta">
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
                        <div class="adm-user-meta">
                            <span class="font-semibold text-white block leading-tight">${escapeHtml(targetUser.name)}</span>
                            <span class="text-xs text-slate-400">${escapeHtml(targetUser.email)} &bull; Status: ${escapeHtml(targetUser.status)}</span>
                        </div>
                    </div>
                `;
            }

            const isClosed = Boolean(r.decision);
            const actionsHtml = `
                <button type="button" class="adm-btn ${isClosed ? 'adm-btn-neutral' : 'adm-btn-brand'} adm-review-report-btn" data-report-id="${escapeHtml(r.id)}">
                    <i class="fas fa-gavel text-xs" aria-hidden="true"></i>
                    <span>${isClosed ? 'View Record' : 'Review & Decide'}</span>
                </button>
            `;

            return `
                <article class="adm-report-card">
                    <div class="flex-grow min-w-0">
                        <div class="flex flex-wrap items-center gap-2 mb-2">
                            <span class="text-xs font-bold text-slate-400 adm-tabular">${escapeHtml(r.id)}</span>
                            ${statusBadgeHtml(r.status)}
                            <span class="adm-badge ${kindMeta.cls}"><i class="fas ${kindMeta.icon} text-[10px]" aria-hidden="true"></i>${escapeHtml(kindMeta.text)}</span>
                            <span class="text-xs text-slate-400">&bull; ${escapeHtml(r.date)}</span>
                        </div>
                        <h3 class="text-sm font-bold text-white mb-1">${escapeHtml(r.category)}</h3>
                        <p class="text-sm text-slate-300 leading-relaxed">${escapeHtml(r.message)}</p>
                        ${targetChipHtml}
                        ${r.decision ? `<p class="text-xs text-emerald-300 mt-2">Decision: ${escapeHtml(decisions[r.decision])}</p>` : ''}
                        <p class="text-xs text-slate-400 mt-2">Submitted by <span class="text-slate-200 font-medium">${escapeHtml(r.reporter)}</span> (${escapeHtml(r.reporterEmail)})</p>
                    </div>
                    <div class="adm-card-actions">${actionsHtml}</div>
                </article>
            `;
        }).join(''));
    }

    function renderUserRow(u) {
        const userListingsCount = state.listings.filter(l => l.userId === u.id).length;
        const isAdmin = u.role === 'Admin';
        const roleBadge = isAdmin
            ? '<span class="adm-badge adm-badge-brand">Admin</span>'
            : '<span class="adm-badge adm-badge-slate">User</span>';

        let actionBtns = `
            <button type="button" class="adm-btn adm-btn-neutral adm-inspect-user-btn" data-user-id="${u.id}">
                <i class="fas fa-eye text-xs" aria-hidden="true"></i><span>Inspect</span>
            </button>
        `;

        if (isAdmin) {
            actionBtns += '<span class="adm-protected-tag"><i class="fas fa-shield-alt text-xs" aria-hidden="true"></i><span>Protected</span></span>';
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
                    <div class="adm-user-cell">
                        <span class="adm-user-avatar${isAdmin ? ' adm-user-avatar-admin' : ''}" aria-hidden="true">${escapeHtml(u.name.charAt(0).toUpperCase())}</span>
                        <div class="adm-user-meta">
                            <div class="adm-user-name">${escapeHtml(u.name)}</div>
                            <div class="adm-user-joined">Joined ${escapeHtml(u.joined)}</div>
                        </div>
                    </div>
                </td>
                <td>${escapeHtml(u.email)}</td>
                <td>${roleBadge}</td>
                <td class="adm-col-num adm-tabular font-semibold text-white">${userListingsCount}</td>
                <td>${statusBadgeHtml(u.status)}</td>
                <td class="text-right">
                    <div class="adm-row-actions">${actionBtns}</div>
                </td>
            </tr>
        `;
    }

    function renderUsers() {
        const q = userSearch.trim().toLowerCase();
        const filtered = state.users.filter(u => {
            const matchesStatus = userStatusFilter === 'All' || u.status === userStatusFilter;
            const matchesText = !q || u.name.toLowerCase().includes(q) || u.email.toLowerCase().includes(q);
            return matchesStatus && matchesText;
        });

        const admins = filtered.filter(u => u.role === 'Admin');
        const members = filtered.filter(u => u.role !== 'Admin');

        const $adminsSection = $('#adm-admins-section');
        const $membersSection = $('#adm-members-section');
        const $adminsTbody = $('#adm-admins-tbody');
        const $membersTbody = $('#adm-users-tbody');

        $('#adm-admins-count').text(admins.length.toLocaleString());
        $('#adm-members-count').text(members.length.toLocaleString());

        const showAdmins = admins.length > 0;
        $adminsSection.toggleClass('hidden', !showAdmins);
        $adminsTbody.html(showAdmins ? admins.map(renderUserRow).join('') : '');

        const hideMembersForAdminSearch = Boolean(q) && admins.length > 0 && members.length === 0;
        $membersSection.toggleClass('hidden', hideMembersForAdminSearch);
        if (!hideMembersForAdminSearch) {
            if (!members.length) {
                const emptyText = !filtered.length
                    ? 'No accounts match your current search or filter.'
                    : 'No community users match this filter.';
                $membersTbody.html(`<tr><td colspan="6" class="text-center py-10 text-slate-400">${emptyText}</td></tr>`);
            } else {
                $membersTbody.html(members.map(renderUserRow).join(''));
            }
        }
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
                    <div class="adm-listing-cell">
                        <div class="adm-listing-thumb">
                            <img src="${escapeHtml(l.image)}" alt="" width="44" height="44" onerror="this.style.display='none';">
                        </div>
                        <div class="adm-listing-meta">
                            <a href="details.php?id=${l.id}&amp;moderation=1" class="font-semibold text-white hover:text-brand block truncate max-w-xs">${escapeHtml(l.title)}</a>
                            <span class="text-xs text-slate-400">${escapeHtml(l.category)} &bull; ${escapeHtml(l.location)}</span>
                        </div>
                    </div>
                </td>
                <td class="text-slate-200">${escapeHtml(l.seller)}</td>
                <td class="font-bold text-white adm-tabular">${escapeHtml(formatPrice(l.price))}</td>
                <td>${statusBadgeHtml(l.status)}</td>
                <td class="text-right">
                    <button type="button" class="adm-btn ${l.hidden ? 'adm-btn-success' : 'adm-btn-danger'} adm-moderate-listing-btn" data-listing-id="${l.id}">
                        <span>${l.hidden ? 'Restore' : 'Remove'}</span>
                    </button>
                </td>
            </tr>
        `).join(''));
    }

    function renderAll() {
        const openReports = state.reports.filter(report => report.status === 'Open').length;
        const activeListings = state.listings.filter(listing =>
            listing.status === 'Available' || listing.status === 'Reserved'
        ).length;

        $('#adm-summary-users').text(state.users.length.toLocaleString());
        $('#adm-summary-active').text(activeListings.toLocaleString());
        $('#adm-summary-reports').text(openReports.toLocaleString());

        $('#adm-count-reports').text(openReports);
        $('#adm-count-users').text(state.users.length);
        $('#adm-count-listings').text(state.listings.length);
        renderReports();
        renderUsers();
        renderListings();
    }

    function openConfirmModal({ heading, message, confirmLabel, confirmClass = 'adm-btn-danger', onConfirm }) {
        $('#adm-confirm-error').empty();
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

        const isAdmin = user.role === 'Admin';
        $('#adm-user-modal-title').text(`Account Details — ${user.name}`);
        $('#adm-user-modal-body').html(`
            <div class="adm-modal-box adm-user-cell">
                <span class="adm-user-avatar adm-user-avatar-lg${isAdmin ? ' adm-user-avatar-admin' : ''}" aria-hidden="true">${escapeHtml(user.name.charAt(0).toUpperCase())}</span>
                <div class="adm-user-meta flex-grow">
                    <div class="flex items-center gap-2 flex-wrap">
                        <h3 class="font-bold text-white">${escapeHtml(user.name)}</h3>
                        ${statusBadgeHtml(user.status)}
                    </div>
                    <p class="text-xs text-slate-400">${escapeHtml(user.email)} &bull; Role: ${escapeHtml(user.role)} &bull; Joined ${escapeHtml(user.joined)}</p>
                </div>
            </div>

            <div class="grid grid-cols-2 gap-3">
                <div class="adm-modal-box">
                    <span class="text-xs text-slate-400 block">Posted Listings</span>
                    <span class="text-xl font-bold text-white adm-tabular">${userListings.length}</span>
                </div>
                <div class="adm-modal-box">
                    <span class="text-xs text-slate-400 block">Recorded Warnings</span>
                    <span class="text-xl font-bold text-white adm-tabular">${user.warnings}</span>
                </div>
            </div>

            ${user.note ? `<div class="adm-modal-box text-xs text-slate-300"><strong class="text-slate-200 block mb-1">Latest Moderation Note:</strong>${escapeHtml(user.note)}</div>` : ''}

            <div>
                <h4 class="adm-modal-label">Listing Activity</h4>
                ${userListings.length ? `
                    <div class="space-y-2">
                        ${userListings.map(l => `
                            <div class="adm-modal-list-row">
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
            if (user.status === 'Active') {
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

        $('#adm-report-error').empty();
        $('#adm-report-modal-title').text(`Review ${report.id}`);
        $('#adm-report-modal-body').html(`
            <div class="flex flex-wrap items-center gap-2">
                ${statusBadgeHtml(report.status)}
                <span class="text-xs font-semibold text-brand">${escapeHtml(report.category)}</span>
                <span class="text-xs text-slate-400">&bull; ${escapeHtml(report.date)}</span>
            </div>
            <div class="adm-modal-box text-sm text-slate-200 leading-relaxed">
                ${escapeHtml(report.message)}
                <p class="text-xs text-slate-400 mt-2">Reported by ${escapeHtml(report.reporter)} (${escapeHtml(report.reporterEmail)})</p>
            </div>
            ${targetListing ? `
                <div class="adm-modal-box">
                    <span class="adm-modal-label">Reported Listing</span>
                    <div class="adm-listing-cell">
                        <img src="${escapeHtml(targetListing.image)}" alt="" class="adm-target-thumb" width="32" height="32" onerror="this.style.display='none';">
                        <div class="adm-listing-meta">
                            <a href="details.php?id=${targetListing.id}&amp;moderation=1" class="text-sm font-bold text-white hover:text-brand">${escapeHtml(targetListing.title)}</a>
                            <p class="text-xs text-slate-400">Seller: ${escapeHtml(targetListing.seller)} &bull; ${escapeHtml(formatPrice(targetListing.price))}</p>
                        </div>
                    </div>
                </div>
            ` : ''}
            ${targetUser ? `
                <div class="adm-modal-box flex items-center justify-between gap-2">
                    <div class="adm-user-meta">
                        <span class="adm-modal-label" style="margin-bottom:0;">Related Account</span>
                        <p class="text-sm font-bold text-white">${escapeHtml(targetUser.name)} <span class="text-xs font-normal text-slate-400">(${escapeHtml(targetUser.email)})</span></p>
                    </div>
                    ${statusBadgeHtml(targetUser.status)}
                </div>
            ` : ''}
            ${report.decision ? `
                <div class="adm-modal-box text-sm">
                    <p>${escapeHtml(decisions[report.decision])} by ${escapeHtml(report.decidedBy)} on ${escapeHtml(formatDate(report.decidedAt))}</p>
                    <p class="text-slate-400">${escapeHtml(report.decisionNote)}</p>
                </div>
            ` : `
                <div>
                    <label for="adm-report-decision-note" class="adm-modal-label">Decision note (optional)</label>
                    <textarea id="adm-report-decision-note" maxlength="1000" class="adm-textarea"></textarea>
                </div>
            `}
        `);

        const actions = [];
        if (!report.decision) {
            actions.push('dismiss');
            if (targetListing) actions.push('remove_listing');
            if (targetUser && targetUser.role !== 'Admin') {
                actions.push('warn_user');
                if (targetUser.status === 'Active') actions.push('suspend_user');
                if (targetUser.status !== 'Banned') actions.push('ban_user');
            }
        }
        $('#adm-report-modal-footer').html(actions.map(decision => `
            <button type="button" class="adm-btn adm-btn-neutral adm-report-decision-btn"
                data-report-id="${escapeHtml(report.id)}" data-decision="${decision}">${decisions[decision]}</button>
        `).join('') + '<button type="button" data-close-modal="adm-report-modal" class="adm-btn adm-btn-neutral">Close</button>');
        openModal('adm-report-modal');
    }

    // Bind events
    $('.adm-tab-btn').on('click', function () {
        setActiveTab($(this).attr('data-adm-tab'));
    });

    $('#adm-report-status-filters').on('click', '.adm-pill-btn', function () {
        const $group = $('#adm-report-status-filters');
        const $prev = $group.find('.adm-pill-btn.adm-pill-active');
        if (this === $prev[0]) return;
        const direction = $(this).index('.adm-pill-btn') > $prev.index('.adm-pill-btn') ? 1 : -1;
        reportStatusFilter = $(this).attr('data-report-status');
        $group.find('.adm-pill-btn').removeClass('adm-pill-active');
        $(this).addClass('adm-pill-active');
        positionFilterSlider($group, true);
        renderReports();
        animateRegion($('#adm-reports-list'), direction);
    });
    $('#adm-reports-search').on('input', function () {
        reportSearch = $(this).val() || '';
        renderReports();
    });

    $('#adm-user-status-filters').on('click', '.adm-pill-btn', function () {
        const $group = $('#adm-user-status-filters');
        const $prev = $group.find('.adm-pill-btn.adm-pill-active');
        if (this === $prev[0]) return;
        const direction = $(this).index('.adm-pill-btn') > $prev.index('.adm-pill-btn') ? 1 : -1;
        userStatusFilter = $(this).attr('data-user-status');
        $group.find('.adm-pill-btn').removeClass('adm-pill-active');
        $(this).addClass('adm-pill-active');
        positionFilterSlider($group, true);
        renderUsers();
        animateRegion($('#adm-panel-users .adm-user-groups'), direction);
    });
    $('#adm-users-search').on('input', function () {
        userSearch = $(this).val() || '';
        renderUsers();
    });

    $('#adm-listing-status-filters').on('click', '.adm-pill-btn', function () {
        const $group = $('#adm-listing-status-filters');
        const $prev = $group.find('.adm-pill-btn.adm-pill-active');
        if (this === $prev[0]) return;
        const direction = $(this).index('.adm-pill-btn') > $prev.index('.adm-pill-btn') ? 1 : -1;
        listingStatusFilter = $(this).attr('data-listing-status');
        $group.find('.adm-pill-btn').removeClass('adm-pill-active');
        $(this).addClass('adm-pill-active');
        positionFilterSlider($group, true);
        renderListings();
        animateRegion($('#adm-panel-listings .adm-table-wrap'), direction);
    });
    $('#adm-listings-search').on('input', function () {
        listingSearch = $(this).val() || '';
        renderListings();
    });

    $('#adm-reports-list').on('click', '.adm-review-report-btn', function () {
        openReportModal(this.dataset.reportId);
    });

    $('#adm-report-modal-footer').on('click', '.adm-report-decision-btn', async function () {
        const note = $('#adm-report-decision-note').val().trim();
        if (await saveModeration(this.dataset.decision, { report_id: this.dataset.reportId }, note)) {
            closeModal('adm-report-modal');
        }
    });

    $('#adm-panel-users').on('click', '.adm-inspect-user-btn', function () {
        openUserInspector(Number(this.dataset.userId));
    });

    function confirmUserAction(userId, decision) {
        const user = state.users.find(item => item.id === userId);
        if (!user) return;
        const messages = {
            suspend_user: 'This account will be unable to post listings or send messages until restored.',
            ban_user: 'This account will be signed out and unable to sign in until restored.',
            restore_user: 'This account will be allowed to use the marketplace again.',
        };
        openConfirmModal({
            heading: decisions[decision] + '?',
            message: user.name + ': ' + messages[decision],
            confirmLabel: decisions[decision],
            onConfirm: async note => {
                const saved = await saveModeration(decision, { target_id: user.id }, note);
                if (saved) closeModal('adm-user-modal');
                return saved;
            },
        });
    }

    const userDecisions = { Active: 'restore_user', Suspended: 'suspend_user', Banned: 'ban_user' };
    const userButtons = {
        'adm-suspend-user-btn': 'suspend_user',
        'adm-ban-user-btn': 'ban_user',
        'adm-restore-user-btn': 'restore_user',
    };
    for (const [buttonClass, decision] of Object.entries(userButtons)) {
        $('#adm-users-tbody').on('click', '.' + buttonClass, function () {
            confirmUserAction(Number(this.dataset.userId), decision);
        });
    }
    $('#adm-user-modal-footer').on('click', '.adm-modal-user-action', function () {
        confirmUserAction(Number(this.dataset.userId), userDecisions[this.dataset.action]);
    });

    $('#adm-listings-tbody').on('click', '.adm-moderate-listing-btn', function () {
        const listing = state.listings.find(item => item.id === Number(this.dataset.listingId));
        if (!listing) return;
        const decision = listing.hidden ? 'restore_listing' : 'remove_listing';
        openConfirmModal({
            heading: decisions[decision] + '?',
            message: listing.hidden
                ? `Restore "${listing.title}" to the marketplace?`
                : `Hide "${listing.title}" from the marketplace? The listing and media will be kept.`,
            confirmLabel: decisions[decision],
            onConfirm: note => saveModeration(decision, { target_id: listing.id }, note),
        });
    });

    $('#adm-confirm-submit').on('click', async function () {
        const action = pendingConfirmAction;
        const note = $('#adm-confirm-reason').val().trim();
        if (action && await action(note)) closeModal('adm-confirm-modal');
    });

    // Modal close controls & Escape key
    $(document).on('click', '[data-close-modal]', function () {
        closeModal($(this).attr('data-close-modal'));
    });
    $('.adm-modal-backdrop').on('click', function (e) {
        if (e.target === this) closeModal(this.id);
    });
    $(document).on('keydown', function (e) {
        if (e.key === 'Escape') {
            closeModal('adm-confirm-modal');
            closeModal('adm-report-modal');
            closeModal('adm-user-modal');
        }
    });

    $('#adm-toast-close').on('click', () => $toast.addClass('hidden'));

    $(window).on('resize', () => {
        positionTabPill(false);
        positionVisibleFilterSliders(false);
    });

    void refreshModerationData();
    requestAnimationFrame(() => {
        positionTabPill(false);
        positionVisibleFilterSliders(false);
    });
}
