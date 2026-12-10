<?php
declare(strict_types=1);

require_once dirname(__DIR__) . '/app/forms.php';
require_once dirname(__DIR__) . '/app/layout.php';

header('Referrer-Policy: no-referrer');
$profilePhotoSource = profile_photo_csp_source();
$imageSources = $profilePhotoSource === null ? "'self'" : "'self' " . $profilePhotoSource;
header("Content-Security-Policy: default-src 'self'; script-src 'self'; connect-src 'self'; img-src {$imageSources}; style-src 'self' https://cdnjs.cloudflare.com; font-src 'self' https://cdnjs.cloudflare.com; frame-ancestors 'none'; base-uri 'none'; object-src 'none'; form-action 'self'");
$chatToken = authenticated_page_token('chat_csrf');
$viewerId = (string) $_SESSION['user']['id'];
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <?php page_head('Messages'); ?>
    <link rel="stylesheet" href="assets/chat.css?v=<?= (int) @filemtime(__DIR__ . '/assets/chat.css') ?>">
</head>
<body data-page="chat" data-chat-csrf="<?= escape($chatToken) ?>" data-chat-viewer-id="<?= escape($viewerId) ?>" class="chat-page font-sans">
    <?php site_navigation('chat.php'); ?>

    <main class="chat-shell">
        <div id="chat-session-state" class="chat-session-card">
            <span class="chat-session-icon" aria-hidden="true">
                <i class="fas fa-comments"></i>
            </span>
            <p id="chat-session-status" role="status" class="chat-session-text">Checking your messaging session…</p>
            <button id="chat-session-retry" type="button" class="hidden chat-inline-btn chat-inline-btn-primary">Retry session</button>
        </div>

        <div id="chat-private" class="hidden chat-workspace">
            <aside class="chat-sidebar" aria-labelledby="chat-inbox-heading">
                <div class="chat-sidebar-head">
                    <div class="chat-sidebar-title-group">
                        <span class="chat-sidebar-icon" aria-hidden="true">
                            <i class="fas fa-inbox"></i>
                        </span>
                        <h1 id="chat-inbox-heading" class="chat-sidebar-heading">Messages</h1>
                    </div>
                    <div class="chat-sidebar-badges">
                        <span id="chat-inbox-count" class="hidden chat-inbox-count" aria-label="Conversation count"></span>
                        <span id="chat-admin-pill" class="hidden chat-admin-pill">
                            <i class="fas fa-user-shield" aria-hidden="true"></i>
                            <span>Admin</span>
                        </span>
                    </div>
                </div>
                <div class="chat-sidebar-body chat-scroll">
                    <p id="chat-inbox-status" role="status" class="chat-inbox-status"></p>
                    <ul id="chat-list" class="chat-list"></ul>
                    <div class="chat-sidebar-footer-actions">
                        <button id="chat-inbox-retry" type="button" class="hidden chat-inline-btn">Retry inbox</button>
                        <button id="chat-inbox-older" type="button" class="hidden chat-inline-btn">Load older conversations</button>
                    </div>
                </div>
            </aside>

            <section id="chat-empty" class="chat-empty-pane">
                <span class="chat-empty-icon" aria-hidden="true">
                    <i class="far fa-comments"></i>
                </span>
                <h2 class="chat-empty-heading">Private Messages</h2>
                <p id="chat-thread-status" role="status" class="chat-empty-copy"></p>
                <div class="chat-empty-actions">
                    <button id="chat-thread-retry" type="button" class="hidden chat-inline-btn chat-inline-btn-primary">Retry conversation</button>
                    <a id="chat-reopen-listing" class="hidden chat-action-link">Reopen listing</a>
                </div>
            </section>

            <section id="chat-main" class="hidden chat-thread-pane" aria-labelledby="chat-peer-name">
                <header class="chat-thread-header">
                    <div class="chat-thread-header-row">
                        <div class="chat-peer-block">
                            <span id="chat-peer-avatar" class="chat-peer-avatar rm-avatar" aria-hidden="true"></span>
                            <div class="chat-peer-meta">
                                <h2 id="chat-peer-name" class="chat-peer-name"></h2>
                                <div class="chat-listing-context">
                                    <i class="fas fa-tag chat-listing-tag-icon" aria-hidden="true"></i>
                                    <a id="chat-product-link" class="chat-listing-link"></a>
                                    <p id="chat-listing-title" class="hidden chat-listing-plain"></p>
                                </div>
                            </div>
                        </div>
                        <div class="chat-thread-actions">
                            <button id="report-chat-user-btn" type="button" class="hidden chat-report-btn">
                                <i class="fas fa-flag" aria-hidden="true"></i>
                                <span>Report user</span>
                            </button>
                            <a id="chat-admin-dashboard-link" href="admin.php" class="hidden chat-admin-link">
                                <i class="fas fa-user-shield" aria-hidden="true"></i>
                                <span>Admin Panel</span>
                            </a>
                        </div>
                    </div>
                    <p id="marketplace-report-status" role="status" class="chat-report-status"></p>
                </header>

                <div id="chat-history" class="chat-history chat-scroll">
                    <div class="chat-history-top">
                        <button id="chat-history-older" type="button" class="hidden chat-inline-btn">Load older messages</button>
                    </div>
                    <p id="chat-history-status" role="status" class="chat-history-status"></p>
                    <ol id="chat-messages" class="chat-messages"></ol>
                </div>

                <div class="chat-composer">
                    <p id="chat-compose-status" role="status" class="chat-compose-status"></p>
                    <form id="chat-form" class="chat-form" autocomplete="off">
                        <label for="chat-input" class="sr-only">Message</label>
                        <textarea id="chat-input" rows="1" placeholder="Write a message…" autocomplete="off" spellcheck="false" required disabled class="chat-input chat-scroll"></textarea>
                        <button type="submit" disabled class="chat-send-btn">
                            <i class="fas fa-paper-plane" aria-hidden="true"></i>
                            <span data-send-label>Send</span>
                        </button>
                    </form>
                    <div class="chat-composer-meta">
                        <span class="chat-composer-hint">Press Enter to send · Shift+Enter for a new line</span>
                        <span id="chat-char-count" class="chat-char-count">0 / 2,000</span>
                    </div>
                </div>
            </section>
        </div>
    </main>

    <?php marketplace_report_dialog(); ?>
    <?php site_scripts(); ?>
</body>
</html>
