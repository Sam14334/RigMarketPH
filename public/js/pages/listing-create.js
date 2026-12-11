/**
 * @file public/js/pages/listing-create.js
 * @job New listing submission form and signed cloud media upload manager
 * @dedicated-to `public/listing.php` when creating a new listing (`body[data-page="listing"]`)
 *
 * Manages:
 * - Drag-and-drop & file-picker media selection (`#media-dropzone`, `#post-media`) with
 *   format/size/count validation (up to 10 photos <= 5 MB each, 1 video <= 25 MB)
 * - Live image/video previews (`#media-previews`), cover photo selection, and item removal
 * - Populating `#post-category` from `api.php?action=categories`
 * - Requesting signed upload URLs (`sign_upload`), uploading files via XHR PUT with live
 *   progress tracking (`#upload-progress-wrap`), and submitting `create_listing`
 */

import { request, getSession, listingMutation } from '../core/api.js';
import { loadCategories } from '../core/catalog.js?v=20261211-1';

const MAX_LISTING_IMAGES = 10;
const MAX_LISTING_VIDEOS = 1;
const MAX_IMAGE_BYTES = 5 * 1024 * 1024;
const MAX_VIDEO_BYTES = 25 * 1024 * 1024;
const IMAGE_MIMES = new Set(['image/jpeg', 'image/png', 'image/webp']);
const VIDEO_MIMES = new Set(['video/mp4', 'video/webm']);

function formatFileSize(bytes) {
    if (bytes >= 1024 * 1024) return (bytes / (1024 * 1024)).toFixed(1) + ' MB';
    return Math.max(1, Math.round(bytes / 1024)) + ' KB';
}

function uploadToSignedUrl(uploadUrl, file, onProgress) {
    return new Promise((resolve, reject) => {
        const xhr = new XMLHttpRequest();
        xhr.open('PUT', uploadUrl, true);
        xhr.setRequestHeader('Content-Type', file.type);
        xhr.upload.onprogress = event => {
            if (event.lengthComputable && typeof onProgress === 'function') {
                onProgress(event.loaded, event.total);
            }
        };
        xhr.onload = () => {
            if (xhr.status >= 200 && xhr.status < 300) {
                resolve();
            } else {
                reject(new Error('Cloud upload failed (HTTP ' + xhr.status + ').'));
            }
        };
        xhr.onerror = () => reject(new Error('Network error while uploading ' + file.name + '.'));
        xhr.send(file);
    });
}

/**
 * Initializes the new-listing form and media uploader on `listing.php`.
 */
export async function initListing() {
    const $form = $('#listing-form');
    const $category = $('#post-category');
    const $submit = $form.find('button[type="submit"]');
    const $saveDraft = $('#listing-save-draft');
    const $draftStatus = $('#listing-draft-status');
    const draftId = document.body.dataset.draftId;
    const submitLabel = $submit.text().trim();
    const $dropzone = $('#media-dropzone');
    const $fileInput = $('#post-media');
    const $previews = $('#media-previews');
    const $mediaCount = $('#media-count');
    const $mediaError = $('#media-error');
    const $mediaHint = $('#media-hint');
    const $progressWrap = $('#upload-progress-wrap');
    const $progressBar = $('#upload-progress-bar');
    const $progressPct = $('#upload-progress-pct');
    const $progressLabel = $('#upload-progress-label');

    const selectedMedia = [];
    let nextMediaId = 1;

    function listingFields() {
        return {
            title: $('#post-title').val().trim(),
            category_id: $category.val(),
            price: $('#post-price').val().trim(),
            condition: $('#post-condition').val(),
            location: $('#post-location').val().trim(),
            specs: $('#post-specs').val().trim(),
            negotiable: $('#post-negotiable').prop('checked'),
        };
    }

    function showMediaError(message) {
        if (!message) {
            $mediaError.addClass('hidden').text('');
        } else {
            $mediaError.removeClass('hidden').text(message);
        }
    }

    function ensureCoverImage() {
        const hasPrimary = selectedMedia.some(item => item.mediaType === 'image' && item.isPrimary);
        if (!hasPrimary) {
            const firstImage = selectedMedia.find(item => item.mediaType === 'image');
            if (firstImage) firstImage.isPrimary = true;
        }
    }

    function renderMediaPreviews() {
        ensureCoverImage();
        const imageCount = selectedMedia.filter(item => item.mediaType === 'image').length;
        const videoCount = selectedMedia.filter(item => item.mediaType === 'video').length;
        $mediaCount.text(`${imageCount}/${MAX_LISTING_IMAGES} photos • ${videoCount}/${MAX_LISTING_VIDEOS} video`);

        $previews.empty();
        if (selectedMedia.length === 0) {
            $previews.addClass('hidden');
            $mediaHint.addClass('hidden');
            return;
        }

        $previews.removeClass('hidden');
        $mediaHint.toggleClass('hidden', imageCount < 2);

        selectedMedia.forEach(item => {
            const isImage = item.mediaType === 'image';
            const $card = $('<div class="relative rounded-lg overflow-hidden border-2 bg-slate-900 group">')
                .addClass(item.isPrimary ? 'border-brand' : 'border-slate-700');

            if (isImage) {
                const $mediaBtn = $('<button type="button" class="block w-full text-left focus:outline-none" title="Set as cover photo">').append(
                    $('<img class="w-full h-28 object-cover block">').attr({ src: item.previewUrl, alt: item.file.name })
                ).on('click', () => {
                    selectedMedia.forEach(m => { m.isPrimary = false; });
                    item.isPrimary = true;
                    renderMediaPreviews();
                });
                $card.append($mediaBtn);
            } else {
                $card.append(
                    $('<div class="relative w-full h-28 bg-black flex items-center justify-center">').append(
                        $('<video class="w-full h-28 object-cover opacity-80" muted playsinline preload="metadata">').attr('src', item.previewUrl),
                        $('<span class="absolute inset-0 flex items-center justify-center pointer-events-none"><i class="fas fa-play-circle text-brand text-3xl drop-shadow"></i></span>')
                    )
                );
            }

            if (item.isPrimary) {
                $card.append('<span class="absolute top-1.5 left-1.5 bg-brand text-white text-[10px] font-bold px-2 py-0.5 rounded shadow uppercase tracking-wide"><i class="fas fa-star mr-1"></i>Cover</span>');
            } else if (!isImage) {
                $card.append('<span class="absolute top-1.5 left-1.5 bg-slate-900/90 text-white text-[10px] font-bold px-2 py-0.5 rounded shadow uppercase tracking-wide">Video</span>');
            }

            const $removeBtn = $('<button type="button" aria-label="Remove file" class="absolute top-1.5 right-1.5 bg-slate-900/85 hover:bg-red-600 text-white w-6 h-6 rounded-full flex items-center justify-center text-xs transition shadow">&times;</button>')
                .on('click', event => {
                    event.stopPropagation();
                    URL.revokeObjectURL(item.previewUrl);
                    const idx = selectedMedia.findIndex(m => m.id === item.id);
                    if (idx !== -1) selectedMedia.splice(idx, 1);
                    showMediaError('');
                    renderMediaPreviews();
                });
            $card.append($removeBtn);

            $card.append(
                $('<div class="px-2 py-1 bg-slate-800/90 text-[11px] text-slate-300 flex justify-between items-center gap-1">').append(
                    $('<span class="truncate">').text(item.file.name),
                    $('<span class="text-slate-400 flex-shrink-0">').text(formatFileSize(item.file.size))
                )
            );

            $previews.append($card);
        });
    }

    function addFiles(fileList) {
        showMediaError('');
        const errors = [];

        for (const file of Array.from(fileList)) {
            const isImage = IMAGE_MIMES.has(file.type);
            const isVideo = VIDEO_MIMES.has(file.type);

            if (!isImage && !isVideo) {
                errors.push(`${file.name}: unsupported format (use JPG, PNG, WebP, MP4, or WebM).`);
                continue;
            }
            if (isImage) {
                if (file.size > MAX_IMAGE_BYTES) {
                    errors.push(`${file.name}: exceeds 5 MB image limit.`);
                    continue;
                }
                const imageCount = selectedMedia.filter(m => m.mediaType === 'image').length;
                if (imageCount >= MAX_LISTING_IMAGES) {
                    errors.push(`Maximum ${MAX_LISTING_IMAGES} photos allowed per listing.`);
                    continue;
                }
            } else {
                if (file.size > MAX_VIDEO_BYTES) {
                    errors.push(`${file.name}: exceeds 25 MB video limit.`);
                    continue;
                }
                const videoCount = selectedMedia.filter(m => m.mediaType === 'video').length;
                if (videoCount >= MAX_LISTING_VIDEOS) {
                    errors.push(`Maximum ${MAX_LISTING_VIDEOS} video allowed per listing.`);
                    continue;
                }
            }

            selectedMedia.push({
                id: nextMediaId++,
                file,
                mediaType: isImage ? 'image' : 'video',
                previewUrl: URL.createObjectURL(file),
                isPrimary: false,
            });
        }

        if (errors.length > 0) {
            showMediaError(errors[0]);
        }
        renderMediaPreviews();
    }

    $dropzone.on('click', () => $fileInput.trigger('click'));
    $dropzone.on('keydown', event => {
        if (event.key === 'Enter' || event.key === ' ') {
            event.preventDefault();
            $fileInput.trigger('click');
        }
    });
    $fileInput.on('click', event => event.stopPropagation());
    $fileInput.on('change', function () {
        if (this.files && this.files.length > 0) {
            addFiles(this.files);
            this.value = '';
        }
    });

    $dropzone.on('dragenter dragover', event => {
        event.preventDefault();
        event.stopPropagation();
        $dropzone.addClass('border-brand bg-slate-800/80');
    });
    $dropzone.on('dragleave dragend', event => {
        event.preventDefault();
        event.stopPropagation();
        $dropzone.removeClass('border-brand bg-slate-800/80');
    });
    $dropzone.on('drop', event => {
        event.preventDefault();
        event.stopPropagation();
        $dropzone.removeClass('border-brand bg-slate-800/80');
        const files = event.originalEvent?.dataTransfer?.files;
        if (files && files.length > 0) {
            addFiles(files);
        }
    });

    const categories = await loadCategories().catch(() => []);

    if (categories.length === 0) {
        $category.find('option').text('Listing categories unavailable');
        $draftStatus.text('Listing categories could not be loaded. Reload the page to try again.');
        return;
    }

    categories.forEach(category => {
        $('<option>').val(category.id).text(category.name).appendTo($category);
    });
    if (draftId) {
        try {
            const { data } = await request('listing_draft', { query: { id: draftId } });
            for (const [name, value] of Object.entries(data.fields)) {
                const field = $form[0].elements.namedItem(name);
                if (!field) continue;
                if (field.type === 'checkbox') {
                    field.checked = value === true;
                } else {
                    field.value = value;
                }
            }
            $('#post-location').trigger('input');
            $draftStatus.text('');
        } catch (error) {
            $draftStatus.text(error.message);
            return;
        }
    }
    $category.prop('disabled', false);
    $submit.add($saveDraft).prop('disabled', false);

    $saveDraft.on('click', async function () {
        const fields = listingFields();
        if (draftId) fields.id = draftId;
        $submit.add($saveDraft).prop('disabled', true);
        $draftStatus.text('Saving draft…');
        try {
            await listingMutation('save_listing_draft', fields);
            window.location.href = 'my_listings.php#drafts';
        } catch (error) {
            $draftStatus.text(error.message);
            $submit.add($saveDraft).prop('disabled', false);
        }
    });

    $form.on('submit', async function (event) {
        event.preventDefault();
        if ($submit.prop('disabled')) return;
        showMediaError('');

        const fields = listingFields();
        const { title, price } = fields;
        if (!/[^\p{White_Space}\p{Cc}\p{Cf}\p{Default_Ignorable_Code_Point}]/u.test(title)) {
            showMediaError('Enter a listing title.');
            $('#post-title').focus();
            return;
        }
        const $price = $('#post-price');
        if (!/^(?:[0-9]{1,10}(?:\.[0-9]{1,2})?|\.[0-9]{1,2})$/.test(price) || Number(price) <= 0) {
            showMediaError('Enter a price from 0.01 to 9,999,999,999.99 with up to two decimal places.');
            $price.focus();
            return;
        }

        const hasPhoto = selectedMedia.some(item => item.mediaType === 'image');
        if (!hasPhoto) {
            showMediaError('Please add at least 1 photo for your listing cover.');
            $dropzone.focus();
            return;
        }

        $submit.prop('disabled', true).text('Preparing upload...');
        $saveDraft.prop('disabled', true);
        $progressWrap.removeClass('hidden');
        $progressBar.css('width', '0%');
        $progressPct.text('0%');
        $progressLabel.text('Preparing secure upload...');

        try {
            if (!await getSession()) {
                alert('You must be logged in to post a listing!');
                window.location.href = 'login.php';
                return;
            }

            // Order: primary cover photo first, then remaining photos, then optional video
            const ordered = [
                ...selectedMedia.filter(m => m.mediaType === 'image' && m.isPrimary),
                ...selectedMedia.filter(m => m.mediaType === 'image' && !m.isPrimary),
                ...selectedMedia.filter(m => m.mediaType === 'video'),
            ];

            const signRes = await request('sign_upload', {
                method: 'POST',
                headers: { 'Content-Type': 'application/json' },
                body: JSON.stringify({
                    files: ordered.map(m => ({ type: m.file.type, size: m.file.size })),
                }),
            });

            const uploads = signRes.uploads;
            const totalBytes = ordered.reduce((sum, item) => sum + item.file.size, 0) || 1;
            const loadedPerFile = new Array(ordered.length).fill(0);

            const updateProgress = () => {
                const loaded = loadedPerFile.reduce((sum, n) => sum + n, 0);
                const pct = Math.min(100, Math.round((loaded / totalBytes) * 100));
                $progressBar.css('width', pct + '%');
                $progressPct.text(pct + '%');
            };

            for (let i = 0; i < ordered.length; i++) {
                $progressLabel.text(`Uploading ${i + 1} of ${ordered.length}: ${ordered[i].file.name}`);
                await uploadToSignedUrl(uploads[i].upload_url, ordered[i].file, loaded => {
                    loadedPerFile[i] = loaded;
                    updateProgress();
                });
                loadedPerFile[i] = ordered[i].file.size;
                updateProgress();
            }

            $progressLabel.text('Saving listing...');
            $submit.text('Saving Listing...');

            const payload = {
                ...fields,
                media: ordered.map((item, i) => ({
                    storage_path: uploads[i].storage_path,
                    media_type: uploads[i].media_type,
                    is_primary: item.isPrimary,
                })),
            };

            if (draftId) payload.draft_id = draftId;
            const result = await listingMutation('create_listing', payload);
            alert(result.message);
            window.location.href = 'products.php';
        } catch (error) {
            showMediaError(error.message || 'An error occurred while posting your listing. Please try again.');
            $progressWrap.addClass('hidden');
            $submit.prop('disabled', false).text(submitLabel);
            $saveDraft.prop('disabled', false);
        }
    });
}
