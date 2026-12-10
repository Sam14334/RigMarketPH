/**
 * @file public/js/components/navigation.js
 * @job Top navigation bar, mobile drawer toggle, and authenticated user menu
 * @dedicated-to All pages rendering `site_navigation()` from `app/layout.php`
 *               (also called by `pages/chat.js` after viewer session verification)
 *
 * Manages:
 * - Mobile navigation menu slide toggle (`#mobile-menu-btn` -> `#mobile-menu`)
 * - Replacing guest "Login / Register" links with the signed-in user's avatar dropdown,
 *   "Make a Listing" CTA, role-gated Admin link, and logout form on desktop and mobile
 * - Outside-click and Escape-key dismissal for `#nav-user-dropdown`
 */

import { avatarMarkup } from './avatar.js';

const NAV_USER_HINT_KEY = 'rigmarket.nav-user-hint';

function saveNavUserHint(user) {
    try {
        window.localStorage.setItem(NAV_USER_HINT_KEY, JSON.stringify({
            name: String(user.name || ''),
            role: String(user.role || 'user'),
        }));
    } catch {
        // Ignore storage failures in restricted browsing modes.
    }
}

export function clearNavUserHint() {
    try {
        window.localStorage.removeItem(NAV_USER_HINT_KEY);
    } catch {
        // Ignore storage failures.
    }
}

/**
 * Reverts any preloaded user shell back to the guest "Login / Register" button when
 * the server confirms there is no active authenticated session.
 */
export function syncGuestNavigation() {
    clearNavUserHint();
    $('#desktop-menu [data-nav-preloaded]').remove();
    $('#desktop-menu a[href="login.php"]').removeClass('rm-hidden-preload').css('display', '');
    $('#mobile-menu a[href="login.php"]').removeClass('rm-hidden-preload').css('display', '');
}

function logoutForm(buttonClass, iconClass = '') {
    const $btn = $('<button type="submit">').addClass(buttonClass);
    if (iconClass) {
        $btn.append($('<i>').addClass(`fas ${iconClass} text-xs w-4 text-center`), $('<span>').text('Logout'));
    } else {
        $btn.text('Logout');
    }
    return $('<form method="post" action="process.php">')
        .on('submit', clearNavUserHint)
        .append(
            $('<input type="hidden" name="action" value="logout">'),
            $btn
        );
}

function initNavPill() {
    const $linksWrap = $('.rm-nav-links');
    const $pill = $('#rm-nav-pill');
    if (!$linksWrap.length || !$pill.length) return;

    const $links = $linksWrap.find('.rm-nav-link');
    const currentPageLink = $links.filter('[aria-current="page"]')[0];
    let highlightedLink = currentPageLink;

    function highlight(link, animate = false) {
        highlightedLink = link;
        $links.removeClass('rm-nav-link-active');
        $linksWrap.toggleClass('rm-nav-has-pill', Boolean(link));
        $pill.css('transition', animate ? '' : 'none');
        if (!link) {
            $pill.css('opacity', '');
            return;
        }
        $(link).addClass('rm-nav-link-active');
        $pill.css({
            transform: `translateX(${link.offsetLeft}px)`,
            width: `${link.offsetWidth}px`,
            opacity: '1'
        });
    }

    highlight(currentPageLink);
    $(window).on('resize', () => highlight(highlightedLink));
    window.addEventListener('pageshow', event => {
        if (event.persisted) highlight(currentPageLink);
    });
    $linksWrap.on('click', '.rm-nav-link', function (e) {
        if (e.isDefaultPrevented() || e.metaKey || e.ctrlKey || e.shiftKey || e.altKey || e.button !== 0
            || this === highlightedLink) return;
        highlight(this, true);
    });
}

function initPageTransitions() {
    const prefersReduced = window.matchMedia('(prefers-reduced-motion: reduce)').matches;
    let navigating = false;
    window.addEventListener('pageshow', () => {
        navigating = false;
        document.body.classList.remove('rm-page-leaving');
    });
    if (prefersReduced) return;

    $(document).on('click', 'a[href]', function (e) {
        // Header tabs already animate on click, so let navigation start immediately.
        if (this.classList.contains('rm-nav-link') || navigating || e.isDefaultPrevented()) return;
        if (e.metaKey || e.ctrlKey || e.shiftKey || e.altKey || e.button !== 0) return;

        const targetAttr = (this.getAttribute('target') || '').toLowerCase();
        if (targetAttr && targetAttr !== '_self') return;
        if (this.hasAttribute('download')) return;

        const rawHref = (this.getAttribute('href') || '').trim();
        if (!rawHref || rawHref.startsWith('#') || rawHref.startsWith('javascript:')
            || rawHref.startsWith('mailto:') || rawHref.startsWith('tel:')) {
            return;
        }

        let targetUrl;
        try {
            targetUrl = new URL(this.href, window.location.href);
        } catch {
            return;
        }

        if (targetUrl.origin !== window.location.origin) return;
        if (targetUrl.pathname === window.location.pathname && targetUrl.search === window.location.search) {
            return;
        }

        navigating = true;
        e.preventDefault();
        document.body.classList.add('rm-page-leaving');
        window.setTimeout(() => {
            window.location.href = targetUrl.href;
        }, 135);
    });
}

/**
 * Binds global navigation bar interactions (mobile menu drawer toggle, sliding active pill, and page fade transitions).
 */
export function initNavigation() {
    initNavPill();
    initPageTransitions();
    $('#mobile-menu-btn').on('click', function () {
        const $btn = $(this);
        $('#mobile-menu').slideToggle('fast', function () {
            $btn.attr('aria-expanded', $(this).is(':visible') ? 'true' : 'false');
        });
    });
}

/**
 * Upgrades the desktop and mobile navigation bars once a logged-in user session is confirmed.
 */
export function updateNavigation(user) {
    if (!user) {
        syncGuestNavigation();
        return;
    }
    saveNavUserHint(user);

    const desktopMenu = $('#desktop-menu');
    desktopMenu.find('[data-nav-preloaded]').remove();
    const desktopLogin = desktopMenu.find('a[href="login.php"]');
    if (!desktopLogin.length) return;

    const currentPage = document.body.dataset.page || '';
    const messagesActive = currentPage === 'chat';
    const offersActive = currentPage === 'offers';
    const profileActive = currentPage === 'profile';
    const myListingsActive = currentPage === 'my-listings' || currentPage === 'my_listings' || window.location.pathname.endsWith('/my_listings.php');
    const adminActive = currentPage === 'admin' || window.location.pathname.endsWith('/admin.php');

    const dropdownLink = (href, iconClass, label, isActive) => {
        const $link = $('<a>').attr('href', href).attr('role', 'menuitem')
            .addClass('rm-dropdown-item' + (isActive ? ' rm-dropdown-item-active' : ''))
            .append($('<i>').addClass(`fas ${iconClass} text-xs w-4 text-center`), $('<span>').text(label));
        if (isActive) $link.attr('aria-current', 'page');
        return $link;
    };

    const $userDropdown = $('<div id="nav-user-dropdown" class="rm-user-dropdown" role="menu">').append(
        $('<div class="rm-dropdown-header">').append(
            $('<div class="rm-dropdown-header-row">').append(
                $('<span class="rm-dropdown-meta">Signed in as</span>'),
                user.role === 'admin'
                    ? $('<span class="rm-role-badge">Admin</span>')
                    : null
            ),
            $('<p class="rm-dropdown-username"></p>').text(user.name)
        ),
        dropdownLink('profile.php', 'fa-user', 'My Profile', profileActive),
        dropdownLink('my_listings.php', 'fa-list-ul', 'My Listings', myListingsActive),
        dropdownLink('chat.php', 'fa-comment-dots', 'Messages', messagesActive),
        dropdownLink('offers.php', 'fa-tags', 'Offers', offersActive),
        user.role === 'admin' ? dropdownLink('admin.php', 'fa-user-shield', 'Admin', adminActive) : null,
        $('<div class="border-t border-slate-700 my-1"></div>'),
        logoutForm('rm-dropdown-item rm-dropdown-danger', 'fa-sign-out-alt')
    );

    const $userBtn = $('<button type="button" id="nav-user-btn" class="rm-user-btn" aria-haspopup="menu" aria-expanded="false" aria-controls="nav-user-dropdown">').append(
        $(avatarMarkup(user.name, user.photo_url)),
        $('<span class="rm-user-name">').text(user.name),
        $('<i class="fas fa-chevron-down text-xs text-slate-400 transition-transform duration-200" data-user-arrow></i>')
    );

    const $userMenu = $('<div id="nav-user-menu" class="relative">').append($userBtn, $userDropdown);

    const $actions = $('<div class="rm-nav-actions">').append(
        $('<a href="listing.php" class="rm-nav-cta"><i class="fas fa-plus-circle text-xs"></i><span>Make a Listing</span></a>'),
        $userMenu
    );

    const closeUserDropdown = () => {
        $userDropdown.removeClass('rm-user-dropdown-open');
        $userBtn.removeClass('rm-user-btn-open').attr('aria-expanded', 'false');
        $userBtn.find('[data-user-arrow]').removeClass('rotate-180 text-brand').addClass('text-slate-400');
    };

    $userBtn.on('click', function (e) {
        e.stopPropagation();
        const isOpen = $userDropdown.hasClass('rm-user-dropdown-open');
        if (isOpen) {
            closeUserDropdown();
        } else {
            $userDropdown.addClass('rm-user-dropdown-open');
            $userBtn.addClass('rm-user-btn-open').attr('aria-expanded', 'true');
            $userBtn.find('[data-user-arrow]').addClass('rotate-180 text-brand').removeClass('text-slate-400');
        }
    });

    $(document).off('click.navUser keydown.navUser')
        .on('click.navUser', function (e) {
            if (!$(e.target).closest('#nav-user-menu').length) {
                closeUserDropdown();
            }
        })
        .on('keydown.navUser', function (e) {
            if (e.key === 'Escape') {
                closeUserDropdown();
            }
        });

    desktopLogin.replaceWith($actions.children());

    const mobileLogin = $('#mobile-menu a[href="login.php"]');
    const mobileAuthTarget = mobileLogin.parent('#mobile-nav-auth').length
        ? mobileLogin.parent('#mobile-nav-auth')
        : mobileLogin;
    const mobileNavLink = (href, iconClass, label, isActive) => {
        const $link = $('<a>').attr('href', href)
            .addClass('rm-mobile-nav-link' + (isActive ? ' rm-mobile-nav-link-active' : ''))
            .append($('<i>').addClass(`fas ${iconClass} text-xs w-4 text-center`), $('<span>').text(label));
        if (isActive) $link.attr('aria-current', 'page');
        return $link;
    };

    mobileAuthTarget.replaceWith(
        $('<div class="rm-mobile-user-card">').append(
            $(avatarMarkup(user.name, user.photo_url)),
            $('<div class="min-w-0 flex-1">').append(
                $('<div class="rm-dropdown-header-row">').append(
                    $('<p class="rm-dropdown-username"></p>').text(user.name),
                    user.role === 'admin' ? $('<span class="rm-role-badge">Admin</span>') : null
                ),
                $('<p class="rm-dropdown-meta">Signed in</p>')
            )
        ),
        $('<a href="listing.php" class="rm-nav-cta w-full justify-center mb-2"><i class="fas fa-plus-circle text-xs"></i><span>Make a Listing</span></a>'),
        mobileNavLink('profile.php', 'fa-user', 'My Profile', currentPage === 'profile'),
        mobileNavLink('my_listings.php', 'fa-list-ul', 'My Listings', myListingsActive),
        mobileNavLink('chat.php', 'fa-comment-dots', 'Messages', messagesActive),
        mobileNavLink('offers.php', 'fa-tags', 'Offers', offersActive),
        user.role === 'admin' ? mobileNavLink('admin.php', 'fa-user-shield', 'Admin', adminActive) : null,
        $('<div class="pt-2 mt-2 border-t border-slate-700"></div>').append(
            logoutForm('rm-dropdown-item rm-dropdown-danger justify-center', 'fa-sign-out-alt')
        )
    );
}
