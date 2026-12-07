import { request } from '../core/api.js';

export function initReportDialog(button, getTarget) {
    const form = document.querySelector('#marketplace-report-form');
    const dialog = document.querySelector('#marketplace-report-dialog');
    const errorMessage = document.querySelector('#marketplace-report-error');
    const loginLink = document.querySelector('#marketplace-report-login');
    const kindField = document.querySelector('#marketplace-report-kind-field');
    const submitButton = form.querySelector('[type="submit"]');
    let target;

    button.addEventListener('click', () => {
        target = getTarget();
        if (!target) return;
        form.reset();
        kindField.classList.toggle('hidden', Boolean(target.conversationId));
        form.elements.kind.querySelector('[value="user_report"]').disabled = !target.sellerId;
        errorMessage.textContent = '';
        loginLink.classList.add('hidden');
        dialog.showModal();
    });
    document.querySelector('#marketplace-report-cancel').addEventListener('click', () => dialog.close());

    form.addEventListener('submit', async event => {
        event.preventDefault();
        if (submitButton.disabled) return;
        const reason = form.elements.reason.value.trim();
        const report = target.conversationId
            ? { conversation_id: target.conversationId, kind: 'user_report' }
            : { listing_id: target.listingId, kind: form.elements.kind.value };
        if (!reason) {
            errorMessage.textContent = 'Enter a reason for the report.';
            return;
        }

        submitButton.disabled = true;
        errorMessage.textContent = '';
        loginLink.classList.add('hidden');
        try {
            const { token } = await request('report_token');
            await request('submit_moderation_report', {
                method: 'POST',
                headers: { 'Content-Type': 'application/json', 'X-CSRF-Token': token },
                body: JSON.stringify({ ...report, reason }),
            });
            dialog.close();
            form.reset();
            document.querySelector('#marketplace-report-status').textContent = 'Report submitted for review.';
        } catch (error) {
            if (error.status === 401) {
                loginLink.classList.remove('hidden');
            } else {
                errorMessage.textContent = error.message;
            }
        } finally {
            submitButton.disabled = false;
        }
    });
}
