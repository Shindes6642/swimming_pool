<?php
// staff/sidebar.php
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

// Ensure BASE_URL is defined
if (!defined('BASE_URL')) {
    $cfg = __DIR__ . '/../config.php';
    if (file_exists($cfg)) {
        require_once $cfg;
    } else {
        define('BASE_URL', '/swimming-pool');
    }
}

// Build absolute URL helper
function abs_link($path = '/')
{
    $https = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off');
    $scheme = $https ? 'https' : 'http';
    $host = $_SERVER['HTTP_HOST'] ?? 'localhost';
    $base = rtrim(BASE_URL, '/');
    $path = '/' . ltrim($path, '/');
    return $scheme . '://' . $host . $base . $path;
}

$staff_name = htmlspecialchars($_SESSION['staff_name'] ?? $_SESSION['username'] ?? 'Staff', ENT_QUOTES, 'UTF-8');

// Get current page to highlight active menu item
$current_page = basename($_SERVER['PHP_SELF']);
?>

<aside class="sidebar" id="sidebar">
    <!-- Sidebar Header -->
    <div class="sidebar-header">
        <div class="user-profile">
            <div class="user-avatar">
                <?php echo strtoupper(substr($staff_name, 0, 2)); ?>
            </div>
            <div class="user-info">
                <div class="user-name"><?php echo $staff_name; ?></div>
                <div class="user-role">
                    <i class="fas fa-circle online-indicator"></i>
                    Staff Member
                </div>
            </div>
        </div>
    </div>

    <!-- Navigation Menu -->
    <nav class="sidebar-nav" aria-label="Staff navigation">
        <div class="nav-section">
            <div class="nav-section-title">Main</div>
            <ul class="nav-menu">
                <li class="nav-item">
                    <a href="<?php echo abs_link('staff/dashboard.php'); ?>"
                        class="nav-link <?php echo ($current_page === 'dashboard.php') ? 'active' : ''; ?>">
                        <div class="nav-icon">
                            <i class="fas fa-tachometer-alt"></i>
                        </div>
                        <span class="nav-text">Dashboard</span>
                    </a>
                </li>
            </ul>
        </div>

        <div class="nav-section">
            <div class="nav-section-title">Members</div>
            <ul class="nav-menu">
                <li class="nav-item">
                    <a href="<?php echo abs_link('branch_admin/add-member.php'); ?>"
                        class="nav-link <?php echo ($current_page === 'add-member.php') ? 'active' : ''; ?>">
                        <div class="nav-icon">
                            <i class="fas fa-user-plus"></i>
                        </div>
                        <span class="nav-text">Add Member</span>
                    </a>
                </li>
                <li class="nav-item">
                    <a href="<?php echo abs_link('branch_admin/manage-members.php'); ?>"
                        class="nav-link <?php echo ($current_page === 'manage-members.php') ? 'active' : ''; ?>">
                        <div class="nav-icon">
                            <i class="fas fa-users"></i>
                        </div>
                        <span class="nav-text">Manage Members</span>
                    </a>
                </li>
                <li class="nav-item">
                    <a href="<?php echo abs_link('branch_admin/renew-member.php'); ?>"
                        class="nav-link <?php echo ($current_page === 'renew-member.php') ? 'active' : ''; ?>">
                        <div class="nav-icon">
                            <i class="fas fa-users"></i>
                        </div>
                        <span class="nav-text">renew Members</span>
                    </a>
                </li>
                <li class="nav-item">
                    <a href="<?php echo abs_link('branch_admin/member_attendance.php'); ?>"
                        class="nav-link <?php echo ($current_page === 'member_attendance.php') ? 'active' : ''; ?>">
                        <div class="nav-icon">
                            <i class="fas fa-clipboard-check"></i>
                        </div>
                        <span class="nav-text">Attendance</span>
                    </a>
                </li>
            </ul>
        </div>

        <div class="nav-section">
            <div class="nav-section-title">Finance</div>
            <ul class="nav-menu">
                <li class="nav-item">
                    <a href="<?php echo abs_link('branch_admin/manage-expenses.php'); ?>"
                        class="nav-link <?php echo ($current_page === 'manage-expenses.php') ? 'active' : ''; ?>">
                        <div class="nav-icon">
                            <i class="fas fa-receipt"></i>
                        </div>
                        <span class="nav-text">Manage Expenses</span>
                    </a>
                </li>
            </ul>
        </div>

        
    </nav>

    <!-- Sidebar Footer -->
    <div class="sidebar-footer">
        <div class="system-status">
            <div class="status-item">
                <i class="fas fa-server"></i>
                <span>System Online</span>
                <div class="status-dot online"></div>
            </div>
        </div>
    </div>
</aside>

<!-- Sidebar Overlay for Mobile -->
<div class="sidebar-overlay" id="sidebarOverlay"></div>

<style>
    /* Sidebar Styles */
    .sidebar {
        width: 280px;
        background: var(--card-bg);
        border-right: 1px solid var(--border-color);
        flex-shrink: 0;
        display: flex;
        flex-direction: column;
        height: 100%;
        transition: all 0.3s ease;
        position: relative;
        z-index: 100;
    }

    .sidebar-header {
        padding: 24px 20px 20px;
        border-bottom: 1px solid var(--border-color);
        background: linear-gradient(135deg, #f8fafc 0%, #e2e8f0 100%);
    }

    .user-profile {
        display: flex;
        align-items: center;
        gap: 12px;
    }

    .user-avatar {
        width: 48px;
        height: 48px;
        background: linear-gradient(135deg, var(--primary-color), var(--accent-color));
        border-radius: 50%;
        display: flex;
        align-items: center;
        justify-content: center;
        font-weight: 600;
        font-size: 16px;
        color: white;
        box-shadow: var(--shadow-md);
    }

    .user-info {
        flex: 1;
        min-width: 0;
    }

    .user-name {
        font-weight: 600;
        font-size: 16px;
        color: var(--text-primary);
        line-height: 1.2;
        margin-bottom: 4px;
        white-space: nowrap;
        overflow: hidden;
        text-overflow: ellipsis;
    }

    .user-role {
        font-size: 12px;
        color: var(--text-secondary);
        display: flex;
        align-items: center;
        gap: 6px;
    }

    .online-indicator {
        color: var(--success-color);
        font-size: 8px;
        animation: pulse 2s infinite;
    }

    @keyframes pulse {

        0%,
        100% {
            opacity: 1;
        }

        50% {
            opacity: 0.5;
        }
    }

    /* Navigation */
    .sidebar-nav {
        flex: 1;
        padding: 20px 0;
        overflow-y: auto;
        overflow-x: hidden;
    }

    .nav-section {
        margin-bottom: 32px;
    }

    .nav-section:last-child {
        margin-bottom: 0;
    }

    .nav-section-title {
        font-size: 11px;
        font-weight: 600;
        color: var(--text-muted);
        text-transform: uppercase;
        letter-spacing: 0.5px;
        margin: 0 20px 12px;
        padding-bottom: 8px;
        border-bottom: 1px solid var(--border-color);
    }

    .nav-menu {
        list-style: none;
        padding: 0;
        margin: 0;
    }

    .nav-item {
        margin: 2px 12px;
    }

    .nav-link {
        display: flex;
        align-items: center;
        padding: 12px 16px;
        border-radius: var(--border-radius);
        text-decoration: none;
        color: var(--text-secondary);
        font-size: 14px;
        font-weight: 500;
        transition: all 0.2s ease;
        position: relative;
        gap: 12px;
    }

    .nav-link:hover {
        background: linear-gradient(135deg, rgba(37, 99, 235, 0.05) 0%, rgba(14, 165, 233, 0.05) 100%);
        color: var(--primary-color);
        text-decoration: none;
        transform: translateX(2px);
    }

    .nav-link.active {
        background: linear-gradient(135deg, var(--primary-color) 0%, var(--accent-color) 100%);
        color: white;
        box-shadow: var(--shadow-md);
    }

    .nav-link.active::before {
        content: '';
        position: absolute;
        left: 0;
        top: 50%;
        transform: translateY(-50%);
        width: 4px;
        height: 20px;
        background: white;
        border-radius: 0 4px 4px 0;
        opacity: 0.8;
    }

    .nav-icon {
        display: flex;
        align-items: center;
        justify-content: center;
        width: 20px;
        font-size: 16px;
        flex-shrink: 0;
    }

    .nav-text {
        flex: 1;
        white-space: nowrap;
        overflow: hidden;
        text-overflow: ellipsis;
    }

    /* Sidebar Footer */
    .sidebar-footer {
        padding: 20px;
        border-top: 1px solid var(--border-color);
        background: #f8fafc;
    }

    .system-status {
        font-size: 12px;
    }

    .status-item {
        display: flex;
        align-items: center;
        gap: 8px;
        color: var(--text-secondary);
    }

    .status-dot {
        width: 8px;
        height: 8px;
        border-radius: 50%;
        flex-shrink: 0;
    }

    .status-dot.online {
        background: var(--success-color);
        animation: pulse 2s infinite;
    }

    /* Sidebar Overlay */
    .sidebar-overlay {
        display: none;
        position: fixed;
        top: 0;
        left: 0;
        right: 0;
        bottom: 0;
        background: rgba(0, 0, 0, 0.5);
        z-index: 99;
        backdrop-filter: blur(2px);
    }

    /* Mobile Responsive */
    @media (max-width: 768px) {
        .sidebar {
            position: fixed;
            top: 0;
            left: 0;
            height: 100vh;
            transform: translateX(-100%);
            z-index: 1001;
            box-shadow: var(--shadow-lg);
        }

        .sidebar.active {
            transform: translateX(0);
        }

        .sidebar-overlay.active {
            display: block;
        }

        .sidebar-header {
            padding-top: 80px;
            /* Account for header height */
        }

        .nav-section-title {
            margin: 0 16px 8px;
        }

        .nav-item {
            margin: 2px 8px;
        }
    }

    @media (max-width: 480px) {
        .sidebar {
            width: 260px;
        }

        .user-profile {
            gap: 10px;
        }

        .user-avatar {
            width: 40px;
            height: 40px;
            font-size: 14px;
        }

        .nav-link {
            padding: 10px 12px;
            font-size: 13px;
        }

        .nav-icon {
            font-size: 14px;
        }
    }

    /* Scrollbar Styling */
    .sidebar-nav::-webkit-scrollbar {
        width: 4px;
    }

    .sidebar-nav::-webkit-scrollbar-track {
        background: transparent;
    }

    .sidebar-nav::-webkit-scrollbar-thumb {
        background: var(--border-color);
        border-radius: 2px;
    }

    .sidebar-nav::-webkit-scrollbar-thumb:hover {
        background: var(--text-muted);
    }
</style>