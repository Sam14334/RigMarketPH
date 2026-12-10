<?php
require_once dirname(__DIR__) . '/app/layout.php';
require_once dirname(__DIR__) . '/app/data.php';
require_once dirname(__DIR__) . '/app/forms.php';
require_once dirname(__DIR__) . '/app/listings.php';

$editing = array_key_exists('edit', $_GET);
$resumingDraft = !$editing && array_key_exists('draft', $_GET);
$pageTitle = $editing ? 'Edit Listing' : ($resumingDraft ? 'Edit Draft' : 'Make a Listing');
$listingToken = listing_management_token();
$listingId = null;
if ($editing || $resumingDraft) {
    $listingId = listing_integer($editing ? $_GET['edit'] : $_GET['draft']);
    if ($listingId === null) {
        http_response_code(400);
        render_result('Invalid Listing', 'error', 'Choose a listing to edit.', 'My Listings', 'my_listings.php');
    }
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <?php page_head($pageTitle); ?>
</head>
<body data-page="<?= $editing ? 'edit-listing' : 'listing' ?>" data-listing-csrf="<?= escape($listingToken) ?>"<?php if ($editing): ?> data-listing-id="<?= $listingId ?>"<?php elseif ($resumingDraft): ?> data-draft-id="<?= $listingId ?>"<?php endif; ?> class="bg-slate-900 text-slate-100 font-sans flex flex-col min-h-screen">

    <!-- navbar -->
    <?php site_navigation($activePage ?? ''); ?>

    <main class="container mx-auto px-4 py-10 flex-grow">
        <div class="max-w-2xl mx-auto">
            <!-- listing form -->
            <div class="bg-slate-800 rounded-lg shadow-sm border border-slate-700 p-6 md:p-8">
                <h2 class="text-2xl font-bold text-white mb-2 border-b pb-4"><i class="fas fa-tag text-brand mr-2"></i><?= $editing || $resumingDraft ? escape($pageTitle) : 'Post a Listing' ?></h2>
                <?php if ($editing): ?>
                    <div class="flex flex-wrap gap-4 text-sm mb-5">
                        <a href="my_listings.php" class="text-brand hover:underline">My Listings</a>
                        <a href="details.php?id=<?= $listingId ?>" class="text-slate-300 hover:underline">View Listing</a>
                    </div>
                    <p id="listing-edit-status" role="status" class="text-slate-300 mb-3">Loading listing…</p>
                    <p id="listing-edit-error" role="alert" class="hidden text-red-300 mb-3"></p>
                <?php else: ?>
                    <p class="text-sm text-slate-400 mb-6">Fill out the details below to list your item on the marketplace.</p>
                    <p id="listing-draft-status" role="status" class="text-sm text-slate-300"><?= $resumingDraft ? 'Loading draft…' : '' ?></p>
                <?php endif; ?>

                <form id="listing-form" class="space-y-5">
                    <?php if ($editing): ?>
                    <fieldset id="listing-edit-fields" class="space-y-5" disabled>
                    <?php endif; ?>
                    <div>
                        <label class="block text-sm font-bold text-slate-300 mb-1">Item Title</label>
                        <input type="text" required id="post-title" name="title" maxlength="<?= LISTING_TITLE_MAX_LENGTH ?>" placeholder="e.g. Ryzen 5 5600X Complete Box" class="w-full bg-slate-700 text-white border border-slate-600 rounded p-2 focus:outline-none focus:border-brand focus:ring-1 focus:ring-brand">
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
                            <input type="number" required id="post-price" name="price" min="0.01" max="9999999999.99" step="0.01" placeholder="e.g. 7500" class="w-full bg-slate-700 text-white border border-slate-600 rounded p-2 focus:outline-none focus:border-brand focus:ring-1 focus:ring-brand">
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
                            <label for="post-location" class="block text-sm font-bold text-slate-300 mb-1">Location</label>
                            <div class="relative" data-location-picker data-placeholder="Search city (e.g. Biñan, Laguna)">
                                <input type="text" required autocomplete="off" id="post-location" name="location" placeholder="Search city (e.g. Bi&ntilde;an, Laguna)" role="combobox" aria-autocomplete="list" aria-expanded="false" aria-controls="post-location-menu" class="w-full bg-slate-700 text-white border border-slate-600 rounded p-2 pr-14 focus:outline-none focus:border-brand focus:ring-1 focus:ring-brand">
                                <button type="button" data-location-clear aria-label="Clear location" class="hidden absolute right-8 top-1/2 -translate-y-1/2 text-slate-400 hover:text-white p-1 focus:outline-none">
                                    <i class="fas fa-times text-xs"></i>
                                </button>
                                <button type="button" data-location-toggle aria-label="Toggle Philippine cities list" class="absolute right-2 top-1/2 -translate-y-1/2 text-slate-400 hover:text-brand p-1 focus:outline-none">
                                    <i class="fas fa-chevron-down text-xs transition-transform duration-200" data-location-arrow></i>
                                </button>
                                <div id="post-location-menu" data-location-menu role="listbox" class="hidden absolute left-0 right-0 top-full mt-1.5 bg-slate-800 border border-slate-600 rounded-lg shadow-2xl py-1 z-50 max-h-60 overflow-y-auto" style="scrollbar-width: thin; scrollbar-color: #475569 #1e293b;"></div>
                            </div>
                        </div>
                    </div>

                    <label class="flex items-center gap-2 text-sm font-bold text-slate-300">
                        <input type="checkbox" id="post-negotiable" name="negotiable">
                        Negotiable price
                    </label>

                    <div>
                        <label for="post-specs" class="block text-sm font-bold text-slate-300 mb-1"><?= $editing ? 'Specs' : 'Description / Specs' ?></label>
                        <textarea id="post-specs" name="specs"<?= $editing ? '' : ' required' ?> rows="4" placeholder="Enter specifications (e.g. 16GB RAM, RTX 3060)..." class="w-full bg-slate-700 text-white border border-slate-600 rounded p-2 focus:outline-none focus:border-brand focus:ring-1 focus:ring-brand"></textarea>
                    </div>

                    <?php if ($editing): ?>
                    <div>
                        <label for="post-description" class="block text-sm font-bold text-slate-300 mb-1">Description</label>
                        <textarea id="post-description" name="description" rows="4" class="w-full bg-slate-700 text-white border border-slate-600 rounded p-2 focus:outline-none focus:border-brand focus:ring-1 focus:ring-brand"></textarea>
                    </div>
                    <?php else: ?>
                    <div>
                        <div class="flex items-center justify-between mb-1">
                            <label for="post-media" class="block text-sm font-bold text-slate-300">Photos &amp; Video <span class="text-brand">*</span></label>
                            <span id="media-count" class="text-xs text-slate-400">0/10 photos &bull; 0/1 video</span>
                        </div>
                        <div id="media-dropzone" tabindex="0" role="button" aria-label="Upload listing photos or video" class="border-2 border-dashed border-slate-600 hover:border-brand focus:border-brand rounded-lg p-6 text-center bg-slate-900/60 cursor-pointer transition">
                            <input type="file" id="post-media" multiple accept="image/jpeg,image/png,image/webp,video/mp4,video/webm" class="sr-only">
                            <i class="fas fa-cloud-upload-alt text-3xl text-brand mb-2 block"></i>
                            <p class="text-sm font-semibold text-white">Drag &amp; drop photos or a video here, or <span class="text-brand underline">browse files</span></p>
                            <p class="text-xs text-slate-400 mt-1">1&ndash;10 photos (JPG, PNG, WebP &bull; max 5 MB each) &bull; Optional 1 video (MP4, WebM &bull; max 25 MB)</p>
                        </div>
                        <p id="media-error" role="alert" class="hidden text-xs text-red-400 mt-2"></p>
                        <div id="media-previews" class="hidden grid grid-cols-2 sm:grid-cols-3 md:grid-cols-4 gap-3 mt-4"></div>
                        <p id="media-hint" class="hidden text-xs text-slate-400 mt-2"><i class="fas fa-star text-yellow-400 mr-1"></i>Click any photo to set it as the listing cover.</p>

                        <div id="upload-progress-wrap" class="hidden mt-4">
                            <div class="flex justify-between text-xs text-slate-300 mb-1">
                                <span id="upload-progress-label">Uploading media...</span>
                                <span id="upload-progress-pct">0%</span>
                            </div>
                            <div class="w-full bg-slate-700 rounded-full h-2 overflow-hidden">
                                <div id="upload-progress-bar" class="bg-brand h-2 rounded-full transition-all duration-150" style="width: 0%"></div>
                            </div>
                        </div>
                    </div>
                    <?php endif; ?>

                    <button type="submit" disabled class="w-full bg-brand text-white font-bold py-3 rounded hover:bg-brandDark transition shadow-md">
                        <?= $editing ? 'Save Changes' : ($resumingDraft ? 'Publish' : 'Post Listing') ?>
                    </button>
                    <?php if (!$editing): ?>
                    <div class="flex flex-wrap items-center gap-3">
                        <button id="listing-save-draft" type="button" disabled class="border border-slate-600 rounded px-4 py-2 text-sm font-semibold hover:bg-slate-700 disabled:opacity-50">Save draft</button>
                        <span class="text-xs text-slate-400">Drafts save listing details. Add photos and videos when publishing.</span>
                    </div>
                    <?php endif; ?>
                    <?php if ($editing): ?>
                    </fieldset>
                    <?php endif; ?>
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
