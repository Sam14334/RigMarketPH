<?php
require_once dirname(__DIR__) . '/app/layout.php';
$pageTitle = 'Contact Support';
$activePage = 'contact.php';
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <?php page_head($pageTitle); ?>
</head>
<body data-page="contact" class="bg-slate-900 text-slate-100 font-sans flex flex-col min-h-screen">

    <!-- navbar -->
    <?php site_navigation($activePage ?? ''); ?>

    <main class="container mx-auto px-4 py-10 flex-grow">
        <div class="max-w-2xl mx-auto">
            <!-- contact form -->
            <div class="bg-slate-800 rounded-lg border border-slate-700 p-6 md:p-8 h-fit">
                <h2 class="text-2xl font-bold text-white mb-2 border-b border-slate-600 pb-4"><i class="fas fa-envelope text-slate-400 mr-2"></i>Contact Support</h2>
                <p class="text-sm text-slate-400 mb-6">Need help? Want to report a suspicious user? Send our admin team a message.</p>

                <!-- Alert Banner for AJAX feedback (hidden by default) -->
                <div id="alert-box" class="hidden mb-6 p-4 rounded-lg text-sm font-medium border flex items-start justify-between">
                    <div class="flex items-center space-x-3">
                        <i id="alert-icon" class="fas fa-info-circle text-lg"></i>
                        <span id="alert-message"></span>
                    </div>
                    <button type="button" id="alert-close" class="text-slate-400 hover:text-white transition">
                        <i class="fas fa-times"></i>
                    </button>
                </div>

                <form id="contact-form" action="process.php" method="post" class="space-y-5">
                    <div>
                        <label class="block text-sm font-bold text-slate-300 mb-1">Your Name</label>
                        <input type="text" name="name" required placeholder="e.g. Juan dela Cruz" class="w-full bg-slate-700 text-white border border-slate-600 rounded p-2 focus:outline-none focus:border-brand focus:ring-1 focus:ring-brand">
                    </div>
                    <div>
                        <label class="block text-sm font-bold text-slate-300 mb-1">Email Address</label>
                        <input type="email" name="email" required placeholder="e.g. juan@example.com" class="w-full bg-slate-700 text-white border border-slate-600 rounded p-2 focus:outline-none focus:border-brand focus:ring-1 focus:ring-brand">
                    </div>

                    <!-- 2-Tier Cascading Dropdowns -->
                    <div class="grid grid-cols-1 md:grid-cols-2 gap-4">
                        <div>
                            <label class="block text-sm font-bold text-slate-300 mb-1">Support Category</label>
                            <select id="support-category" name="category" required class="w-full bg-slate-700 text-white border border-slate-600 rounded p-2 focus:outline-none focus:border-brand bg-slate-800">
                                <option value="">Loading categories...</option>
                            </select>
                        </div>
                        <div>
                            <label class="block text-sm font-bold text-slate-300 mb-1">Specific Issue</label>
                            <select id="support-issue" name="issue" required disabled class="w-full bg-slate-700 text-white border border-slate-600 rounded p-2 focus:outline-none focus:border-brand bg-slate-800 disabled:opacity-50 disabled:cursor-not-allowed">
                                <option value="">Select category first</option>
                            </select>
                        </div>
                    </div>

                    <div>
                        <label class="block text-sm font-bold text-slate-300 mb-1">Message</label>
                        <textarea name="message" required rows="4" placeholder="Please describe your concern in detail..." class="w-full bg-slate-700 text-white border border-slate-600 rounded p-2 focus:outline-none focus:border-brand focus:ring-1 focus:ring-brand"></textarea>
                    </div>
                    
                    <button type="submit" id="submit-btn" class="w-full bg-brand text-white font-bold py-3 rounded hover:bg-brandDark transition shadow-md flex items-center justify-center space-x-2">
                        <i id="submit-spinner" class="fas fa-spinner fa-spin hidden"></i>
                        <span id="submit-text">Send Message</span>
                    </button>
                </form>
            </div>
        </div>
    </main>

    <!-- footer -->
    <?php site_footer(); ?>

    <!-- scripts -->
    <?php site_scripts(); ?>
</body>
</html>
