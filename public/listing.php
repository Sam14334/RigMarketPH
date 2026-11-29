<?php
require_once dirname(__DIR__) . '/app/layout.php';
$pageTitle = 'Make a Listing';
require_once dirname(__DIR__) . '/app/data.php';
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <?php page_head($pageTitle); ?>
</head>
<body data-page="listing" class="bg-slate-900 text-slate-100 font-sans flex flex-col min-h-screen">

    <!-- navbar -->
    <?php site_navigation($activePage ?? ''); ?>

    <main class="container mx-auto px-4 py-10 flex-grow">
        <div class="max-w-2xl mx-auto">
            <!-- listing form -->
            <div class="bg-slate-800 rounded-lg shadow-sm border border-slate-700 p-6 md:p-8">
                <h2 class="text-2xl font-bold text-white mb-2 border-b pb-4"><i class="fas fa-tag text-brand mr-2"></i>Post a Listing</h2>
                <p class="text-sm text-slate-400 mb-6">Fill out the details below to list your item on the marketplace.</p>

                <form id="listing-form" class="space-y-5">
                    <div>
                        <label class="block text-sm font-bold text-slate-300 mb-1">Item Title</label>
                        <input type="text" required id="post-title" name="title" placeholder="e.g. Ryzen 5 5600X Complete Box" class="w-full bg-slate-700 text-white border border-slate-600 rounded p-2 focus:outline-none focus:border-brand focus:ring-1 focus:ring-brand">
                    </div>
                    
                    <div class="grid grid-cols-1 md:grid-cols-2 gap-5">
                        <div>
                            <label class="block text-sm font-bold text-slate-300 mb-1">Category</label>
                            <select id="post-category" name="category_id" required disabled class="w-full bg-slate-700 text-white border border-slate-600 rounded p-2 focus:outline-none focus:border-brand bg-slate-800">
                                <option value="">Select Category...</option>
                            </select>
                        </div>
                        <div>
                            <label class="block text-sm font-bold text-slate-300 mb-1">Price (&#8369;)</label>
                            <input type="number" required id="post-price" name="price" placeholder="e.g. 7500" class="w-full bg-slate-700 text-white border border-slate-600 rounded p-2 focus:outline-none focus:border-brand focus:ring-1 focus:ring-brand">
                        </div>
                    </div>

                    <div class="grid grid-cols-1 md:grid-cols-2 gap-5">
                        <div>
                            <label class="block text-sm font-bold text-slate-300 mb-1">Condition</label>
                            <select id="post-condition" name="condition" required class="w-full bg-slate-700 text-white border border-slate-600 rounded p-2 focus:outline-none focus:border-brand bg-slate-800">
                                <option value="">Select Condition...</option>
                                <?php foreach (CONDITIONS as $condition): ?>
                                    <option value="<?= escape($condition) ?>"><?= escape($condition) ?></option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                        <div>
                            <label class="block text-sm font-bold text-slate-300 mb-1">Location</label>
                            <input type="text" required id="post-location" name="location" placeholder="e.g. Bi&ntilde;an, Laguna" class="w-full bg-slate-700 text-white border border-slate-600 rounded p-2 focus:outline-none focus:border-brand focus:ring-1 focus:ring-brand">
                        </div>
                    </div>

                    <div>
                        <label class="block text-sm font-bold text-slate-300 mb-1">Description / Specs</label>
                        <textarea id="post-specs" name="specs" required rows="4" placeholder="Enter specifications (e.g. 16GB RAM, RTX 3060)..." class="w-full bg-slate-700 text-white border border-slate-600 rounded p-2 focus:outline-none focus:border-brand focus:ring-1 focus:ring-brand"></textarea>
                    </div>

                    <div>
                        <label class="block text-sm font-bold text-slate-300 mb-1">Image URL (Optional)</label>
                        <input type="url" id="post-image" name="image" placeholder="https://example.com/image.jpg" class="w-full bg-slate-700 text-white border border-slate-600 rounded p-2 focus:outline-none focus:border-brand">
                    </div>

                    <button type="submit" disabled class="w-full bg-brand text-white font-bold py-3 rounded hover:bg-brandDark transition shadow-md">
                        Post Listing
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
