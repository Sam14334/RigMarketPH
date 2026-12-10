import { request, SESSION_CHANGE_KEY } from '../core/api.js';
import { avatarMarkup } from './avatar.js';

export function initListingReservation(product, user, { onStatusChange, openOnLoad = false }) {
    if (user?.account_status !== 'Active' || !product.user_id) return;

    const section = document.querySelector('#listing-reservation');
    const summary = document.querySelector('#listing-reservation-summary');
    const manage = document.querySelector('#manage-reservation');
    const dialog = document.querySelector('#reservation-dialog');
    const form = document.querySelector('#reservation-form');
    const title = document.querySelector('#reservation-dialog-title');
    const choices = document.querySelector('#reservation-choices');
    const candidates = document.querySelector('#reservation-candidates');
    const unassigned = document.querySelector('#reservation-unassigned');
    const unassignedRadio = unassigned.querySelector('input');
    const progress = document.querySelector('#reservation-dialog-status');
    const error = document.querySelector('#reservation-dialog-error');
    const feedback = document.querySelector('#listing-reservation-feedback');
    const more = document.querySelector('#reservation-more');
    const cancel = document.querySelector('#reservation-cancel');
    const confirm = document.querySelector('#reservation-confirm');
    const headers = { 'X-Offer-Viewer': String(user.id) };
    const productQuery = { product_id: product.id };
    let context;
    let contextRequest;
    let picker;
    let token;
    let invalidated = false;

    function renderContext(data) {
        context = data;
        onStatusChange(data.status);
        manage.classList.toggle('hidden', !data.can_manage);
        manage.textContent = data.status === 'Available' ? 'Reserve for a buyer' : data.buyer_name ? 'Change buyer' : 'Assign buyer';
        const text = data.reserved_for_you ? 'Reserved for you'
            : data.can_manage && data.status === 'Reserved'
                ? data.buyer_name ? 'Reserved for ' + data.buyer_name : 'Reserved · No buyer assigned'
                : '';
        summary.textContent = text;
        summary.classList.toggle('hidden', !text);
        section.classList.toggle('hidden', !data.can_manage && !text);
    }

    function clearPicker() {
        picker?.controller.abort();
        picker = null;
        form.reset();
        candidates.replaceChildren();
        error.textContent = '';
        if (dialog.open) dialog.close();
    }

    function clearPrivate() {
        contextRequest?.abort();
        contextRequest = null;
        context = null;
        section.classList.add('hidden');
        summary.textContent = '';
        feedback.textContent = '';
        clearPicker();
    }

    function invalidate() {
        invalidated = true;
        clearPrivate();
    }

    async function refreshContext() {
        contextRequest?.abort();
        const controller = new AbortController();
        contextRequest = controller;
        try {
            const { data } = await request('listing_reservation', {
                query: productQuery,
                headers,
                cache: 'no-store',
                signal: controller.signal,
            });
            if (invalidated || contextRequest !== controller || document.hidden) return;
            renderContext(data);
            if (openOnLoad && data.can_manage) {
                openOnLoad = false;
                const url = new URL(window.location.href);
                url.searchParams.delete('reserve');
                window.history.replaceState(null, '', url);
                openPicker();
            }
        } catch (failure) {
            if (contextRequest !== controller || controller.signal.aborted) return;
            if (failure.status === 401 || failure.status === 403) invalidate();
            else clearPrivate();
        } finally {
            if (contextRequest === controller) contextRequest = null;
        }
    }

    function syncButtons() {
        const selected = form.querySelector('input[name="reservation-buyer"]:checked');
        choices.disabled = picker.saving;
        cancel.disabled = picker.saving;
        confirm.disabled = picker.saving || !selected;
        more.disabled = picker.loading || picker.saving;
    }

    function buyerChoice(buyer) {
        const label = document.createElement('label');
        label.className = 'flex items-center gap-2 rounded-lg border border-slate-600 p-3';
        const radio = document.createElement('input');
        radio.type = 'radio';
        radio.name = 'reservation-buyer';
        radio.value = buyer.conversation_id;
        radio.required = true;
        const name = document.createElement('span');
        name.className = 'min-w-0 break-words';
        name.textContent = buyer.buyer_name;
        label.append(radio, $(avatarMarkup(buyer.buyer_name, buyer.photo_url))[0], name);
        return label;
    }

    async function loadCandidates(scope) {
        if (picker !== scope || scope.loading || scope.saving) return;

        scope.loading = true;
        syncButtons();
        error.textContent = '';
        progress.textContent = 'Loading buyers…';
        try {
            const query = { ...productQuery };
            if (scope.beforeId !== null) {
                query.before_id = scope.beforeId;
                query.snapshot_id = scope.snapshotId;
            }
            const { data } = await request('listing_reservation_candidates', {
                query,
                headers,
                signal: scope.controller.signal,
            });
            if (picker !== scope) return;

            candidates.append(...data.items.map(buyerChoice));
            scope.beforeId = data.next_before_id;
            scope.snapshotId = data.snapshot_id;
            more.textContent = 'Load more';
            more.classList.toggle('hidden', scope.beforeId === null);
            progress.textContent = candidates.childElementCount ? '' : 'No eligible conversations for this listing yet.';
        } catch (failure) {
            if (picker !== scope) return;
            if (failure.status === 401 || failure.status === 403) {
                invalidate();
                return;
            }
            progress.textContent = '';
            error.textContent = failure.message;
            more.textContent = 'Retry';
            more.classList.remove('hidden');
        } finally {
            if (picker === scope) {
                scope.loading = false;
                syncButtons();
            }
        }
    }

    function openPicker() {
        if (!context?.can_manage || dialog.open || invalidated) return;

        const allowUnassigned = context.status === 'Available';
        picker = { controller: new AbortController(), beforeId: null, snapshotId: null, context };
        title.textContent = manage.textContent;
        feedback.textContent = '';
        unassigned.classList.toggle('hidden', !allowUnassigned);
        unassignedRadio.disabled = !allowUnassigned;
        more.classList.add('hidden');
        dialog.showModal();
        void loadCandidates(picker);
    }

    async function saveReservation(scope, selected) {
        scope.saving = true;
        error.textContent = '';
        syncButtons();
        try {
            token ??= (await request('offer_token', { method: 'POST', headers, signal: scope.controller.signal })).token;
            if (picker !== scope) return;
            const { data } = await request('reserve_listing', {
                method: 'POST',
                headers: { ...headers, 'Content-Type': 'application/json', 'X-CSRF-Token': token },
                body: JSON.stringify({
                    product_id: product.id,
                    conversation_id: selected.value || null,
                    expected_status: scope.context.status,
                    expected_revision: scope.context.revision,
                }),
                signal: scope.controller.signal,
            });
            if (picker !== scope) return;
            clearPicker();
            renderContext(data);
            manage.focus();
        } catch (failure) {
            if (picker !== scope) return;
            if (failure.status === 401 || failure.status === 403) {
                invalidate();
            } else if (failure.status === 409) {
                clearPrivate();
                await refreshContext();
                if (context?.can_manage) {
                    feedback.textContent = failure.message;
                    manage.focus();
                }
            } else {
                error.textContent = failure.message;
            }
        } finally {
            if (picker === scope) {
                scope.saving = false;
                syncButtons();
            }
        }
    }

    manage.addEventListener('click', openPicker);
    more.addEventListener('click', () => { if (picker) void loadCandidates(picker); });
    cancel.addEventListener('click', clearPicker);
    dialog.addEventListener('cancel', event => {
        if (picker?.saving) event.preventDefault();
    });
    dialog.addEventListener('close', () => { if (!dialog.open) clearPicker(); });
    form.addEventListener('change', () => { if (picker) syncButtons(); });
    form.addEventListener('submit', event => {
        event.preventDefault();
        const selected = form.querySelector('input[name="reservation-buyer"]:checked');
        if (picker && !picker.saving && selected) void saveReservation(picker, selected);
    });
    window.addEventListener('storage', event => { if (event.key === SESSION_CHANGE_KEY) invalidate(); });
    window.addEventListener('pagehide', clearPrivate);
    window.addEventListener('pageshow', event => {
        if (event.persisted && !invalidated) void refreshContext();
    });
    document.addEventListener('visibilitychange', () => {
        if (document.hidden) clearPrivate();
        else if (!invalidated) void refreshContext();
    });

    if (!document.hidden) void refreshContext();
}
