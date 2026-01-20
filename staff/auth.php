<?php
// staff/auth.php
// FIXED VERSION: Enhanced staff auth check with robust role detection and safe redirects
// This version properly detects staff users and sets missing session variables

// Start output buffering to avoid "headers already sent" problems.
if (ob_get_level() === 0) {
    ob_start();
}

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

// Ensure BASE_URL is available
if (!defined('BASE_URL')) {
    $cfg = __DIR__ . '/../config.php';
    if (file_exists($cfg)) {
        require_once $cfg;
    } else {
        // fallback if config missing
        define('BASE_URL', '/swimming-pool');
    }
}

/**
 * Build an absolute URL for redirects to avoid relative path problems.
 */
function absolute_url($path = '/')
{
    // Scheme
    $https = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off');
    $scheme = $https ? 'https' : 'http';

    // Host (falls back to localhost)
    $host = $_SERVER['HTTP_HOST'] ?? 'localhost';

    // Ensure BASE_URL is used as prefix
    $base = rtrim(BASE_URL, '/');

    // Normalize path
    $path = '/' . ltrim($path, '/');

    return $scheme . '://' . $host . $base . $path;
}

/*
  FIXED: Enhanced authentication logic with proper staff role detection
  Now properly detects staff users and ensures $_SESSION['role'] is set correctly
*/
$loggedIn = false;
$userRole = null;

// 1. Check explicit role session variables
if (!empty($_SESSION['role'])) {
    $userRole = strtolower(trim($_SESSION['role']));
    if (in_array($userRole, ['staff', 'admin', 'branch_admin', 'branch-admin'])) {
        $loggedIn = true;
    }
}

// 2. Check user_type as alternative role indicator
if (!$loggedIn && !empty($_SESSION['user_type'])) {
    $userRole = strtolower(trim($_SESSION['user_type']));
    if (in_array($userRole, ['staff', 'admin', 'branch_admin', 'branch-admin'])) {
        $loggedIn = true;
        // FIXED: Ensure role is also set in the standard location
        $_SESSION['role'] = $userRole;
    }
}

// 3. FIXED: Detect staff users by staff-specific session variables
if (!$loggedIn && (!empty($_SESSION['staff_name']) || !empty($_SESSION['staff_id']))) {
    $userRole = 'staff';
    $loggedIn = true;
    // FIXED: Ensure role is properly set for staff users
    $_SESSION['role'] = 'staff';
}

// 4. Check admin-specific session variables
if (!$loggedIn && (!empty($_SESSION['admin_name']) || !empty($_SESSION['admin_id']))) {
    $userRole = 'admin';
    $loggedIn = true;
    // FIXED: Ensure role is properly set for admin users
    $_SESSION['role'] = 'admin';
}

// 5. FIXED: Check username and try to determine role from database
if (!$loggedIn && !empty($_SESSION['username'])) {
    // Try to determine role from database if not already set
    if (!$userRole) {
        // Include database connection
        $db_config = __DIR__ . '/../includes/db.php';
        if (file_exists($db_config)) {
            require_once $db_config;

            if (isset($conn) && $conn instanceof mysqli) {
                $username = $_SESSION['username'];

                // Check users table first
                $stmt = $conn->prepare("SELECT role FROM users WHERE username = ? LIMIT 1");
                if ($stmt) {
                    $stmt->bind_param("s", $username);
                    $stmt->execute();
                    $result = $stmt->get_result();
                    if ($row = $result->fetch_assoc()) {
                        $userRole = strtolower($row['role']);
                        $_SESSION['role'] = $userRole;
                        $loggedIn = true;
                    }
                    $stmt->close();
                }

                // If not found in users, check staff table
                if (!$loggedIn) {
                    $stmt = $conn->prepare("SELECT id, name, pool_id FROM staff WHERE username = ? LIMIT 1");
                    if ($stmt) {
                        $stmt->bind_param("s", $username);
                        $stmt->execute();
                        $result = $stmt->get_result();
                        if ($row = $result->fetch_assoc()) {
                            $userRole = 'staff';
                            $_SESSION['role'] = 'staff';
                            $_SESSION['staff_id'] = $row['id'];
                            $_SESSION['staff_name'] = $row['name'];
                            if ($row['pool_id']) {
                                $_SESSION['pool_id'] = $row['pool_id'];
                            }
                            $loggedIn = true;
                        }
                        $stmt->close();
                    }
                }
            }
        }
    } else {
        $loggedIn = true;
    }
}

// FIXED: Additional validation - ensure role is properly normalized
if ($loggedIn && $userRole) {
    if ($userRole === 'branch-admin') {
        $userRole = 'branch_admin';
        $_SESSION['role'] = 'branch_admin';
    }

    // Validate that the role is acceptable
    if (!in_array($userRole, ['staff', 'admin', 'branch_admin'])) {
        $loggedIn = false;
    }
}

// Debug logging (remove in production)
if (function_exists('error_log')) {
    error_log("AUTH DEBUG - LoggedIn: " . ($loggedIn ? 'yes' : 'no') . ", Role: " . ($userRole ?: 'none') . ", Session: " . json_encode([
        'role' => $_SESSION['role'] ?? null,
        'user_type' => $_SESSION['user_type'] ?? null,
        'staff_id' => $_SESSION['staff_id'] ?? null,
        'staff_name' => $_SESSION['staff_name'] ?? null,
        'username' => $_SESSION['username'] ?? null
    ]));
}

// If not logged in, redirect to main index (single-login entrypoint).
if (!$loggedIn) {
    // Save requested URL to return after login (optional)
    if (!empty($_SERVER['REQUEST_URI'])) {
        $_SESSION['return_to'] = $_SERVER['REQUEST_URI'];
    }

    $target = absolute_url('/index.php');

    // If headers not yet sent, do a normal PHP header redirect.
    if (!headers_sent()) {
        header('Location: ' . $target, true, 302);
        // make sure nothing else runs
        exit;
    }

    // If headers already sent, use JS + meta refresh fallback:
    $html = '<!doctype html><html><head><meta charset="utf-8">';
    $html .= '<meta http-equiv="refresh" content="0;url=' . htmlspecialchars($target, ENT_QUOTES, 'UTF-8') . '">';
    $html .= '<script>window.location.href = ' . json_encode($target) . ';</script>';
    $html .= '<title>Redirecting...</title>';
    $html .= '</head><body>';
    $html .= 'Redirecting to <a href="' . htmlspecialchars($target, ENT_QUOTES, 'UTF-8') . '">login</a>.';
    $html .= '</body></html>';

    echo $html;
    // ensure immediate stop
    exit;
}

// FIXED: Ensure consistent session state for authenticated users
// This helps avoid issues where staff users don't have proper role set
if ($loggedIn && empty($_SESSION['role']) && $userRole) {
    $_SESSION['role'] = $userRole;
}

// If authenticated, continue. (Don't close output buffer here – other files may use it.)