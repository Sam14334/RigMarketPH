<?php
require_once dirname(__DIR__) . '/app/layout.php';
$pageTitle = 'Chat';
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <?php page_head($pageTitle); ?>
</head>
<body data-page="chat" class="bg-slate-900 text-slate-100 font-sans flex flex-col min-h-screen">

    <!-- navbar -->
    <?php site_navigation($activePage ?? ''); ?>

    <main class="container mx-auto px-4 py-8 flex-grow flex flex-col md:flex-row gap-6 max-w-6xl">
        <!-- chat list sidebar -->
        <aside class="w-full md:w-1/3 bg-slate-800 border border-slate-700 rounded-lg shadow-sm flex flex-col h-[75vh]">
            <div class="p-4 border-b border-slate-700 bg-slate-800">
                <h2 class="font-bold text-lg text-white"><i class="fas fa-inbox text-brand mr-2"></i>Messages</h2>
            </div>
            <div class="flex-grow overflow-y-auto p-2" id="chat-list"></div>
        </aside>

        <!-- active conversation -->
        <div class="w-full md:w-2/3 bg-slate-800 border border-slate-700 rounded-lg shadow-sm flex flex-col h-[75vh] hidden" id="chat-main">
            <div class="p-4 border-b border-slate-700 flex flex-col sm:flex-row items-start sm:items-center justify-between bg-slate-800">
                <div class="flex items-center space-x-3 mb-3 sm:mb-0">
                    <div class="w-10 h-10 bg-brand text-white rounded-full flex items-center justify-center font-bold text-lg">
                        <span id="chat-seller-initial">S</span>
                    </div>
                    <div>
                        <h3 class="font-bold text-white" id="chat-seller-name">Seller Name</h3>
                        <p class="text-xs text-green-500 font-medium">Online</p>
                    </div>
                </div>
                
                <a id="chat-product-link" href="#" class="flex items-center space-x-3 bg-slate-800 border border-slate-700 p-2 rounded hover:bg-slate-700 transition max-w-sm w-full sm:w-auto">
                    <img id="chat-product-img" alt="Product" class="w-12 h-12 object-cover rounded">
                    <div class="overflow-hidden">
                        <h4 class="text-sm font-bold text-white truncate" id="chat-product-title">Product Title</h4>
                        <p class="text-xs font-bold text-brand" id="chat-product-price">&#8369; 0</p>
                    </div>
                </a>
            </div>

            <!-- message history -->
            <div class="flex-grow overflow-y-auto p-6 space-y-4 bg-slate-900/60" id="chat-messages">
                <div class="flex justify-center mb-4">
                    <span class="text-xs bg-slate-800 text-slate-400 border border-slate-700 px-3 py-1 rounded-full">Today</span>
                </div>
            </div>

            <!-- message input -->
            <div class="p-4 border-t border-slate-700 bg-slate-800">
                <form id="chat-form" class="flex space-x-2">
                    <input type="text" id="chat-input" placeholder="Type a message..." required class="flex-grow bg-slate-700 text-white border border-slate-600 rounded-full px-4 py-2 focus:outline-none focus:border-brand focus:ring-1 focus:ring-brand">
                    <button type="submit" class="bg-brand text-white rounded-full w-10 h-10 flex items-center justify-center hover:bg-brandDark transition flex-shrink-0">
                        <i class="fas fa-paper-plane"></i>
                    </button>
                </form>
            </div>
        </div>
        
        <!-- empty state -->
        <div class="w-full md:w-2/3 bg-slate-800 border border-slate-700 rounded-lg shadow-sm flex flex-col items-center justify-center h-[75vh]" id="chat-empty">
            <div class="text-6xl text-slate-600 mb-4"><i class="far fa-comments"></i></div>
            <h2 class="text-xl font-bold text-slate-300">No Chat Selected</h2>
            <p class="text-slate-400 mt-2">Select a conversation or start a new one from a listing.</p>
        </div>
    </main>

    <!-- scripts -->
    <?php site_scripts(); ?>
</body>
</html>
