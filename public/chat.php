<?php
declare(strict_types=1);

require_once dirname(__DIR__) . '/app/forms.php';
require_once dirname(__DIR__) . '/app/layout.php';

header('Referrer-Policy: no-referrer');
header("Content-Security-Policy: default-src 'self'; script-src 'self'; connect-src 'self'; img-src 'self'; style-src 'self' https://cdnjs.cloudflare.com; font-src 'self' https://cdnjs.cloudflare.com; frame-ancestors 'none'; base-uri 'none'; object-src 'none'; form-action 'self'");
$chatToken = authenticated_page_token('chat_csrf');
$viewerId = (string) $_SESSION['user']['id'];
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <?php page_head('Messages'); ?>
</head>
<body data-page="chat" data-chat-csrf="<?= escape($chatToken) ?>" data-chat-viewer-id="<?= escape($viewerId) ?>" class="bg-slate-900 text-slate-100 font-sans flex flex-col min-h-screen">
    <?php site_navigation('chat.php'); ?>

    <main class="container mx-auto px-4 py-6 flex-grow max-w-6xl">
        <div id="chat-session-state" class="text-center py-10">
            <p id="chat-session-status" role="status" class="text-slate-300">Checking your messaging session…</p>
            <button id="chat-session-retry" type="button" class="hidden mt-3 text-brand hover:underline">Retry session</button>
        </div>

        <div id="chat-private" class="hidden flex flex-col md:flex-row gap-4">
            <aside class="w-full md:w-1/3 min-w-0 bg-slate-800 border border-slate-700 rounded-lg flex flex-col max-h-[35vh] md:max-h-none md:h-[75vh]" aria-labelledby="chat-inbox-heading">
                <h1 id="chat-inbox-heading" class="p-4 border-b border-slate-700 font-bold text-lg text-white">
                    <i class="fas fa-inbox text-brand mr-2" aria-hidden="true"></i>Messages
                </h1>
                <div class="overflow-y-auto p-2">
                    <p id="chat-inbox-status" role="status" class="px-2 py-1 text-sm text-slate-300"></p>
                    <ul id="chat-list" class="space-y-1"></ul>
                    <button id="chat-inbox-retry" type="button" class="hidden px-2 py-2 text-sm text-brand hover:underline">Retry inbox</button>
                    <button id="chat-inbox-older" type="button" class="hidden px-2 py-2 text-sm text-brand hover:underline disabled:opacity-50">Load older conversations</button>
                </div>
            </aside>

            <section id="chat-empty" class="w-full md:w-2/3 min-w-0 min-h-[16rem] bg-slate-800 border border-slate-700 rounded-lg flex flex-col items-center justify-center p-6 text-center">
                <i class="far fa-comments text-5xl text-slate-600 mb-4" aria-hidden="true"></i>
                <p id="chat-thread-status" role="status" class="text-slate-300"></p>
                <button id="chat-thread-retry" type="button" class="hidden mt-3 text-brand hover:underline">Retry conversation</button>
                <a id="chat-reopen-listing" class="hidden mt-3 text-brand hover:underline">Reopen listing</a>
            </section>

            <section id="chat-main" class="hidden w-full md:w-2/3 min-w-0 h-[65vh] md:h-[75vh] min-h-[23rem] bg-slate-800 border border-slate-700 rounded-lg flex flex-col" aria-labelledby="chat-peer-name">
                <header class="p-4 border-b border-slate-700">
                    <h2 id="chat-peer-name" class="font-bold text-white truncate"></h2>
                    <a id="chat-product-link" class="block text-sm text-brand hover:underline truncate"></a>
                    <p id="chat-listing-title" class="hidden text-sm text-slate-300 truncate"></p>
                    <button id="report-chat-user-btn" type="button" class="hidden text-sm text-slate-300 hover:text-white">Report this user</button>
                    <p id="marketplace-report-status" role="status" class="text-sm text-slate-300"></p>
                </header>

                <div id="chat-history" class="flex-grow overflow-y-auto p-4 sm:p-6 bg-slate-900/60">
                    <div class="text-center">
                        <button id="chat-history-older" type="button" class="hidden mb-3 text-sm text-brand hover:underline disabled:opacity-50">Load older messages</button>
                    </div>
                    <p id="chat-history-status" role="status" class="text-center text-sm text-slate-400"></p>
                    <ol id="chat-messages" class="space-y-3"></ol>
                </div>

                <div class="p-4 border-t border-slate-700">
                    <p id="chat-compose-status" role="status" class="text-sm text-slate-300"></p>
                    <form id="chat-form" class="flex items-end gap-2" autocomplete="off">
                        <label for="chat-input" class="sr-only">Message</label>
                        <textarea id="chat-input" rows="2" placeholder="Type a message…" autocomplete="off" spellcheck="false" required disabled class="min-w-0 flex-grow bg-slate-700 text-white border border-slate-600 rounded-lg px-3 py-2 resize-none focus:outline-none focus:border-brand disabled:opacity-50"></textarea>
                        <button type="submit" disabled class="bg-brand text-white rounded-lg px-3 py-2 font-semibold hover:bg-brandDark transition flex-shrink-0 disabled:opacity-50">Send</button>
                    </form>
                </div>
            </section>
        </div>
    </main>

    <?php marketplace_report_dialog(); ?>
    <?php site_scripts(); ?>
</body>
</html>
