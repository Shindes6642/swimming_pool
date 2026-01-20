<?php
// staff/header.php
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

if (!defined('BASE_URL')) {
    $cfg = __DIR__ . '/../config.php';
    if (file_exists($cfg)) {
        require_once $cfg;
    } else {
        define('BASE_URL', '/swimming-pool');
    }
}

if (!function_exists('asset_url')) {
    function asset_url($path = '')
    {
        return rtrim(BASE_URL, '/') . '/' . ltrim($path, '/');
    }
}

$page_title = $page_title ?? 'Dashboard';
$pool_name  = $pool_name  ?? 'Swimming Pool Management';
$staff_name = htmlspecialchars($_SESSION['staff_name'] ?? $_SESSION['username'] ?? 'Staff', ENT_QUOTES, 'UTF-8');
?>
<!doctype html>
<html lang="en">

<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title><?php echo htmlspecialchars($page_title); ?> | <?php echo htmlspecialchars($pool_name); ?></title>

    <!-- Fonts & Icons -->
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@300;400;500;600;700&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">

    <!-- Core CSS -->
    <link rel="stylesheet" href="<?php echo asset_url('dist/css/adminlte.min.css'); ?>">
    <link rel="stylesheet" href="<?php echo asset_url('plugins/datatables-bs4/css/dataTables.bootstrap4.min.css'); ?>">

    <style>
        :root {
            --primary-color: #2563eb;
            --primary-dark: #1d4ed8;
            --secondary-color: #64748b;
            --accent-color: #0ea5e9;
            --success-color: #10b981;
            --warning-color: #f59e0b;
            --danger-color: #ef4444;
            --light-bg: #f8fafc;
            --card-bg: #ffffff;
            --border-color: #e2e8f0;
            --text-primary: #1e293b;
            --text-secondary: #64748b;
            --text-muted: #94a3b8;
            --shadow-sm: 0 1px 2px 0 rgb(0 0 0 / 0.05);
            --shadow-md: 0 4px 6px -1px rgb(0 0 0 / 0.1), 0 2px 4px -2px rgb(0 0 0 / 0.1);
            --shadow-lg: 0 10px 15px -3px rgb(0 0 0 / 0.1), 0 4px 6px -4px rgb(0 0 0 / 0.1);
            --border-radius: 8px;
            --border-radius-lg: 12px;
        }

        * {
            box-sizing: border-box;
        }

        html,
        body {
            height: 100%;
            margin: 0;
            padding: 0;
        }

        body {
            font-family: 'Inter', -apple-system, BlinkMacSystemFont, 'Segoe UI', Roboto, sans-serif;
            background: var(--light-bg);
            color: var(--text-primary);
            line-height: 1.6;
            font-size: 14px;
        }

        /* Page Layout */
        .staff-wrapper {
            display: flex;
            flex-direction: column;
            min-height: 100vh;
            background: var(--light-bg);
        }

        /* Header Styles */
        header {
            background: linear-gradient(135deg, var(--primary-color) 0%, var(--primary-dark) 100%);
            color: white;
            padding: 0;
            flex-shrink: 0;
            box-shadow: var(--shadow-md);
            position: relative;
            z-index: 1000;
        }

        header::before {
            content: '';
            position: absolute;
            top: 0;
            left: 0;
            right: 0;
            bottom: 0;
            background: linear-gradient(135deg, rgba(37, 99, 235, 0.1) 0%, rgba(29, 78, 216, 0.1) 100%);
            pointer-events: none;
        }

        header .inner {
            display: flex;
            align-items: center;
            justify-content: space-between;
            max-width: 1400px;
            margin: 0 auto;
            padding: 16px 24px;
            position: relative;
            z-index: 1;
        }

        .header-brand {
            display: flex;
            align-items: center;
            gap: 16px;
        }

        #staff-menu-toggle {
            background: rgba(255, 255, 255, 0.1);
            border: 1px solid rgba(255, 255, 255, 0.2);
            color: white;
            font-size: 18px;
            cursor: pointer;
            padding: 10px;
            border-radius: var(--border-radius);
            transition: all 0.2s ease;
            display: none;
        }

        #staff-menu-toggle:hover {
            background: rgba(255, 255, 255, 0.2);
            transform: translateY(-1px);
        }

        .brand-title {
            font-weight: 600;
            font-size: 20px;
            letter-spacing: -0.5px;
        }

        .brand-subtitle {
            font-size: 12px;
            opacity: 0.8;
            font-weight: 400;
        }

        .header-user {
            display: flex;
            align-items: center;
            gap: 16px;
        }

        .user-info {
            display: flex;
            align-items: center;
            gap: 12px;
            padding: 8px 16px;
            background: rgba(255, 255, 255, 0.1);
            border-radius: var(--border-radius);
            backdrop-filter: blur(10px);
        }

        .user-avatar {
            width: 36px;
            height: 36px;
            background: rgba(255, 255, 255, 0.2);
            border-radius: 50%;
            display: flex;
            align-items: center;
            justify-content: center;
            font-weight: 600;
            font-size: 14px;
        }

        .user-details {
            display: flex;
            flex-direction: column;
        }

        .user-name {
            font-weight: 600;
            font-size: 14px;
            line-height: 1;
        }

        .user-role {
            font-size: 11px;
            opacity: 0.8;
            margin-top: 2px;
        }

        .logout-btn {
            color: white;
            text-decoration: none;
            padding: 10px 16px;
            border-radius: var(--border-radius);
            background: rgba(255, 255, 255, 0.1);
            border: 1px solid rgba(255, 255, 255, 0.2);
            font-weight: 500;
            font-size: 13px;
            transition: all 0.2s ease;
            display: flex;
            align-items: center;
            gap: 8px;
        }

        .logout-btn:hover {
            background: rgba(255, 255, 255, 0.2);
            color: white;
            text-decoration: none;
            transform: translateY(-1px);
        }

        /* Body Layout */
        .staff-body {
            flex: 1;
            display: flex;
            min-height: 0;
            min-width: 0;
            position: relative;
        }

        /* Mobile Responsive */
        @media (max-width: 768px) {
            header .inner {
                padding: 12px 16px;
            }

            #staff-menu-toggle {
                display: block;
            }

            .brand-title {
                font-size: 18px;
            }

            .brand-subtitle {
                display: none;
            }

            .user-info {
                padding: 6px 12px;
            }

            .user-details {
                display: none;
            }

            .user-avatar {
                width: 32px;
                height: 32px;
                font-size: 12px;
            }

            .logout-btn {
                padding: 8px 12px;
                font-size: 12px;
            }

            .logout-btn span {
                display: none;
            }
        }

        @media (max-width: 480px) {
            .header-user {
                gap: 8px;
            }

            .user-info {
                display: none;
            }
        }

        /* Loading Animation */
        .loading {
            display: inline-block;
            width: 20px;
            height: 20px;
            border: 3px solid rgba(255, 255, 255, 0.3);
            border-radius: 50%;
            border-top-color: white;
            animation: spin 1s ease-in-out infinite;
        }

        @keyframes spin {
            to {
                transform: rotate(360deg);
            }
        }

        /* Utility Classes */
        .text-center {
            text-align: center;
        }

        .text-right {
            text-align: right;
        }

        .font-medium {
            font-weight: 500;
        }

        .font-semibold {
            font-weight: 600;
        }

        .font-bold {
            font-weight: 700;
        }

        .opacity-75 {
            opacity: 0.75;
        }

        .opacity-50 {
            opacity: 0.5;
        }

        /* Focus styles for accessibility */
        button:focus,
        a:focus {
            outline: 2px solid rgba(255, 255, 255, 0.5);
            outline-offset: 2px;
        }
    </style>
</head>

<body>
    <div class="staff-wrapper">
        <!-- Top Header -->
        <header>
            <div class="inner">
                <div class="header-brand">
                    <button id="staff-menu-toggle" aria-label="Toggle navigation menu">
                        <i class="fas fa-bars"></i>
                    </button>
                    <div>
                        <div class="brand-title"><?php echo htmlspecialchars($pool_name); ?></div>
                        <div class="brand-subtitle">Staff Management Portal</div>
                    </div>
                </div>

                <div class="header-user">
                    <div class="user-info">
                        <div class="user-avatar">
                            <?php echo strtoupper(substr($staff_name, 0, 2)); ?>
                        </div>
                        <div class="user-details">
                            <div class="user-name"><?php echo $staff_name; ?></div>
                            <div class="user-role">Staff Member</div>
                        </div>
                    </div>
                    <a href="<?php echo rtrim(BASE_URL, '/'); ?>/logout.php" class="logout-btn">
                        <i class="fas fa-sign-out-alt"></i>
                        <span>Logout</span>
                    </a>
                </div>
            </div>
        </header>

        <!-- Sidebar + Main container -->
        <div class="staff-body">