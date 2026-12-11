<?php require_once dirname(__DIR__) . '/app/layout.php'; ?>
<!DOCTYPE html>
<html lang="en">
<head>
    <?php page_head('Privacy Policy'); ?>
</head>
<body class="bg-slate-900 text-slate-100 font-sans flex flex-col min-h-screen">
    <?php site_navigation(); ?>
    <main class="container mx-auto px-4 py-10 flex-grow">
        <article class="max-w-2xl mx-auto bg-slate-800 border border-slate-700 rounded-lg p-6 md:p-8 space-y-4">
            <h1 class="text-2xl font-bold text-white">Privacy Policy</h1>
            <p>RigMarket PH uses the name and email address you provide to manage your account and send verification and password reset messages. A session cookie keeps you signed in.</p>
            <h2 class="text-lg font-bold text-white">Marketplace information</h2>
            <p>Your seller name, profile photo, and published listing details are visible to visitors. Messages and offers are shared with the participants. RigMarket PH uses the information you submit in support requests and reports to respond and moderate the marketplace.</p>
            <h2 class="text-lg font-bold text-white">Questions and privacy requests</h2>
            <p>Use the <a class="text-brand underline" href="contact.php">Contact page</a> to ask about your personal data or request access or corrections.</p>
        </article>
    </main>
    <?php site_footer(); ?>
    <?php site_scripts(); ?>
</body>
</html>
