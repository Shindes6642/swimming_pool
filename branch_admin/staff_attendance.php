<?php
// Start output buffering to prevent header errors
ob_start();

// Include the new header (header.php is expected to start session and provide DB in $conn)
include 'header.php';

// Ensure session is started before accessing $_SESSION
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

// Check if database connection exists, create if not
if (!isset($conn) || !($conn instanceof mysqli)) {
    require_once __DIR__ . '/../includes/db.php';
}

// --- ROLE-AWARE SIDEBAR INCLUDE ---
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
// --- END ROLE-AWARE SIDEBAR ---

// Get session variables or set defaults for non-logged-in access
$role = isset($_SESSION['role']) ? $_SESSION['role'] : 'guest';
$user_id = isset($_SESSION['user_id']) ? $_SESSION['user_id'] : null;
$pool_id = isset($_SESSION['pool_id']) ? $_SESSION['pool_id'] : 1; // Default to pool 1 for demo

// CSRF token
if (!isset($_SESSION['csrf_token'])) $_SESSION['csrf_token'] = bin2hex(random_bytes(24));
$csrf = $_SESSION['csrf_token'];

function e($s)
{
    return htmlspecialchars($s ?? '', ENT_QUOTES, 'UTF-8');
}
?>

<!-- Enhanced responsive styles for staff attendance with dual shift support -->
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

        .table-responsive {
            border-radius: 10px;
            box-shadow: 0 2px 10px rgba(0, 0, 0, 0.1);
        }

        /* Mobile card view for table */
        .mobile-card-view {
            display: block;
        }

        .desktop-table {
            display: none;
        }

        .staff-card {
            background: white;
            border-radius: 15px;
            padding: 20px;
            margin-bottom: 15px;
            box-shadow: 0 4px 15px rgba(0, 0, 0, 0.1);
            border-left: 4px solid #667eea;
        }

        .staff-card.late-staff {
            border-left: 4px solid #e74c3c;
            background: linear-gradient(135deg, #fff5f5, #ffffff);
        }

        .staff-card.dual-shift {
            border-left: 4px solid #17a2b8;
            background: linear-gradient(135deg, #f0f8ff, #ffffff);
        }

        .staff-card .staff-id {
            font-size: 0.9rem;
            color: #667eea;
            font-weight: 600;
        }

        .staff-card .staff-name {
            font-size: 1.2rem;
            font-weight: 700;
            color: #333;
            margin: 5px 0;
        }

        .staff-card .staff-details {
            font-size: 0.9rem;
            color: #666;
            margin: 8px 0;
        }

        .staff-card .staff-actions {
            margin-top: 15px;
        }

        .staff-card .staff-actions .btn {
            font-size: 0.8rem;
            padding: 5px 10px;
        }

        .shift-info {
            background: #f8f9fa;
            border-radius: 8px;
            padding: 10px;
            margin: 8px 0;
            border-left: 3px solid #17a2b8;
        }

        .shift-detail {
            margin-bottom: 5px;
            font-size: 0.85rem;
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

    /* Enhanced card styling */
    .staff-main-card {
        border-radius: 15px;
        box-shadow: 0 8px 25px rgba(0, 0, 0, 0.1);
        border: none;
        overflow: hidden;
    }

    .staff-main-card .card-header {
        background: linear-gradient(135deg, #ff6b6b 0%, #ee5a52 100%);
        color: white;
        border-radius: 15px 15px 0 0;
        padding: 20px;
    }

    .staff-main-card .card-header h3 {
        margin: 0;
        font-weight: 600;
        font-size: 1.3rem;
    }

    /* Status filter buttons */
    .status-filters {
        margin-bottom: 20px;
        display: flex;
        flex-wrap: wrap;
        gap: 8px;
    }

    @media (max-width: 576px) {
        .status-filters {
            flex-direction: column;
        }

        .status-filters .btn {
            margin-bottom: 5px;
        }
    }

    /* Enhanced badges */
    .badge {
        font-size: 0.8rem;
        padding: 6px 12px;
        border-radius: 20px;
        font-weight: 600;
    }

    .badge-success {
        background: linear-gradient(135deg, #28a745, #20c997);
    }

    .badge-danger {
        background: linear-gradient(135deg, #dc3545, #e74c3c);
    }

    .badge-warning {
        background: linear-gradient(135deg, #ffc107, #ff8c00);
    }

    .badge-info {
        background: linear-gradient(135deg, #17a2b8, #3498db);
    }

    .badge-primary {
        background: linear-gradient(135deg, #007bff, #0056b3);
    }

    .bg-success {
        background: linear-gradient(135deg, #28a745, #20c997) !important;
    }

    .bg-secondary {
        background: linear-gradient(135deg, #6c757d, #5a6268) !important;
    }

    /* Mobile navigation toggle */
    .mobile-nav-toggle {
        display: none;
        position: fixed;
        top: 20px;
        left: 20px;
        z-index: 1060;
        background: #ff6b6b;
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

    /* Enhanced buttons */
    .btn {
        border-radius: 8px;
        font-weight: 500;
        transition: all 0.3s ease;
    }

    .btn:hover {
        transform: translateY(-2px);
    }

    .btn-primary {
        background: linear-gradient(135deg, #667eea 0%, #764ba2 100%);
        border: none;
    }

    .btn-success {
        background: linear-gradient(135deg, #28a745, #20c997);
        border: none;
    }

    .btn-info {
        background: linear-gradient(135deg, #17a2b8, #3498db);
        border: none;
    }

    .btn-warning {
        background: linear-gradient(135deg, #ffc107, #ff8c00);
        border: none;
    }

    .btn-danger {
        background: linear-gradient(135deg, #dc3545, #e74c3c);
        border: none;
    }

    /* Table styling */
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

    /* Late staff highlighting */
    .table tbody tr.late-staff {
        background-color: #fff5f5 !important;
        border-left: 4px solid #e74c3c;
    }

    .table tbody tr.late-staff:hover {
        background-color: #ffebee !important;
    }

    /* Dual shift staff highlighting */
    .table tbody tr.dual-shift {
        background-color: #f0f8ff !important;
        border-left: 4px solid #17a2b8;
    }

    /* Toast container */
    .toast-container {
        position: fixed;
        top: 1rem;
        right: 1rem;
        z-index: 1080;
    }

    /* Input card styling */
    .input-card {
        border-radius: 15px;
        box-shadow: 0 4px 15px rgba(0, 0, 0, 0.1);
        border: none;
        overflow: hidden;
        margin-bottom: 20px;
    }

    .input-card .card-header {
        background: linear-gradient(135deg, #ff6b6b 0%, #ee5a52 100%);
        color: white;
        border-radius: 15px 15px 0 0;
        padding: 15px 20px;
    }

    .big-btn {
        padding: 0.9rem 1.1rem;
        font-size: 1.02rem;
        border-radius: 10px;
        font-weight: 600;
    }

    @media (max-width: 576px) {
        .big-btn {
            width: 100%;
            margin-bottom: 10px;
        }
    }

    .staff-list-card {
        max-height: 60vh;
        overflow: auto;
    }

    /* Auto scan styling */
    .auto-scan-active {
        border: 2px solid #ff6b6b !important;
        box-shadow: 0 0 10px rgba(255, 107, 107, 0.3) !important;
        animation: pulse-red 2s infinite;
    }

    @keyframes pulse-red {
        0% {
            box-shadow: 0 0 0 0 rgba(255, 107, 107, 0.4);
        }

        70% {
            box-shadow: 0 0 0 10px rgba(255, 107, 107, 0);
        }

        100% {
            box-shadow: 0 0 0 0 rgba(255, 107, 107, 0);
        }
    }

    .scan-mode-indicator {
        position: fixed;
        top: 10px;
        right: 10px;
        background: #ff6b6b;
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

    /* Time calculation styles */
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

    /* Shift status styling */
    .shift-status {
        font-size: 0.75rem;
        padding: 2px 6px;
        border-radius: 12px;
        font-weight: bold;
    }

    .shift-status.active {
        background: #d4edda;
        color: #155724;
    }

    .shift-status.complete {
        background: #cce5ff;
        color: #004085;
    }

    .shift-status.between {
        background: #fff3cd;
        color: #856404;
    }

    .shift-status.pending {
        background: #f8d7da;
        color: #721c24;
    }

    /* Dual shift indicators */
    .dual-shift-indicator {
        display: inline-block;
        width: 8px;
        height: 8px;
        border-radius: 50%;
        margin-right: 4px;
    }

    .dual-shift-indicator.shift1 {
        background: #28a745;
    }

    .dual-shift-indicator.shift2 {
        background: #17a2b8;
    }

    .dual-shift-indicator.inactive {
        background: #dee2e6;
    }
</style>

<!-- Auto scan mode indicator -->
<div class="scan-mode-indicator" id="scan-mode-indicator">
    <i class="fas fa-barcode mr-2"></i>STAFF AUTO SCAN MODE
</div>

<!-- Mobile navigation toggle -->
<button class="mobile-nav-toggle" onclick="toggleSidebar()">
    <i class="fas fa-bars"></i>
</button>

<div class="content-wrapper">
    <section class="content-header">
        <div class="container-fluid">
            <h1><i class="fas fa-user-clock mr-2"></i>Staff Attendance (Multi-Shift)</h1>
        </div>
    </section>

    <section class="content">
        <div class="container-fluid">
            <div class="row g-3">
                <!-- Left: Check In/Out -->
                <div class="col-12 col-md-5 col-lg-4">
                    <div class="card input-card">
                        <div class="card-header">
                            <h5 class="card-title mb-0">
                                <i class="fas fa-users-cog mr-2"></i>
                                Smart Staff Multi-Shift System
                            </h5>
                        </div>
                        <div class="card-body">
                            <p class="small text-muted">Scan or type Staff ID/Barcode. System automatically handles single/dual-shift check-in/out sequence intelligently.</p>

                            <div class="mb-3">
                                <label for="staff-input" class="form-label">Staff ID / Barcode / Name</label>
                                <input id="staff-input" class="form-control form-control-lg" autocomplete="off" placeholder="Scan or enter staff id/barcode/name">
                            </div>

                            <div class="mb-3">
                                <label for="staff-name" class="form-label">Staff Name (auto-filled)</label>
                                <input id="staff-name" class="form-control" placeholder="Auto-filled from lookup" readonly>
                            </div>

                            <div class="d-grid gap-2">
                                <button id="btn-staff-action" class="btn btn-success big-btn">
                                    <i class="fas fa-sign-in-alt mr-2"></i>Smart Check In/Out
                                </button>
                                <button id="btn-auto-scan" class="btn btn-info big-btn">
                                    <i class="fas fa-barcode mr-2"></i>Toggle Auto-Scan Mode
                                </button>
                                <button id="btn-staff-clear" class="btn btn-outline-secondary big-btn">
                                    <i class="fas fa-eraser mr-2"></i>Clear
                                </button>
                            </div>

                            <div class="mt-3 small text-muted">
                                <i class="fas fa-info-circle mr-1"></i>
                                <strong>Smart System:</strong> Automatically detects current shift status and performs the correct action (Shift 1 In → Shift 1 Out → Shift 2 In → Shift 2 Out).
                            </div>

                            <div class="mt-2 small">
                                <div class="d-flex align-items-center mb-1">
                                    <span class="dual-shift-indicator shift1"></span>
                                    <span>Shift 1 (Morning/Day)</span>
                                </div>
                                <div class="d-flex align-items-center">
                                    <span class="dual-shift-indicator shift2"></span>
                                    <span>Shift 2 (Evening/Night)</span>
                                </div>
                            </div>
                        </div>
                    </div>

                    <div class="card input-card">
                        <div class="card-body">
                            <h6 class="card-title">Filters</h6>
                            <div class="row g-2">
                                <div class="col-6">
                                    <select id="staff-filter" class="form-select">
                                        <option value="all">All</option>
                                        <option value="active">Currently Active</option>
                                        <option value="completed">Day Complete</option>
                                        <option value="dual_shift">Dual Shift</option>
                                        <option value="single_shift">Single Shift</option>
                                        <option value="between_shifts">Between Shifts</option>
                                        <option value="shift1_active">Shift 1 Active</option>
                                        <option value="shift2_active">Shift 2 Active</option>
                                        <option value="late">Late Arrivals</option>
                                    </select>
                                </div>
                                <div class="col-6">
                                    <input id="staff-search" class="form-control" placeholder="Search by name or id">
                                </div>
                            </div>
                        </div>
                    </div>
                </div>

                <!-- Right: Staff list -->
                <div class="col-12 col-md-7 col-lg-8">
                    <div class="card staff-main-card">
                        <div class="card-header">
                            <div class="d-flex justify-content-between align-items-center">
                                <h3 class="card-title mb-0">
                                    <i class="fas fa-users-cog mr-2"></i>
                                    Today's Multi-Shift Staff Attendance
                                </h3>
                                <div class="d-flex align-items-center gap-2">
                                    <label for="staff-date" class="mb-0 small text-white-50">View date</label>
                                    <input type="date" id="staff-date" class="form-control form-control-sm"
                                        value="<?php echo (new DateTime('now'))->format('Y-m-d'); ?>" style="width: 140px;">
                                    <button id="staff-refresh" class="btn btn-sm btn-light">
                                        <i class="fas fa-sync-alt mr-1"></i>Refresh
                                    </button>
                                </div>
                            </div>
                        </div>
                        <div class="card-body">
                            <div class="mb-2 small text-muted">
                                Total: <span id="staff-count" class="badge badge-info">0</span>
                                <span id="dual-shift-count" class="badge badge-warning ml-2">0 Dual-Shift</span>
                                <span id="late-staff-count" class="badge badge-danger ml-2">0 Late</span>
                            </div>

                            <!-- Desktop Table View -->
                            <div class="desktop-table">
                                <div class="table-responsive">
                                    <div class="staff-list-card">
                                        <table class="table table-striped table-hover mb-0">
                                            <thead class="sticky-top">
                                                <tr>
                                                    <th style="width:80px"><i class="fas fa-hashtag mr-1"></i>Staff ID</th>
                                                    <th><i class="fas fa-user mr-1"></i>Name</th>
                                                    <th style="width:100px"><i class="fas fa-calendar-day mr-1"></i>Shifts</th>
                                                    <th style="width:85px"><i class="fas fa-clock mr-1"></i>Shift 1 In</th>
                                                    <th style="width:85px"><i class="fas fa-sign-out-alt mr-1"></i>Shift 1 Out</th>
                                                    <th style="width:85px"><i class="fas fa-clock mr-1"></i>Shift 2 In</th>
                                                    <th style="width:85px"><i class="fas fa-sign-out-alt mr-1"></i>Shift 2 Out</th>
                                                    <th style="width:100px"><i class="fas fa-info-circle mr-1"></i>Status</th>
                                                    <th style="width:100px"><i class="fas fa-cogs mr-1"></i>Action</th>
                                                </tr>
                                            </thead>
                                            <tbody id="staff-list"></tbody>
                                        </table>
                                    </div>
                                </div>
                            </div>

                            <!-- Mobile Card View -->
                            <div class="mobile-card-view">
                                <div id="staff-mobile-list"></div>
                            </div>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </section>
</div>

<!-- Toast container -->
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
</script>

<script>
    function toggleSidebar() {
        const sidebar = document.querySelector('.main-sidebar');
        if (sidebar) {
            sidebar.classList.toggle('show');
        }
    }

    // Close sidebar when clicking outside on mobile
    document.addEventListener('click', function(event) {
        const sidebar = document.querySelector('.main-sidebar');
        const toggle = document.querySelector('.mobile-nav-toggle');

        if (window.innerWidth <= 768 &&
            sidebar &&
            !sidebar.contains(event.target) &&
            !toggle.contains(event.target) &&
            sidebar.classList.contains('show')) {
            sidebar.classList.remove('show');
        }
    });

    // Close sidebar on window resize to desktop
    window.addEventListener('resize', function() {
        if (window.innerWidth > 768) {
            const sidebar = document.querySelector('.main-sidebar');
            if (sidebar) {
                sidebar.classList.remove('show');
            }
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
        const SCAN_DELAY = 4000; // 4 seconds

        const el = id => document.getElementById(id);
        const audioSuccess = el('audio-success');
        const audioWarning = el('audio-warning');
        const audioError = el('audio-error');
        const toastContainer = el('toast-container');
        const scanIndicator = el('scan-mode-indicator');
        const staffInputField = el('staff-input');

        function playForCode(code) {
            try {
                if (code === 'success') audioSuccess.play();
                else if (code === 'warning') audioWarning.play();
                else audioError.play();
            } catch (e) {
                /* audio autoplay may be blocked, ignore */
            }
        }

        function showToast(message, variant = 'success', ttl = 3000) {
            const t = document.createElement('div');
            t.className = 'toast align-items-center text-bg-' + (variant === 'error' ? 'danger' : (variant === 'warning' ? 'warning' : 'success')) + ' border-0';
            t.setAttribute('role', 'alert');
            t.setAttribute('aria-live', 'assertive');
            t.setAttribute('aria-atomic', 'true');
            t.innerHTML = `<div class="d-flex"><div class="toast-body small">${escapeHtml(message)}</div><button type="button" class="btn-close btn-close-white me-2 m-auto" data-bs-dismiss="toast" aria-label="Close"></button></div>`;
            toastContainer.appendChild(t);

            // Check if Bootstrap is available
            if (typeof bootstrap !== 'undefined') {
                const bs = new bootstrap.Toast(t, {
                    delay: ttl
                });
                bs.show();
                t.addEventListener('hidden.bs.toast', () => t.remove());
            } else {
                // Fallback without Bootstrap
                setTimeout(() => t.remove(), ttl);
            }
        }

        function escapeHtml(s) {
            if (s === null || s === undefined) return '';
            return String(s)
                .replace(/&/g, '&amp;')
                .replace(/"/g, '&quot;')
                .replace(/'/g, '&#39;')
                .replace(/</g, '&lt;')
                .replace(/>/g, '&gt;');
        }

        async function postAction(action, params = {}) {
            const body = new URLSearchParams();
            body.append('action', action);
            body.append('csrf_token', csrf);
            if (poolId) body.append('pool_id', poolId);
            for (const k in params) {
                if (params[k] !== undefined && params[k] !== null) body.append(k, params[k]);
            }
            const resp = await fetch(api, {
                method: 'POST',
                headers: {
                    'Accept': 'application/json',
                    'Content-Type': 'application/x-www-form-urlencoded'
                },
                body: body.toString()
            });
            return await resp.json();
        }

        async function fetchStaff(date) {
            const params = new URLSearchParams();
            params.append('action', 'get_present_staff');
            params.append('date', date);
            const r = await fetch(api + '?' + params.toString(), {
                credentials: 'same-origin'
            });
            return await r.json();
        }

        // Staff lookup function (similar to member lookup)
        async function lookupStaff(input) {
            try {
                const res = await postAction('lookup_staff', {
                    staff_input: input
                });
                return res;
            } catch (err) {
                console.error('Staff lookup error:', err);
                return {
                    success: false,
                    message: 'Lookup failed'
                };
            }
        }

        // Calculate late/early checkout times for staff with dual shift support
        function calculateStaffTimeStatus(shift1In, shift1Out, shift2In, shift2Out, expectedShift1In, expectedShift1Out, expectedShift2In, expectedShift2Out) {
            const result = {
                shift1LateMinutes: 0,
                shift1EarlyOutMinutes: 0,
                shift2LateMinutes: 0,
                shift2EarlyOutMinutes: 0,
                isShift1Late: false,
                isShift1EarlyOut: false,
                isShift2Late: false,
                isShift2EarlyOut: false,
                overallLate: false,
                overallEarlyOut: false
            };

            // Check Shift 1
            if (shift1In && expectedShift1In) {
                const shift1InTime = new Date(shift1In);
                const expectedIn1 = new Date();
                const [inHours, inMinutes] = expectedShift1In.split(':');
                expectedIn1.setHours(parseInt(inHours), parseInt(inMinutes), 0, 0);

                const shift1InTimeOnly = new Date();
                shift1InTimeOnly.setHours(shift1InTime.getHours(), shift1InTime.getMinutes(), 0, 0);

                const lateDiff1 = shift1InTimeOnly - expectedIn1;
                if (lateDiff1 > 0) {
                    result.shift1LateMinutes = Math.floor(lateDiff1 / (1000 * 60));
                    result.isShift1Late = true;
                    result.overallLate = true;
                }
            }

            // Check Shift 1 early out
            if (shift1Out && expectedShift1Out) {
                const shift1OutTime = new Date(shift1Out);
                const expectedOut1 = new Date();
                const [outHours, outMinutes] = expectedShift1Out.split(':');
                expectedOut1.setHours(parseInt(outHours), parseInt(outMinutes), 0, 0);

                const shift1OutTimeOnly = new Date();
                shift1OutTimeOnly.setHours(shift1OutTime.getHours(), shift1OutTime.getMinutes(), 0, 0);

                const earlyDiff1 = expectedOut1 - shift1OutTimeOnly;
                if (earlyDiff1 > 0) {
                    result.shift1EarlyOutMinutes = Math.floor(earlyDiff1 / (1000 * 60));
                    result.isShift1EarlyOut = true;
                    result.overallEarlyOut = true;
                }
            }

            // Check Shift 2
            if (shift2In && expectedShift2In) {
                const shift2InTime = new Date(shift2In);
                const expectedIn2 = new Date();
                const [inHours2, inMinutes2] = expectedShift2In.split(':');
                expectedIn2.setHours(parseInt(inHours2), parseInt(inMinutes2), 0, 0);

                const shift2InTimeOnly = new Date();
                shift2InTimeOnly.setHours(shift2InTime.getHours(), shift2InTime.getMinutes(), 0, 0);

                const lateDiff2 = shift2InTimeOnly - expectedIn2;
                if (lateDiff2 > 0) {
                    result.shift2LateMinutes = Math.floor(lateDiff2 / (1000 * 60));
                    result.isShift2Late = true;
                    result.overallLate = true;
                }
            }

            // Check Shift 2 early out
            if (shift2Out && expectedShift2Out) {
                const shift2OutTime = new Date(shift2Out);
                const expectedOut2 = new Date();
                const [outHours2, outMinutes2] = expectedShift2Out.split(':');
                expectedOut2.setHours(parseInt(outHours2), parseInt(outMinutes2), 0, 0);

                const shift2OutTimeOnly = new Date();
                shift2OutTimeOnly.setHours(shift2OutTime.getHours(), shift2OutTime.getMinutes(), 0, 0);

                const earlyDiff2 = expectedOut2 - shift2OutTimeOnly;
                if (earlyDiff2 > 0) {
                    result.shift2EarlyOutMinutes = Math.floor(earlyDiff2 / (1000 * 60));
                    result.isShift2EarlyOut = true;
                    result.overallEarlyOut = true;
                }
            }

            return result;
        }

        function formatTimeStatus(minutes, isLate = true) {
            if (minutes <= 0) return '<span class="time-ontime">On Time</span>';

            const hours = Math.floor(minutes / 60);
            const mins = minutes % 60;

            let timeStr = '';
            if (hours > 0) timeStr += `${hours}h `;
            if (mins > 0 || hours === 0) timeStr += `${mins}m`;

            const className = isLate ? 'time-late' : 'time-early';
            return `<span class="${className}">${timeStr}</span>`;
        }

        function getStatusBadge(status, hasDualShift) {
            const badges = {
                'Active': '<span class="badge badge-success">Active</span>',
                'Completed': '<span class="badge badge-info">Completed</span>',
                'Completed Both Shifts': '<span class="badge badge-primary">Both Complete</span>',
                'Shift 1 Active': '<span class="badge badge-success">Shift 1 Active</span>',
                'Shift 2 Active': '<span class="badge badge-warning">Shift 2 Active</span>',
                'Between Shifts': '<span class="badge badge-info">Between Shifts</span>',
                'Not Started': '<span class="badge badge-secondary">Not Started</span>',
                'Unknown': '<span class="badge badge-secondary">Unknown</span>'
            };
            return badges[status] || badges['Unknown'];
        }

        function renderStaff(rows) {
            const tbody = el('staff-list');
            const mobileContainer = el('staff-mobile-list');
            tbody.innerHTML = '';
            mobileContainer.innerHTML = '';
            let count = 0;
            let dualShiftCount = 0;
            let lateCount = 0;

            (rows || []).forEach(row => {
                count++;

                const hasDualShift = row.has_dual_shift || false;
                if (hasDualShift) dualShiftCount++;

                // Format times - handle both old (in_time/out_time) and new (shift times) formats
                const shift1In = row.shift1_in ? (new Date(row.shift1_in)).toLocaleTimeString() :
                    (row.in_time ? (new Date(row.in_time)).toLocaleTimeString() : '-');
                const shift1Out = row.shift1_out ? (new Date(row.shift1_out)).toLocaleTimeString() :
                    (row.out_time ? (new Date(row.out_time)).toLocaleTimeString() : '-');
                const shift2In = row.shift2_in ? (new Date(row.shift2_in)).toLocaleTimeString() : '-';
                const shift2Out = row.shift2_out ? (new Date(row.shift2_out)).toLocaleTimeString() : '-';

                // Calculate time status with dual shift support
                const timeStatus = calculateStaffTimeStatus(
                    row.shift1_in || row.in_time, row.shift1_out || row.out_time,
                    row.shift2_in, row.shift2_out,
                    row.expected_shift1_in, row.expected_shift1_out,
                    row.expected_shift2_in, row.expected_shift2_out
                );

                if (timeStatus.overallLate) lateCount++;

                const status = row.status || 'Unknown';
                const statusBadge = getStatusBadge(status, hasDualShift);

                // Shift indicators
                let shiftIndicators = '';
                if (hasDualShift) {
                    const shift1Active = (row.shift1_in || row.in_time) && !(row.shift1_out || row.out_time);
                    const shift2Active = row.shift2_in && !row.shift2_out;
                    const shift1Complete = (row.shift1_in || row.in_time) && (row.shift1_out || row.out_time);
                    const shift2Complete = row.shift2_in && row.shift2_out;

                    shiftIndicators = `
                        <span class="dual-shift-indicator shift1 ${shift1Complete ? 'complete' : (shift1Active ? 'active' : 'inactive')}"></span>
                        <span class="dual-shift-indicator shift2 ${shift2Complete ? 'complete' : (shift2Active ? 'active' : 'inactive')}"></span>
                        Dual
                    `;
                } else {
                    shiftIndicators = '<span class="dual-shift-indicator shift1"></span>Single';
                }

                // Desktop row
                const tr = document.createElement('tr');
                if (timeStatus.overallLate || timeStatus.overallEarlyOut) {
                    tr.className = 'late-staff';
                }
                if (hasDualShift) {
                    tr.classList.add('dual-shift');
                }

                tr.innerHTML = `
                    <td class="text-center"><strong>${escapeHtml(row.staff_id)}</strong></td>
                    <td>${escapeHtml(row.staff_name || 'Unknown')}</td>
                    <td class="text-center small">${shiftIndicators}</td>
                    <td class="small">${escapeHtml(shift1In)}</td>
                    <td class="small">${escapeHtml(shift1Out)}</td>
                    <td class="small">${escapeHtml(shift2In)}</td>
                    <td class="small">${escapeHtml(shift2Out)}</td>
                    <td class="small">${statusBadge}</td>
                    <td class="small">${(role === 'branch_admin' || role === 'staff') ? 
                        `<button class="btn btn-sm btn-outline-danger undo-staff" data-attid="${escapeHtml(row.attendance_id)}" title="Undo attendance">
                            <i class="fas fa-undo"></i>
                        </button>` : ''}</td>
                `;
                tbody.appendChild(tr);

                // Mobile card
                const mobileCard = document.createElement('div');
                mobileCard.className = 'staff-card';
                if (timeStatus.overallLate || timeStatus.overallEarlyOut) {
                    mobileCard.classList.add('late-staff');
                }
                if (hasDualShift) {
                    mobileCard.classList.add('dual-shift');
                }

                // Build shift details for mobile
                let shiftDetails = '';
                if (hasDualShift) {
                    shiftDetails = `
                        <div class="shift-info">
                            <div class="shift-detail"><strong>Shift 1:</strong> ${shift1In} → ${shift1Out}</div>
                            <div class="shift-detail"><strong>Shift 2:</strong> ${shift2In} → ${shift2Out}</div>
                        </div>
                    `;
                } else {
                    shiftDetails = `
                        <div class="shift-info">
                            <div class="shift-detail"><strong>Shift:</strong> ${shift1In} → ${shift1Out}</div>
                        </div>
                    `;
                }

                mobileCard.innerHTML = `
                    <div class="d-flex justify-content-between align-items-start">
                        <div>
                            <div class="staff-id">ID: ${escapeHtml(row.staff_id)}</div>
                            <div class="staff-name">${escapeHtml(row.staff_name || 'Unknown')}</div>
                        </div>
                        <div class="text-right">
                            ${statusBadge}
                            <div class="mt-1 small">${shiftIndicators}</div>
                        </div>
                    </div>
                    <div class="staff-details">
                        ${shiftDetails}
                    </div>
                    ${(role === 'branch_admin' || role === 'staff') ? 
                        `<div class="staff-actions d-flex justify-content-end">
                            <button class="btn btn-sm btn-outline-danger undo-staff" data-attid="${escapeHtml(row.attendance_id)}">
                                <i class="fas fa-undo mr-1"></i>Undo
                            </button>
                        </div>` : ''} 
                `;
                mobileContainer.appendChild(mobileCard);
            });

            el('staff-count').textContent = count;
            el('dual-shift-count').textContent = dualShiftCount + ' Dual-Shift';
            el('late-staff-count').textContent = lateCount + ' Late';

            if (count === 0) {
                tbody.innerHTML = '<tr><td colspan="9" class="text-center py-4"><i class="fas fa-users-cog fa-3x text-muted mb-3"></i><br><strong>No staff attendance today</strong></td></tr>';
                mobileContainer.innerHTML = '<div class="text-center py-5"><i class="fas fa-users-cog fa-4x text-muted mb-3"></i><h4 class="text-muted">No staff attendance</h4><p class="text-muted">No staff attendance records found for today</p></div>';
            }
        }

        // Auto scan functionality
        function toggleAutoScan() {
            autoScanMode = !autoScanMode;

            if (autoScanMode) {
                staffInputField.classList.add('auto-scan-active');
                scanIndicator.classList.add('active');
                el('btn-auto-scan').innerHTML = '<i class="fas fa-stop mr-2"></i>Stop Auto-Scan';
                el('btn-auto-scan').className = 'btn btn-warning big-btn';
                showToast('Multi-shift auto-scan mode enabled. System will intelligently handle check-in/out sequence.', 'info', 3000);
            } else {
                staffInputField.classList.remove('auto-scan-active');
                scanIndicator.classList.remove('active');
                el('btn-auto-scan').innerHTML = '<i class="fas fa-barcode mr-2"></i>Toggle Auto-Scan Mode';
                el('btn-auto-scan').className = 'btn btn-info big-btn';
                showToast('Auto-scan mode disabled.', 'info', 2000);
            }

            staffInputField.focus();
        }

        // Auto scan input handler for staff
        async function handleAutoScan() {
            if (!autoScanMode || scanCooldown) return;

            const input = staffInputField.value.trim();
            if (input.length < 2) return; // Minimum length check

            scanCooldown = true;

            await staffAction(input);

            setTimeout(() => {
                scanCooldown = false;
            }, SCAN_DELAY);
        }

        // Unified staff action function (handles all shift states)
        async function staffAction(staffInput = null) {
            const input = (staffInput || el('staff-input').value || '').toString().trim();
            if (!input) {
                showToast('Enter Staff ID, barcode, or name', 'warning', 2200);
                playForCode('warning');
                el('staff-input').focus();
                return;
            }

            // Helper: determines whether input is purely numeric (staff id)
            const isPureNumeric = /^\d+$/.test(input);

            // If purely numeric, try direct staff_checkin first (fast path)
            if (isPureNumeric) {
                try {
                    const directRes = await postAction('staff_checkin', {
                        staff_id: input
                    });

                    if (directRes && directRes.success) {
                        // Success — show message and refresh
                        showToast(directRes.message || 'Action completed successfully', 'success', 2000);
                        playForCode(directRes.code || 'success');

                        if (!autoScanMode) {
                            el('staff-input').value = '';
                            el('staff-name').value = '';
                        }

                        el('staff-input').focus();
                        await loadStaff();
                        return;
                    } else {
                        // If direct attempt returned not_found or other error, fall back to lookup flow below
                        // (keep the message in case it's a warning but continue to fallback)
                        if (directRes && directRes.code === 'not_found') {
                            // fallthrough to lookup below
                        } else {
                            // If it's a recoverable warning (e.g., access disabled), show it and still try lookup fallback.
                            if (directRes && directRes.message) {
                                // show the message but continue fallback in case input was barcode/name disguised as number
                                showToast(directRes.message, directRes.code === 'warning' ? 'warning' : 'error', 3000);
                                playForCode(directRes.code || 'error');
                            }
                            // fallthrough to lookup fallback
                        }
                    }
                } catch (err) {
                    console.warn('Direct staff_checkin error, falling back to lookup:', err);
                    // continue to lookup fallback
                }
            }

            // Fallback: lookup (barcode/name) -> then staff_checkin with staff_pk
            try {
                const lookupRes = await lookupStaff(input);

                if (!lookupRes.success) {
                    showToast(lookupRes.message || 'Staff not found', 'error', 3000);
                    playForCode('error');
                    return;
                }

                // Fill in the name field if available
                if (lookupRes.data && lookupRes.data.staff_name) {
                    el('staff-name').value = lookupRes.data.staff_name;
                }

                // Obtain numeric staff primary key — supports both 'staff_pk' and 'staff_id' returned shapes
                const staffPk = lookupRes.data && (lookupRes.data.staff_pk || lookupRes.data.staff_id || lookupRes.data.staffId);

                if (!staffPk) {
                    showToast('Could not resolve staff record to an ID', 'error', 3000);
                    playForCode('error');
                    return;
                }

                // Now proceed with attendance using the database staff ID
                const res = await postAction('staff_checkin', {
                    staff_id: staffPk
                });

                if (res.success) {
                    showToast(res.message || 'Action completed successfully', 'success', 2000);
                    playForCode(res.code || 'success');

                    if (!autoScanMode) {
                        el('staff-input').value = '';
                        el('staff-name').value = '';
                    }

                    el('staff-input').focus();
                    await loadStaff();
                } else {
                    showToast(res.message || 'Could not complete action', res.code === 'warning' ? 'warning' : 'error', 3500);
                    playForCode(res.code || 'error');
                    if (res.data) await loadStaff();
                }
            } catch (err) {
                console.error(err);
                showToast('Network/server error', 'error', 3500);
                playForCode('error');
            }
        }

        // Event Listeners
        el('btn-staff-action').addEventListener('click', () => staffAction());
        el('btn-auto-scan').addEventListener('click', toggleAutoScan);

        // Auto scan input detection
        staffInputField.addEventListener('input', function() {
            if (autoScanMode) {
                // Clear any existing timeout
                clearTimeout(this.autoScanTimeout);

                // Set new timeout for auto processing
                this.autoScanTimeout = setTimeout(() => {
                    handleAutoScan();
                }, 500); // Wait for 500ms after last input
            }
        });

        // Manual enter key handling
        staffInputField.addEventListener('keypress', function(e) {
            if (e.key === 'Enter') {
                e.preventDefault();
                if (!autoScanMode) {
                    staffAction();
                }
            }
        });

        el('btn-staff-clear').addEventListener('click', function() {
            el('staff-input').value = '';
            el('staff-name').value = '';
            el('staff-input').focus();
        });

        // Undo attendance - Fixed event delegation
        document.addEventListener('click', async function(ev) {
            const btn = ev.target.closest('.undo-staff');
            if (!btn) return;

            if (!confirm('Undo this staff attendance record? This will delete the entire attendance record for today.')) return;

            const attId = btn.dataset.attid;
            try {
                const res = await postAction('undo_attendance', {
                    attendance_id: attId,
                    type: 'staff'
                });
                if (res.success) {
                    showToast(res.message || 'Deleted', 'success', 2000);
                    playForCode(res.code || 'success');
                    await loadStaff();
                } else {
                    showToast(res.message || 'Could not delete', 'error', 3500);
                    playForCode(res.code || 'error');
                }
            } catch (err) {
                console.error(err);
                showToast('Network/server error', 'error', 3000);
                playForCode('error');
            }
        });

        // Filter & search
        el('staff-search').addEventListener('input', function() {
            const q = this.value.trim().toLowerCase();
            document.querySelectorAll('#staff-list tr').forEach(r => {
                r.style.display = r.textContent.toLowerCase().indexOf(q) === -1 ? 'none' : '';
            });
            document.querySelectorAll('#staff-mobile-list .staff-card').forEach(r => {
                r.style.display = r.textContent.toLowerCase().indexOf(q) === -1 ? 'none' : '';
            });
        });

        el('staff-filter').addEventListener('change', function() {
            const v = this.value;
            document.querySelectorAll('#staff-list tr').forEach(r => {
                if (r.children.length < 8) return; // Skip header or empty rows

                const statusCell = r.children[7] ? r.children[7].textContent.trim() : '';
                const shiftCell = r.children[2] ? r.children[2].textContent.trim() : '';

                if (v === 'all') r.style.display = '';
                else if (v === 'active') r.style.display = (statusCell.includes('Active') && !statusCell.includes('Complete')) ? '' : 'none';
                else if (v === 'completed') r.style.display = (statusCell.includes('Complete')) ? '' : 'none';
                else if (v === 'dual_shift') r.style.display = (shiftCell.includes('Dual')) ? '' : 'none';
                else if (v === 'single_shift') r.style.display = (shiftCell.includes('Single')) ? '' : 'none';
                else if (v === 'between_shifts') r.style.display = (statusCell.includes('Between')) ? '' : 'none';
                else if (v === 'shift1_active') r.style.display = (statusCell.includes('Shift 1 Active')) ? '' : 'none';
                else if (v === 'shift2_active') r.style.display = (statusCell.includes('Shift 2 Active')) ? '' : 'none';
                else if (v === 'late') r.style.display = (r.classList.contains('late-staff')) ? '' : 'none';
            });

            // Mobile cards filtering
            document.querySelectorAll('#staff-mobile-list .staff-card').forEach(r => {
                if (v === 'all') r.style.display = '';
                else if (v === 'late') r.style.display = r.classList.contains('late-staff') ? '' : 'none';
                else if (v === 'dual_shift') r.style.display = r.textContent.includes('Dual') ? '' : 'none';
                else if (v === 'single_shift') r.style.display = r.textContent.includes('Single') ? '' : 'none';
                else if (v === 'active') {
                    const hasActive = r.textContent.includes('Active') && !r.textContent.includes('Complete');
                    r.style.display = hasActive ? '' : 'none';
                } else if (v === 'completed') {
                    const hasComplete = r.textContent.includes('Complete');
                    r.style.display = hasComplete ? '' : 'none';
                } else if (v === 'between_shifts') {
                    const hasBetween = r.textContent.includes('Between');
                    r.style.display = hasBetween ? '' : 'none';
                } else if (v === 'shift1_active') {
                    const hasShift1Active = r.textContent.includes('Shift 1 Active');
                    r.style.display = hasShift1Active ? '' : 'none';
                } else if (v === 'shift2_active') {
                    const hasShift2Active = r.textContent.includes('Shift 2 Active');
                    r.style.display = hasShift2Active ? '' : 'none';
                }
            });
        });

        el('staff-refresh').addEventListener('click', loadStaff);
        el('staff-date').addEventListener('change', loadStaff);

        async function loadStaff() {
            const date = el('staff-date').value;
            try {
                const res = await fetchStaff(date);
                if (res && res.success) {
                    renderStaff(res.data.rows || []);
                } else {
                    showToast(res.message || 'Could not load staff list', res && res.code === 'warning' ? 'warning' : 'error', 3200);
                    playForCode(res && res.code ? res.code : 'error');
                }
            } catch (err) {
                console.error(err);
                showToast('Network/server error', 'error', 3500);
                playForCode('error');
            }
        }

        // Focus the staff-input field for barcode scanning
        try {
            el('staff-input').focus();
        } catch (e) {}

        // Initial load
        loadStaff();

    })();
</script>

<?php
if (isset($conn)) {
    $conn->close();
}

// Flush the output buffer
ob_end_flush();
?>

<?php
// === ROLE-AWARE FOOTER INCLUDE ===
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

if (!empty($_SESSION['role']) && $_SESSION['role'] === 'staff') {
    $staff_footer = __DIR__ . '/../staff/footer.php';
    if (file_exists($staff_footer)) {
        include_once $staff_footer;
    } else {
        // fallback to branch footer if staff footer is missing
        $branch_footer = __DIR__ . '/footer.php';
        if (file_exists($branch_footer)) include_once $branch_footer;
    }
} else {
    $branch_footer = __DIR__ . '/footer.php';
    if (file_exists($branch_footer)) include_once $branch_footer;
}
?>