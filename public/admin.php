<?php
declare(strict_types=1);

require_once dirname(__DIR__) . '/app/db.php';
require_once dirname(__DIR__) . '/app/forms.php';
require_once dirname(__DIR__) . '/app/layout.php';

try {
    require_admin_page();
} catch (SupabaseNotConfigured $error) {
    error_log('RigMarket PH: ' . $error->getMessage());
    http_response_code(503);
    render_result('Service Unavailable', 'error', 'The database connection is not configured.', 'Back to Home', 'index.php');
}

$pageTitle = 'Admin';
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <?php page_head($pageTitle); ?>
</head>
<body data-page="admin" class="bg-slate-900 text-slate-100 font-sans flex flex-col min-h-screen">
    <?php site_navigation('admin.php'); ?>

    <main class="container mx-auto px-4 py-10 flex-grow">
        <div class="max-w-2xl mx-auto bg-slate-800 rounded-lg border border-slate-700 p-6 md:p-8">
            <h1 class="text-2xl font-bold text-white mb-2">Admin</h1>
            <p class="text-slate-300">Admin tools are coming soon.</p>
        </div>
    </main>

    <?php site_footer(); ?>
    <?php site_scripts(); ?>
</body>
</html>
