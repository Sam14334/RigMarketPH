<?php
declare(strict_types=1);

const SITE_LOGO_PATH = 'assets/rigmarketph-logo.svg';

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
    <link rel="icon" type="image/svg+xml" href="<?= SITE_LOGO_PATH ?>">
    <link rel="stylesheet" href="assets/site.css">
    <link rel="stylesheet" href="assets/nav.css?v=<?= (int) @filemtime(dirname(__DIR__) . '/public/assets/nav.css') ?>">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.0.0/css/all.min.css"
          integrity="sha512-9usAa10IRO0HhonpyAIVpjrylPvoDwiPUiKdWk5t3PyolY1cOd4DSE0Ga+ri4AuTroPR5aQvXU9xC6qOPnzFeg==" crossorigin="anonymous">
<?php
}

function site_brand(): void
{
?>
    <a href="index.php" class="rm-brand">
        <img src="<?= SITE_LOGO_PATH ?>" class="rm-brand-logo" width="46" height="28" alt="">
        <span class="text-xl font-bold tracking-tight text-brand">RigMarket<span class="text-white">PH</span></span>
    </a>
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
            <?php site_brand(); ?>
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
    <dialog id="marketplace-report-dialog" aria-labelledby="marketplace-report-title" class="rm-report-dialog">
        <form id="marketplace-report-form" class="rm-report-form">
            <div class="rm-report-head">
                <span class="rm-report-icon" aria-hidden="true"><i class="fas fa-flag"></i></span>
                <div class="min-w-0">
                    <h2 id="marketplace-report-title" class="rm-report-title">Submit a report</h2>
                    <p class="rm-report-subtitle">Reports are reviewed privately by the RigMarket PH moderation team.</p>
                </div>
            </div>
            <div id="marketplace-report-kind-field" class="rm-report-field">
                <label for="marketplace-report-kind" class="rm-report-label">What are you reporting?</label>
                <select id="marketplace-report-kind" name="kind" class="rm-report-control">
                    <option value="listing_report">This listing</option>
                    <option value="user_report">The seller</option>
                </select>
            </div>
            <div class="rm-report-field">
                <label for="marketplace-report-reason" class="rm-report-label">Reason</label>
                <textarea id="marketplace-report-reason" name="reason" required maxlength="1000" rows="4" placeholder="Describe what happened or why this should be reviewed..." class="rm-report-control"></textarea>
            </div>
            <p id="marketplace-report-error" role="alert" class="rm-report-error"></p>
            <a id="marketplace-report-login" href="login.php" class="hidden text-sm text-brand underline">Sign in to submit a report</a>
            <div class="rm-report-actions">
                <button id="marketplace-report-cancel" type="button" class="rm-report-cancel">Cancel</button>
                <button type="submit" class="rm-report-submit">Submit report</button>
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
