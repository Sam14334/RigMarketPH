<?php
require_once dirname(__DIR__) . '/app/layout.php';
$pageTitle = 'Messages';
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <?php page_head($pageTitle); ?>
</head>
<body data-page="chat" class="bg-slate-900 text-slate-100 font-sans flex flex-col min-h-screen">

    <!-- navbar -->
    <?php site_navigation($activePage ?? ''); ?>

    <main class="container mx-auto px-4 py-6 md:py-8 flex-grow max-w-6xl">
        <div class="flex flex-col md:flex-row gap-5 h-[calc(100vh-10rem)] min-h-[540px]">
            <!-- Conversation List Sidebar (visible by default on mobile; hidden on mobile when a chat is active) -->
            <aside id="chat-sidebar" class="w-full md:w-5/12 lg:w-1/3 bg-slate-800 border border-slate-700 rounded-xl shadow-md flex flex-col overflow-hidden h-full">
                <div class="p-4 border-b border-slate-700 bg-slate-800/95 flex items-center justify-between">
                    <h1 class="font-bold text-lg text-white flex items-center gap-2">
                        <i class="fas fa-inbox text-brand"></i>
                        <span>Messages</span>
                    </h1>
                    <span id="chat-count-badge" class="text-xs font-semibold text-slate-300 bg-slate-900 border border-slate-700 px-2.5 py-0.5 rounded-full">0</span>
                </div>
                <div class="p-3 border-b border-slate-700/70 bg-slate-900/40">
                    <div class="relative">
                        <i class="fas fa-search text-slate-400 text-xs absolute left-3 top-1/2 -translate-y-1/2"></i>
                        <input type="text" id="chat-search-input" placeholder="Search conversations..." class="w-full bg-slate-900 border border-slate-700 rounded-lg pl-8 pr-3 py-2 text-xs text-white placeholder-slate-400 focus:outline-none focus:border-brand">
                    </div>
                </div>
                <div class="flex-grow overflow-y-auto p-2 space-y-1.5" id="chat-list"></div>
            </aside>

            <!-- Active Conversation Panel -->
            <section id="chat-main" class="w-full md:w-7/12 lg:w-2/3 bg-slate-800 border border-slate-700 rounded-xl shadow-md flex-col overflow-hidden h-full hidden">
                <!-- Active Chat Header -->
                <div class="p-3.5 md:p-4 border-b border-slate-700 flex flex-col sm:flex-row sm:items-center justify-between gap-3 bg-slate-800/95">
                    <div class="flex items-center gap-3 min-w-0">
                        <button type="button" id="chat-mobile-back" class="md:hidden w-9 h-9 rounded-lg bg-slate-900 border border-slate-700 text-slate-300 hover:text-white flex items-center justify-center flex-shrink-0" aria-label="Back to conversations">
                            <i class="fas fa-arrow-left text-sm"></i>
                        </button>
                        <div class="w-10 h-10 bg-brand text-white rounded-full flex items-center justify-center font-bold text-base flex-shrink-0 shadow-sm">
                            <span id="chat-seller-initial">S</span>
                        </div>
                        <div class="min-w-0">
                            <h2 class="font-bold text-white truncate" id="chat-seller-name">Seller Name</h2>
                            <p class="text-xs text-emerald-400 font-medium flex items-center gap-1.5">
                                <span class="w-1.5 h-1.5 rounded-full bg-emerald-400 inline-block"></span>
                                <span>Active now</span>
                            </p>
                        </div>
                    </div>

                    <a id="chat-product-link" href="#" class="flex items-center gap-3 bg-slate-900 border border-slate-700 hover:border-brand/60 p-2 rounded-lg transition max-w-full sm:max-w-xs w-full sm:w-auto">
                        <img id="chat-product-img" alt="Product" class="w-11 h-11 object-cover rounded bg-slate-700 flex-shrink-0">
                        <div class="overflow-hidden min-w-0">
                            <h3 class="text-xs font-bold text-white truncate" id="chat-product-title">Product Title</h3>
                            <p class="text-xs font-bold text-brand mt-0.5" id="chat-product-price">&#8369; 0</p>
                        </div>
                    </a>
                </div>

                <!-- Message History -->
                <div class="flex-grow overflow-y-auto p-4 md:p-6 space-y-3 bg-slate-900/60" id="chat-messages">
                    <div class="flex justify-center mb-2">
                        <span class="text-[11px] bg-slate-800 text-slate-400 border border-slate-700 px-3 py-1 rounded-full">Today</span>
                    </div>
                </div>

                <!-- Message Input Bar -->
                <div class="p-3.5 md:p-4 border-t border-slate-700 bg-slate-800">
                    <form id="chat-form" class="flex items-center gap-2.5">
                        <input type="text" id="chat-input" placeholder="Type a message..." required autocomplete="off" class="flex-grow bg-slate-900 text-white border border-slate-700 rounded-full px-4 py-2.5 text-sm placeholder-slate-400 focus:outline-none focus:border-brand focus:ring-1 focus:ring-brand">
                        <button type="submit" aria-label="Send message" class="bg-brand text-white rounded-full w-10 h-10 flex items-center justify-center hover:bg-brandDark transition flex-shrink-0 shadow-md">
                            <i class="fas fa-paper-plane text-sm"></i>
                        </button>
                    </form>
                </div>
            </section>

            <!-- Desktop Empty State -->
            <div class="hidden md:flex md:w-7/12 lg:w-2/3 bg-slate-800 border border-slate-700 rounded-xl shadow-md flex-col items-center justify-center h-full p-8 text-center" id="chat-empty">
                <div class="w-16 h-16 rounded-full bg-slate-900 border border-slate-700 flex items-center justify-center text-3xl text-slate-500 mb-4">
                    <i class="far fa-comments"></i>
                </div>
                <h2 class="text-xl font-bold text-slate-200">No Chat Selected</h2>
                <p class="text-sm text-slate-400 mt-2 max-w-sm">Select a conversation on the left or start a new one from any product listing.</p>
            </div>
        </div>
    </main>

    <!-- scripts -->
    <?php site_scripts(); ?>
</body>
</html>
