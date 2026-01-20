<?php
ob_start();
include 'header.php';

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

if (!isset($conn) || !($conn instanceof mysqli)) {
    require_once __DIR__ . '/../includes/db.php';
}

// Role-aware sidebar
if (!empty($_SESSION['role']) && $_SESSION['role'] === 'staff') {
    $staffSidebar = __DIR__ . '/../staff/sidebar.php';
    if (file_exists($staffSidebar)) {
        include_once $staffSidebar;
    } else {
        include 'sidebar.php';
    }
} else {
    include 'sidebar.php';
}

$role = isset($_SESSION['role']) ? $_SESSION['role'] : 'guest';
$user_id = isset($_SESSION['user_id']) ? $_SESSION['user_id'] : null;
$pool_id = isset($_SESSION['pool_id']) ? $_SESSION['pool_id'] : 1;

if (!isset($_SESSION['csrf_token'])) $_SESSION['csrf_token'] = bin2hex(random_bytes(24));
$csrf = $_SESSION['csrf_token'];

function e($s)
{
    return htmlspecialchars($s ?? '', ENT_QUOTES, 'UTF-8');
}
?>

<style>
    /* Mobile-first responsive design */
    @media (max-width: 768px) {
        .content-wrapper {
            margin-left: 0 !important;
            padding: 10px;
        }

        .main-sidebar {
            transform: translateX(-100%);
            transition: transform 0.3s ease;
            z-index: 1050;
        }

        .main-sidebar.show {
            transform: translateX(0);
        }

        .mobile-card-view {
            display: block;
        }

        .desktop-table {
            display: none;
        }

        .attendance-card {
            background: white;
            border-radius: 15px;
            padding: 20px;
            margin-bottom: 15px;
            box-shadow: 0 4px 15px rgba(0, 0, 0, 0.1);
            border-left: 4px solid #667eea;
        }

        .attendance-card.late-member {
            border-left: 4px solid #e74c3c;
            background: linear-gradient(135deg, #fff5f5, #ffffff);
        }

        .attendance-card.dual-batch {
            border-left: 4px solid #17a2b8;
            background: linear-gradient(135deg, #f0f8ff, #ffffff);
        }

        .card-tools {
            flex-direction: column !important;
            align-items: stretch !important;
            gap: 10px;
        }

        .btn-group {
            margin-right: 0 !important;
            margin-bottom: 10px;
        }

        .input-group {
            width: 100% !important;
        }
    }

    @media (min-width: 769px) {
        .mobile-card-view {
            display: none;
        }

        .desktop-table {
            display: block;
        }
    }

    .attendance-main-card {
        border-radius: 15px;
        box-shadow: 0 8px 25px rgba(0, 0, 0, 0.1);
        border: none;
        overflow: hidden;
    }

    .attendance-main-card .card-header {
        background: linear-gradient(135deg, #667eea 0%, #764ba2 100%);
        color: white;
        padding: 20px;
    }

    .input-card {
        border-radius: 15px;
        box-shadow: 0 4px 15px rgba(0, 0, 0, 0.1);
        margin-bottom: 20px;
    }

    .input-card .card-header {
        background: linear-gradient(135deg, #28a745 0%, #20c997 100%);
        color: white;
        padding: 15px 20px;
    }

    .btn {
        border-radius: 8px;
        font-weight: 500;
        transition: all 0.3s ease;
    }

    .btn:hover {
        transform: translateY(-2px);
    }

    .big-btn {
        padding: 1rem;
        font-size: 1.05rem;
        border-radius: 10px;
        font-weight: 600;
    }

    @media (max-width: 576px) {
        .big-btn {
            width: 100%;
            margin-bottom: 10px;
        }
    }

    .badge {
        font-size: 0.8rem;
        padding: 6px 12px;
        border-radius: 20px;
        font-weight: 600;
    }

    .badge-success {
        background: linear-gradient(135deg, #28a745, #20c997);
    }

    .badge-warning {
        background: linear-gradient(135deg, #ffc107, #ff8c00);
    }

    .badge-info {
        background: linear-gradient(135deg, #17a2b8, #3498db);
    }

    .badge-danger {
        background: linear-gradient(135deg, #dc3545, #e74c3c);
    }

    .badge-primary {
        background: linear-gradient(135deg, #007bff, #0056b3);
    }

    .time-late {
        color: #e74c3c;
        font-weight: bold;
    }

    .time-early {
        color: #f39c12;
        font-weight: bold;
    }

    .time-ontime {
        color: #28a745;
        font-weight: bold;
    }

    .dual-batch-indicator {
        display: inline-block;
        width: 8px;
        height: 8px;
        border-radius: 50%;
        margin-right: 4px;
    }

    .dual-batch-indicator.batch1 {
        background: #28a745;
    }

    .dual-batch-indicator.batch2 {
        background: #17a2b8;
    }

    .dual-batch-indicator.inactive {
        background: #dee2e6;
    }

    .mobile-nav-toggle {
        display: none;
        position: fixed;
        top: 20px;
        left: 20px;
        z-index: 1060;
        background: #667eea;
        color: white;
        border: none;
        border-radius: 10px;
        padding: 10px 12px;
        font-size: 1.2rem;
    }

    @media (max-width: 768px) {
        .mobile-nav-toggle {
            display: block;
        }

        .content-header {
            margin-top: 60px;
        }
    }

    .table {
        border-radius: 10px;
        overflow: hidden;
    }

    .table th {
        background: linear-gradient(135deg, #f8f9fa, #e9ecef);
        border: none;
        font-weight: 600;
        color: #495057;
    }

    .table td {
        border: none;
        border-bottom: 1px solid #eee;
        vertical-align: middle;
    }

    .table tbody tr:hover {
        background-color: #f8f9ff;
        transform: translateY(-1px);
        transition: all 0.3s ease;
    }

    .table tbody tr.late-member {
        background-color: #fff5f5 !important;
        border-left: 4px solid #e74c3c;
    }

    .table tbody tr.dual-batch {
        background-color: #f0f8ff !important;
        border-left: 4px solid #17a2b8;
    }

    /* Auto scan styling */
    .auto-scan-active {
        border: 2px solid #28a745 !important;
        box-shadow: 0 0 10px rgba(40, 167, 69, 0.3) !important;
        animation: pulse-green 2s infinite;
    }

    @keyframes pulse-green {
        0% {
            box-shadow: 0 0 0 0 rgba(40, 167, 69, 0.4);
        }

        70% {
            box-shadow: 0 0 0 10px rgba(40, 167, 69, 0);
        }

        100% {
            box-shadow: 0 0 0 0 rgba(40, 167, 69, 0);
        }
    }

    .scan-mode-indicator {
        position: fixed;
        top: 10px;
        right: 10px;
        background: #28a745;
        color: white;
        padding: 10px 15px;
        border-radius: 25px;
        font-size: 0.9rem;
        font-weight: 600;
        z-index: 1070;
        display: none;
        animation: bounce 1s infinite;
    }

    .scan-mode-indicator.active {
        display: block;
    }

    @keyframes bounce {

        0%,
        20%,
        50%,
        80%,
        100% {
            transform: translateY(0);
        }

        40% {
            transform: translateY(-10px);
        }

        60% {
            transform: translateY(-5px);
        }
    }

    /* FIXED: Enhanced toast/alert styling that works without Bootstrap 5 */
    .toast-container {
        position: fixed;
        top: 1rem;
        right: 1rem;
        z-index: 1080;
        max-width: 350px;
    }

    .custom-toast {
        background: white;
        border-radius: 8px;
        box-shadow: 0 4px 20px rgba(0, 0, 0, 0.15);
        margin-bottom: 10px;
        padding: 15px 20px;
        border-left: 4px solid #28a745;
        animation: slideInRight 0.3s ease-out;
        position: relative;
        min-height: 60px;
        display: flex;
        align-items: center;
        font-size: 14px;
        line-height: 1.4;
    }

    .custom-toast.toast-success {
        border-left-color: #28a745;
    }

    .custom-toast.toast-error {
        border-left-color: #dc3545;
    }

    .custom-toast.toast-warning {
        border-left-color: #ffc107;
    }

    .custom-toast.toast-info {
        border-left-color: #17a2b8;
    }

    .toast-icon {
        margin-right: 10px;
        font-size: 18px;
        flex-shrink: 0;
    }

    .toast-success .toast-icon {
        color: #28a745;
    }

    .toast-error .toast-icon {
        color: #dc3545;
    }

    .toast-warning .toast-icon {
        color: #ffc107;
    }

    .toast-info .toast-icon {
        color: #17a2b8;
    }

    .toast-close {
        position: absolute;
        top: 8px;
        right: 8px;
        background: none;
        border: none;
        font-size: 18px;
        color: #999;
        cursor: pointer;
        padding: 2px 6px;
        border-radius: 3px;
        transition: background-color 0.2s;
    }

    .toast-close:hover {
        background-color: #f0f0f0;
        color: #333;
    }

    .toast-body {
        flex: 1;
        word-wrap: break-word;
    }

    @keyframes slideInRight {
        from {
            transform: translateX(100%);
            opacity: 0;
        }
        to {
            transform: translateX(0);
            opacity: 1;
        }
    }

    @keyframes slideOutRight {
        from {
            transform: translateX(0);
            opacity: 1;
        }
        to {
            transform: translateX(100%);
            opacity: 0;
        }
    }

    .toast-fade-out {
        animation: slideOutRight 0.3s ease-in forwards;
    }

    /* Batch timing info */
    .batch-timing-info {
        background: #f8f9fa;
        border-radius: 8px;
        padding: 12px;
        margin: 10px 0;
        border-left: 3px solid #17a2b8;
        font-size: 0.85rem;
    }

    .batch-status {
        font-size: 0.75rem;
        padding: 2px 8px;
        border-radius: 12px;
        font-weight: bold;
        display: inline-block;
        margin: 2px;
    }

    .batch-status.active {
        background: #d4edda;
        color: #155724;
    }

    .batch-status.complete {
        background: #cce5ff;
        color: #004085;
    }

    .batch-status.pending {
        background: #fff3cd;
        color: #856404;
    }

    .batch-status.between {
        background: #e2e3e5;
        color: #41464b;
    }

    /* Late indicator styling */
    .late-indicator {
        background: #f8d7da;
        color: #721c24;
        padding: 2px 6px;
        border-radius: 10px;
        font-size: 0.7rem;
        font-weight: bold;
    }
</style>

<!-- Auto scan mode indicator -->
<div class="scan-mode-indicator" id="scan-mode-indicator">
    <i class="fas fa-barcode mr-2"></i>AUTO SCAN MODE ACTIVE
</div>

<button class="mobile-nav-toggle" onclick="toggleSidebar()">
    <i class="fas fa-bars"></i>
</button>

<div class="content-wrapper">
    <section class="content-header">
        <div class="container-fluid">
            <h1><i class="fas fa-clipboard-check mr-2"></i>Member Attendance (Dual Batch System)</h1>
        </div>
    </section>

    <section class="content">
        <div class="container-fluid">
            <div class="row g-3">
                <!-- Left: Mark present -->
                <div class="col-12 col-md-5 col-lg-4">
                    <div class="card input-card">
                        <div class="card-header">
                            <h5 class="mb-0">
                                <i class="fas fa-user-check mr-2"></i>
                                Smart Dual-Batch Check-In System
                            </h5>
                        </div>
                        <div class="card-body">
                            <p class="small text-muted">Scan or type Member ID/Barcode. System intelligently handles single/dual batch attendance with automatic batch sequencing (Batch 1 In → Batch 1 Out → Batch 2 In → Batch 2 Out).</p>

                            <div class="mb-3">
                                <label class="form-label" for="member-id">Member ID / Barcode</label>
                                <input id="member-id" class="form-control form-control-lg" autocomplete="off" placeholder="Scan or enter ID">
                            </div>
                            <div class="mb-3">
                                <label class="form-label" for="member-name">Member Name (optional)</label>
                                <input id="member-name" class="form-control" placeholder="Auto-filled">
                            </div>
                            <div class="d-grid gap-2">
                                <button id="btn-mark-present" class="btn btn-success big-btn">
                                    <i class="fas fa-check-circle mr-2"></i>Smart Dual-Batch Action
                                </button>
                                <button id="btn-auto-scan" class="btn btn-info big-btn">
                                    <i class="fas fa-barcode mr-2"></i>Toggle Auto-Scan Mode
                                </button>
                                <button id="btn-clear" class="btn btn-outline-secondary big-btn">
                                    <i class="fas fa-eraser mr-2"></i>Clear
                                </button>
                            </div>

                            <div class="mt-3 small text-muted">
                                <i class="fas fa-info-circle mr-1"></i>
                                <strong>Smart Dual-Batch System:</strong> Automatically detects member's batch configuration and current status. Performs the correct sequential action based on attendance state.
                            </div>

                            <div class="batch-timing-info">
                                <div class="d-flex align-items-center mb-1">
                                    <span class="dual-batch-indicator batch1"></span>
                                    <span><strong>Single Batch:</strong> In → Out (Standard members)</span>
                                </div>
                                <div class="d-flex align-items-center">
                                    <span class="dual-batch-indicator batch1"></span>
                                    <span class="dual-batch-indicator batch2"></span>
                                    <span><strong>Dual Batch:</strong> Batch1 In → Batch1 Out → Batch2 In → Batch2 Out</span>
                                </div>
                            </div>
                        </div>
                    </div>

                    <div class="card input-card">
                        <div class="card-body">
                            <h6>Advanced Filters</h6>
                            <div class="row g-2">
                                <div class="col-6">
                                    <select id="filter-status" class="form-select">
                                        <option value="all">All Present</option>
                                        <option value="dual_batch">Dual Batch</option>
                                        <option value="single_batch">Single Batch</option>
                                        <option value="batch1_active">Batch 1 Active</option>
                                        <option value="batch2_active">Batch 2 Active</option>
                                        <option value="between_batches">Between Batches</option>
                                        <option value="completed">All Complete</option>
                                        <option value="late">Late Arrivals</option>
                                    </select>
                                </div>
                                <div class="col-6">
                                    <input id="search-present" class="form-control" placeholder="Search name/ID">
                                </div>
                            </div>
                        </div>
                    </div>
                </div>

                <!-- Right: Present list -->
                <div class="col-12 col-md-7 col-lg-8">
                    <div class="card attendance-main-card">
                        <div class="card-header">
                            <div class="d-flex justify-content-between align-items-center">
                                <h3 class="mb-0"><i class="fas fa-users mr-2"></i>Smart Dual-Batch Attendance</h3>
                                <div class="d-flex align-items-center gap-2">
                                    <label for="present-date" class="mb-0 small text-white-50">Date</label>
                                    <input type="date" id="present-date" class="form-control form-control-sm"
                                        value="<?php echo date('Y-m-d'); ?>" style="width: 140px;">
                                    <button id="refresh-present" class="btn btn-sm btn-light">
                                        <i class="fas fa-sync-alt"></i>
                                    </button>
                                </div>
                            </div>
                        </div>
                        <div class="card-body">
                            <div class="mb-2 small text-muted">
                                Total: <span id="present-count" class="badge badge-info">0</span>
                                <span id="dual-batch-count" class="badge badge-warning ml-2">0 Dual-Batch</span>
                                <span id="late-count" class="badge badge-danger ml-2">0 Late</span>
                                <span id="active-count" class="badge badge-success ml-2">0 Currently Active</span>
                            </div>

                            <!-- Desktop Table -->
                            <div class="desktop-table">
                                <div class="table-responsive">
                                    <table class="table table-striped table-hover mb-0">
                                        <thead>
                                            <tr>
                                                <th style="width:80px"><i class="fas fa-hashtag mr-1"></i>Member ID</th>
                                                <th><i class="fas fa-user mr-1"></i>Name</th>
                                                <th style="width:90px"><i class="fas fa-layer-group mr-1"></i>Type</th>
                                                <th style="width:100px"><i class="fas fa-clock mr-1"></i>Batch 1</th>
                                                <th style="width:100px"><i class="fas fa-clock mr-1"></i>Batch 2</th>
                                                <th style="width:110px"><i class="fas fa-info-circle mr-1"></i>Status</th>
                                                <th style="width:80px"><i class="fas fa-stopwatch mr-1"></i>Late</th>
                                                <th style="width:100px"><i class="fas fa-cogs mr-1"></i>Action</th>
                                            </tr>
                                        </thead>
                                        <tbody id="present-list"></tbody>
                                    </table>
                                </div>
                            </div>

                            <!-- Mobile Cards -->
                            <div class="mobile-card-view">
                                <div id="present-mobile-list"></div>
                            </div>

                            <div class="mt-2 small text-muted">
                                <i class="fas fa-info-circle mr-1"></i>
                                System uses batch1_in, batch1_out, batch2_in, batch2_out columns for precise dual-batch tracking. Late calculations based on member_batch_timings.
                            </div>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </section>
</div>

<!-- FIXED: Custom toast container that works without Bootstrap 5 -->
<div class="toast-container" id="toast-container" aria-live="polite" aria-atomic="true"></div>

<!-- Audio feedback -->
<audio id="audio-success" preload="auto">
    <source src="/swimming-pool/sounds/success.mp3" type="audio/mpeg">
</audio>
<audio id="audio-warning" preload="auto">
    <source src="/swimming-pool/sounds/warning.mp3" type="audio/mpeg">
</audio>
<audio id="audio-error" preload="auto">
    <source src="/swimming-pool/sounds/error.mp3" type="audio/mpeg">
</audio>

<script>
    window.__ATTENDANCE_CONFIG = {
        apiEndpoint: '/swimming-pool/branch_admin/process_attendance.php',
        csrfToken: '<?php echo e($csrf); ?>',
        poolId: <?php echo $pool_id ? intval($pool_id) : 'null'; ?>,
        role: '<?php echo e($role); ?>'
    };

    function toggleSidebar() {
        const sidebar = document.querySelector('.main-sidebar');
        if (sidebar) sidebar.classList.toggle('show');
    }

    // Close sidebar when clicking outside on mobile
    document.addEventListener('click', function(event) {
        const sidebar = document.querySelector('.main-sidebar');
        const toggle = document.querySelector('.mobile-nav-toggle');

        if (window.innerWidth <= 768 && sidebar && !sidebar.contains(event.target) &&
            !toggle.contains(event.target) && sidebar.classList.contains('show')) {
            sidebar.classList.remove('show');
        }
    });

    // Close sidebar on window resize to desktop
    window.addEventListener('resize', function() {
        if (window.innerWidth > 768) {
            const sidebar = document.querySelector('.main-sidebar');
            if (sidebar) sidebar.classList.remove('show');
        }
    });

    (function() {
        const cfg = window.__ATTENDANCE_CONFIG;
        const api = cfg.apiEndpoint;
        const csrf = cfg.csrfToken;
        const poolId = cfg.poolId;
        const role = cfg.role;

        // Auto scan variables
        let autoScanMode = false;
        let scanCooldown = false;
        const SCAN_DELAY = 4000;

        const el = id => document.getElementById(id);
        const audioSuccess = el('audio-success');
        const audioWarning = el('audio-warning');
        const audioError = el('audio-error');
        const scanIndicator = el('scan-mode-indicator');
        const memberIdInput = el('member-id');

        function playForCode(code) {
            try {
                if (code === 'success') audioSuccess.play();
                else if (code === 'warning') audioWarning.play();
                else audioError.play();
            } catch (e) {
                console.log('Audio playback blocked or failed:', e.message);
            }
        }

        // FIXED: Custom toast function that works without Bootstrap 5
        function showToast(message, variant = 'success', ttl = 3000) {
            const container = el('toast-container');
            if (!container) {
                console.error('Toast container not found');
                // Fallback to alert
                alert(message);
                return;
            }

            const toast = document.createElement('div');
            toast.className = `custom-toast toast-${variant === 'error' ? 'error' : (variant === 'warning' ? 'warning' : (variant === 'info' ? 'info' : 'success'))}`;
            
            let icon = '';
            switch (variant) {
                case 'success':
                    icon = '<i class="fas fa-check-circle toast-icon"></i>';
                    break;
                case 'error':
                    icon = '<i class="fas fa-times-circle toast-icon"></i>';
                    break;
                case 'warning':
                    icon = '<i class="fas fa-exclamation-triangle toast-icon"></i>';
                    break;
                case 'info':
                default:
                    icon = '<i class="fas fa-info-circle toast-icon"></i>';
                    break;
            }
            
            toast.innerHTML = `
                ${icon}
                <div class="toast-body">${escapeHtml(message)}</div>
                <button type="button" class="toast-close" aria-label="Close">&times;</button>
            `;
            
            container.appendChild(toast);
            
            // Close button functionality
            const closeBtn = toast.querySelector('.toast-close');
            closeBtn.addEventListener('click', function() {
                removeToast(toast);
            });
            
            // Auto-remove after ttl
            setTimeout(() => {
                if (toast.parentNode) {
                    removeToast(toast);
                }
            }, ttl);
            
            console.log(`Toast shown: ${variant} - ${message}`);
        }

        function removeToast(toast) {
            toast.classList.add('toast-fade-out');
            setTimeout(() => {
                if (toast.parentNode) {
                    toast.parentNode.removeChild(toast);
                }
            }, 300);
        }

        function escapeHtml(s) {
            if (!s) return '';
            return String(s).replace(/[&<>"']/g, m => ({
                '&': '&amp;',
                '<': '&lt;',
                '>': '&gt;',
                '"': '&quot;',
                "'": '&#39;'
            })[m]);
        }

        async function postAction(action, params = {}) {
            const body = new URLSearchParams();
            body.append('action', action);
            body.append('csrf_token', csrf);
            if (poolId) body.append('pool_id', poolId);
            for (const k in params) {
                if (params[k] != null) body.append(k, params[k]);
            }
            
            try {
                const resp = await fetch(api, {
                    method: 'POST',
                    headers: {
                        'Content-Type': 'application/x-www-form-urlencoded'
                    },
                    body: body.toString()
                });
                
                if (!resp.ok) {
                    throw new Error(`HTTP ${resp.status}: ${resp.statusText}`);
                }
                
                const result = await resp.json();
                console.log('API Response:', result);
                return result;
            } catch (error) {
                console.error('API Error:', error);
                throw error;
            }
        }

        async function fetchPresent(date) {
            const params = new URLSearchParams();
            params.append('action', 'get_present_members');
            params.append('date', date);
            
            try {
                const r = await fetch(api + '?' + params.toString());
                if (!r.ok) {
                    throw new Error(`HTTP ${r.status}: ${r.statusText}`);
                }
                return await r.json();
            } catch (error) {
                console.error('Fetch Present Error:', error);
                throw error;
            }
        }

        // Format time difference for display
        function formatTimeDifference(minutes) {
            if (minutes <= 0) return '<span class="time-ontime">On Time</span>';

            const hours = Math.floor(minutes / 60);
            const mins = minutes % 60;

            let timeStr = '';
            if (hours > 0) timeStr += `${hours}h `;
            if (mins > 0 || hours === 0) timeStr += `${mins}m`;

            return `<span class="time-late">${timeStr} late</span>`;
        }

        // Get status badge based on batch states
        function getStatusBadge(row) {
            const hasDualBatch = row.has_dual_batch;

            if (hasDualBatch) {
                if (row.batch2_out) return '<span class="badge badge-primary">Both Complete</span>';
                if (row.batch2_in) return '<span class="badge badge-warning">Batch 2 Active</span>';
                if (row.batch1_out) return '<span class="badge badge-info">Between Batches</span>';
                if (row.batch1_in) return '<span class="badge badge-success">Batch 1 Active</span>';
            } else {
                if (row.batch1_out) return '<span class="badge badge-primary">Complete</span>';
                if (row.batch1_in) return '<span class="badge badge-success">Active</span>';
            }

            return '<span class="badge badge-secondary">Present</span>';
        }

        function renderPresent(rows) {
            const tbody = el('present-list');
            const mobile = el('present-mobile-list');
            tbody.innerHTML = '';
            mobile.innerHTML = '';

            let count = 0,
                dualBatchCount = 0,
                lateCount = 0,
                activeCount = 0;

            (rows || []).forEach(row => {
                count++;

                const hasDualBatch = row.has_dual_batch || false;
                if (hasDualBatch) dualBatchCount++;
                if (row.is_late) lateCount++;

                // Count active members (currently in a batch)
                if ((row.batch1_in && !row.batch1_out) || (row.batch2_in && !row.batch2_out)) {
                    activeCount++;
                }

                const memberId = row.member_reg_no || row.member_id || '';
                const memberName = row.member_name || 'Unknown';

                // Format batch times
                const batch1Times = [
                    row.batch1_in ? new Date(row.batch1_in).toLocaleTimeString() : '-',
                    row.batch1_out ? new Date(row.batch1_out).toLocaleTimeString() : '-'
                ].join(' →' );

                const batch2Times = hasDualBatch ? [
                    row.batch2_in ? new Date(row.batch2_in).toLocaleTimeString() : '-',
                    row.batch2_out ? new Date(row.batch2_out).toLocaleTimeString() : '-'
                ].join(' →' ) : '-';

                // Batch indicators
                let batchIndicators = '';
                if (hasDualBatch) {
                    const batch1Complete = row.batch1_in && row.batch1_out;
                    const batch2Complete = row.batch2_in && row.batch2_out;
                    batchIndicators = `
                    <span class="dual-batch-indicator ${batch1Complete ? 'batch1' : 'inactive'}"></span>
                    <span class="dual-batch-indicator ${batch2Complete ? 'batch2' : 'inactive'}"></span>
                    Dual
                `;
                } else {
                    batchIndicators = '<span class="dual-batch-indicator batch1"></span>Single';
                }

                // Late indicator
                let lateIndicator = '';
                if (row.is_late) {
                    const totalLate = (row.batch1_late_minutes || 0) + (row.batch2_late_minutes || 0);
                    lateIndicator = formatTimeDifference(totalLate);
                } else {
                    lateIndicator = '<span class="time-ontime">On Time</span>';
                }

                // Desktop row
                const tr = document.createElement('tr');
                if (row.is_late) tr.classList.add('late-member');
                if (hasDualBatch) tr.classList.add('dual-batch');

                tr.innerHTML = `
                <td class="text-center"><strong>${escapeHtml(String(memberId))}</strong></td>
                <td>${escapeHtml(memberName)}</td>
                <td class="text-center small">${batchIndicators}</td>
                <td class="small">${escapeHtml(batch1Times)}</td>
                <td class="small">${escapeHtml(batch2Times)}</td>
                <td class="small">${getStatusBadge(row)}</td>
                <td class="small">${lateIndicator}</td>
                <td class="small">${(role === 'branch_admin' || role === 'staff') ? 
                    `<button class="btn btn-sm btn-outline-danger undo-btn" data-attid="${escapeHtml(row.attendance_id || row.id)}" title="Undo attendance">
                        <i class="fas fa-undo"></i>
                    </button>` : ''}</td>
            `;
                tbody.appendChild(tr);

                // Mobile card
                const card = document.createElement('div');
                card.className = 'attendance-card';
                if (row.is_late) card.classList.add('late-member');
                if (hasDualBatch) card.classList.add('dual-batch');

                // Build batch details for mobile
                let batchDetails = '';
                if (hasDualBatch) {
                    batchDetails = `
                    <div class="batch-timing-info">
                        <div class="small"><strong>Batch 1:</strong> ${batch1Times}</div>
                        <div class="small"><strong>Batch 2:</strong> ${batch2Times}</div>
                    </div>
                `;
                } else {
                    batchDetails = `
                    <div class="batch-timing-info">
                        <div class="small"><strong>Batch:</strong> ${batch1Times}</div>
                    </div>
                `;
                }

                card.innerHTML = `
                <div class="d-flex justify-content-between align-items-start">
                    <div>
                        <div class="small text-muted">ID: ${escapeHtml(String(memberId))}</div>
                        <div class="h6 mb-1">${escapeHtml(memberName)}</div>
                        ${batchDetails}
                    </div>
                    <div class="text-right">
                        ${getStatusBadge(row)}
                        <div class="mt-1 small">${batchIndicators}</div>
                        <div class="mt-1">${lateIndicator}</div>
                        ${(role === 'branch_admin' || role === 'staff') ? 
                            `<button class="btn btn-sm btn-outline-danger undo-btn mt-1" data-attid="${escapeHtml(row.attendance_id || row.id)}">
                                <i class="fas fa-undo mr-1"></i>Undo
                            </button>` : ''}
                    </div>
                </div>
            `;
                mobile.appendChild(card);
            });

            el('present-count').textContent = count;
            el('dual-batch-count').textContent = dualBatchCount + ' Dual-Batch';
            el('late-count').textContent = lateCount + ' Late';
            el('active-count').textContent = activeCount + ' Currently Active';

            if (count === 0) {
                tbody.innerHTML = '<tr><td colspan="8" class="text-center py-4"><i class="fas fa-users fa-3x text-muted mb-3"></i><br><strong>No members present</strong></td></tr>';
                mobile.innerHTML = '<div class="text-center py-4"><i class="fas fa-users fa-4x text-muted mb-3"></i><h4 class="text-muted">No members present</h4></div>';
            }
        }

        // Auto scan functionality
        function toggleAutoScan() {
            autoScanMode = !autoScanMode;

            if (autoScanMode) {
                memberIdInput.classList.add('auto-scan-active');
                scanIndicator.classList.add('active');
                el('btn-auto-scan').innerHTML = '<i class="fas fa-stop mr-2"></i>Stop Auto-Scan';
                el('btn-auto-scan').className = 'btn btn-warning big-btn';
                showToast('Dual-batch auto-scan mode enabled. System will handle batch sequencing intelligently.', 'info', 3000);
            } else {
                memberIdInput.classList.remove('auto-scan-active');
                scanIndicator.classList.remove('active');
                el('btn-auto-scan').innerHTML = '<i class="fas fa-barcode mr-2"></i>Toggle Auto-Scan Mode';
                el('btn-auto-scan').className = 'btn btn-info big-btn';
                showToast('Auto-scan mode disabled.', 'info', 2000);
            }

            memberIdInput.focus();
        }

        async function handleAutoScan() {
            if (!autoScanMode || scanCooldown) return;

            const input = memberIdInput.value.trim();
            if (input.length < 3) return;

            scanCooldown = true;
            markMemberPresent(input);

            setTimeout(() => {
                scanCooldown = false;
            }, SCAN_DELAY);
        }

        async function markMemberPresent(memberInput = null) {
            const input = memberInput || el('member-id').value.trim();
            if (!input) {
                showToast('Please enter Member ID or barcode', 'warning', 2200);
                playForCode('warning');
                el('member-id').focus();
                return;
            }

            try {
                console.log('Marking member present:', input);
                const res = await postAction('member_checkin', {
                    member_id: input
                });

                console.log('Member checkin response:', res);

                if (res.success) {
                    showToast(res.message || 'Member action completed successfully', 'success', 2000);
                    playForCode(res.code || 'success');

                    if (!autoScanMode) {
                        el('member-id').value = '';
                        el('member-name').value = '';
                    }

                    el('member-id').focus();
                    await loadPresent();
                } else {
                    showToast(res.message || 'Could not complete member action', res.code === 'warning' ? 'warning' : 'error', 3500);
                    playForCode(res.code || 'error');
                    if (res.data && res.data.existing) await loadPresent();
                }
            } catch (err) {
                console.error('Member checkin error:', err);
                showToast('Network/server error while processing attendance: ' + err.message, 'error', 3500);
                playForCode('error');
            }
        }

        async function loadPresent() {
            const date = el('present-date').value;
            try {
                console.log('Loading present members for date:', date);
                const res = await fetchPresent(date);
                console.log('Present members response:', res);
                
                if (res && res.success) {
                    renderPresent(res.data.rows || []);
                } else {
                    showToast(res.message || 'Failed to load present list', res && res.code === 'warning' ? 'warning' : 'error', 3200);
                    playForCode(res && res.code ? res.code : 'error');
                }
            } catch (err) {
                console.error('Load present error:', err);
                showToast('Network or server error while fetching present list: ' + err.message, 'error', 3500);
                playForCode('error');
            }
        }

        // Event Listeners
        el('btn-mark-present').addEventListener('click', () => markMemberPresent());
        el('btn-auto-scan').addEventListener('click', toggleAutoScan);

        // Auto scan input detection
        memberIdInput.addEventListener('input', function() {
            if (autoScanMode) {
                clearTimeout(this.autoScanTimeout);
                this.autoScanTimeout = setTimeout(() => handleAutoScan(), 500);
            }
        });

        // Manual enter key
        memberIdInput.addEventListener('keypress', function(e) {
            if (e.key === 'Enter') {
                e.preventDefault();
                if (!autoScanMode) markMemberPresent();
            }
        });

        el('btn-clear').addEventListener('click', function() {
            el('member-id').value = '';
            el('member-name').value = '';
            el('member-id').focus();
        });

        // Undo attendance
        document.addEventListener('click', async function(ev) {
            const btn = ev.target.closest('.undo-btn');
            if (!btn) return;

            if (!confirm('Delete this attendance record?')) return;

            const attId = btn.dataset.attid;
            try {
                console.log('Undoing attendance:', attId);
                const res = await postAction('undo_attendance', {
                    attendance_id: attId,
                    type: 'member'
                });
                
                if (res.success) {
                    showToast(res.message || 'Attendance deleted', 'success', 2000);
                    playForCode(res.code || 'success');
                    await loadPresent();
                } else {
                    showToast(res.message || 'Could not delete', 'error', 3500);
                    playForCode(res.code || 'error');
                }
            } catch (err) {
                console.error('Undo attendance error:', err);
                showToast('Network/server error: ' + err.message, 'error', 3000);
                playForCode('error');
            }
        });

        el('refresh-present').addEventListener('click', loadPresent);
        el('present-date').addEventListener('change', loadPresent);

        // Search & filter functionality
        el('search-present').addEventListener('input', function() {
            const q = this.value.trim().toLowerCase();
            document.querySelectorAll('#present-list tr').forEach(r => {
                r.style.display = r.textContent.toLowerCase().indexOf(q) === -1 ? 'none' : '';
            });
            document.querySelectorAll('#present-mobile-list .attendance-card').forEach(r => {
                r.style.display = r.textContent.toLowerCase().indexOf(q) === -1 ? 'none' : '';
            });
        });

        el('filter-status').addEventListener('change', function() {
            const val = this.value;
            document.querySelectorAll('#present-list tr').forEach(r => {
                if (r.children.length < 7) return;

                const typeCell = r.children[2] ? r.children[2].textContent.trim() : '';
                const statusCell = r.children[5] ? r.children[5].textContent.trim() : '';

                if (val === 'all') r.style.display = '';
                else if (val === 'dual_batch') r.style.display = (typeCell.includes('Dual')) ? '' : 'none';
                else if (val === 'single_batch') r.style.display = (typeCell.includes('Single')) ? '' : 'none';
                else if (val === 'batch1_active') r.style.display = (statusCell.includes('Batch 1 Active')) ? '' : 'none';
                else if (val === 'batch2_active') r.style.display = (statusCell.includes('Batch 2 Active')) ? '' : 'none';
                else if (val === 'between_batches') r.style.display = (statusCell.includes('Between Batches')) ? '' : 'none';
                else if (val === 'completed') r.style.display = (statusCell.includes('Complete')) ? '' : 'none';
                else if (val === 'late') r.style.display = (r.classList.contains('late-member')) ? '' : 'none';
            });

            // Mobile cards filtering
            document.querySelectorAll('#present-mobile-list .attendance-card').forEach(r => {
                if (val === 'all') r.style.display = '';
                else if (val === 'dual_batch') r.style.display = r.classList.contains('dual-batch') ? '' : 'none';
                else if (val === 'single_batch') r.style.display = !r.classList.contains('dual-batch') ? '' : 'none';
                else if (val === 'late') r.style.display = r.classList.contains('late-member') ? '' : 'none';
                else if (val === 'batch1_active') r.style.display = r.textContent.includes('Batch 1 Active') ? '' : 'none';
                else if (val === 'batch2_active') r.style.display = r.textContent.includes('Batch 2 Active') ? '' : 'none';
                else if (val === 'between_batches') r.style.display = r.textContent.includes('Between Batches') ? '' : 'none';
                else if (val === 'completed') r.style.display = r.textContent.includes('Complete') ? '' : 'none';
            });
        });

        // Focus ID field for barcode scanning
        try {
            el('member-id').focus();
        } catch (e) {
            console.log('Could not focus member-id input:', e);
        }

        // Initial load
        console.log('Initializing attendance system...');
        loadPresent();

        // Test toast on page load (remove in production)
        setTimeout(() => {
            showToast('Attendance system ready for ' + role + ' user', 'info', 2000);
        }, 1000);

    })();
</script>

<?php
if (isset($conn)) $conn->close();
ob_end_flush();

// Role-aware footer
if (session_status() === PHP_SESSION_NONE) session_start();

if (!empty($_SESSION['role']) && $_SESSION['role'] === 'staff') {
    $staff_footer = __DIR__ . '/../staff/footer.php';
    if (file_exists($staff_footer)) {
        include_once $staff_footer;
    } else {
        include __DIR__ . '/footer.php';
    }
} else {
    include __DIR__ . '/footer.php';
}
?>