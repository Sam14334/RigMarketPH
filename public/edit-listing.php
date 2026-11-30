<?php
require_once dirname(__DIR__) . '/app/layout.php';
require_once dirname(__DIR__) . '/app/data.php';
$pageTitle = 'Edit Listing';
$activePage = 'my-listings.php';
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <?php page_head($pageTitle); ?>
</head>
<body data-page="edit-listing" class="bg-slate-900 text-slate-100 font-sans flex flex-col min-h-screen">

    <!-- navbar -->
    <?php site_navigation($activePage); ?>

    <main class="container mx-auto px-4 py-8 md:py-10 flex-grow">
        <div class="max-w-2xl mx-auto">
            <a href="my-listings.php" class="inline-flex items-center gap-1.5 text-sm font-semibold text-brand hover:underline mb-5">
                <i class="fas fa-arrow-left text-xs"></i>
                <span>Back to My Listings</span>
            </a>

            <!-- Feedback Banner -->
            <div id="edit-feedback" class="hidden mb-5 px-4 py-3 rounded-lg border text-sm font-medium flex items-center justify-between">
                <div class="flex items-center gap-2.5">
                    <i id="edit-feedback-icon" class="fas fa-check-circle"></i>
                    <span id="edit-feedback-text"></span>
                </div>
                <button type="button" id="edit-feedback-close" class="text-slate-400 hover:text-white transition" aria-label="Dismiss message">
                    <i class="fas fa-times"></i>
                </button>
            </div>

            <!-- Edit Listing Card -->
            <div class="bg-slate-800 rounded-xl shadow-md border border-slate-700 p-6 md:p-8">
                <div class="flex flex-col sm:flex-row sm:items-center sm:justify-between gap-2 pb-4 mb-6 border-b border-slate-700">
                    <div>
                        <h1 class="text-2xl font-bold text-white flex items-center gap-2.5">
                            <i class="fas fa-pen-to-square text-brand"></i>
                            <span>Edit Listing</span>
                        </h1>
                        <p class="text-sm text-slate-400 mt-1">Update your hardware details, pricing, or media gallery.</p>
                    </div>
                    <span id="edit-listing-badge" class="self-start sm:self-center text-xs font-semibold uppercase tracking-wider px-2.5 py-1 rounded bg-slate-900 border border-slate-700 text-slate-300">
                        Listing #101
                    </span>
                </div>

                <!-- Backend team: wire form submit to update_listing endpoint with multipart/form-data -->
                <form id="edit-listing-form" class="space-y-5">
                    <input type="hidden" id="edit-id" name="id" value="101">

                    <div>
                        <label for="edit-title" class="block text-sm font-bold text-slate-300 mb-1">Item Title</label>
                        <input type="text" required id="edit-title" name="title" placeholder="e.g. Ryzen 5 5600X Complete Box" class="w-full bg-slate-700 text-white border border-slate-600 rounded-lg p-2.5 focus:outline-none focus:border-brand focus:ring-1 focus:ring-brand">
                    </div>

                    <div class="grid grid-cols-1 md:grid-cols-2 gap-5">
                        <div>
                            <label for="edit-category" class="block text-sm font-bold text-slate-300 mb-1">Category</label>
                            <select id="edit-category" name="category_id" required class="w-full bg-slate-700 text-white border border-slate-600 rounded-lg p-2.5 focus:outline-none focus:border-brand">
                                <option value="">Select Category...</option>
                                <option value="Processors">Processors</option>
                                <option value="Graphics Cards (GPU)">Graphics Cards (GPU)</option>
                                <option value="Laptops">Laptops</option>
                                <option value="Monitors">Monitors</option>
                                <option value="Peripherals">Peripherals</option>
                                <option value="Full Rigs">Full Rigs</option>
                            </select>
                        </div>
                        <div>
                            <label for="edit-price" class="block text-sm font-bold text-slate-300 mb-1">Price (&#8369;)</label>
                            <input type="number" min="1" step="1" required id="edit-price" name="price" placeholder="e.g. 7500" class="w-full bg-slate-700 text-white border border-slate-600 rounded-lg p-2.5 focus:outline-none focus:border-brand focus:ring-1 focus:ring-brand">
                        </div>
                    </div>

                    <div class="grid grid-cols-1 md:grid-cols-2 gap-5">
                        <div>
                            <label for="edit-condition" class="block text-sm font-bold text-slate-300 mb-1">Condition</label>
                            <select id="edit-condition" name="condition" required class="w-full bg-slate-700 text-white border border-slate-600 rounded-lg p-2.5 focus:outline-none focus:border-brand">
                                <option value="">Select Condition...</option>
                                <?php foreach (CONDITIONS as $condition): ?>
                                    <option value="<?= escape($condition) ?>"><?= escape($condition) ?></option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                        <div>
                            <label for="edit-location" class="block text-sm font-bold text-slate-300 mb-1">Location</label>
                            <input type="text" required id="edit-location" name="location" placeholder="e.g. Bi&ntilde;an, Laguna" class="w-full bg-slate-700 text-white border border-slate-600 rounded-lg p-2.5 focus:outline-none focus:border-brand focus:ring-1 focus:ring-brand">
                        </div>
                    </div>

                    <div>
                        <label for="edit-specs" class="block text-sm font-bold text-slate-300 mb-1">Specifications</label>
                        <input type="text" id="edit-specs" name="specs" placeholder="e.g. 8GB GDDR6, Dual Fan, PCIe 4.0, Complete Box" class="w-full bg-slate-700 text-white border border-slate-600 rounded-lg p-2.5 focus:outline-none focus:border-brand focus:ring-1 focus:ring-brand">
                    </div>

                    <div>
                        <label for="edit-description" class="block text-sm font-bold text-slate-300 mb-1">Description / Notes</label>
                        <textarea id="edit-description" name="description" required rows="4" placeholder="Include usage history, warranty info, RFS, or meetup preferences..." class="w-full bg-slate-700 text-white border border-slate-600 rounded-lg p-2.5 focus:outline-none focus:border-brand focus:ring-1 focus:ring-brand"></textarea>
                    </div>

                    <!-- Existing & New Photos / Video Section -->
                    <div class="pt-2">
                        <div class="flex items-center justify-between mb-2">
                            <label class="block text-sm font-bold text-slate-300">Photos &amp; Video</label>
                            <span id="media-count-label" class="text-xs text-slate-400">0 files attached</span>
                        </div>

                        <!-- Existing Media Thumbnails -->
                        <div id="existing-media-grid" class="grid grid-cols-2 sm:grid-cols-3 gap-3 mb-4"></div>

                        <!-- Upload Dropzone -->
                        <label for="edit-media-upload" class="flex flex-col items-center justify-center w-full border-2 border-dashed border-slate-600 hover:border-brand bg-slate-900/60 hover:bg-slate-900 rounded-xl p-6 cursor-pointer transition text-center group">
                            <div class="w-11 h-11 rounded-full bg-slate-800 border border-slate-700 group-hover:border-brand/50 flex items-center justify-center mb-2.5 text-brand">
                                <i class="fas fa-cloud-upload-alt text-lg"></i>
                            </div>
                            <p class="text-sm font-semibold text-white">Click to upload new photos or a short video</p>
                            <p class="text-xs text-slate-400 mt-1">JPG, PNG, WEBP, or MP4 (benchmark / testing clip)</p>
                            <input id="edit-media-upload" name="media[]" type="file" accept="image/*,video/mp4,video/webm" multiple class="hidden">
                        </label>
                    </div>

                    <!-- Action Buttons -->
                    <div class="pt-4 border-t border-slate-700 flex flex-col-reverse sm:flex-row sm:justify-end gap-3">
                        <a href="my-listings.php" class="w-full sm:w-auto text-center px-6 py-3 rounded-lg bg-slate-700 hover:bg-slate-600 text-slate-200 font-semibold transition">
                            Cancel
                        </a>
                        <button type="submit" id="save-changes-btn" class="w-full sm:w-auto px-7 py-3 rounded-lg bg-brand hover:bg-brandDark text-white font-bold transition shadow-md inline-flex items-center justify-center gap-2">
                            <i class="fas fa-floppy-disk"></i>
                            <span>Save Changes</span>
                        </button>
                    </div>
                </form>
            </div>
        </div>
    </main>

    <!-- footer -->
    <?php site_footer(); ?>

    <!-- scripts -->
    <?php site_scripts(); ?>
    <script>
        (function () {
            'use strict';

            // Sample pre-filled listings keyed by ?id= for UI preview
            const sampleListings = {
                101: {
                    id: 101,
                    title: 'ASUS Dual RTX 3060 Ti OC 8GB GDDR6',
                    category: 'Graphics Cards (GPU)',
                    price: 15500,
                    condition: 'Like New',
                    location: 'Quezon City',
                    specs: '8GB GDDR6, Dual Axial-Tech Fans, Complete Box & Receipt',
                    description: 'Lightly used for 1080p gaming only, never mined. Temps peak at 66C in FurMark. Can do meetup at SM North EDSA or Trinoma, or LBC/J&T shipping.',
                    media: [
                        { id: 'm1', type: 'image', isPrimary: true, name: 'rtx-3060ti-front.jpg', url: 'https://images.unsplash.com/photo-1591488320449-011701bb6704?auto=format&fit=crop&w=640&q=80' },
                        { id: 'm2', type: 'image', isPrimary: false, name: 'rtx-3060ti-box.jpg', url: 'https://images.unsplash.com/photo-1587202372775-e229f172b9d7?auto=format&fit=crop&w=640&q=80' },
                        { id: 'm3', type: 'video', isPrimary: false, name: 'furmark-stress-test.mp4', url: '' }
                    ]
                },
                102: {
                    id: 102,
                    title: 'AMD Ryzen 7 5700X3D (Tray + Cooler)',
                    category: 'Processors',
                    price: 11200,
                    condition: 'Slightly Used',
                    location: 'Makati City',
                    specs: '8-Core / 16-Thread, 96MB L3 Cache, AM4 Socket',
                    description: 'Upgraded to AM5. No bent pins, runs cool with PBO curve optimizer. Includes DeepCool AK400 air cooler.',
                    media: [
                        { id: 'm4', type: 'image', isPrimary: true, name: 'ryzen-5700x3d.jpg', url: 'https://images.unsplash.com/photo-1555617981-dac3880eac6e?auto=format&fit=crop&w=640&q=80' }
                    ]
                },
                103: {
                    id: 103,
                    title: 'Keychron Q1 Pro Wireless Mechanical Keyboard',
                    category: 'Peripherals',
                    price: 7800,
                    condition: 'Brand New',
                    location: 'Biñan, Laguna',
                    specs: '75% Layout, CNC Aluminum Body, Bluetooth 5.1, K Pro Red Switches',
                    description: 'Sealed extra unit from group buy. Meetup around Pavilion Mall / PUP Biñan or Lalamove.',
                    media: [
                        { id: 'm5', type: 'image', isPrimary: true, name: 'keychron-q1-pro.jpg', url: 'https://images.unsplash.com/photo-1587829741301-dc798b83add3?auto=format&fit=crop&w=640&q=80' }
                    ]
                },
                104: {
                    id: 104,
                    title: 'LG UltraGear 27GP850 27" 1440p 165Hz Nano IPS',
                    category: 'Monitors',
                    price: 13000,
                    condition: 'Slightly Used',
                    location: 'Pasig City',
                    specs: '27" QHD 2560x1440, 165Hz (OC 180Hz), 1ms GtG, G-Sync Compatible',
                    description: 'Zero dead pixels, minimal backlight bleed. Complete with original stand, DisplayPort cable, and box.',
                    media: [
                        { id: 'm6', type: 'image', isPrimary: true, name: 'lg-ultragear-27.jpg', url: 'https://images.unsplash.com/photo-1527443224154-c4a3942d3acf?auto=format&fit=crop&w=640&q=80' }
                    ]
                }
            };

            const params = new URLSearchParams(window.location.search);
            const requestedId = Number(params.get('id')) || 101;
            const currentListing = sampleListings[requestedId] || sampleListings[101];
            let mediaItems = currentListing.media.map(m => ({ ...m }));

            function escapeHtml(str) {
                return String(str ?? '').replace(/[&<>"']/g, c => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c]));
            }

            function renderMedia() {
                const $grid = $('#existing-media-grid');
                $('#media-count-label').text(`${mediaItems.length} ${mediaItems.length === 1 ? 'file' : 'files'} attached`);

                if (mediaItems.length === 0) {
                    $grid.html('<div class="col-span-full text-center py-5 text-xs text-slate-400 bg-slate-900/50 rounded-lg border border-slate-700">No media attached yet. Upload photos or a testing video below.</div>');
                    return;
                }

                $grid.html(mediaItems.map((item, idx) => `
                    <div class="relative group bg-slate-900 border ${item.isPrimary ? 'border-brand' : 'border-slate-700'} rounded-lg overflow-hidden">
                        <div class="h-28 w-full flex items-center justify-center bg-slate-950 overflow-hidden">
                            ${item.type === 'video'
                                ? `<div class="text-center px-2">
                                        <i class="fas fa-film text-2xl text-brand mb-1 block"></i>
                                        <span class="text-[11px] text-slate-300 font-medium break-all line-clamp-1">${escapeHtml(item.name)}</span>
                                   </div>`
                                : `<img src="${escapeHtml(item.url)}" alt="${escapeHtml(item.name)}" class="w-full h-full object-cover">`
                            }
                        </div>
                        <div class="p-2 flex items-center justify-between gap-1 bg-slate-900 border-t border-slate-800">
                            ${item.isPrimary
                                ? '<span class="text-[10px] font-bold uppercase tracking-wider text-brand">Cover</span>'
                                : `<button type="button" class="set-cover-btn text-[11px] text-slate-400 hover:text-white transition" data-idx="${idx}">Set Cover</button>`
                            }
                            <button type="button" class="remove-media-btn text-xs text-red-400 hover:text-red-300 px-1.5 py-0.5 rounded hover:bg-red-500/10 transition" data-idx="${idx}" aria-label="Remove media">
                                <i class="fas fa-trash-alt"></i> Remove
                            </button>
                        </div>
                    </div>
                `).join(''));
            }

            function showFeedback(message, isError = false) {
                const $box = $('#edit-feedback');
                const cls = isError
                    ? 'bg-red-900/40 border-red-500/50 text-red-200'
                    : 'bg-emerald-900/40 border-emerald-500/50 text-emerald-200';
                $box
                    .removeClass('hidden bg-red-900/40 border-red-500/50 text-red-200 bg-emerald-900/40 border-emerald-500/50 text-emerald-200')
                    .addClass(cls);
                $('#edit-feedback-icon').attr('class', isError ? 'fas fa-exclamation-triangle text-red-400' : 'fas fa-check-circle text-emerald-400');
                $('#edit-feedback-text').text(message);
            }

            $(function () {
                // Pre-fill form fields
                $('#edit-id').val(currentListing.id);
                $('#edit-listing-badge').text(`Listing #${currentListing.id}`);
                $('#edit-title').val(currentListing.title);
                $('#edit-category').val(currentListing.category);
                $('#edit-price').val(currentListing.price);
                $('#edit-condition').val(currentListing.condition);
                $('#edit-location').val(currentListing.location);
                $('#edit-specs').val(currentListing.specs);
                $('#edit-description').val(currentListing.description);
                renderMedia();

                // Remove existing or newly added media
                $('#existing-media-grid').on('click', '.remove-media-btn', function () {
                    const idx = Number($(this).data('idx'));
                    const wasPrimary = mediaItems[idx]?.isPrimary;
                    mediaItems.splice(idx, 1);
                    if (wasPrimary && mediaItems.length > 0) {
                        mediaItems[0].isPrimary = true;
                    }
                    renderMedia();
                });

                // Set cover image
                $('#existing-media-grid').on('click', '.set-cover-btn', function () {
                    const idx = Number($(this).data('idx'));
                    mediaItems.forEach((m, i) => { m.isPrimary = i === idx; });
                    renderMedia();
                });

                // Handle new photo/video file uploads
                $('#edit-media-upload').on('change', function () {
                    const files = Array.from(this.files || []);
                    files.forEach(file => {
                        const isVideo = file.type.startsWith('video/');
                        mediaItems.push({
                            id: 'new-' + Date.now() + '-' + Math.random().toString(36).slice(2, 6),
                            type: isVideo ? 'video' : 'image',
                            isPrimary: mediaItems.length === 0 && !isVideo,
                            name: file.name,
                            url: isVideo ? '' : URL.createObjectURL(file)
                        });
                    });
                    renderMedia();
                    this.value = '';
                });

                // Demo save handler (replace with fetch to backend update endpoint)
                $('#edit-listing-form').on('submit', function (e) {
                    e.preventDefault();
                    const title = ($('#edit-title').val() || '').trim();
                    const price = Number($('#edit-price').val());
                    if (!title || price <= 0) {
                        showFeedback('Please provide a valid title and price.', true);
                        return;
                    }
                    showFeedback(`Changes saved for "${title}"! (UI preview — backend persistence will be connected next.)`);
                    $('html, body').animate({ scrollTop: 0 }, 200);
                });

                $('#edit-feedback-close').on('click', function () {
                    $('#edit-feedback').addClass('hidden');
                });
            });
        })();
    </script>
</body>
</html>
