<?php
declare(strict_types=1);

require_once dirname(__DIR__) . '/app/forms.php';
require_once dirname(__DIR__) . '/app/layout.php';
require_once dirname(__DIR__) . '/app/offer_dialog.php';

$offerToken = authenticated_page_token('offer_csrf');
$viewerId = (string) $_SESSION['user']['id'];
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <?php page_head('Offers'); ?>
    <link rel="stylesheet" href="assets/offers.css?v=<?= (int) filemtime(__DIR__ . '/assets/offers.css') ?>">
</head>
<body data-page="offers" data-offer-csrf="<?= escape($offerToken) ?>" data-offer-viewer="<?= escape($viewerId) ?>"
      class="bg-slate-900 text-slate-100 font-sans flex flex-col min-h-screen">
    <?php site_navigation('offers.php'); ?>

    <main class="container mx-auto px-4 py-10 flex-grow">
        <div class="max-w-4xl mx-auto">
            <div class="flex flex-wrap items-center justify-between gap-3 mb-5">
                <h1 class="text-2xl font-bold text-white">Offers</h1>
                <div class="flex flex-wrap items-center gap-3">
                    <a id="offers-all" href="offers.php" class="hidden text-sm text-brand hover:underline">All listings</a>
                    <button id="offers-refresh" type="button" class="px-3 py-2 rounded border border-slate-600 disabled:opacity-50">Refresh</button>
                </div>
            </div>

            <nav id="offers-views" class="offer-views mb-5" aria-label="Offer views">
                <a href="offers.php?side=received" data-offer-side="received">My listings</a>
                <a href="offers.php?side=sent" data-offer-side="sent">Listings I’ve offered on</a>
            </nav>
            <h2 id="offers-context" class="hidden text-lg font-bold text-white mb-3"></h2>
            <p id="offers-status" role="status" tabindex="-1" class="text-slate-300 mb-3">Loading your offers…</p>
            <p id="offers-error" role="alert" class="text-red-300 mb-3"></p>
            <ul id="offers-items" class="space-y-3" aria-busy="true"></ul>
            <button id="offers-older" type="button" class="hidden mt-5 px-3 py-2 rounded border border-slate-600 disabled:opacity-50">
                Load older offers
            </button>
        </div>
    </main>

    <?php site_footer(); ?>
    <?php marketplace_offer_dialog(); ?>
    <?php site_scripts(); ?>
</body>
</html>
