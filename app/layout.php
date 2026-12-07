<?php
declare(strict_types=1);

function escape(string $text): string
{
    return htmlspecialchars($text, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}

function page_head(string $pageTitle): void
{
?>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>RigMarket PH - <?= escape($pageTitle) ?></title>
    <link rel="stylesheet" href="assets/site.css">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.0.0/css/all.min.css"
          integrity="sha512-9usAa10IRO0HhonpyAIVpjrylPvoDwiPUiKdWk5t3PyolY1cOd4DSE0Ga+ri4AuTroPR5aQvXU9xC6qOPnzFeg==" crossorigin="anonymous">
    <style>
        .rm-nav {
            background-color: rgba(15, 23, 42, 0.94);
            backdrop-filter: blur(10px);
            -webkit-backdrop-filter: blur(10px);
            border-bottom: 1px solid #1e293b;
            view-transition-name: rm-site-nav;
        }
        @view-transition {
            navigation: auto;
        }
        @keyframes rmPageFadeIn {
            from { opacity: 0; }
            to { opacity: 1; }
        }
        body > :not(nav):not(script):not(style) {
            animation: rmPageFadeIn 0.24s ease-out;
            transition: opacity 0.14s ease-out;
        }
        body.rm-page-leaving > :not(nav):not(script):not(style) {
            opacity: 0 !important;
        }
        .rm-nav-inner {
            position: relative;
            min-height: 64px;
            display: flex;
            align-items: center;
            justify-content: space-between;
            gap: 1rem;
        }
        .rm-brand {
            display: inline-flex;
            align-items: center;
            gap: 0.625rem;
            flex-shrink: 0;
            text-decoration: none;
        }
        .rm-brand-badge {
            width: 34px;
            height: 34px;
            border-radius: 8px;
            background: rgba(210, 35, 42, 0.14);
            border: 1px solid rgba(210, 35, 42, 0.35);
            color: #D2232A;
            display: inline-flex;
            align-items: center;
            justify-content: center;
            font-size: 0.95rem;
        }
        .rm-desktop-menu {
            display: none;
        }
        .rm-mobile-toggle {
            display: inline-flex;
            align-items: center;
            justify-content: center;
            width: 40px;
            height: 40px;
            border-radius: 8px;
            border: 1px solid #334155;
            color: #e2e8f0;
            background-color: #1e293b;
            transition: border-color 0.18s ease, color 0.18s ease;
            cursor: pointer;
        }
        .rm-mobile-toggle:hover {
            border-color: #D2232A;
            color: #ffffff;
        }
        .rm-nav-links {
            position: relative;
            display: flex;
            align-items: center;
            gap: 0.25rem;
        }
        @media (min-width: 1024px) {
            .rm-desktop-menu {
                display: flex;
                flex: 1;
                align-items: center;
                justify-content: flex-end;
                gap: 1rem;
            }
            .rm-nav-links {
                position: absolute;
                left: 50%;
                transform: translateX(-50%);
                margin: 0;
            }
            .rm-mobile-toggle {
                display: none;
            }
            #mobile-menu {
                display: none !important;
            }
        }
        .rm-nav-pill {
            position: absolute;
            top: 0;
            left: 0;
            height: 100%;
            border-radius: 8px;
            background-color: rgba(210, 35, 42, 0.16);
            box-shadow: inset 0 0 0 1px rgba(210, 35, 42, 0.38);
            pointer-events: none;
            z-index: 0;
            opacity: 0;
            transition: transform 0.34s cubic-bezier(0.22, 1, 0.36, 1), width 0.34s cubic-bezier(0.22, 1, 0.36, 1), opacity 0.18s ease;
            will-change: transform, width;
        }
        .rm-nav-link {
            position: relative;
            z-index: 1;
            padding: 0.45rem 0.85rem;
            border-radius: 8px;
            font-size: 0.875rem;
            font-weight: 500;
            color: #cbd5e1;
            white-space: nowrap;
            transition: color 0.18s ease, background-color 0.18s ease;
        }
        .rm-nav-link:hover {
            color: #ffffff;
            background-color: rgba(30, 41, 59, 0.85);
        }
        .rm-nav-link-active {
            color: #ffffff;
            font-weight: 600;
            background-color: rgba(210, 35, 42, 0.16);
            box-shadow: inset 0 0 0 1px rgba(210, 35, 42, 0.38);
        }
        .rm-nav-links.rm-nav-has-pill .rm-nav-link-active {
            background-color: transparent;
            box-shadow: none;
        }
        .rm-nav-link-active:hover {
            color: #ffffff;
            background-color: rgba(210, 35, 42, 0.22);
        }
        .rm-nav-links.rm-nav-has-pill .rm-nav-link-active:hover {
            background-color: transparent;
        }
        .rm-nav-actions {
            display: flex;
            align-items: center;
            gap: 0.625rem;
            flex-shrink: 0;
        }
        .rm-nav-cta {
            display: inline-flex;
            align-items: center;
            gap: 0.45rem;
            background-color: #D2232A;
            color: #ffffff;
            padding: 0.5rem 0.95rem;
            border-radius: 8px;
            font-size: 0.875rem;
            font-weight: 600;
            white-space: nowrap;
            transition: background-color 0.18s ease, transform 0.15s ease;
        }
        .rm-nav-cta:hover {
            background-color: #A81C21;
            color: #ffffff;
        }
        .rm-user-btn {
            height: 38px;
            padding: 0 0.7rem 0 0.35rem;
            border-radius: 9999px;
            background-color: #1e293b;
            border: 1px solid #334155;
            color: #f1f5f9;
            display: inline-flex;
            align-items: center;
            gap: 0.5rem;
            cursor: pointer;
            font-size: 0.875rem;
            font-weight: 600;
            transition: border-color 0.18s ease, background-color 0.18s ease;
        }
        .rm-user-btn:hover,
        .rm-user-btn.rm-user-btn-open {
            border-color: #D2232A;
            background-color: #273449;
        }
        .rm-user-avatar {
            width: 26px;
            height: 26px;
            border-radius: 9999px;
            background-color: #D2232A;
            color: #ffffff;
            font-size: 0.75rem;
            font-weight: 700;
            display: inline-flex;
            align-items: center;
            justify-content: center;
            flex-shrink: 0;
        }
        .rm-user-name {
            max-width: 120px;
            overflow: hidden;
            text-overflow: ellipsis;
            white-space: nowrap;
        }
        .rm-user-dropdown {
            position: absolute;
            right: 0;
            top: 100%;
            margin-top: 0.5rem;
            min-width: 220px;
            background-color: #1e293b;
            border: 1px solid #334155;
            border-radius: 10px;
            box-shadow: 0 18px 36px rgba(0, 0, 0, 0.45);
            padding: 0.4rem;
            z-index: 60;
            opacity: 0;
            visibility: hidden;
            transform: translateY(-6px);
            pointer-events: none;
            transition: opacity 0.18s ease-out, transform 0.18s ease-out, visibility 0.18s ease-out;
        }
        .rm-user-dropdown.rm-user-dropdown-open {
            opacity: 1;
            visibility: visible;
            transform: translateY(0);
            pointer-events: auto;
        }
        .rm-dropdown-item {
            display: flex;
            align-items: center;
            gap: 0.6rem;
            width: 100%;
            padding: 0.55rem 0.75rem;
            border-radius: 7px;
            font-size: 0.875rem;
            font-weight: 500;
            color: #cbd5e1;
            text-align: left;
            transition: background-color 0.15s ease, color 0.15s ease;
            cursor: pointer;
        }
        .rm-dropdown-item:hover {
            background-color: #334155;
            color: #ffffff;
        }
        .rm-dropdown-item-active {
            background-color: rgba(210, 35, 42, 0.16);
            color: #ffffff;
            font-weight: 600;
        }
        .rm-dropdown-danger {
            color: #fca5a5;
        }
        .rm-dropdown-danger:hover {
            background-color: rgba(239, 68, 68, 0.14);
            color: #f87171;
        }
        @media (prefers-reduced-motion: reduce) {
            .rm-user-dropdown,
            .rm-nav-pill,
            body > :not(nav):not(script):not(style) {
                transition: none !important;
                animation: none !important;
            }
        }
    </style>
<?php
}

function site_navigation(string $activePage = ''): void
{
    $navigation = [
        'index.php' => 'Home',
        'products.php' => 'Browse Market',
        'about.php' => 'About Us',
        'contact.php' => 'Contact',
    ];
?>
    <nav class="rm-nav text-white sticky top-0 z-50 shadow-sm">
        <div class="container mx-auto px-4 rm-nav-inner">
            <a href="index.php" class="rm-brand">
                <span class="rm-brand-badge"><i class="fas fa-microchip"></i></span>
                <span class="text-xl font-bold tracking-tight text-brand">RigMarket<span class="text-white">PH</span></span>
            </a>
            <div id="desktop-menu" class="rm-desktop-menu">
                <div class="rm-nav-links">
                    <span id="rm-nav-pill" class="rm-nav-pill" aria-hidden="true"></span>
                    <?php foreach ($navigation as $url => $label): ?>
                        <?php $active = $activePage === $url; ?>
                        <a href="<?= escape($url) ?>" class="rm-nav-link<?= $active ? ' rm-nav-link-active' : '' ?>"<?= $active ? ' aria-current="page"' : '' ?>><?= escape($label) ?></a>
                    <?php endforeach; ?>
                </div>
                <div id="nav-actions" class="rm-nav-actions">
                    <a href="login.php" class="rm-nav-cta"><i class="fas fa-user text-xs"></i><span>Login / Register</span></a>
                </div>
            </div>
            <button type="button" id="mobile-menu-btn" aria-label="Toggle navigation" aria-expanded="false" class="rm-mobile-toggle">
                <i class="fas fa-bars"></i>
            </button>
        </div>
        <div id="mobile-menu" class="hidden bg-slate-800 border-t border-slate-700 shadow-lg">
            <div class="flex flex-col px-4 py-3 space-y-1">
                <?php foreach ($navigation as $url => $label): ?>
                    <?php $active = $activePage === $url; ?>
                    <a href="<?= escape($url) ?>" class="block px-3 py-2 rounded-lg text-sm <?= $active ? 'bg-brand/15 text-white font-semibold border border-brand/40' : 'text-slate-300 hover:bg-slate-700/70 hover:text-white font-medium' ?> transition-colors"<?= $active ? ' aria-current="page"' : '' ?>><?= escape($label) ?></a>
                <?php endforeach; ?>
                <div id="mobile-nav-auth" class="pt-2 mt-2 border-t border-slate-700 space-y-1">
                    <a href="login.php" class="rm-nav-cta w-full justify-center"><i class="fas fa-user text-xs"></i><span>Login / Register</span></a>
                </div>
            </div>
        </div>
    </nav>
    <script src="js/nav-preload.js?v=<?= (int) @filemtime(dirname(__DIR__) . '/public/js/nav-preload.js') ?>"></script>
<?php
}

function site_footer(): void
{
?>
    <footer class="bg-slate-800 text-slate-400 py-6 border-t border-slate-700 mt-auto">
        <div class="container mx-auto px-4 text-center">
            <p class="text-sm">&copy; <?= date('Y') ?> RigMarket PH. Support Local Tech.</p>
        </div>
    </footer>
<?php
}

function marketplace_report_dialog(): void
{
    ?>
    <dialog id="marketplace-report-dialog" aria-labelledby="marketplace-report-title" class="bg-slate-800 text-white rounded-xl border border-slate-600 p-5 max-w-md">
        <form id="marketplace-report-form" class="space-y-4">
            <h2 id="marketplace-report-title" class="text-lg font-bold">Submit a report</h2>
            <div id="marketplace-report-kind-field">
                <label for="marketplace-report-kind" class="block text-sm font-semibold mb-1">What are you reporting?</label>
                <select id="marketplace-report-kind" name="kind" class="w-full bg-slate-700 rounded p-2">
                    <option value="listing_report">This listing</option>
                    <option value="user_report">The seller</option>
                </select>
            </div>
            <div>
                <label for="marketplace-report-reason" class="block text-sm font-semibold mb-1">Reason</label>
                <textarea id="marketplace-report-reason" name="reason" required maxlength="1000" rows="4" class="w-full bg-slate-700 rounded p-2"></textarea>
            </div>
            <p id="marketplace-report-error" role="alert" class="text-sm text-red-400"></p>
            <a id="marketplace-report-login" href="login.php" class="hidden text-brand underline">Sign in to submit a report</a>
            <div class="flex justify-end gap-3">
                <button id="marketplace-report-cancel" type="button" class="px-3 py-2">Cancel</button>
                <button type="submit" class="bg-brand text-white rounded px-3 py-2 font-semibold">Submit report</button>
            </div>
        </form>
    </dialog>
    <?php
}

function site_scripts(): void
{
?>
<?php if (defined('PH_CITIES')): ?>
    <script id="ph-cities-data" type="application/json"><?= json_encode(PH_CITIES, JSON_UNESCAPED_UNICODE | JSON_HEX_TAG) ?></script>
<?php endif; ?>
    <script src="assets/jquery-3.7.1.min.js"></script>
    <script type="module" src="js/app.js?v=<?= (int) @filemtime(dirname(__DIR__) . '/public/js/app.js') ?>"></script>
<?php
}

function render_result(string $heading, string $type, string $message, string $buttonText, string $buttonUrl): never
{
    $headingClass = match ($type) {
        'success' => 'text-green-400',
        'error' => 'text-red-500',
        'warning' => 'text-yellow-400',
    };
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <?php page_head($heading); ?>
</head>
<body class="bg-slate-900 text-white min-h-screen flex items-center justify-center font-sans p-4">
    <div class="bg-slate-800 border border-slate-700 rounded-lg p-8 max-w-md w-full text-center shadow-xl">
        <h2 class="text-2xl font-bold <?= escape($headingClass) ?> mb-2"><?= escape($heading) ?></h2>
        <p class="text-slate-300 mb-6 leading-relaxed"><?= escape($message) ?></p>
        <a href="<?= escape($buttonUrl) ?>" class="inline-block bg-brand hover:bg-brandDark text-white font-semibold px-6 py-2.5 rounded transition shadow-md"><?= escape($buttonText) ?></a>
    </div>
</body>
</html>
<?php
    exit;
}
