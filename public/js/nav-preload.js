/**
 * @file public/js/nav-preload.js
 * @job Synchronous pre-paint navigation hydration to eliminate "Login / Register" flash for signed-in users
 * @dedicated-to Loaded inline-adjacent right after `</nav>` by `site_navigation()` in `app/layout.php`
 *
 * Reads a lightweight display hint (`name`, `role`) cached in `localStorage` by `components/navigation.js`.
 * Real session authority always remains on the server (`api.php?action=session`): `navigation.js`
 * immediately upgrades the preloaded shell with interactive handlers or reverts to guest state if the
 * server session has expired.
 */
(function () {
    'use strict';

    var HINT_KEY = 'rigmarket.nav-user-hint';

    try {
        var params = new URLSearchParams(window.location.search);
        if (params.get('logout') === 'success') {
            window.localStorage.removeItem(HINT_KEY);
            return;
        }

        var desktopActions = document.getElementById('nav-actions');
        var desktopLogin = desktopActions ? desktopActions.querySelector('a[href="login.php"]') : null;
        var mobileMenu = document.getElementById('mobile-menu');
        var mobileLogin = mobileMenu ? mobileMenu.querySelector('a[href="login.php"]') : null;

        if (params.get('login') === 'success') {
            if (desktopLogin) desktopLogin.classList.add('rm-hidden-preload');
            if (mobileLogin) mobileLogin.classList.add('rm-hidden-preload');
            return;
        }

        var raw = window.localStorage.getItem(HINT_KEY);
        if (!raw) return;

        var hint = JSON.parse(raw);
        if (!hint || typeof hint.name !== 'string' || !hint.name.trim()) return;

        var name = hint.name.trim();
        var initial = name.charAt(0).toUpperCase();

        if (desktopActions && desktopLogin) {
            desktopLogin.classList.add('rm-hidden-preload');

            var listingLink = document.createElement('a');
            listingLink.href = 'listing.php';
            listingLink.className = 'rm-nav-cta';
            listingLink.setAttribute('data-nav-preloaded', 'true');
            listingLink.innerHTML = '<i class="fas fa-plus-circle text-xs"></i><span>Make a Listing</span>';

            var userWrap = document.createElement('div');
            userWrap.className = 'relative';
            userWrap.setAttribute('data-nav-preloaded', 'true');

            var userBtn = document.createElement('button');
            userBtn.type = 'button';
            userBtn.className = 'rm-user-btn';
            userBtn.setAttribute('aria-haspopup', 'menu');
            userBtn.setAttribute('aria-expanded', 'false');

            var avatar = document.createElement('span');
            avatar.className = 'rm-user-avatar';
            avatar.textContent = initial;

            var label = document.createElement('span');
            label.className = 'rm-user-name';
            label.textContent = name;

            var arrow = document.createElement('i');
            arrow.className = 'fas fa-chevron-down text-xs text-slate-400';

            userBtn.appendChild(avatar);
            userBtn.appendChild(label);
            userBtn.appendChild(arrow);
            userWrap.appendChild(userBtn);

            desktopActions.appendChild(listingLink);
            desktopActions.appendChild(userWrap);
        }

        if (mobileLogin) {
            mobileLogin.classList.add('rm-hidden-preload');
        }
    } catch (_) {
        // Ignore storage or DOM errors; navigation.js will hydrate normally after session check.
    }
})();
