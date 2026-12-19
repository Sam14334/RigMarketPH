/** Admin moderation screens for users, listings, and reports. */

import { escapeHtml, request, SESSION_CHANGE_KEY } from '../core/api.js';
import { formatPrice } from '../core/catalog.js?v=20261210-2';
import { avatarMarkup } from '../components/avatar.js';

const decisions = {
    dismiss: 'Dismiss report',
    remove_listing: 'Remove listing',
    restore_listing: 'Restore listing',
    warn_user: 'Record warning',
    suspend_user: 'Suspend user',
    ban_user: 'Ban account',
    restore_user: 'Restore account',
};

const moderationPageSize = 20;

function formatDate(value) {
    return value ? new Date(value).toLocaleString() : '';
}

function prepareReport(report) {
    return {
        ...report,
        id: String(report.id),
        status: !report.decision ? 'Open' : report.decision === 'dismiss' ? 'Dismissed' : 'Resolved',
        date: formatDate(report.date),
        category: report.targetLabel,
    };
}

function prepareUser(user) {
    return { ...user, joined: formatDate(user.joined), role: user.role === 'admin' ? 'Admin' : 'User' };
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
    let actionPending = false;
    let moderationRequest = null;
    let searchTimer;
    let summaryCurrent = false;
    let activityRequest = null;
    let pendingConfirmAction = null;

    const $tabBar = $('.adm-tab-bar');
    const $tabPill = $('#adm-tab-pill');
    const $toast = $('#adm-toast');
    const tabOrder = ['reports', 'users', 'listings', 'inquiries', 'maintenance'];
    let activeTab = 'reports';
    const moderationTabs = {
        reports: { render: renderReports, records: '#adm-reports-list', page: 1, status: 'All', search: '', data: null },
        users: { render: renderUsers, records: '#adm-admins-tbody, #adm-users-tbody', page: 1, status: 'All', search: '', data: null },
        listings: { render: renderListings, records: '#adm-listings-tbody', page: 1, status: 'All', search: '', data: null },
    };
    const $moderationStatus = $('#adm-load-status');
    const $pagination = $('#adm-pagination');
    const $pageStatus = $('#adm-page-status');
    const $previousPage = $('#adm-page-prev');
    const $nextPage = $('#adm-page-next');
    const $inquiries = $('#adm-inquiries-list');
    const $inquiriesStatus = $('#adm-inquiries-status');
    const $olderInquiries = $('#adm-inquiries-older');
    const $refreshInquiries = $('#adm-inquiries-refresh');
    const contactInquiries = new Map();
    let inquiryRequest = null;
    let inquiriesLoaded = false;
    let nextInquiryId = null;
    let inquiryTrigger = null;
    const $maintStatus = $('#adm-maintenance-status');
    const $maintQueue = $('#adm-maint-queue-tbody');
    const $maintExpired = $('#adm-maint-expired-tbody');
    const $maintExpiredCount = $('#adm-maint-expired-count');
    const $maintCategories = $('#adm-maint-categories-tbody');
    const $maintRefresh = $('#adm-maintenance-refresh');
    const $maintPurge = $('#adm-maintenance-purge');
    let maintenanceRequest = null;
    let maintenanceLoaded = false;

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
        if (id === 'adm-inquiry-modal') {
            $('#adm-inquiry-modal [data-inquiry-value]').empty();
            if (inquiryTrigger?.isConnected) inquiryTrigger.focus({ preventScroll: true });
            inquiryTrigger = null;
        }
        if (id === 'adm-user-modal') {
            activityRequest?.abort();
            activityRequest = null;
        }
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
        if (activeTab === 'inquiries') closeModal('adm-inquiry-modal');
        const direction = tabOrder.indexOf(tabName) >= tabOrder.indexOf(activeTab) ? 1 : -1;
        activeTab = tabName;

        $('.adm-tab-btn').removeClass('adm-tab-active').attr('aria-selected', 'false');
        const $targetBtn = $(`.adm-tab-btn[data-adm-tab="${tabName}"]`).addClass('adm-tab-active').attr('aria-selected', 'true');
        positionTabPill(true);

        $('.adm-panel').addClass('hidden').removeClass('adm-panel-enter-right adm-panel-enter-left adm-content-fade');
        const $panel = $(`#adm-panel-${tabName}`).removeClass('hidden');
        cancelModerationLoad();
        if (tabName === 'inquiries' || tabName === 'maintenance') {
            $pagination.addClass('hidden');
            $moderationStatus.empty();
        } else {
            void loadModerationPage();
        }
        animateRegion($panel, direction);
        requestAnimationFrame(() => positionVisibleFilterSliders(false));
        if ($targetBtn.length) $targetBtn[0].scrollIntoView({ behavior: 'smooth', inline: 'nearest', block: 'nearest' });
        if (tabName === 'inquiries' && !inquiriesLoaded) void loadContactInquiries();
        if (tabName === 'maintenance' && !maintenanceLoaded) void loadMaintenanceOverview();
    }

    function clearContactInquiries() {
        inquiryRequest?.abort();
        inquiryRequest = null;
        inquiriesLoaded = false;
        nextInquiryId = null;
        contactInquiries.clear();
        $inquiries.empty().attr('aria-busy', 'false');
        closeModal('adm-inquiry-modal');
        $inquiriesStatus.empty();
        $olderInquiries.addClass('hidden').prop('disabled', false);
        $refreshInquiries.prop('disabled', false);
    }

    function renderInquiry(inquiry) {
        contactInquiries.set(String(inquiry.id), inquiry);
        return $('<tr class="cursor-pointer">').attr('data-inquiry-id', inquiry.id).append(
            $('<td class="adm-tabular font-semibold">').text(`#${inquiry.id}`),
            $('<td class="break-words">').text(inquiry.name),
            $('<td class="break-words">').append(
                $('<div class="font-semibold text-white">').text(inquiry.issue),
                $('<div class="text-xs text-slate-400">').text(inquiry.category)
            ),
            $('<td>').text(formatDate(inquiry.created_at)),
            $('<td class="text-right">').append(
                $('<button type="button" class="adm-btn adm-btn-neutral adm-view-inquiry">')
                    .attr('aria-label', `View message for ticket #${inquiry.id}`).text('View message')
            )
        );
    }

    $inquiries.on('click', 'tr[data-inquiry-id]', function () {
        const inquiry = contactInquiries.get(this.dataset.inquiryId);
        if (!inquiry) return;

        inquiryTrigger = this.querySelector('.adm-view-inquiry');
        $('#adm-inquiry-ticket').text(`#${inquiry.id}`);
        $('#adm-inquiry-sender').text(inquiry.name);
        $('#adm-inquiry-email').text(inquiry.email);
        $('#adm-inquiry-topic').text(`${inquiry.category} · ${inquiry.issue}`);
        $('#adm-inquiry-date').text(formatDate(inquiry.created_at));
        $('#adm-inquiry-message').text(inquiry.message);
        openModal('adm-inquiry-modal');
        $('#adm-close-inquiry')[0]?.focus();
    });

    async function loadContactInquiries(older = false) {
        if (inquiryRequest || (older && nextInquiryId === null)) return;
        if (!older) clearContactInquiries();

        const controller = new AbortController();
        inquiryRequest = controller;
        $inquiries.attr('aria-busy', 'true');
        $inquiriesStatus.text('Loading contact inquiries…');
        $olderInquiries.add($refreshInquiries).prop('disabled', true);
        try {
            const query = older ? { before_id: nextInquiryId } : {};
            const result = await request('admin_contact_inquiries', { query, signal: controller.signal });
            if (controller.signal.aborted) return;
            $inquiries.append(result.data.map(renderInquiry));
            inquiriesLoaded = true;
            nextInquiryId = result.next_before_id;
            $olderInquiries.toggleClass('hidden', nextInquiryId === null);
            $inquiriesStatus.text($inquiries.children().length ? '' : 'No contact inquiries yet.');
        } catch (error) {
            if (controller.signal.aborted) return;
            if (error.status === 401 || error.status === 403) clearContactInquiries();
            $inquiriesStatus.text(error.message);
        } finally {
            if (inquiryRequest === controller) {
                inquiryRequest = null;
                $inquiries.attr('aria-busy', 'false');
                $olderInquiries.add($refreshInquiries).prop('disabled', false);
            }
        }
    }

    function clearMaintenanceData() {
        maintenanceRequest?.abort();
        maintenanceRequest = null;
        maintenanceLoaded = false;
        $maintQueue.empty();
        $maintExpired.empty();
        $maintCategories.empty();
        $maintExpiredCount.text('0');
        $maintStatus.empty();
        $maintRefresh.add($maintPurge).prop('disabled', false);
    }

    function renderMaintenanceData({ moderation_queue = [], expired_registrations = [], category_inventory = [] }) {
        $maintQueue.empty();
        if (!moderation_queue.length) {
            $maintQueue.append('<tr><td colspan="3" class="text-slate-400">No open moderation reports in queue.</td></tr>');
        } else {
            moderation_queue.forEach(row => {
                const kindMeta = reportKindLabel(row.report_type);
                $maintQueue.append($('<tr>').append(
                    $('<td>').html(`<span class="adm-badge ${kindMeta.cls}"><i class="fas ${kindMeta.icon} text-[10px]" aria-hidden="true"></i>${escapeHtml(kindMeta.text)}</span>`),
                    $('<td class="adm-col-num adm-tabular font-semibold">').text(row.open_reports),
                    $('<td>').text(formatDate(row.oldest_open_report_at))
                ));
            });
        }

        $maintExpired.empty();
        $maintExpiredCount.text(String(expired_registrations.length));
        if (!expired_registrations.length) {
            $maintExpired.append('<tr><td colspan="3" class="text-slate-400">No expired signup verification records pending cleanup.</td></tr>');
        } else {
            expired_registrations.forEach(row => {
                $maintExpired.append($('<tr>').append(
                    $('<td class="font-semibold text-amber-300">').text(row.action),
                    $('<td>').text(formatDate(row.issued_at)),
                    $('<td>').text(formatDate(row.expires_at))
                ));
            });
        }

        $maintCategories.empty();
        if (!category_inventory.length) {
            $maintCategories.append('<tr><td colspan="6" class="text-slate-400">No categories found.</td></tr>');
        } else {
            category_inventory.forEach(row => {
                const avg = row.avg_price === null ? '—' : formatPrice(row.avg_price);
                $maintCategories.append($('<tr>').append(
                    $('<td class="font-semibold text-white">').text(row.name),
                    $('<td class="adm-col-num adm-tabular">').text(row.total_listings),
                    $('<td class="adm-col-num adm-tabular">').text(row.available_listings),
                    $('<td class="adm-col-num adm-tabular">').text(row.reserved_listings),
                    $('<td class="adm-col-num adm-tabular">').text(row.sold_listings),
                    $('<td class="text-right adm-tabular">').text(avg)
                ));
            });
        }
    }

    async function loadMaintenanceOverview() {
        if (maintenanceRequest) return;
        const controller = new AbortController();
        maintenanceRequest = controller;
        $maintStatus.text('Running database maintenance procedures…');
        $maintRefresh.add($maintPurge).prop('disabled', true);
        try {
            const result = await request('admin_maintenance_overview', { signal: controller.signal });
            if (controller.signal.aborted) return;
            renderMaintenanceData(result.data || {});
            maintenanceLoaded = true;
            $maintStatus.empty();
        } catch (error) {
            if (controller.signal.aborted) return;
            if (error.status === 401 || error.status === 403) clearMaintenanceData();
            $maintStatus.text(error.message);
        } finally {
            if (maintenanceRequest === controller) {
                maintenanceRequest = null;
                $maintRefresh.add($maintPurge).prop('disabled', false);
            }
        }
    }

    async function runPurgeExpiredRegistrations() {
        if (actionPending) return false;
        actionPending = true;
        const $error = $('#adm-confirm-error').empty();
        const $buttons = $('#adm-confirm-submit, #adm-maintenance-refresh, #adm-maintenance-purge').prop('disabled', true);
        try {
            const result = await request('admin_purge_expired_registrations', {
                method: 'POST',
                headers: {
                    'Content-Type': 'application/json',
                    'X-CSRF-Token': document.body.dataset.adminCsrf,
                },
                body: JSON.stringify({}),
            });
            const data = result.data || {};
            renderMaintenanceData(data);
            maintenanceLoaded = true;
            const deleted = Number(data.deleted_count || 0);
            showToast(
                deleted === 1
                    ? 'Purged 1 expired signup verification record.'
                    : `Purged ${deleted} expired signup verification records.`,
                'success'
            );
            return true;
        } catch (error) {
            $error.text(error.message);
            return false;
        } finally {
            actionPending = false;
            $buttons.prop('disabled', false);
        }
    }

    function cancelModerationLoad() {
        clearTimeout(searchTimer);
        moderationRequest?.abort();
        moderationRequest = null;
    }

    function renderModerationPage(tab) {
        const pageCount = Math.max(1, Math.ceil(tab.data.total / moderationPageSize));
        $pagination.toggleClass('hidden', pageCount <= 1);
        $pageStatus.text(`Page ${tab.page} of ${pageCount}`);
        $previousPage.prop('disabled', tab.page <= 1);
        $nextPage.prop('disabled', tab.page >= pageCount);
        tab.render(tab.data.items, tab.data);
    }

    async function loadModerationPage() {
        const tab = moderationTabs[activeTab];
        if (!tab) return true;
        if (tab.data) {
            $moderationStatus.empty();
            renderModerationPage(tab);
            return true;
        }
        cancelModerationLoad();
        const controller = new AbortController();
        moderationRequest = controller;
        $(tab.records).empty();
        $pagination.addClass('hidden');
        $moderationStatus.text('Loading moderation records…');
        const query = { tab: activeTab, page: tab.page, status: tab.status, search: tab.search };
        if (!summaryCurrent) query.summary = 1;
        try {
            const { data } = await request('admin_moderation_page', { query, signal: controller.signal });
            if (controller.signal.aborted) return false;
            if (data.summary) {
                renderSummary(data.summary);
                summaryCurrent = true;
            }
            const lastPage = Math.max(1, Math.ceil(data.total / moderationPageSize));
            if (tab.page > lastPage) {
                tab.page = lastPage;
                return loadModerationPage();
            }
            tab.data = data;
            $moderationStatus.empty();
            renderModerationPage(tab);
            return true;
        } catch (error) {
            if (!controller.signal.aborted) {
                $moderationStatus.text(error.message + ' Reopen the tab or reload to try again.');
            }
            return false;
        } finally {
            if (moderationRequest === controller) moderationRequest = null;
        }
    }

    function invalidateModerationPages() {
        summaryCurrent = false;
        for (const tab of Object.values(moderationTabs)) {
            tab.data = null;
            $(tab.records).empty();
        }
    }

    function refreshModerationData() {
        cancelModerationLoad();
        invalidateModerationPages();
        return loadModerationPage();
    }

    async function saveModeration(decision, target, note = '') {
        if (actionPending || !moderationTabs[activeTab]?.data) return false;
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

    function renderReports(page) {
        const $list = $('#adm-reports-list');
        if (!page.length) {
            $list.html(`
                <div class="adm-empty-state">
                    <i class="fas fa-check-circle text-3xl text-emerald-400/80 mb-2 block" aria-hidden="true"></i>
                    <p class="text-base font-bold text-slate-200">No reports in this view</p>
                    <p class="text-xs text-slate-400 mt-1">Switch status filters or clear your search query to view other items.</p>
                </div>
            `);
            return;
        }

        $list.html(page.map(report => {
            const r = prepareReport(report);
            const kindMeta = reportKindLabel(r.kind);
            const targetListing = r.targetListing;
            const targetUser = r.targetUser;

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
                        ${avatarMarkup(targetUser.name, targetUser.photo_url)}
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

    function renderUserRow(user) {
        const u = prepareUser(user);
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
                        ${avatarMarkup(u.name, u.photo_url, isAdmin ? 'adm-user-avatar adm-user-avatar-admin' : 'adm-user-avatar')}
                        <div class="adm-user-meta">
                            <div class="adm-user-name">${escapeHtml(u.name)}</div>
                            <div class="adm-user-joined">Joined ${escapeHtml(u.joined)}</div>
                        </div>
                    </div>
                </td>
                <td>${escapeHtml(u.email)}</td>
                <td>${roleBadge}</td>
                <td class="adm-col-num adm-tabular font-semibold text-white">${u.listingCount}</td>
                <td>${statusBadgeHtml(u.status)}</td>
                <td class="text-right">
                    <div class="adm-row-actions">${actionBtns}</div>
                </td>
            </tr>
        `;
    }

    function renderUsers(page, { total, adminCount }) {
        const pageAdmins = page.filter(u => u.role === 'admin');
        const pageMembers = page.filter(u => u.role !== 'admin');

        const $adminsSection = $('#adm-admins-section');
        const $membersSection = $('#adm-members-section');
        const $adminsTbody = $('#adm-admins-tbody');
        const $membersTbody = $('#adm-users-tbody');

        $('#adm-admins-count').text(adminCount.toLocaleString());
        const memberCount = total - adminCount;
        $('#adm-members-count').text(memberCount.toLocaleString());

        const showAdmins = pageAdmins.length > 0;
        $adminsSection.toggleClass('hidden', !showAdmins);
        $adminsTbody.html(pageAdmins.map(renderUserRow).join(''));

        const hideMembers = showAdmins && !pageMembers.length && (Boolean(moderationTabs.users.search.trim()) || memberCount > 0);
        $membersSection.toggleClass('hidden', hideMembers);
        if (!hideMembers) {
            if (!pageMembers.length) {
                const emptyText = !total
                    ? 'No accounts match your current search or filter.'
                    : 'No community users match this filter.';
                $membersTbody.html(`<tr><td colspan="6" class="text-center py-10 text-slate-400">${emptyText}</td></tr>`);
            } else {
                $membersTbody.html(pageMembers.map(renderUserRow).join(''));
            }
        }
    }

    function renderListings(page) {
        const $tbody = $('#adm-listings-tbody');
        if (!page.length) {
            $tbody.html('<tr><td colspan="5" class="text-center py-10 text-slate-400">No listings match your current search or filter.</td></tr>');
            return;
        }

        $tbody.html(page.map(l => `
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

    function renderSummary({ users, listings, activeListings, openReports }) {
        $('#adm-summary-users').text(users.toLocaleString());
        $('#adm-summary-active').text(activeListings.toLocaleString());
        $('#adm-summary-reports').text(openReports.toLocaleString());

        $('#adm-count-reports').text(openReports);
        $('#adm-count-users').text(users);
        $('#adm-count-listings').text(listings);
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
        const item = moderationTabs.users.data?.items.find(u => u.id === userId);
        if (!item) return;
        const user = prepareUser(item);

        const isAdmin = user.role === 'Admin';
        $('#adm-user-modal-title').text(`Account Details — ${user.name}`);
        $('#adm-user-modal-body').html(`
            <div class="adm-modal-box adm-user-cell">
                ${avatarMarkup(user.name, user.photo_url, isAdmin ? 'adm-user-avatar adm-user-avatar-lg adm-user-avatar-admin' : 'adm-user-avatar adm-user-avatar-lg')}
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
                    <span class="text-xl font-bold text-white adm-tabular">${user.listingCount}</span>
                </div>
                <div class="adm-modal-box">
                    <span class="text-xs text-slate-400 block">Recorded Warnings</span>
                    <span class="text-xl font-bold text-white adm-tabular">${user.warnings}</span>
                </div>
            </div>

            ${user.note ? `<div class="adm-modal-box text-xs text-slate-300"><strong class="text-slate-200 block mb-1">Latest Moderation Note:</strong>${escapeHtml(user.note)}</div>` : ''}

            <div>
                <h4 class="adm-modal-label">Listing Activity</h4>
                <div id="adm-user-listing-activity">
                    ${user.listingCount ? '' : '<p class="text-xs text-slate-400">No active or past listings on record.</p>'}
                </div>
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
        if (user.listingCount) void loadUserListingActivity(user.id, 1);
    }

    async function loadUserListingActivity(userId, page) {
        activityRequest?.abort();
        const controller = new AbortController();
        activityRequest = controller;
        const $activity = $('#adm-user-listing-activity');
        $activity.text('Loading listing activity…');
        try {
            const { data } = await request('admin_moderation_page', {
                query: { tab: 'listings', page, user_id: userId },
                signal: controller.signal,
            });
            if (controller.signal.aborted) return;
            const lastPage = Math.max(1, Math.ceil(data.total / moderationPageSize));
            if (page > lastPage) {
                void loadUserListingActivity(userId, lastPage);
                return;
            }
            if (!data.items.length) {
                $activity.text('No active or past listings on record.');
                return;
            }
            $activity.html(`
                <div class="space-y-2">
                    ${data.items.map(listing => `
                        <div class="adm-modal-list-row">
                            <span class="font-semibold text-white truncate">${escapeHtml(listing.title)}</span>
                            <div class="flex items-center gap-2 flex-shrink-0">
                                <span class="text-slate-300 adm-tabular">${escapeHtml(formatPrice(listing.price))}</span>
                                ${statusBadgeHtml(listing.status)}
                            </div>
                        </div>
                    `).join('')}
                </div>
                ${lastPage > 1 ? `
                    <div class="flex flex-wrap items-center gap-2 mt-3">
                        ${page > 1 ? `<button type="button" class="adm-btn adm-btn-neutral" data-activity-page="${page - 1}">Previous listings</button>` : ''}
                        <span class="text-xs text-slate-300">Page ${page} of ${lastPage}</span>
                        ${page < lastPage ? `<button type="button" class="adm-btn adm-btn-neutral" data-activity-page="${page + 1}">Next listings</button>` : ''}
                    </div>
                ` : ''}
            `);
            $activity.find('[data-activity-page]').on('click', function () {
                void loadUserListingActivity(userId, Number(this.dataset.activityPage));
            });
        } catch (error) {
            if (!controller.signal.aborted) $activity.text(error.message);
        } finally {
            if (activityRequest === controller) activityRequest = null;
        }
    }

    function openReportModal(reportId) {
        const item = moderationTabs.reports.data?.items.find(r => String(r.id) === reportId);
        if (!item) return;
        const report = prepareReport(item);
        const { targetListing, targetUser } = report;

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
            if (targetUser && targetUser.role !== 'admin') {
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
    function changeModerationPage(step) {
        const tab = moderationTabs[activeTab];
        if (!tab?.data) return;
        const page = tab.page + step;
        if (page < 1 || page > Math.ceil(tab.data.total / moderationPageSize)) return;
        tab.page = page;
        tab.data = null;
        void loadModerationPage();
    }
    $previousPage.on('click', () => changeModerationPage(-1));
    $nextPage.on('click', () => changeModerationPage(1));

    for (const [tabName, filterName] of [['reports', 'report'], ['users', 'user'], ['listings', 'listing']]) {
        const tab = moderationTabs[tabName];
        const $group = $(`#adm-${filterName}-status-filters`);
        $group.on('click', '.adm-pill-btn', function () {
            if (this === $group.find('.adm-pill-active')[0]) return;
            tab.status = $(this).attr(`data-${filterName}-status`);
            tab.page = 1;
            tab.data = null;
            $group.find('.adm-pill-active').removeClass('adm-pill-active');
            $(this).addClass('adm-pill-active');
            positionFilterSlider($group, true);
            void loadModerationPage();
        });
        $(`#adm-${tabName}-search`).on('input', function () {
            tab.search = $(this).val() || '';
            tab.page = 1;
            tab.data = null;
            cancelModerationLoad();
            $pagination.addClass('hidden');
            searchTimer = setTimeout(() => void loadModerationPage(), 250);
        });
    }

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
        const user = moderationTabs.users.data?.items.find(item => item.id === userId);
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
        const listing = moderationTabs.listings.data?.items.find(item => item.id === Number(this.dataset.listingId));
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
            closeModal('adm-inquiry-modal');
        }
    });

    $('#adm-toast-close').on('click', () => $toast.addClass('hidden'));
    $refreshInquiries.on('click', () => void loadContactInquiries());
    $olderInquiries.on('click', () => void loadContactInquiries(true));
    $maintRefresh.on('click', () => void loadMaintenanceOverview());
    $maintPurge.on('click', () => {
        openConfirmModal({
            heading: 'Purge expired signup verifications?',
            message: 'This will permanently delete expired pending registration records.',
            confirmLabel: 'Purge expired records',
            confirmClass: 'adm-btn-danger',
            onConfirm: () => runPurgeExpiredRegistrations(),
        });
    });
    window.addEventListener('pagehide', () => {
        clearContactInquiries();
        clearMaintenanceData();
        cancelModerationLoad();
        invalidateModerationPages();
        closeModal('adm-user-modal');
        closeModal('adm-report-modal');
        closeModal('adm-confirm-modal');
    });
    window.addEventListener('pageshow', event => {
        if (!event.persisted) return;
        if (activeTab === 'inquiries') void loadContactInquiries();
        else if (activeTab === 'maintenance') void loadMaintenanceOverview();
        else void loadModerationPage();
    });
    window.addEventListener('storage', event => {
        if (event.key !== SESSION_CHANGE_KEY) return;
        clearContactInquiries();
        clearMaintenanceData();
        cancelModerationLoad();
        invalidateModerationPages();
        closeModal('adm-user-modal');
        closeModal('adm-report-modal');
        closeModal('adm-confirm-modal');
        $('#adm-user-modal-body, #adm-report-modal-body, #adm-summary dd').empty();
        $pagination.addClass('hidden');
        if (activeTab === 'inquiries') $inquiriesStatus.text('Your session changed. Refresh to check access.');
        else if (activeTab === 'maintenance') $maintStatus.text('Your session changed. Refresh to check access.');
        else $moderationStatus.text('Your session changed. Reload to check access.');
    });

    $(window).on('resize', () => {
        positionTabPill(false);
        positionVisibleFilterSliders(false);
    });

    void loadModerationPage();
    requestAnimationFrame(() => {
        positionTabPill(false);
        positionVisibleFilterSliders(false);
    });
}
