/**
 * @file public/js/pages/contact.js
 * @job Support / Contact form with dependent animated dropdowns and AJAX submission
 * @dedicated-to `public/contact.php` (`body[data-page="contact"]`)
 *
 * Manages:
 * - Loading support categories and category-specific issues from `api.php?action=support_data`
 *   with `AbortController` cancellation for superseded issue requests
 * - Custom animated dropdown widgets (`#category-dropdown-wrapper`, `#issue-dropdown-wrapper`)
 *   synced to `#support-category` and `#support-issue`
 * - Validating and submitting `#contact-form` to `api.php?action=contact`, toggling button
 *   loading spinner state, and showing dismissible feedback alerts (`#alert-box`)
 */

import { request } from '../core/api.js';

function fillSelect($select, items, placeholder) {
    $select.empty().append($('<option>').val('').text(placeholder));
    items.forEach(item => $('<option>').val(item).text(item).appendTo($select));
    $select.prop('disabled', items.length === 0);
}

function showAlert(success, message) {
    const successClasses = 'bg-green-900/40 border-green-500 text-green-300';
    const errorClasses = 'bg-red-900/40 border-red-500 text-red-300';
    $('#alert-box').removeClass(successClasses + ' ' + errorClasses + ' hidden')
        .addClass(success ? successClasses : errorClasses);
    $('#alert-icon').attr('class', success
        ? 'fas fa-check-circle text-lg text-green-400'
        : 'fas fa-exclamation-triangle text-lg text-red-400');
    $('#alert-message').text(message);
}

const supportData = (fields, signal) => request('support_data', {
    method: 'POST',
    body: new URLSearchParams(fields),
    signal,
});

/**
 * Initializes the support contact form and dependent dropdowns on `contact.php`.
 */
export async function initContact() {
    const $category = $('#support-category');
    const $issue = $('#support-issue');
    const $alert = $('#alert-box');
    let activeRequest;

    function createAnimatedSelect({ $select, $wrapper, $btn, $label, $arrow, $menu, onBeforeOpen }) {
        let items = [];
        let open = false;
        let currentPlaceholder = '';

        function renderOptions(animateReveal = false) {
            const selectedVal = $select.val() || '';
            $menu.empty();

            if (!items.length) {
                $menu.append('<div class="px-4 py-3 text-sm text-slate-400 text-center">No options available</div>');
                return;
            }

            items.forEach((item, idx) => {
                const isSelected = item === selectedVal;
                const $opt = $('<div>')
                    .attr({ role: 'option', 'data-value': item, 'aria-selected': isSelected ? 'true' : 'false' })
                    .addClass('contact-option ' + (isSelected ? 'bg-slate-700/70 text-white font-medium' : 'text-slate-300 hover:bg-slate-700/80 hover:text-white'))
                    .append($('<span class="truncate">').text(item));
                if (isSelected) {
                    $opt.append($('<i class="fas fa-check text-xs text-brand flex-shrink-0">'));
                }
                if (animateReveal && idx < 6) {
                    $opt.addClass('contact-option-reveal').css('animation-delay', (idx * 35) + 'ms');
                }
                $menu.append($opt);
            });
        }

        function close() {
            if (!open) return;
            $menu.removeClass('contact-menu-open');
            $btn.removeClass('contact-btn-open').attr('aria-expanded', 'false');
            $arrow.removeClass('rotate-180 text-brand').addClass('text-slate-400');
            open = false;
        }

        function openMenu() {
            if (open || $btn.prop('disabled')) return;
            if (onBeforeOpen) onBeforeOpen();
            renderOptions(true);
            if ($menu[0]) $menu[0].scrollTop = 0;
            $menu.addClass('contact-menu-open');
            $btn.addClass('contact-btn-open').attr('aria-expanded', 'true');
            $arrow.addClass('rotate-180 text-brand').removeClass('text-slate-400');
            open = true;
        }

        function setItems(newItems, placeholder) {
            items = Array.isArray(newItems) ? newItems : [];
            currentPlaceholder = placeholder;
            fillSelect($select, items, placeholder);
            $label.text(placeholder).removeClass('text-white').addClass('text-slate-400');
            $btn.prop('disabled', items.length === 0);
            close();
        }

        function reset() {
            $select.val('');
            $label.text(currentPlaceholder).removeClass('text-white').addClass('text-slate-400');
            close();
        }

        if ($btn.length && $menu.length) {
            $btn.on('click', function (e) {
                e.stopPropagation();
                if (open) close();
                else openMenu();
            });

            $menu.on('click', '.contact-option', function (e) {
                e.stopPropagation();
                const val = $(this).attr('data-value') || '';
                $label.text(val).removeClass('text-slate-400').addClass('text-white');
                close();
                if ($select.val() !== val) {
                    $select.val(val).trigger('change');
                }
            });

            $(document).on('click', function (e) {
                if (!$(e.target).closest($wrapper).length) close();
            });

            $(document).on('keydown', function (e) {
                if (e.key === 'Escape' && open) close();
            });
        }

        return { setItems, close, reset };
    }

    let issueSelect;
    const categorySelect = createAnimatedSelect({
        $select: $category,
        $wrapper: $('#category-dropdown-wrapper'),
        $btn: $('#support-category-btn'),
        $label: $('#support-category-label'),
        $arrow: $('#support-category-arrow'),
        $menu: $('#support-category-menu'),
        onBeforeOpen: () => issueSelect?.close(),
    });

    issueSelect = createAnimatedSelect({
        $select: $issue,
        $wrapper: $('#issue-dropdown-wrapper'),
        $btn: $('#support-issue-btn'),
        $label: $('#support-issue-label'),
        $arrow: $('#support-issue-arrow'),
        $menu: $('#support-issue-menu'),
        onBeforeOpen: () => categorySelect.close(),
    });

    $('#alert-close').on('click', () => $alert.addClass('hidden'));

    $category.on('change', async function () {
        activeRequest?.abort();
        const category = this.value;
        if (!category) {
            issueSelect.setItems([], 'Select category first');
            return;
        }

        const controller = new AbortController();
        activeRequest = controller;
        issueSelect.setItems([], 'Loading issues...');
        try {
            const { items } = await supportData({ type: 'issues', category }, controller.signal);
            if (!controller.signal.aborted) issueSelect.setItems(items, 'Select Specific Issue...');
        } catch {
            if (!controller.signal.aborted) issueSelect.setItems([], 'Error loading issues');
        }
    });

    $('#contact-form').on('submit', async function (event) {
        event.preventDefault();
        if (!$category.val()) {
            showAlert(false, 'Please select a support category.');
            return;
        }
        if (!$issue.val()) {
            showAlert(false, 'Please select a specific issue.');
            return;
        }
        $alert.addClass('hidden');
        const $button = $('#submit-btn').prop('disabled', true);
        const $spinner = $('#submit-spinner').removeClass('hidden');
        const $icon = $('#submit-icon').addClass('hidden');
        const $text = $('#submit-text').text('Sending Message...');

        try {
            const result = await request('contact', { method: 'POST', body: new FormData(this) });
            activeRequest?.abort();
            this.reset();
            categorySelect.reset();
            issueSelect.setItems([], 'Select category first');
            showAlert(true, result.message);
        } catch (error) {
            showAlert(false, error.message || 'Failed to connect to server. Please try again later.');
        } finally {
            $button.prop('disabled', false);
            $spinner.addClass('hidden');
            $icon.removeClass('hidden');
            $text.text('Send Message');
        }
    });

    try {
        const { items } = await supportData({ type: 'categories' });
        categorySelect.setItems(items, 'Select Category...');
    } catch {
        categorySelect.setItems([], 'Error loading categories');
    }
}
