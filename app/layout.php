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
    <script src="https://cdn.tailwindcss.com"></script>
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.0.0/css/all.min.css">
    <script>
        tailwind.config = {
            theme: {
                extend: {
                    colors: {
                        brand: '#D2232A',
                        brandDark: '#A81C21',
                        brandLight: '#FCECEC'
                    }
                }
            }
        };
    </script>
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
    <nav class="bg-slate-900 text-white border-b border-slate-800 sticky top-0 z-50 shadow-sm">
        <div class="container mx-auto px-4 py-3 flex justify-between items-center">
            <a href="index.php" class="text-2xl font-bold text-brand tracking-tight">
                <i class="fas fa-microchip mr-2"></i>RigMarket<span class="text-white">PH</span>
            </a>
            <div id="desktop-menu" class="hidden md:flex space-x-6 items-center">
                <?php foreach ($navigation as $url => $label): ?>
                    <?php $active = $activePage === $url; ?>
                    <a href="<?= escape($url) ?>" class="<?= $active ? 'text-brand font-semibold' : 'text-slate-300 hover:text-brand transition font-medium' ?>"<?= $active ? ' aria-current="page"' : '' ?>><?= escape($label) ?></a>
                <?php endforeach; ?>
                <a href="login.php" class="bg-brand hover:bg-brandDark text-white px-5 py-2 rounded font-semibold transition shadow-sm"><i class="fas fa-user mr-1"></i> Login / Register</a>
            </div>
            <button type="button" id="mobile-menu-btn" aria-label="Toggle navigation" class="md:hidden text-2xl focus:outline-none">
                <i class="fas fa-bars"></i>
            </button>
        </div>
        <div id="mobile-menu" class="hidden md:hidden bg-slate-800 border-t border-slate-700 shadow-lg">
            <div class="flex flex-col px-4 py-2 space-y-3">
                <?php foreach ($navigation as $url => $label): ?>
                    <?php $active = $activePage === $url; ?>
                    <a href="<?= escape($url) ?>" class="block py-1 <?= $active ? 'text-brand font-semibold' : 'hover:text-brand text-slate-300' ?>"<?= $active ? ' aria-current="page"' : '' ?>><?= escape($label) ?></a>
                <?php endforeach; ?>
                <a href="login.php" class="block py-1 text-brand font-semibold"><i class="fas fa-user mr-1"></i> Login / Register</a>
            </div>
        </div>
    </nav>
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

function site_scripts(): void
{
?>
<?php if (defined('PH_CITIES')): ?>
    <script id="ph-cities-data" type="application/json"><?= json_encode(PH_CITIES, JSON_UNESCAPED_UNICODE | JSON_HEX_TAG) ?></script>
<?php endif; ?>
    <script src="https://code.jquery.com/jquery-3.7.1.min.js"></script>
    <script src="script.js"></script>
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
