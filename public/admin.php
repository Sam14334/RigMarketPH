<?php
declare(strict_types=1);

require_once dirname(__DIR__) . '/app/db.php';
require_once dirname(__DIR__) . '/app/forms.php';
require_once dirname(__DIR__) . '/app/layout.php';

try {
    if (session_status() !== PHP_SESSION_ACTIVE) {
        session_start(['use_strict_mode' => true]);
    }
    require_admin_page();
    $_SESSION['admin_csrf'] ??= bin2hex(random_bytes(32));
    $adminToken = $_SESSION['admin_csrf'];
    session_write_close();
} catch (AccountLookupUnavailable | SupabaseNotConfigured $error) {
    error_log('RigMarket PH: ' . $error->getMessage());
    http_response_code(503);
    render_result('Service Unavailable', 'error', 'Could not verify your account. Please try again.', 'Back to Home', 'index.php');
}

$pageTitle = 'Admin Dashboard';
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <?php page_head($pageTitle); ?>
    <style>
        /* Custom dark scrollbars */
        .custom-scrollbar::-webkit-scrollbar { width: 7px; height: 7px; }
        .custom-scrollbar::-webkit-scrollbar-track { background: #0f172a; border-radius: 6px; }
        .custom-scrollbar::-webkit-scrollbar-thumb { background: #475569; border-radius: 6px; }
        .custom-scrollbar::-webkit-scrollbar-thumb:hover { background: #D2232A; }

        /* Page entry reveal */
        @keyframes admFadeSlideDown {
            0% { opacity: 0; transform: translateY(-12px); }
            100% { opacity: 1; transform: translateY(0); }
        }
        .adm-reveal {
            animation: admFadeSlideDown 0.38s cubic-bezier(0.16, 1, 0.3, 1) forwards;
        }
        .adm-tabular {
            font-variant-numeric: tabular-nums;
        }

        /* Header */
        .adm-page-header {
            display: flex;
            flex-direction: column;
            gap: 1rem;
            margin-bottom: 1.75rem;
        }
        @media (min-width: 768px) {
            .adm-page-header {
                flex-direction: row;
                align-items: center;
                justify-content: space-between;
            }
        }
        .adm-header-left {
            display: flex;
            align-items: flex-start;
            gap: 1rem;
        }
        .adm-icon-badge {
            width: 46px;
            height: 46px;
            border-radius: 10px;
            background: rgba(210, 35, 42, 0.14);
            border: 1px solid rgba(210, 35, 42, 0.38);
            color: #D2232A;
            display: inline-flex;
            align-items: center;
            justify-content: center;
            font-size: 1.15rem;
            flex-shrink: 0;
            margin-top: 2px;
        }
        .adm-summary {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(min(100%, 12rem), 1fr));
            gap: 0.75rem;
            margin-bottom: 1.25rem;
        }
        .adm-summary > div {
            padding: 1rem;
            background-color: #1e293b;
            border: 1px solid #334155;
            border-radius: 12px;
        }

        /* Toast Banner */
        .adm-toast {
            margin-bottom: 1.25rem;
            padding: 0.85rem 1.1rem;
            border-radius: 10px;
            border: 1px solid transparent;
            display: flex;
            align-items: center;
            justify-content: space-between;
            gap: 0.75rem;
            font-size: 0.875rem;
            font-weight: 500;
        }
        .adm-toast.hidden { display: none; }
        .adm-toast-content {
            display: flex;
            align-items: center;
            gap: 0.65rem;
            min-width: 0;
        }
        .adm-toast-success { background: rgba(6, 78, 59, 0.45); border-color: rgba(16, 185, 129, 0.5); color: #a7f3d0; }
        .adm-toast-warning { background: rgba(120, 53, 15, 0.45); border-color: rgba(245, 158, 11, 0.5); color: #fde68a; }
        .adm-toast-danger { background: rgba(127, 29, 29, 0.45); border-color: rgba(239, 68, 68, 0.5); color: #fecaca; }

        /* Workspace Card & Tabs */
        .adm-workspace {
            background-color: #1e293b;
            border: 1px solid #334155;
            border-radius: 12px;
            overflow: visible;
            box-shadow: 0 12px 28px rgba(0, 0, 0, 0.28);
        }
        .adm-tab-bar-wrap {
            background-color: rgba(15, 23, 42, 0.6);
            border-bottom: 1px solid #334155;
            padding: 0.65rem 1rem;
            border-top-left-radius: 12px;
            border-top-right-radius: 12px;
            overflow-x: auto;
        }
        .adm-tab-bar {
            position: relative;
            display: inline-flex;
            align-items: center;
            gap: 0.35rem;
        }
        .adm-tab-pill {
            position: absolute;
            top: 0;
            left: 0;
            height: 100%;
            border-radius: 8px;
            background-color: rgba(210, 35, 42, 0.16);
            box-shadow: inset 0 0 0 1px rgba(210, 35, 42, 0.42);
            pointer-events: none;
            z-index: 0;
            transition: transform 0.28s cubic-bezier(0.22, 1, 0.36, 1), width 0.28s cubic-bezier(0.22, 1, 0.36, 1);
        }
        .adm-tab-btn {
            position: relative;
            z-index: 1;
            display: inline-flex;
            align-items: center;
            gap: 0.5rem;
            padding: 0.55rem 0.95rem;
            border-radius: 8px;
            font-size: 0.875rem;
            font-weight: 600;
            color: #94a3b8;
            white-space: nowrap;
            cursor: pointer;
            transition: color 0.18s ease;
        }
        .adm-tab-btn:hover { color: #ffffff; }
        .adm-tab-btn.adm-tab-active { color: #ffffff; }
        .adm-tab-btn.adm-tab-active i { color: #D2232A; }
        .adm-tab-count {
            font-size: 0.72rem;
            font-weight: 700;
            padding: 0.1rem 0.5rem;
            border-radius: 9999px;
            background-color: #334155;
            color: #e2e8f0;
        }
        .adm-tab-btn.adm-tab-active .adm-tab-count {
            background-color: rgba(210, 35, 42, 0.25);
            color: #fecaca;
        }

        /* Panel Content & Filter Toolbar */
        .adm-panel {
            padding: 1.5rem;
        }
        .adm-panel.hidden { display: none; }
        @keyframes admSlideFromRight {
            from { opacity: 0; transform: translateX(16px); }
            to { opacity: 1; transform: translateX(0); }
        }
        @keyframes admSlideFromLeft {
            from { opacity: 0; transform: translateX(-16px); }
            to { opacity: 1; transform: translateX(0); }
        }
        @keyframes admContentFadeSlide {
            from { opacity: 0; transform: translateY(8px); }
            to { opacity: 1; transform: translateY(0); }
        }
        .adm-panel-enter-right {
            animation: admSlideFromRight 0.28s cubic-bezier(0.22, 1, 0.36, 1);
        }
        .adm-panel-enter-left {
            animation: admSlideFromLeft 0.28s cubic-bezier(0.22, 1, 0.36, 1);
        }
        .adm-content-fade {
            animation: admContentFadeSlide 0.24s cubic-bezier(0.22, 1, 0.36, 1);
        }
        .adm-toolbar {
            display: flex;
            flex-direction: column;
            gap: 0.9rem;
            margin-bottom: 1.25rem;
        }
        @media (min-width: 768px) {
            .adm-toolbar {
                flex-direction: row;
                align-items: center;
                justify-content: space-between;
            }
        }
        .adm-filter-pills {
            position: relative;
            display: inline-flex;
            flex-wrap: wrap;
            align-items: center;
            gap: 0.45rem;
        }
        .adm-filter-slider {
            position: absolute;
            top: 0;
            left: 0;
            border-radius: 9999px;
            background-color: #D2232A;
            box-shadow: 0 4px 12px rgba(210, 35, 42, 0.28);
            pointer-events: none;
            z-index: 0;
            opacity: 0;
            transition: transform 0.28s cubic-bezier(0.22, 1, 0.36, 1), width 0.28s cubic-bezier(0.22, 1, 0.36, 1), height 0.28s cubic-bezier(0.22, 1, 0.36, 1), opacity 0.16s ease;
            will-change: transform, width, height;
        }
        .adm-pill-btn {
            position: relative;
            z-index: 1;
            padding: 0.42rem 0.85rem;
            border-radius: 9999px;
            font-size: 0.8rem;
            font-weight: 600;
            background-color: rgba(15, 23, 42, 0.45);
            border: 1px solid #334155;
            color: #cbd5e1;
            cursor: pointer;
            transition: background-color 0.18s ease, border-color 0.18s ease, color 0.18s ease;
        }
        .adm-pill-btn:hover {
            border-color: #64748b;
            color: #ffffff;
        }
        .adm-pill-btn:focus-visible {
            outline: 2px solid #D2232A;
            outline-offset: 2px;
        }
        .adm-pill-btn.adm-pill-active {
            background-color: #D2232A;
            border-color: #D2232A;
            color: #ffffff;
        }
        .adm-filter-pills.adm-has-slider .adm-pill-btn.adm-pill-active {
            background-color: transparent;
            border-color: transparent;
        }
        .adm-search-wrap {
            position: relative;
            width: 100%;
        }
        @media (min-width: 768px) {
            .adm-search-wrap { width: 270px; }
        }
        .adm-search-icon {
            position: absolute;
            left: 0.8rem;
            top: 50%;
            transform: translateY(-50%);
            color: #94a3b8;
            font-size: 0.8rem;
            pointer-events: none;
        }
        .adm-search-input {
            width: 100%;
            min-height: 40px;
            background-color: #0f172a;
            border: 1px solid #334155;
            border-radius: 8px;
            padding: 0.5rem 0.8rem 0.5rem 2.2rem;
            font-size: 0.875rem;
            color: #ffffff;
            transition: border-color 0.18s ease, box-shadow 0.18s ease;
        }
        .adm-search-input::placeholder { color: #64748b; }
        .adm-search-input:focus {
            outline: none;
            border-color: #D2232A;
            box-shadow: 0 0 0 1px #D2232A;
        }

        /* Tables */
        .adm-table-wrap {
            overflow-x: auto;
            border: 1px solid #334155;
            border-radius: 10px;
            background-color: rgba(15, 23, 42, 0.45);
        }
        .adm-table {
            width: 100%;
            border-collapse: collapse;
            text-align: left;
            min-width: 680px;
        }
        .adm-table thead {
            background-color: #0f172a;
            border-bottom: 1px solid #334155;
        }
        .adm-table th {
            padding: 0.8rem 1rem;
            font-size: 0.72rem;
            font-weight: 700;
            text-transform: uppercase;
            letter-spacing: 0.05em;
            color: #94a3b8;
        }
        .adm-table td {
            padding: 0.9rem 1rem;
            font-size: 0.875rem;
            color: #cbd5e1;
            border-bottom: 1px solid rgba(51, 65, 85, 0.7);
            vertical-align: middle;
        }
        .adm-table tbody tr:last-child td { border-bottom: 0; }
        .adm-table tbody tr { transition: background-color 0.15s ease; }
        .adm-table tbody tr:hover { background-color: rgba(30, 41, 59, 0.75); }
        .adm-table th.adm-col-num,
        .adm-table td.adm-col-num {
            text-align: center;
        }

        /* Separated User Groups (Administrators vs Community Users) */
        .adm-user-groups {
            display: flex;
            flex-direction: column;
            gap: 1.75rem;
        }
        .adm-user-group.hidden { display: none; }
        .adm-group-header {
            display: flex;
            align-items: center;
            justify-content: space-between;
            gap: 0.75rem;
            margin-bottom: 0.75rem;
            padding: 0 0.15rem;
        }
        .adm-group-title-wrap {
            display: flex;
            align-items: center;
            gap: 0.65rem;
            min-width: 0;
        }
        .adm-group-icon {
            width: 30px;
            height: 30px;
            border-radius: 8px;
            display: inline-flex;
            align-items: center;
            justify-content: center;
            font-size: 0.78rem;
            flex-shrink: 0;
        }
        .adm-group-icon-admin {
            background-color: rgba(210, 35, 42, 0.16);
            border: 1px solid rgba(210, 35, 42, 0.4);
            color: #fca5a5;
        }
        .adm-group-icon-users {
            background-color: rgba(51, 65, 85, 0.75);
            border: 1px solid #475569;
            color: #cbd5e1;
        }
        .adm-group-title {
            margin: 0;
            font-size: 0.9375rem;
            font-weight: 700;
            line-height: 1.3;
            color: #f8fafc;
        }
        .adm-group-subtitle {
            margin: 0;
            font-size: 0.78rem;
            line-height: 1.35;
            color: #94a3b8;
        }
        .adm-group-count {
            display: inline-flex;
            align-items: center;
            justify-content: center;
            min-width: 26px;
            height: 24px;
            padding: 0 0.55rem;
            border-radius: 9999px;
            background-color: #0f172a;
            border: 1px solid #334155;
            color: #cbd5e1;
            font-size: 0.75rem;
            font-weight: 700;
            font-variant-numeric: tabular-nums;
            flex-shrink: 0;
        }
        .adm-table-wrap-admin {
            border-color: rgba(210, 35, 42, 0.32);
            background-color: rgba(15, 23, 42, 0.62);
        }

        /* User & Listing Table Cells — explicit spacing independent of Tailwind build */
        .adm-user-cell,
        .adm-listing-cell {
            display: flex;
            align-items: center;
            gap: 0.85rem;
            min-width: 0;
        }
        .adm-user-avatar {
            width: 36px;
            height: 36px;
            border-radius: 9999px;
            background-color: #334155;
            border: 1px solid #475569;
            color: #f8fafc;
            font-size: 0.85rem;
            font-weight: 700;
            display: inline-flex;
            align-items: center;
            justify-content: center;
            flex-shrink: 0;
        }
        .adm-user-avatar-admin {
            background-color: rgba(210, 35, 42, 0.18);
            border-color: rgba(210, 35, 42, 0.48);
            color: #fca5a5;
        }
        .adm-user-avatar-lg {
            width: 44px;
            height: 44px;
            font-size: 1rem;
        }
        .adm-user-meta,
        .adm-listing-meta {
            display: flex;
            flex-direction: column;
            gap: 0.25rem;
            min-width: 0;
        }
        .adm-user-name {
            font-size: 0.9rem;
            font-weight: 600;
            color: #ffffff;
            line-height: 1.3;
            overflow: hidden;
            text-overflow: ellipsis;
            white-space: nowrap;
        }
        .adm-user-joined {
            font-size: 0.76rem;
            color: #94a3b8;
            line-height: 1.3;
            white-space: nowrap;
        }
        .adm-row-actions {
            display: inline-flex;
            align-items: center;
            justify-content: flex-end;
            gap: 0.5rem;
            flex-wrap: wrap;
        }
        .adm-protected-tag {
            display: inline-flex;
            align-items: center;
            gap: 0.35rem;
            padding: 0.32rem 0.65rem;
            border-radius: 7px;
            background-color: rgba(15, 23, 42, 0.7);
            border: 1px solid #334155;
            color: #94a3b8;
            font-size: 0.75rem;
            font-weight: 600;
            white-space: nowrap;
        }
        .adm-modal-box {
            padding: 0.95rem 1rem;
            border-radius: 10px;
            background-color: #0f172a;
            border: 1px solid #334155;
        }
        .adm-modal-list-row {
            padding: 0.7rem 0.85rem;
            border-radius: 8px;
            background-color: #0f172a;
            border: 1px solid #334155;
            display: flex;
            align-items: center;
            justify-content: space-between;
            gap: 0.75rem;
            font-size: 0.8rem;
        }
        .adm-modal-label {
            display: block;
            font-size: 0.75rem;
            font-weight: 700;
            text-transform: uppercase;
            letter-spacing: 0.05em;
            color: #94a3b8;
            margin-bottom: 0.45rem;
        }

        /* Badges */
        .adm-badge {
            display: inline-flex;
            align-items: center;
            gap: 0.35rem;
            padding: 0.2rem 0.6rem;
            border-radius: 9999px;
            font-size: 0.72rem;
            font-weight: 700;
            white-space: nowrap;
        }
        .adm-badge-dot { width: 6px; height: 6px; border-radius: 9999px; }
        .adm-badge-emerald { background: rgba(16, 185, 129, 0.16); color: #6ee7b7; border: 1px solid rgba(16, 185, 129, 0.35); }
        .adm-badge-emerald .adm-badge-dot { background: #34d399; }
        .adm-badge-amber { background: rgba(245, 158, 11, 0.16); color: #fcd34d; border: 1px solid rgba(245, 158, 11, 0.35); }
        .adm-badge-amber .adm-badge-dot { background: #fbbf24; }
        .adm-badge-sky { background: rgba(56, 189, 248, 0.16); color: #7dd3fc; border: 1px solid rgba(56, 189, 248, 0.35); }
        .adm-badge-sky .adm-badge-dot { background: #38bdf8; }
        .adm-badge-red { background: rgba(239, 68, 68, 0.16); color: #fca5a5; border: 1px solid rgba(239, 68, 68, 0.35); }
        .adm-badge-red .adm-badge-dot { background: #f87171; }
        .adm-badge-brand { background: rgba(210, 35, 42, 0.18); color: #fca5a5; border: 1px solid rgba(210, 35, 42, 0.45); }
        .adm-badge-slate { background: rgba(148, 163, 184, 0.14); color: #cbd5e1; border: 1px solid rgba(148, 163, 184, 0.3); }

        /* Action Buttons */
        .adm-btn {
            display: inline-flex;
            align-items: center;
            justify-content: center;
            gap: 0.4rem;
            padding: 0.45rem 0.8rem;
            border-radius: 7px;
            font-size: 0.78rem;
            font-weight: 600;
            cursor: pointer;
            white-space: nowrap;
            transition: background-color 0.16s ease, border-color 0.16s ease, color 0.16s ease;
        }
        .adm-btn-neutral { background: #334155; color: #f1f5f9; border: 1px solid #475569; }
        .adm-btn-neutral:hover { background: #475569; color: #ffffff; }
        #adm-inquiries-older.hidden { display: none; }
        #adm-pagination .adm-btn:disabled { opacity: 0.5; cursor: default; }
        .adm-btn-brand { background: #D2232A; color: #ffffff; border: 1px solid #D2232A; }
        .adm-btn-brand:hover { background: #A81C21; border-color: #A81C21; }
        .adm-btn-amber { background: rgba(245, 158, 11, 0.14); color: #fcd34d; border: 1px solid rgba(245, 158, 11, 0.35); }
        .adm-btn-amber:hover { background: #d97706; color: #ffffff; border-color: #d97706; }
        .adm-btn-danger { background: rgba(239, 68, 68, 0.14); color: #fca5a5; border: 1px solid rgba(239, 68, 68, 0.35); }
        .adm-btn-danger:hover { background: #dc2626; color: #ffffff; border-color: #dc2626; }
        .adm-btn-success { background: rgba(16, 185, 129, 0.16); color: #6ee7b7; border: 1px solid rgba(16, 185, 129, 0.4); }
        .adm-btn-success:hover { background: #059669; color: #ffffff; border-color: #059669; }

        /* Report & Support Cards */
        .adm-queue-list {
            display: flex;
            flex-direction: column;
            gap: 0.9rem;
        }
        .adm-report-card {
            background-color: #0f172a;
            border: 1px solid #334155;
            border-radius: 10px;
            padding: 1.15rem 1.25rem;
            display: flex;
            flex-direction: column;
            gap: 1rem;
            transition: border-color 0.16s ease;
        }
        .adm-report-card:hover { border-color: #475569; }
        @media (min-width: 900px) {
            .adm-report-card {
                flex-direction: row;
                align-items: flex-start;
                justify-content: space-between;
            }
        }
        .adm-target-chip {
            display: inline-flex;
            align-items: center;
            gap: 0.6rem;
            padding: 0.45rem 0.75rem;
            border-radius: 8px;
            background-color: #1e293b;
            border: 1px solid #334155;
            font-size: 0.8rem;
            color: #e2e8f0;
            margin-top: 0.5rem;
        }
        .adm-listing-thumb {
            width: 44px;
            height: 44px;
            flex: none;
            overflow: hidden;
            border-radius: 8px;
            background-color: #334155;
        }
        .adm-listing-thumb img {
            display: block;
            width: 100%;
            height: 100%;
            object-fit: cover;
        }
        .adm-target-thumb {
            width: 32px;
            height: 32px;
            border-radius: 6px;
            object-fit: cover;
            background-color: #334155;
            flex-shrink: 0;
        }
        .adm-card-actions {
            display: flex;
            flex-wrap: wrap;
            align-items: center;
            gap: 0.5rem;
            flex-shrink: 0;
        }

        /* Empty States */
        .adm-empty-state {
            text-align: center;
            padding: 3rem 1.25rem;
            background-color: rgba(15, 23, 42, 0.5);
            border: 1px dashed #334155;
            border-radius: 10px;
            color: #94a3b8;
        }

        /* Modals */
        .adm-modal-backdrop {
            position: fixed;
            inset: 0;
            z-index: 70;
            background-color: rgba(2, 6, 23, 0.8);
            backdrop-filter: blur(4px);
            display: flex;
            align-items: center;
            justify-content: center;
            padding: 1rem;
            opacity: 0;
            visibility: hidden;
            pointer-events: none;
            transition: opacity 0.18s ease-out, visibility 0.18s ease-out;
        }
        .adm-modal-backdrop.adm-modal-open {
            opacity: 1;
            visibility: visible;
            pointer-events: auto;
        }
        .adm-modal-card {
            background-color: #1e293b;
            border: 1px solid #334155;
            border-radius: 12px;
            width: 100%;
            max-width: 520px;
            box-shadow: 0 24px 48px rgba(0, 0, 0, 0.55);
            overflow: hidden;
            transform: translateY(8px) scale(0.98);
            transition: transform 0.2s cubic-bezier(0.16, 1, 0.3, 1);
        }
        .adm-modal-backdrop.adm-modal-open .adm-modal-card {
            transform: translateY(0) scale(1);
        }
        .adm-modal-header {
            padding: 1.15rem 1.4rem;
            border-bottom: 1px solid #334155;
            display: flex;
            align-items: center;
            justify-content: space-between;
            gap: 1rem;
        }
        .adm-modal-body {
            padding: 1.35rem 1.4rem;
            max-height: 70vh;
            overflow-y: auto;
        }
        .adm-modal-footer {
            padding: 1rem 1.4rem;
            border-top: 1px solid #334155;
            background-color: rgba(15, 23, 42, 0.45);
            display: flex;
            flex-wrap: wrap;
            justify-content: flex-end;
            gap: 0.6rem;
        }
        .adm-textarea {
            width: 100%;
            min-height: 88px;
            background-color: #0f172a;
            border: 1px solid #475569;
            border-radius: 8px;
            padding: 0.65rem 0.85rem;
            color: #ffffff;
            font-size: 0.875rem;
            resize: vertical;
        }
        .adm-textarea:focus {
            outline: none;
            border-color: #D2232A;
            box-shadow: 0 0 0 1px #D2232A;
        }

        @media (prefers-reduced-motion: reduce) {
            .adm-reveal,
            .adm-panel-enter-right,
            .adm-panel-enter-left,
            .adm-content-fade { animation: none !important; }
            .adm-tab-pill,
            .adm-filter-slider,
            .adm-modal-backdrop,
            .adm-modal-card { transition: none !important; }
        }
    </style>
</head>
<body data-page="admin" data-admin-csrf="<?= escape($adminToken) ?>" class="bg-slate-900 text-slate-100 font-sans flex flex-col min-h-screen">
    <?php site_navigation('admin.php'); ?>

    <main class="container mx-auto max-w-6xl px-4 py-8 flex-grow adm-reveal">
        <!-- Page Header -->
        <header class="adm-page-header">
            <div class="adm-header-left">
                <span class="adm-icon-badge" aria-hidden="true">
                    <i class="fas fa-user-shield"></i>
                </span>
                <div>
                    <h1 class="text-2xl md:text-3xl font-bold text-white leading-tight">Admin Dashboard</h1>
                    <p class="text-sm text-slate-400 mt-1">Review reports, moderate listings, and manage community accounts.</p>
                </div>
            </div>
        </header>
        <p id="adm-load-status" role="status" class="text-sm text-slate-300 mb-4"></p>

        <dl id="adm-summary" class="adm-summary" aria-label="Marketplace statistics">
            <div>
                <dt class="text-sm text-slate-300">Registered users</dt>
                <dd id="adm-summary-users" class="mt-1 text-2xl font-bold text-white adm-tabular">—</dd>
            </div>
            <div>
                <dt class="text-sm text-slate-300">Active listings</dt>
                <dd id="adm-summary-active" class="mt-1 text-2xl font-bold text-white adm-tabular">—</dd>
            </div>
            <div>
                <dt class="text-sm text-slate-300">Open reports</dt>
                <dd id="adm-summary-reports" class="mt-1 text-2xl font-bold text-white adm-tabular">—</dd>
            </div>
        </dl>

        <!-- Action Feedback Toast -->
        <div id="adm-toast" role="status" class="adm-toast hidden">
            <div class="adm-toast-content">
                <i id="adm-toast-icon" class="fas fa-check-circle" aria-hidden="true"></i>
                <span id="adm-toast-text"></span>
            </div>
            <button type="button" id="adm-toast-close" aria-label="Dismiss notification" class="text-slate-300 hover:text-white cursor-pointer">
                <i class="fas fa-times" aria-hidden="true"></i>
            </button>
        </div>

        <!-- Tabbed Admin Workspace (FR-15) -->
        <section class="adm-workspace" aria-label="Admin moderation workspace">
            <div class="adm-tab-bar-wrap custom-scrollbar">
                <div class="adm-tab-bar" role="tablist" aria-label="Admin sections">
                    <span id="adm-tab-pill" class="adm-tab-pill" aria-hidden="true"></span>
                    <button type="button" role="tab" aria-selected="true" aria-controls="adm-panel-reports" data-adm-tab="reports" class="adm-tab-btn adm-tab-active">
                        <i class="fas fa-flag text-xs" aria-hidden="true"></i>
                        <span>Reports</span>
                        <span id="adm-count-reports" class="adm-tab-count adm-tabular">0</span>
                    </button>
                    <button type="button" role="tab" aria-selected="false" aria-controls="adm-panel-users" data-adm-tab="users" class="adm-tab-btn">
                        <i class="fas fa-users text-xs" aria-hidden="true"></i>
                        <span>Users</span>
                        <span id="adm-count-users" class="adm-tab-count adm-tabular">0</span>
                    </button>
                    <button type="button" role="tab" aria-selected="false" aria-controls="adm-panel-listings" data-adm-tab="listings" class="adm-tab-btn">
                        <i class="fas fa-microchip text-xs" aria-hidden="true"></i>
                        <span>Listings</span>
                        <span id="adm-count-listings" class="adm-tab-count adm-tabular">0</span>
                    </button>
                    <button id="adm-tab-inquiries" type="button" role="tab" aria-selected="false" aria-controls="adm-panel-inquiries" data-adm-tab="inquiries" class="adm-tab-btn">
                        <i class="fas fa-envelope text-xs" aria-hidden="true"></i>
                        <span>Contact inquiries</span>
                    </button>
                    <button id="adm-tab-maintenance" type="button" role="tab" aria-selected="false" aria-controls="adm-panel-maintenance" data-adm-tab="maintenance" class="adm-tab-btn">
                        <i class="fas fa-database text-xs" aria-hidden="true"></i>
                        <span>Maintenance</span>
                    </button>
                </div>
            </div>

            <!-- TAB 1: REPORTS QUEUE (FR-16, FR-18, UC-08) -->
            <div id="adm-panel-reports" role="tabpanel" class="adm-panel">
                <div class="adm-toolbar">
                    <div class="adm-filter-pills" id="adm-report-status-filters">
                        <button type="button" data-report-status="All" class="adm-pill-btn adm-pill-active">All</button>
                        <button type="button" data-report-status="Open" class="adm-pill-btn">Open</button>
                        <button type="button" data-report-status="Resolved" class="adm-pill-btn">Resolved</button>
                        <button type="button" data-report-status="Dismissed" class="adm-pill-btn">Dismissed</button>
                    </div>
                    <div class="adm-search-wrap">
                        <i class="fas fa-search adm-search-icon" aria-hidden="true"></i>
                        <input type="text" id="adm-reports-search" class="adm-search-input" maxlength="1000" placeholder="Search reports…">
                    </div>
                </div>
                <div id="adm-reports-list" class="adm-queue-list"></div>
            </div>

            <!-- TAB 2: USERS MANAGEMENT (FR-17, UC-09) -->
            <div id="adm-panel-users" role="tabpanel" class="adm-panel hidden">
                <div class="adm-toolbar">
                    <div class="adm-filter-pills" id="adm-user-status-filters">
                        <button type="button" data-user-status="All" class="adm-pill-btn adm-pill-active">All Accounts</button>
                        <button type="button" data-user-status="Active" class="adm-pill-btn">Active</button>
                        <button type="button" data-user-status="Suspended" class="adm-pill-btn">Suspended</button>
                        <button type="button" data-user-status="Banned" class="adm-pill-btn">Banned</button>
                    </div>
                    <div class="adm-search-wrap">
                        <i class="fas fa-search adm-search-icon" aria-hidden="true"></i>
                        <input type="text" id="adm-users-search" class="adm-search-input" maxlength="1000" placeholder="Search name or email…">
                    </div>
                </div>
                <div class="adm-user-groups">
                    <section id="adm-admins-section" class="adm-user-group" aria-labelledby="adm-admins-heading">
                        <div class="adm-group-header">
                            <div class="adm-group-title-wrap">
                                <span class="adm-group-icon adm-group-icon-admin" aria-hidden="true">
                                    <i class="fas fa-user-shield"></i>
                                </span>
                                <div>
                                    <h3 id="adm-admins-heading" class="adm-group-title">Administrators</h3>
                                    <p class="adm-group-subtitle">Protected staff accounts with moderation access</p>
                                </div>
                            </div>
                            <span id="adm-admins-count" class="adm-group-count adm-tabular">0</span>
                        </div>
                        <div class="adm-table-wrap adm-table-wrap-admin custom-scrollbar">
                            <table class="adm-table">
                                <colgroup>
                                    <col style="width: 28%;">
                                    <col style="width: 24%;">
                                    <col style="width: 10%;">
                                    <col style="width: 9%;">
                                    <col style="width: 11%;">
                                    <col style="width: 18%;">
                                </colgroup>
                                <thead>
                                    <tr>
                                        <th>Administrator</th>
                                        <th>Email</th>
                                        <th>Role</th>
                                        <th class="adm-col-num">Listings</th>
                                        <th>Status</th>
                                        <th class="text-right">Actions</th>
                                    </tr>
                                </thead>
                                <tbody id="adm-admins-tbody"></tbody>
                            </table>
                        </div>
                    </section>

                    <section id="adm-members-section" class="adm-user-group" aria-labelledby="adm-members-heading">
                        <div class="adm-group-header">
                            <div class="adm-group-title-wrap">
                                <span class="adm-group-icon adm-group-icon-users" aria-hidden="true">
                                    <i class="fas fa-users"></i>
                                </span>
                                <div>
                                    <h3 id="adm-members-heading" class="adm-group-title">Community Users</h3>
                                    <p class="adm-group-subtitle">Registered marketplace buyers and sellers</p>
                                </div>
                            </div>
                            <span id="adm-members-count" class="adm-group-count adm-tabular">0</span>
                        </div>
                        <div class="adm-table-wrap custom-scrollbar">
                            <table class="adm-table">
                                <colgroup>
                                    <col style="width: 28%;">
                                    <col style="width: 24%;">
                                    <col style="width: 10%;">
                                    <col style="width: 9%;">
                                    <col style="width: 11%;">
                                    <col style="width: 18%;">
                                </colgroup>
                                <thead>
                                    <tr>
                                        <th>User</th>
                                        <th>Email</th>
                                        <th>Role</th>
                                        <th class="adm-col-num">Listings</th>
                                        <th>Status</th>
                                        <th class="text-right">Actions</th>
                                    </tr>
                                </thead>
                                <tbody id="adm-users-tbody"></tbody>
                            </table>
                        </div>
                    </section>
                </div>
            </div>

            <!-- TAB 3: LISTINGS MODERATION (FR-18) -->
            <div id="adm-panel-listings" role="tabpanel" class="adm-panel hidden">
                <div class="adm-toolbar">
                    <div class="adm-filter-pills" id="adm-listing-status-filters">
                        <button type="button" data-listing-status="All" class="adm-pill-btn adm-pill-active">All Listings</button>
                        <button type="button" data-listing-status="Available" class="adm-pill-btn">Available</button>
                        <button type="button" data-listing-status="Reserved" class="adm-pill-btn">Reserved</button>
                        <button type="button" data-listing-status="Hidden" class="adm-pill-btn">Hidden</button>
                        <button type="button" data-listing-status="Sold" class="adm-pill-btn">Sold</button>
                    </div>
                    <div class="adm-search-wrap">
                        <i class="fas fa-search adm-search-icon" aria-hidden="true"></i>
                        <input type="text" id="adm-listings-search" class="adm-search-input" maxlength="1000" placeholder="Search title, seller, city…">
                    </div>
                </div>
                <div class="adm-table-wrap custom-scrollbar">
                    <table class="adm-table">
                        <thead>
                            <tr>
                                <th>Listing</th>
                                <th>Seller</th>
                                <th>Price</th>
                                <th>Status</th>
                                <th class="text-right">Moderation</th>
                            </tr>
                        </thead>
                        <tbody id="adm-listings-tbody"></tbody>
                    </table>
                </div>
            </div>

            <div id="adm-panel-inquiries" role="tabpanel" aria-labelledby="adm-tab-inquiries" class="adm-panel hidden">
                <div class="adm-toolbar">
                    <button id="adm-inquiries-refresh" class="adm-btn adm-btn-neutral" type="button">Refresh</button>
                </div>
                <p id="adm-inquiries-status" role="status" class="text-sm text-slate-300 mb-3"></p>
                <div class="adm-table-wrap custom-scrollbar">
                    <table class="adm-table" aria-label="Contact inquiries">
                        <thead>
                            <tr>
                                <th scope="col">Ticket</th>
                                <th scope="col">Sender</th>
                                <th scope="col">Issue</th>
                                <th scope="col">Received</th>
                                <th scope="col" class="text-right">Actions</th>
                            </tr>
                        </thead>
                        <tbody id="adm-inquiries-list"></tbody>
                    </table>
                </div>
                <button id="adm-inquiries-older" type="button" class="adm-btn adm-btn-neutral mt-4 hidden">Load older inquiries</button>
            </div>

            <div id="adm-panel-maintenance" role="tabpanel" aria-labelledby="adm-tab-maintenance" class="adm-panel hidden">
                <div class="adm-toolbar">
                    <div class="flex flex-wrap items-center gap-2">
                        <button id="adm-maintenance-refresh" class="adm-btn adm-btn-neutral" type="button">
                            <i class="fas fa-rotate-right text-xs" aria-hidden="true"></i>
                            <span>Refresh summary</span>
                        </button>
                        <button id="adm-maintenance-purge" class="adm-btn adm-btn-danger" type="button">
                            <i class="fas fa-broom text-xs" aria-hidden="true"></i>
                            <span>Purge expired signups</span>
                        </button>
                    </div>
                </div>
                <p id="adm-maintenance-status" role="status" class="text-sm text-slate-300 mb-4"></p>

                <div class="adm-user-groups">
                    <section class="adm-user-group" aria-labelledby="adm-maint-queue-heading">
                        <div class="adm-group-header">
                            <div class="adm-group-title-wrap">
                                <span class="adm-group-icon adm-group-icon-admin" aria-hidden="true">
                                    <i class="fas fa-flag"></i>
                                </span>
                                <div>
                                    <h3 id="adm-maint-queue-heading" class="adm-group-title">Open Moderation Queue Summary</h3>
                                </div>
                            </div>
                        </div>
                        <div class="adm-table-wrap custom-scrollbar">
                            <table class="adm-table" aria-label="Open moderation queue summary">
                                <thead>
                                    <tr>
                                        <th scope="col">Report Type</th>
                                        <th scope="col" class="adm-col-num">Open Reports</th>
                                        <th scope="col">Oldest Open Report</th>
                                    </tr>
                                </thead>
                                <tbody id="adm-maint-queue-tbody"></tbody>
                            </table>
                        </div>
                    </section>

                    <section class="adm-user-group" aria-labelledby="adm-maint-signups-heading">
                        <div class="adm-group-header">
                            <div class="adm-group-title-wrap">
                                <span class="adm-group-icon adm-group-icon-users" aria-hidden="true">
                                    <i class="fas fa-clock"></i>
                                </span>
                                <div>
                                    <h3 id="adm-maint-signups-heading" class="adm-group-title">Expired Signup Verifications</h3>
                                </div>
                            </div>
                            <span id="adm-maint-expired-count" class="adm-group-count adm-tabular">0</span>
                        </div>
                        <div class="adm-table-wrap custom-scrollbar">
                            <table class="adm-table" aria-label="Expired signup verification challenges">
                                <thead>
                                    <tr>
                                        <th scope="col">Action</th>
                                        <th scope="col">Issued At</th>
                                        <th scope="col">Expired At</th>
                                    </tr>
                                </thead>
                                <tbody id="adm-maint-expired-tbody"></tbody>
                            </table>
                        </div>
                    </section>

                    <section class="adm-user-group" aria-labelledby="adm-maint-categories-heading">
                        <div class="adm-group-header">
                            <div class="adm-group-title-wrap">
                                <span class="adm-group-icon adm-group-icon-users" aria-hidden="true">
                                    <i class="fas fa-layer-group"></i>
                                </span>
                                <div>
                                    <h3 id="adm-maint-categories-heading" class="adm-group-title">Category Inventory Summary</h3>
                                </div>
                            </div>
                        </div>
                        <div class="adm-table-wrap custom-scrollbar">
                            <table class="adm-table" aria-label="Category inventory summary">
                                <thead>
                                    <tr>
                                        <th scope="col">Category</th>
                                        <th scope="col" class="adm-col-num">Total</th>
                                        <th scope="col" class="adm-col-num">Available</th>
                                        <th scope="col" class="adm-col-num">Reserved</th>
                                        <th scope="col" class="adm-col-num">Sold</th>
                                        <th scope="col" class="text-right">Avg Price</th>
                                    </tr>
                                </thead>
                                <tbody id="adm-maint-categories-tbody"></tbody>
                            </table>
                        </div>
                    </section>
                </div>
            </div>
            <nav id="adm-pagination" class="hidden mt-4" aria-label="Moderation results pages">
                <div class="flex items-center justify-end gap-3">
                    <button id="adm-page-prev" type="button" class="adm-btn adm-btn-neutral" disabled>Previous</button>
                    <span id="adm-page-status" class="text-sm text-slate-300" role="status"></span>
                    <button id="adm-page-next" type="button" class="adm-btn adm-btn-neutral" disabled>Next</button>
                </div>
            </nav>
        </section>
    </main>

    <!-- MODAL 1: Report Review & Decision (UC-08 / Admin Flow) -->
    <div id="adm-report-modal" class="adm-modal-backdrop" role="dialog" aria-modal="true" aria-labelledby="adm-report-modal-title">
        <div class="adm-modal-card">
            <div class="adm-modal-header">
                <h2 id="adm-report-modal-title" class="text-lg font-bold text-white">Review Report</h2>
                <button type="button" data-close-modal="adm-report-modal" aria-label="Close report modal" class="text-slate-400 hover:text-white cursor-pointer">
                    <i class="fas fa-times text-lg" aria-hidden="true"></i>
                </button>
            </div>
            <div id="adm-report-modal-body" class="adm-modal-body custom-scrollbar space-y-4"></div>
            <p id="adm-report-error" role="alert" class="px-4 text-sm text-red-400"></p>
            <div id="adm-report-modal-footer" class="adm-modal-footer"></div>
        </div>
    </div>

    <!-- MODAL 2: Inspect User Details & Activity (UC-09 / Admin Flow) -->
    <div id="adm-user-modal" class="adm-modal-backdrop" role="dialog" aria-modal="true" aria-labelledby="adm-user-modal-title">
        <div class="adm-modal-card">
            <div class="adm-modal-header">
                <h2 id="adm-user-modal-title" class="text-lg font-bold text-white">Inspect User</h2>
                <button type="button" data-close-modal="adm-user-modal" aria-label="Close user modal" class="text-slate-400 hover:text-white cursor-pointer">
                    <i class="fas fa-times text-lg" aria-hidden="true"></i>
                </button>
            </div>
            <div id="adm-user-modal-body" class="adm-modal-body custom-scrollbar space-y-4"></div>
            <div id="adm-user-modal-footer" class="adm-modal-footer"></div>
        </div>
    </div>

    <!-- MODAL 3: Destructive Action Confirmation (Remove / Suspend / Ban) -->
    <div id="adm-confirm-modal" class="adm-modal-backdrop" role="dialog" aria-modal="true" aria-labelledby="adm-confirm-title">
        <div class="adm-modal-card">
            <div class="adm-modal-header">
                <h2 id="adm-confirm-title" class="text-lg font-bold text-white flex items-center gap-2">
                    <i class="fas fa-triangle-exclamation text-red-400" aria-hidden="true"></i>
                    <span id="adm-confirm-heading">Confirm Action</span>
                </h2>
                <button type="button" data-close-modal="adm-confirm-modal" aria-label="Close confirmation dialog" class="text-slate-400 hover:text-white cursor-pointer">
                    <i class="fas fa-times text-lg" aria-hidden="true"></i>
                </button>
            </div>
            <div class="adm-modal-body space-y-3">
                <p id="adm-confirm-message" class="text-sm text-slate-300 leading-relaxed"></p>
                <p id="adm-confirm-error" role="alert" class="text-sm text-red-400"></p>
                <div>
                    <label for="adm-confirm-reason" class="adm-modal-label">Moderation Note (Optional)</label>
                    <textarea id="adm-confirm-reason" maxlength="1000" class="adm-textarea" placeholder="Add an internal note explaining this moderation action…"></textarea>
                </div>
            </div>
            <div class="adm-modal-footer">
                <button type="button" data-close-modal="adm-confirm-modal" class="adm-btn adm-btn-neutral">Cancel</button>
                <button type="button" id="adm-confirm-submit" class="adm-btn adm-btn-danger">Confirm</button>
            </div>
        </div>
    </div>

    <div id="adm-inquiry-modal" class="adm-modal-backdrop" role="dialog" aria-modal="true" aria-labelledby="adm-inquiry-title">
        <div class="adm-modal-card">
            <div class="adm-modal-header">
                <h2 id="adm-inquiry-title" class="text-lg font-bold text-white">Contact inquiry <span data-inquiry-value id="adm-inquiry-ticket"></span></h2>
                <button id="adm-close-inquiry" type="button" data-close-modal="adm-inquiry-modal" aria-label="Close inquiry" class="text-slate-400 hover:text-white cursor-pointer">
                    <i class="fas fa-times text-lg" aria-hidden="true"></i>
                </button>
            </div>
            <div class="adm-modal-body custom-scrollbar space-y-4">
                <dl class="adm-modal-box grid gap-3">
                    <div>
                        <dt class="adm-modal-label">Sender</dt>
                        <dd id="adm-inquiry-sender" data-inquiry-value class="text-sm text-slate-100 break-words"></dd>
                        <dd id="adm-inquiry-email" data-inquiry-value class="text-sm text-slate-300 break-words"></dd>
                    </div>
                    <div>
                        <dt class="adm-modal-label">Issue</dt>
                        <dd id="adm-inquiry-topic" data-inquiry-value class="text-sm text-slate-300 break-words"></dd>
                    </div>
                    <div>
                        <dt class="adm-modal-label">Received</dt>
                        <dd id="adm-inquiry-date" data-inquiry-value class="text-sm text-slate-300"></dd>
                    </div>
                </dl>
                <section class="adm-modal-box" aria-labelledby="adm-inquiry-message-heading">
                    <h3 id="adm-inquiry-message-heading" class="adm-modal-label">Message</h3>
                    <p id="adm-inquiry-message" data-inquiry-value class="text-sm text-white whitespace-pre-wrap break-words"></p>
                </section>
            </div>
        </div>
    </div>

    <?php site_footer(); ?>
    <?php site_scripts(); ?>
</body>
</html>
