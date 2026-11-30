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
    <meta name="color-scheme" content="dark">
    <title>RigMarket PH - <?= escape($pageTitle) ?></title>
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=DM+Sans:ital,opsz,wght@0,9..40,400..700;1,9..40,400..700&family=Space+Grotesk:wght@500;600;700&display=swap" rel="stylesheet">
    <script src="https://cdn.tailwindcss.com"></script>
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.0.0/css/all.min.css">
    <script>
        tailwind.config = {
            theme: {
                extend: {
                    fontFamily: {
                        sans: ['"DM Sans"', 'system-ui', '-apple-system', 'sans-serif'],
                        display: ['"Space Grotesk"', '"DM Sans"', 'system-ui', 'sans-serif']
                    },
                    colors: {
                        canvas: '#0B1120',
                        surface: '#131C31',
                        brand: '#D2232A',
                        brandDark: '#A81C21',
                        brandLight: '#FCECEC'
                    }
                }
            }
        };
    </script>
    <style>
        :root {
            color-scheme: dark;
            --rm-canvas: #0B1120;
            --rm-surface: #131C31;
            --rm-border: #1E293B;
            --rm-brand: #D2232A;
            --rm-brand-hover: #A81C21;
        }
        ::selection { background: #D2232A; color: #FFFFFF; }
        html { scroll-behavior: smooth; }
        body {
            background-color: var(--rm-canvas);
            font-family: 'DM Sans', system-ui, -apple-system, sans-serif;
            -webkit-font-smoothing: antialiased;
        }
        h1, h2, h3, .font-display {
            font-family: 'Space Grotesk', 'DM Sans', system-ui, sans-serif;
        }
        input, textarea { caret-color: #D2232A; }
        a:focus-visible, button:focus-visible, input:focus-visible, select:focus-visible, textarea:focus-visible {
            outline: 2px solid #D2232A;
            outline-offset: 2px;
        }
        .tabular-nums { font-variant-numeric: tabular-nums; }
        @media (prefers-reduced-motion: reduce) {
            html { scroll-behavior: auto; }
            *, *::before, *::after {
                animation-duration: 0.01ms !important;
                animation-iteration-count: 1 !important;
                transition-duration: 0.01ms !important;
            }
        }
    </style>
<?php
}

function site_navigation(string $activePage = ''): void
{
    // Note for backend team: gate 'my-listings.php' (logged-in users) and 'admin.php' (admin role) once role checks are wired.
    $navigation = [
        'index.php' => 'Home',
        'products.php' => 'Browse Market',
        'my-listings.php' => 'My Listings',
        'about.php' => 'About Us',
        'contact.php' => 'Contact',
        'admin.php' => 'Admin',
    ];
?>
    <nav class="bg-canvas/95 backdrop-blur-md text-white border-b border-slate-800/90 sticky top-0 z-50">
        <div class="container mx-auto max-w-6xl px-4 h-16 flex justify-between items-center">
            <a href="index.php" class="font-display text-xl sm:text-2xl font-bold tracking-tight inline-flex items-center gap-2 text-white">
                <span class="w-8 h-8 rounded-lg bg-brand/15 border border-brand/35 text-brand inline-flex items-center justify-center text-sm">
                    <i class="fas fa-microchip" aria-hidden="true"></i>
                </span>
                <span>RigMarket<span class="text-brand">PH</span></span>
            </a>
            <div id="desktop-menu" class="hidden lg:flex items-center gap-1 whitespace-nowrap">
                <?php foreach ($navigation as $url => $label): ?>
                    <?php $active = $activePage === $url; ?>
                    <?php if ($url === 'admin.php'): ?>
                        <a href="<?= escape($url) ?>" data-nav-role="admin" class="<?= $active ? 'text-white bg-brand/15 border-brand/45' : 'text-slate-300 hover:text-white border-slate-700/80 hover:border-slate-500' ?> ml-2 px-3 py-1.5 rounded-lg border text-sm font-medium transition-colors inline-flex items-center gap-1.5"<?= $active ? ' aria-current="page"' : '' ?>><i class="fas fa-shield-halved text-xs text-brand" aria-hidden="true"></i><?= escape($label) ?></a>
                    <?php else: ?>
                        <a href="<?= escape($url) ?>" class="<?= $active ? 'text-white bg-slate-800/90 font-semibold' : 'text-slate-300 hover:text-white hover:bg-slate-800/50 font-medium' ?> px-3 py-1.5 rounded-lg text-sm transition-colors"<?= $active ? ' aria-current="page"' : '' ?>><?= escape($label) ?></a>
                    <?php endif; ?>
                <?php endforeach; ?>
                <a href="login.php" class="ml-3 bg-brand hover:bg-brandDark text-white px-4 py-2 rounded-lg text-sm font-semibold transition-colors inline-flex items-center gap-2"><i class="fas fa-user text-xs" aria-hidden="true"></i><span>Login / Register</span></a>
            </div>
            <button type="button" id="mobile-menu-btn" aria-label="Toggle navigation" aria-expanded="false" class="lg:hidden w-10 h-10 rounded-lg border border-slate-800 hover:border-slate-700 text-slate-200 hover:text-white inline-flex items-center justify-center transition-colors">
                <i class="fas fa-bars text-lg" aria-hidden="true"></i>
            </button>
        </div>
        <div id="mobile-menu" class="hidden lg:hidden bg-surface border-t border-slate-800">
            <div class="container mx-auto max-w-6xl flex flex-col px-4 py-3 space-y-1">
                <?php foreach ($navigation as $url => $label): ?>
                    <?php $active = $activePage === $url; ?>
                    <a href="<?= escape($url) ?>"<?= $url === 'admin.php' ? ' data-nav-role="admin"' : '' ?> class="px-3 py-2.5 rounded-lg text-sm <?= $active ? 'bg-slate-800 text-white font-semibold' : 'text-slate-300 hover:text-white hover:bg-slate-800/60 font-medium' ?> transition-colors"<?= $active ? ' aria-current="page"' : '' ?>><?php if ($url === 'admin.php'): ?><i class="fas fa-shield-halved mr-2 text-xs text-brand" aria-hidden="true"></i><?php endif; ?><?= escape($label) ?></a>
                <?php endforeach; ?>
                <div class="pt-2 mt-2 border-t border-slate-800">
                    <a href="login.php" class="block text-center bg-brand hover:bg-brandDark text-white font-semibold text-sm px-4 py-2.5 rounded-lg transition-colors"><i class="fas fa-user mr-1.5 text-xs" aria-hidden="true"></i>Login / Register</a>
                </div>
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
