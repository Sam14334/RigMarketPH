<?php require_once dirname(__DIR__) . '/app/layout.php'; ?>
<!DOCTYPE html>
<html lang="en">
<head>
    <?php page_head('Terms of Service'); ?>
</head>
<body class="bg-slate-900 text-slate-100 font-sans flex flex-col min-h-screen">
    <?php site_navigation(); ?>
    <main class="container mx-auto px-4 py-10 flex-grow">
        <article class="max-w-2xl mx-auto bg-slate-800 border border-slate-700 rounded-lg p-6 md:p-8 space-y-4">
            <h1 class="text-2xl font-bold text-white">Terms of Service</h1>
            <p>RigMarket PH gives buyers and sellers a place to connect about PC hardware. Buyers and sellers agree on the price, payment, delivery, and other transaction details directly.</p>
            <h2 class="text-lg font-bold text-white">Accounts and listings</h2>
            <p>Keep your account credentials secure. List items you have the right to sell and accurately describe their condition, price, and location. Use photos you have permission to share.</p>
            <h2 class="text-lg font-bold text-white">Marketplace conduct</h2>
            <p>Use listings and private messages lawfully and respectfully. RigMarket PH may remove listings or restrict accounts for misleading listings, harassment, or other misuse. Use the reporting tools or <a class="text-brand underline" href="contact.php">contact support</a> to raise a concern.</p>
        </article>
    </main>
    <?php site_footer(); ?>
    <?php site_scripts(); ?>
</body>
</html>
