/**
 * @file public/js/core/api.js
 * @job API client, session state, CSRF listing mutations, and core utilities
 * @dedicated-to Shared across all RigMarket PH pages (loaded via app.js and page modules)
 *
 * Manages:
 * - Centralized JSON requests to `public/api.php` with standardized error handling
 * - Cached user session retrieval (`api.php?action=session`)
 * - Cross-tab session change storage key (`SESSION_CHANGE_KEY`)
 * - Authenticated CSRF-protected POST mutations for listing management
 * - UUID v4 generation for idempotent chat messages and cross-tab tokens
 * - Safe HTML entity escaping for dynamically rendered markup
 */

/** localStorage key used to notify other open tabs when a user signs in or out. */
export const SESSION_CHANGE_KEY = 'rigmarket.session-change';

const HTML_ENTITIES = { '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' };

let sessionPromise;

/**
 * Sends a request to `api.php` for a given action and validates the JSON response.
 */
export async function request(action, { query = {}, ...options } = {}) {
    const url = new URL('api.php', window.location.href);
    url.search = new URLSearchParams({ action, ...query });
    const response = await fetch(url, options);
    const result = await response.json();

    if (!response.ok || !result.ok) {
        const error = new Error(result.message || 'The request could not be completed.');
        error.status = response.status;
        error.code = result.code;
        throw error;
    }

    return result;
}

/**
 * Fetches and caches the currently authenticated user session, or null for guests.
 */
export function getSession() {
    sessionPromise ??= request('session').then(result => result.user).catch(() => null);
    return sessionPromise;
}

/**
 * Sends a CSRF-protected JSON POST request for seller listing mutations
 * (update status, update listing details, delete listing).
 */
export function listingMutation(action, data) {
    return request(action, {
        method: 'POST',
        headers: {
            'Content-Type': 'application/json',
            'X-CSRF-Token': document.body.dataset.listingCsrf,
        },
        body: JSON.stringify(data),
    });
}

/**
 * Generates a RFC 4122 v4 UUID (falls back to crypto.getRandomValues on plain HTTP hosts).
 */
export function generateClientId() {
    if (crypto.randomUUID) return crypto.randomUUID();
    const bytes = crypto.getRandomValues(new Uint8Array(16));
    bytes[6] = (bytes[6] & 15) | 64;
    bytes[8] = (bytes[8] & 63) | 128;
    const hex = Array.from(bytes, byte => byte.toString(16).padStart(2, '0')).join('');
    return [hex.slice(0, 8), hex.slice(8, 12), hex.slice(12, 16), hex.slice(16, 20), hex.slice(20)].join('-');
}

/**
 * Escapes special HTML characters to prevent XSS in template strings.
 */
export function escapeHtml(value) {
    return String(value ?? '').replace(/[&<>"']/g, character => HTML_ENTITIES[character]);
}
