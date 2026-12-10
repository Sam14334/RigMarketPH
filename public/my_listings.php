<?php
declare(strict_types=1);

require_once dirname(__DIR__) . '/app/forms.php';
require_once dirname(__DIR__) . '/app/layout.php';

$listingToken = listing_management_token();
$pageTitle = 'My Listings';
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <?php page_head($pageTitle); ?>
    <link rel="stylesheet" href="assets/seller-dashboard.css?v=<?= (int) filemtime(__DIR__ . '/assets/seller-dashboard.css') ?>">
</head>
<body data-page="my-listings" data-listing-csrf="<?= escape($listingToken) ?>" class="bg-slate-900 text-slate-100 font-sans flex flex-col min-h-screen">
    <?php site_navigation('my_listings.php'); ?>

    <main class="container mx-auto px-4 py-10 flex-grow">
        <div class="max-w-6xl mx-auto">
            <div class="flex flex-wrap items-center justify-between gap-3 mb-5">
                <h1 class="text-2xl font-bold text-white">My Listings</h1>
                <a href="listing.php" class="bg-brand hover:bg-brandDark text-white font-semibold px-4 py-2 rounded transition">Make a Listing</a>
            </div>

            <div id="my-listings-filters" class="seller-listing-filters mb-5" role="group" aria-label="Filter by status">
                <button type="button" data-status="" aria-pressed="true">All</button>
                <button type="button" data-status="Available" aria-pressed="false">Available</button>
                <button type="button" data-status="Reserved" aria-pressed="false">Reserved</button>
                <button type="button" data-status="Sold" aria-pressed="false">Sold</button>
                <button type="button" data-status="Draft" aria-pressed="false">Drafts</button>
            </div>

            <p id="my-listings-status" role="status" class="text-slate-300 mb-3">Loading your listings…</p>
            <p id="my-listings-error" role="alert" class="hidden text-red-300 mb-3"></p>
            <ul id="my-listings-items" class="space-y-3" aria-busy="true"></ul>

            <nav id="my-listings-pagination" aria-label="My Listings pages" class="hidden flex items-center justify-between gap-3 mt-5">
                <button id="my-listings-previous" type="button" disabled class="px-3 py-2 rounded border border-slate-600 disabled:opacity-50">Previous</button>
                <span id="my-listings-page" class="text-sm text-slate-400"></span>
                <button id="my-listings-next" type="button" disabled class="px-3 py-2 rounded border border-slate-600 disabled:opacity-50">Next</button>
            </nav>
        </div>
    </main>

    <?php site_footer(); ?>
    <?php site_scripts(); ?>
</body>
</html>
