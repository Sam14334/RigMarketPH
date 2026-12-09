<?php
declare(strict_types=1);

require_once dirname(__DIR__) . '/app/layout.php';
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <?php page_head('Seller Profile'); ?>
</head>
<body data-page="seller" class="bg-slate-900 text-slate-100 font-sans flex flex-col min-h-screen">
    <?php site_navigation(''); ?>

    <main class="container mx-auto px-4 py-8 max-w-6xl flex-grow">
        <a href="products.php" class="inline-block mb-6 text-brand hover:underline font-semibold">
            <i class="fas fa-arrow-left mr-1" aria-hidden="true"></i> Browse Market
        </a>

        <header id="seller-profile" class="hidden bg-slate-800 border border-slate-700 rounded-xl p-6 mb-6">
            <div class="flex items-center gap-4">
                <span id="seller-initial" class="text-xl rounded-full bg-brand text-white font-bold px-4 py-2" aria-hidden="true"></span>
                <h1 id="seller-name" class="text-2xl font-bold text-white break-words min-w-0"></h1>
            </div>
        </header>

        <p id="seller-status" role="status" class="text-slate-300 mb-3">Loading seller profile…</p>
        <p id="seller-error" role="alert" class="hidden text-red-300 mb-3"></p>
        <section aria-labelledby="seller-listings-heading">
            <h2 id="seller-listings-heading" class="hidden text-xl font-bold text-white mb-4">Listings</h2>
            <div id="seller-listings" class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-3 gap-4" aria-busy="true"></div>
            <button id="seller-more" type="button" class="hidden mt-5 px-4 py-2 rounded border border-slate-600 disabled:opacity-50">
                Load more listings
            </button>
            <button id="seller-retry" type="button" class="hidden mt-5 px-4 py-2 rounded border border-slate-600">
                Retry
            </button>
        </section>
    </main>

    <?php site_footer(); ?>
    <?php site_scripts(); ?>
</body>
</html>
