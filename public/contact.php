<?php
require_once dirname(__DIR__) . '/app/layout.php';
require_once dirname(__DIR__) . '/app/forms.php';
$pageTitle = 'Contact Support';
$activePage = 'contact.php';
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <?php page_head($pageTitle); ?>
    <style>
        /* Custom dark scrollbar for dropdown menus */
        .custom-scrollbar::-webkit-scrollbar { width: 7px; }
        .custom-scrollbar::-webkit-scrollbar-track { background: #0f172a; border-radius: 6px; }
        .custom-scrollbar::-webkit-scrollbar-thumb { background: #475569; border-radius: 6px; }
        .custom-scrollbar::-webkit-scrollbar-thumb:hover { background: #D2232A; }

        /* Page entry animation */
        @keyframes contactFadeSlideDown {
            0% { opacity: 0; transform: translateY(-16px); }
            100% { opacity: 1; transform: translateY(0); }
        }
        .contact-card-reveal {
            animation: contactFadeSlideDown 0.45s cubic-bezier(0.16, 1, 0.3, 1) forwards;
            padding: 1.75rem;
        }
        @media (min-width: 768px) {
            .contact-card-reveal {
                padding: 2.25rem;
            }
        }

        /* Header layout & icon badge */
        .contact-header {
            display: flex;
            align-items: flex-start;
            gap: 1rem;
            padding-bottom: 1.35rem;
            margin-bottom: 1.65rem;
            border-bottom: 1px solid #334155;
        }
        .contact-header-title {
            font-size: 1.5rem;
            font-weight: 700;
            color: #ffffff;
            line-height: 1.25;
            margin-bottom: 0.35rem;
        }
        .contact-header-sub {
            font-size: 0.9rem;
            color: #94a3b8;
            line-height: 1.5;
        }
        .contact-icon-badge {
            width: 44px;
            height: 44px;
            border-radius: 10px;
            background: rgba(210, 35, 42, 0.14);
            border: 1px solid rgba(210, 35, 42, 0.35);
            color: #D2232A;
            display: inline-flex;
            align-items: center;
            justify-content: center;
            font-size: 1.1rem;
            flex-shrink: 0;
            margin-top: 2px;
        }

        /* Form grid & field spacing */
        .contact-form-fields {
            display: flex;
            flex-direction: column;
            gap: 1.35rem;
        }
        .contact-row-2col {
            display: grid;
            grid-template-columns: 1fr;
            gap: 1.25rem;
        }
        @media (min-width: 768px) {
            .contact-row-2col {
                grid-template-columns: 1fr 1fr;
                gap: 1.25rem;
            }
        }
        .contact-label {
            display: block;
            font-size: 0.875rem;
            font-weight: 700;
            color: #cbd5e1;
            margin-bottom: 0.5rem;
            line-height: 1.3;
        }
        .contact-input,
        .contact-textarea {
            width: 100%;
            background-color: #334155;
            color: #ffffff;
            border: 1px solid #475569;
            border-radius: 8px;
            font-size: 0.9375rem;
            transition: border-color 0.18s ease, box-shadow 0.18s ease;
            box-sizing: border-box;
        }
        .contact-input {
            min-height: 46px;
            padding: 0.7rem 0.95rem;
            line-height: 1.4;
        }
        .contact-textarea {
            min-height: 152px;
            padding: 0.85rem 0.95rem;
            line-height: 1.55;
            resize: vertical;
        }
        .contact-input::placeholder,
        .contact-textarea::placeholder {
            color: #94a3b8;
        }
        .contact-input:focus,
        .contact-textarea:focus {
            outline: none;
            border-color: #D2232A;
            box-shadow: 0 0 0 1px #D2232A;
        }

        /* Custom animated select trigger & menu */
        .contact-select-btn {
            width: 100%;
            min-height: 46px;
            background-color: #334155;
            border: 1px solid #475569;
            border-radius: 8px;
            padding: 0.7rem 0.95rem;
            display: flex;
            align-items: center;
            justify-content: space-between;
            gap: 0.75rem;
            text-align: left;
            font-size: 0.9375rem;
            line-height: 1.4;
            cursor: pointer;
            transition: border-color 0.18s ease, box-shadow 0.18s ease, background-color 0.18s ease;
            box-sizing: border-box;
        }
        .contact-select-btn:hover:not(:disabled),
        .contact-select-btn:focus-visible,
        .contact-select-btn.contact-btn-open {
            border-color: #D2232A;
            box-shadow: 0 0 0 1px #D2232A;
            outline: none;
        }
        .contact-select-btn:disabled {
            opacity: 0.55;
            cursor: not-allowed;
        }
        .contact-select-menu {
            position: absolute;
            left: 0;
            right: 0;
            top: 100%;
            margin-top: 0.45rem;
            background-color: #1e293b;
            border: 1px solid #334155;
            border-radius: 10px;
            box-shadow: 0 18px 36px rgba(0, 0, 0, 0.45);
            padding: 0.375rem 0;
            max-height: 220px;
            overflow-y: auto;
            z-index: 40;
            opacity: 0;
            visibility: hidden;
            transform: translateY(-6px);
            pointer-events: none;
            transition: opacity 0.2s ease-out, transform 0.2s ease-out, visibility 0.2s ease-out;
            scrollbar-width: thin;
            scrollbar-color: #475569 #1e293b;
        }
        .contact-select-menu.contact-menu-open {
            opacity: 1;
            visibility: visible;
            transform: translateY(0);
            pointer-events: auto;
        }
        .contact-option {
            min-height: 42px;
            padding: 0.55rem 0.95rem;
            display: flex;
            align-items: center;
            justify-content: space-between;
            gap: 0.5rem;
            font-size: 0.875rem;
            cursor: pointer;
            transition: background-color 0.15s ease, color 0.15s ease;
        }
        @keyframes contactOptionFadeIn {
            from { opacity: 0; transform: translateY(-4px); }
            to { opacity: 1; transform: translateY(0); }
        }
        .contact-select-menu.contact-menu-open .contact-option.contact-option-reveal {
            animation: contactOptionFadeIn 0.22s cubic-bezier(0.16, 1, 0.3, 1) backwards;
        }

        .contact-submit-btn {
            width: 100%;
            min-height: 48px;
            padding: 0.75rem 1.25rem;
            border-radius: 8px;
            display: inline-flex;
            align-items: center;
            justify-content: center;
            gap: 0.55rem;
            font-size: 0.95rem;
            font-weight: 700;
            margin-top: 0.25rem;
        }

        @media (prefers-reduced-motion: reduce) {
            .contact-card-reveal,
            .contact-select-menu .contact-option.contact-option-reveal {
                animation: none !important;
            }
            .contact-select-menu {
                transition: none !important;
            }
        }
    </style>
</head>
<body data-page="contact" class="bg-slate-900 text-slate-100 font-sans flex flex-col min-h-screen">

    <!-- navbar -->
    <?php site_navigation($activePage ?? ''); ?>

    <main class="container mx-auto px-4 py-10 flex-grow">
        <div class="max-w-2xl mx-auto">
            <!-- contact form card -->
            <div class="contact-card-reveal bg-slate-800 rounded-xl border border-slate-700 shadow-xl h-fit">
                <div class="contact-header">
                    <span class="contact-icon-badge" aria-hidden="true">
                        <i class="fas fa-envelope"></i>
                    </span>
                    <div>
                        <h1 class="contact-header-title">Contact Support</h1>
                        <p class="contact-header-sub">Need help with a listing, transaction, or account? Send our team a message.</p>
                    </div>
                </div>

                <!-- Alert Banner for AJAX feedback (hidden by default) -->
                <div id="alert-box" role="status" class="hidden mb-6 p-4 rounded-lg text-sm font-medium border flex items-start justify-between gap-3">
                    <div class="flex items-center space-x-3">
                        <i id="alert-icon" class="fas fa-info-circle text-lg"></i>
                        <span id="alert-message"></span>
                    </div>
                    <button type="button" id="alert-close" aria-label="Dismiss notification" class="text-slate-400 hover:text-white transition flex-shrink-0">
                        <i class="fas fa-times"></i>
                    </button>
                </div>

                <form id="contact-form" action="process.php" method="post" class="contact-form-fields">
                    <div class="contact-row-2col">
                        <div>
                            <label for="contact-name" class="contact-label">Your Name</label>
                            <input id="contact-name" type="text" name="name" required placeholder="e.g. Juan dela Cruz" class="contact-input">
                        </div>
                        <div>
                            <label for="contact-email" class="contact-label">Email Address</label>
                            <input id="contact-email" type="email" name="email" required maxlength="<?= CONTACT_EMAIL_MAX_LENGTH ?>" placeholder="e.g. juan@example.com" class="contact-input">
                        </div>
                    </div>

                    <!-- 2-Tier Animated Cascading Dropdowns -->
                    <div class="contact-row-2col">
                        <div class="relative" id="category-dropdown-wrapper">
                            <label for="support-category-btn" class="contact-label">Support Category</label>
                            <select id="support-category" name="category" class="hidden" aria-hidden="true" tabindex="-1">
                                <option value="">Loading categories...</option>
                            </select>
                            <button type="button" id="support-category-btn" class="contact-select-btn" aria-haspopup="listbox" aria-expanded="false" aria-controls="support-category-menu" disabled>
                                <span id="support-category-label" class="truncate text-slate-400">Loading categories...</span>
                                <i id="support-category-arrow" class="fas fa-chevron-down text-xs text-slate-400 transition-transform duration-200 flex-shrink-0"></i>
                            </button>
                            <div id="support-category-menu" role="listbox" class="contact-select-menu custom-scrollbar"></div>
                        </div>

                        <div class="relative" id="issue-dropdown-wrapper">
                            <label for="support-issue-btn" class="contact-label">Specific Issue</label>
                            <select id="support-issue" name="issue" disabled class="hidden" aria-hidden="true" tabindex="-1">
                                <option value="">Select category first</option>
                            </select>
                            <button type="button" id="support-issue-btn" class="contact-select-btn" aria-haspopup="listbox" aria-expanded="false" aria-controls="support-issue-menu" disabled>
                                <span id="support-issue-label" class="truncate text-slate-400">Select category first</span>
                                <i id="support-issue-arrow" class="fas fa-chevron-down text-xs text-slate-400 transition-transform duration-200 flex-shrink-0"></i>
                            </button>
                            <div id="support-issue-menu" role="listbox" class="contact-select-menu custom-scrollbar"></div>
                        </div>
                    </div>

                    <div>
                        <label for="contact-message" class="contact-label">Message</label>
                        <textarea id="contact-message" name="message" required rows="5" placeholder="Please describe your concern in detail..." class="contact-textarea"></textarea>
                    </div>

                    <button type="submit" id="submit-btn" class="contact-submit-btn bg-brand text-white hover:bg-brandDark transition shadow-md cursor-pointer disabled:opacity-60">
                        <span id="submit-spinner" class="hidden"><i class="fas fa-spinner fa-spin" aria-hidden="true"></i></span>
                        <span id="submit-icon"><i class="fas fa-paper-plane text-xs" aria-hidden="true"></i></span>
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
