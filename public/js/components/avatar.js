import { escapeHtml } from '../core/api.js';

export function avatarContents(name, photoUrl) {
    const initial = escapeHtml(Array.from(String(name ?? '').trim())[0]?.toUpperCase() || '?');
    const photo = photoUrl
        ? '<img class="rm-avatar-photo" src="' + escapeHtml(photoUrl) + '" alt="" loading="lazy" decoding="async">'
        : '';
    return initial + photo;
}

export function avatarMarkup(name, photoUrl, style = 'rm-user-avatar') {
    return '<span class="rm-avatar ' + escapeHtml(style) + '" aria-hidden="true">'
        + avatarContents(name, photoUrl) + '</span>';
}

export function initAvatarFallbacks() {
    document.addEventListener('error', event => {
        if (event.target instanceof HTMLImageElement && event.target.classList.contains('rm-avatar-photo')) {
            event.target.remove();
        }
    }, true);
}
