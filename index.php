<?php
// index.php
require_once __DIR__ . '/config.php'; // provides $conn, db_prepare(), BASE_URL and starts session

// -- Redirect authenticated users to their respective dashboards --
// Only redirect when accessing this landing page while already logged in.
if (isset($_SESSION["loggedin"]) && $_SESSION["loggedin"] === true) {
    if (isset($_SESSION["role"])) {
        if ($_SESSION["role"] === 'admin') {
            header("Location: " . BASE_URL . "/admin/dashboard.php");
            exit;
        } elseif ($_SESSION["role"] === 'branch_admin') {
            header("Location: " . BASE_URL . "/branch_admin/dashboard.php");
            exit;
        } elseif ($_SESSION["role"] === 'staff') {
            header("Location: " . BASE_URL . "/staff/dashboard.php");
            exit;
        }
    }
}

// -- Define variables and initialize with empty values --
$username = $password = "";
$username_err = $password_err = $login_err = "";

// Check for session error message (from branch status check)
if (isset($_SESSION["login_error"])) {
    $login_err = $_SESSION["login_error"];
    unset($_SESSION["login_error"]);
}

// Helper to prepare statements (prefer db_prepare if provided)
function prepare_stmt($sql)
{
    if (function_exists('db_prepare')) {
        return db_prepare($sql);
    } else {
        global $conn;
        if (isset($conn) && $conn instanceof mysqli) {
            return $conn->prepare($sql);
        }
    }
    return false;
}

// -- Process form data when the form is submitted --
if ($_SERVER["REQUEST_METHOD"] == "POST") {

    // --- Validate username ---
    if (empty(trim($_POST["username"]))) {
        $username_err = "Please enter username.";
    } else {
        $username = trim($_POST["username"]);
    }

    // --- Validate password ---
    if (empty(trim($_POST["password"]))) {
        $password_err = "Please enter your password.";
    } else {
        $password = trim($_POST["password"]);
    }

    // --- Proceed with login if there are no validation errors ---
    if (empty($username_err) && empty($password_err)) {
        // 1) Try users table first
        $sql = "SELECT id, username, password, role FROM users WHERE username = ? LIMIT 1";
        $stmt = prepare_stmt($sql);

        if ($stmt) {
            $param_username = $username;
            $stmt->bind_param("s", $param_username);

            if ($stmt->execute()) {
                $stmt->store_result();

                if ($stmt->num_rows === 1) {
                    // bind results into distinct variables
                    $stmt->bind_result($user_id, $user_username_db, $user_hashed_password, $user_role);
                    if ($stmt->fetch()) {
                        if (password_verify($password, $user_hashed_password)) {
                            // Check if it's a branch_admin - verify branch status
                            if ($user_role === 'branch_admin') {
                                $stmt->close();
                                
                                // Check branch status
                                $branch_check_sql = "SELECT sp.status, sp.name FROM swimming_pools sp WHERE sp.email = ? LIMIT 1";
                                $branch_stmt = prepare_stmt($branch_check_sql);
                                
                                if ($branch_stmt) {
                                    $branch_stmt->bind_param("s", $param_username);
                                    if ($branch_stmt->execute()) {
                                        $branch_stmt->store_result();
                                        if ($branch_stmt->num_rows === 1) {
                                            $branch_stmt->bind_result($branch_status, $branch_name);
                                            if ($branch_stmt->fetch()) {
                                                if ($branch_status == 0) {
                                                    // Branch is disabled
                                                    $login_err = "Access Denied! The branch '" . htmlspecialchars($branch_name) . "' has been disabled by the administrator. Please contact the system administrator for assistance.";
                                                    $branch_stmt->close();
                                                } else {
                                                    $branch_stmt->close();
                                                    // Branch is active, proceed with login
                                                    session_regenerate_id(true);
                                                    $_SESSION["loggedin"] = true;
                                                    $_SESSION["id"] = $user_id;
                                                    $_SESSION["username"] = $user_username_db;
                                                    $_SESSION["role"] = $user_role;

                                                    // fetch pool_id from branch_admins table
                                                    $pool_sql = "SELECT pool_id FROM branch_admins WHERE username = ? LIMIT 1";
                                                    $pool_stmt = prepare_stmt($pool_sql);
                                                    if ($pool_stmt) {
                                                        $pool_stmt->bind_param("s", $param_username);
                                                        if ($pool_stmt->execute()) {
                                                            $pool_stmt->store_result();
                                                            if ($pool_stmt->num_rows === 1) {
                                                                $pool_stmt->bind_result($pool_id_val);
                                                                if ($pool_stmt->fetch()) {
                                                                    $_SESSION["pool_id"] = $pool_id_val;
                                                                }
                                                            }
                                                        }
                                                        $pool_stmt->close();
                                                    }
                                                    header("Location: " . BASE_URL . "/branch_admin/dashboard.php");
                                                    exit;
                                                }
                                            } else {
                                                $login_err = "Branch information not found. Please contact the administrator.";
                                                $branch_stmt->close();
                                            }
                                        } else {
                                            $login_err = "Branch not found in the system. Please contact the administrator.";
                                            $branch_stmt->close();
                                        }
                                    } else {
                                        $login_err = "System error. Please try again later.";
                                        $branch_stmt->close();
                                    }
                                } else {
                                    $login_err = "System error. Please try again later.";
                                }
                            } elseif ($user_role === 'admin') {
                                // Admin login - no branch check needed
                                $stmt->close();
                                session_regenerate_id(true);
                                $_SESSION["loggedin"] = true;
                                $_SESSION["id"] = $user_id;
                                $_SESSION["username"] = $user_username_db;
                                $_SESSION["role"] = $user_role;
                                header("Location: " . BASE_URL . "/admin/dashboard.php");
                                exit;
                            } elseif ($user_role === 'staff') {
                                $stmt->close();
                                
                                // find corresponding staff row to get staff_id and pool_id
                                $staff_sql = "SELECT s.id, s.pool_id, s.name, sp.status, sp.name as branch_name 
                                             FROM staff s 
                                             LEFT JOIN swimming_pools sp ON s.pool_id = sp.id 
                                             WHERE s.username = ? LIMIT 1";
                                $staff_stmt = prepare_stmt($staff_sql);
                                if ($staff_stmt) {
                                    $staff_stmt->bind_param("s", $param_username);
                                    if ($staff_stmt->execute()) {
                                        $staff_stmt->store_result();
                                        if ($staff_stmt->num_rows === 1) {
                                            $staff_stmt->bind_result($staff_id_db, $staff_pool_id_db, $staff_name_db, $branch_status, $branch_name);
                                            if ($staff_stmt->fetch()) {
                                                // Check if branch is active
                                                if ($branch_status == 0) {
                                                    $login_err = "Access Denied! The branch '" . htmlspecialchars($branch_name) . "' has been disabled by the administrator. Staff members cannot login until the branch is re-enabled.";
                                                    $staff_stmt->close();
                                                } else {
                                                    $_SESSION["staff_id"] = $staff_id_db;
                                                    $_SESSION["pool_id"] = $staff_pool_id_db;
                                                    $_SESSION["staff_name"] = $staff_name_db;
                                                    $_SESSION["id"] = $staff_id_db;
                                                    $_SESSION["loggedin"] = true;
                                                    $_SESSION["username"] = $user_username_db;
                                                    $_SESSION["role"] = $user_role;
                                                    
                                                    session_regenerate_id(true);
                                                    $staff_stmt->close();
                                                    header("Location: " . BASE_URL . "/staff/dashboard.php");
                                                    exit;
                                                }
                                            } else {
                                                $login_err = "Staff information not found. Please contact your administrator.";
                                            }
                                        } else {
                                            $login_err = "Staff member not found in the system. Please contact your administrator.";
                                        }
                                    } else {
                                        $login_err = "System error. Please try again later.";
                                    }
                                    $staff_stmt->close();
                                } else {
                                    $login_err = "System error. Please try again later.";
                                }
                            } else {
                                // unknown role (fallback)
                                $login_err = "Invalid user role. Please contact the administrator.";
                            }
                        } else {
                            $login_err = "Invalid username or password.";
                        }
                    } else {
                        $login_err = "Invalid username or password.";
                    }
                } else {
                    // not found in users table => fallback to staff table
                    $stmt->close();

                    $staff_sql = "SELECT s.id, s.pool_id, s.name, s.username, s.password, sp.status, sp.name as branch_name 
                                 FROM staff s 
                                 LEFT JOIN swimming_pools sp ON s.pool_id = sp.id 
                                 WHERE s.username = ? LIMIT 1";
                    $staff_stmt = prepare_stmt($staff_sql);

                    if ($staff_stmt) {
                        $param_username = $username;
                        $staff_stmt->bind_param("s", $param_username);

                        if ($staff_stmt->execute()) {
                            $staff_stmt->store_result();
                            if ($staff_stmt->num_rows === 1) {
                                $staff_stmt->bind_result($staff_id, $staff_pool_id, $staff_name, $staff_username_db, $staff_hashed_password, $branch_status, $branch_name);
                                if ($staff_stmt->fetch()) {
                                    if (!empty($staff_hashed_password) && password_verify($password, $staff_hashed_password)) {
                                        // Check if branch is active
                                        if ($branch_status == 0) {
                                            $login_err = "Access Denied! The branch '" . htmlspecialchars($branch_name) . "' has been disabled by the administrator. Staff members cannot login until the branch is re-enabled.";
                                            $staff_stmt->close();
                                        } else {
                                            // staff authenticated and branch is active
                                            session_regenerate_id(true);
                                            $_SESSION["loggedin"] = true;
                                            $_SESSION["role"] = 'staff';
                                            $_SESSION["staff_id"] = $staff_id;
                                            $_SESSION["pool_id"] = $staff_pool_id;
                                            $_SESSION["staff_name"] = $staff_name;
                                            $_SESSION["username"] = $staff_username_db;
                                            $_SESSION["id"] = $staff_id; // keep id compatible
                                            $staff_stmt->close();
                                            header("Location: " . BASE_URL . "/staff/dashboard.php");
                                            exit;
                                        }
                                    } else {
                                        $login_err = "Invalid username or password.";
                                    }
                                } else {
                                    $login_err = "Invalid username or password.";
                                }
                            } else {
                                $login_err = "Invalid username or password. User not found in the system.";
                            }
                        } else {
                            $login_err = "System error occurred. Please try again later.";
                        }
                        $staff_stmt->close();
                    } else {
                        $login_err = "System error occurred. Please try again later.";
                    }
                }
            } else {
                $login_err = "System error occurred. Please try again later.";
            }
            // close stmt if not closed yet
            if (isset($stmt) && $stmt) {
                @$stmt->close();
            }
        } else {
            $login_err = "System error occurred. Please try again later.";
        }
    }
}
?>
<!DOCTYPE html>
<html lang="en">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Login - Swimming Pool Management</title>
    <link rel="stylesheet" href="https://stackpath.bootstrapcdn.com/bootstrap/4.5.2/css/bootstrap.min.css">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@300;400;500;600;700;800&display=swap" rel="stylesheet">
    <style>
        :root {
            --primary-color: #0066cc;
            --primary-dark: #0052a3;
            --secondary-color: #00b4d8;
            --accent-color: #90e0ef;
            --success-color: #4CAF50;
            --error-color: #e74c3c;
            --gradient-1: linear-gradient(135deg, #0066cc 0%, #00b4d8 100%);
            --gradient-2: linear-gradient(135deg, #90e0ef 0%, #caf0f8 100%);
            --gradient-3: linear-gradient(45deg, #0077be, #00c9ff, #00e5ff);
            --text-dark: #2c3e50;
            --text-muted: #6c757d;
            --bg-glass: rgba(255, 255, 255, 0.1);
            --shadow-soft: 0 8px 32px rgba(0, 102, 204, 0.1);
            --shadow-medium: 0 15px 35px rgba(0, 102, 204, 0.15);
            --shadow-large: 0 25px 50px rgba(0, 102, 204, 0.2);
            --border-radius: 20px;
            --border-radius-sm: 12px;
        }

        * {
            margin: 0;
            padding: 0;
            box-sizing: border-box;
        }

        body, html {
            height: 100%;
            font-family: 'Inter', -apple-system, BlinkMacSystemFont, sans-serif;
            overflow-x: hidden;
            scroll-behavior: smooth;
        }

        /* Enhanced Background with Swimming Effects */
        .bg-container {
            position: fixed;
            top: 0;
            left: 0;
            width: 100%;
            height: 100%;
            background: var(--gradient-3);
            background-size: 400% 400%;
            animation: gradientShift 15s ease infinite;
        }

        @keyframes gradientShift {
            0% { background-position: 0% 50%; }
            50% { background-position: 100% 50%; }
            100% { background-position: 0% 50%; }
        }

        .bg-overlay {
            position: absolute;
            top: 0;
            left: 0;
            width: 100%;
            height: 100%;
            background-image: url("https://images.pexels.com/photos/1671139/pexels-photo-1671139.jpeg?auto=compress&cs=tinysrgb&w=1260&h=750&dpr=1");
            background-position: center;
            background-repeat: no-repeat;
            background-size: cover;
            opacity: 0.2;
        }

        /* Swimming Pool Effects */
        .water-surface {
            position: absolute;
            top: 0;
            left: 0;
            width: 100%;
            height: 100%;
            background: linear-gradient(45deg, 
                transparent 0%, 
                rgba(135, 206, 250, 0.1) 25%, 
                rgba(0, 191, 255, 0.1) 50%, 
                rgba(135, 206, 250, 0.1) 75%, 
                transparent 100%);
            animation: waterRipple 8s ease-in-out infinite;
            z-index: 1;
        }

        @keyframes waterRipple {
            0%, 100% { transform: translateX(-50px) skewX(-5deg); opacity: 0.3; }
            50% { transform: translateX(50px) skewX(5deg); opacity: 0.1; }
        }

        .bubbles-container {
            position: absolute;
            top: 0;
            left: 0;
            width: 100%;
            height: 100%;
            overflow: hidden;
            z-index: 1;
        }

        .bubble {
            position: absolute;
            background: rgba(255, 255, 255, 0.1);
            border-radius: 50%;
            animation: bubbleFloat 6s infinite linear;
            backdrop-filter: blur(5px);
        }

        .bubble:before {
            content: '';
            position: absolute;
            top: 10%;
            left: 10%;
            width: 80%;
            height: 80%;
            background: radial-gradient(circle at 30% 30%, rgba(255, 255, 255, 0.3), transparent);
            border-radius: 50%;
        }

        @keyframes bubbleFloat {
            0% {
                transform: translateY(100vh) rotate(0deg);
                opacity: 0;
            }
            10% {
                opacity: 1;
            }
            90% {
                opacity: 1;
            }
            100% {
                transform: translateY(-100px) rotate(360deg);
                opacity: 0;
            }
        }

        /* Swimming Animations */
        .swimmer {
            position: absolute;
            width: 60px;
            height: 30px;
            background: var(--bg-glass);
            border-radius: 50%;
            animation: swim 20s linear infinite;
            z-index: 1;
        }

        .swimmer:before {
            content: '🛟';
            position: absolute;
            top: 50%;
            left: 50%;
            transform: translate(-50%, -50%);
            font-size: 150px;
        }

        @keyframes swim {
            0% {
                left: -80px;
                top: 20%;
            }
            25% {
                left: 25%;
                top: 30%;
            }
            50% {
                left: 50%;
                top: 70%;
            }
            75% {
                left: 75%;
                top: 40%;
            }
            100% {
                left: calc(100% + 80px);
                top: 60%;
            }
        }

        /* Enhanced Login Container */
        .login-container {
            position: relative;
            z-index: 10;
            min-height: 100vh;
            display: flex;
            align-items: center;
            justify-content: center;
            padding: 20px;
        }

        .login-card {
            width: 100%;
            max-width: 450px;
            background: rgba(255, 255, 255, 0.95);
            backdrop-filter: blur(30px);
            border-radius: var(--border-radius);
            box-shadow: var(--shadow-large);
            border: 1px solid rgba(255, 255, 255, 0.3);
            padding: 3rem;
            animation: slideUp 1s ease-out;
            transition: all 0.4s ease;
            position: relative;
            overflow: hidden;
        }

        .login-card:hover {
            transform: translateY(-10px);
            box-shadow: 0 35px 70px rgba(0, 102, 204, 0.25);
        }

        .login-card::before {
            content: '';
            position: absolute;
            top: 0;
            left: -100%;
            width: 100%;
            height: 100%;
            background: linear-gradient(90deg, transparent, rgba(255, 255, 255, 0.1), transparent);
            transition: left 0.8s;
        }

        .login-card:hover::before {
            left: 100%;
        }

        @keyframes slideUp {
            from {
                opacity: 0;
                transform: translateY(80px) scale(0.9);
            }
            to {
                opacity: 1;
                transform: translateY(0) scale(1);
            }
        }

        /* Enhanced Header */
        .login-header {
            text-align: center;
            margin-bottom: 2.5rem;
            position: relative;
        }

        .login-icon {
            width: 100px;
            height: 100px;
            margin: 0 auto 1.5rem;
            background: var(--gradient-1);
            border-radius: 50%;
            display: flex;
            align-items: center;
            justify-content: center;
            box-shadow: var(--shadow-medium);
            animation: iconFloat 3s ease-in-out infinite;
            transition: all 0.4s ease;
            position: relative;
            overflow: hidden;
        }

        .login-icon::before {
            content: '';
            position: absolute;
            top: 0;
            left: 0;
            right: 0;
            bottom: 0;
            background: linear-gradient(45deg, rgba(255, 255, 255, 0.2), transparent, rgba(255, 255, 255, 0.2));
            border-radius: 50%;
            animation: shimmer 2s ease-in-out infinite;
        }

        @keyframes shimmer {
            0%, 100% { opacity: 0; }
            50% { opacity: 1; }
        }

        .login-icon:hover {
            transform: scale(1.1) rotate(10deg);
            box-shadow: var(--shadow-large);
        }

        @keyframes iconFloat {
            0%, 100% { transform: translateY(0px); }
            50% { transform: translateY(-15px); }
        }

        .login-icon i {
            font-size: 2.5rem;
            color: white;
            z-index: 2;
            position: relative;
        }

        .login-title {
            font-size: 2rem;
            font-weight: 700;
            color: var(--text-dark);
            margin-bottom: 0.5rem;
            animation: textGlow 3s ease-in-out infinite;
        }

        @keyframes textGlow {
            0%, 100% { text-shadow: 0 0 10px rgba(0, 102, 204, 0.3); }
            50% { text-shadow: 0 0 20px rgba(0, 102, 204, 0.5), 0 0 30px rgba(0, 102, 204, 0.3); }
        }

        .login-subtitle {
            color: var(--text-muted);
            font-size: 1rem;
            font-weight: 400;
            opacity: 0.8;
        }

        /* Enhanced Form Elements */
        .form-group {
            margin-bottom: 2rem;
            position: relative;
        }

        .form-label {
            font-weight: 600;
            color: var(--text-dark);
            margin-bottom: 0.8rem;
            font-size: 0.95rem;
            display: block;
            transition: all 0.3s ease;
        }

        .input-wrapper {
            position: relative;
            display: flex;
            align-items: center;
        }

        .form-control {
            height: 60px;
            border: 2px solid #e9ecef;
            border-radius: var(--border-radius-sm);
            padding: 0 1rem 0 3.5rem;
            font-size: 1rem;
            transition: all 0.4s cubic-bezier(0.4, 0, 0.2, 1);
            background: rgba(255, 255, 255, 0.9);
            width: 100%;
        }

        .form-control:focus {
            border-color: var(--primary-color);
            box-shadow: 0 0 0 4px rgba(0, 102, 204, 0.1);
            background: white;
            transform: translateY(-2px);
        }

        .form-control:hover {
            border-color: rgba(0, 102, 204, 0.5);
        }

        .form-control.is-invalid {
            border-color: var(--error-color);
            animation: shake 0.5s ease-in-out;
        }

        @keyframes shake {
            0%, 100% { transform: translateX(0); }
            25% { transform: translateX(-5px); }
            75% { transform: translateX(5px); }
        }

        .input-icon {
            position: absolute;
            left: 1.2rem;
            top: 50%;
            transform: translateY(-50%);
            color: var(--text-muted);
            font-size: 1.2rem;
            pointer-events: none;
            transition: all 0.3s ease;
            z-index: 2;
        }

        .form-control:focus + .input-icon {
            color: var(--primary-color);
            transform: translateY(-50%) scale(1.1);
        }

        /* Password Toggle */
        .password-toggle {
            position: absolute;
            right: 1rem;
            top: 50%;
            transform: translateY(-50%);
            background: none;
            border: none;
            color: var(--text-muted);
            cursor: pointer;
            font-size: 1.1rem;
            padding: 0.5rem;
            border-radius: 50%;
            transition: all 0.3s ease;
            z-index: 3;
        }

        .password-toggle:hover {
            color: var(--primary-color);
            background: rgba(0, 102, 204, 0.1);
        }

        .password-toggle:active {
            transform: translateY(-50%) scale(0.95);
        }

        /* Enhanced Button */
        .btn-login {
            width: 100%;
            height: 60px;
            background: var(--gradient-1);
            border: none;
            border-radius: var(--border-radius-sm);
            color: white;
            font-size: 1.1rem;
            font-weight: 700;
            text-transform: uppercase;
            letter-spacing: 1px;
            transition: all 0.4s cubic-bezier(0.4, 0, 0.2, 1);
            position: relative;
            overflow: hidden;
            cursor: pointer;
        }

        .btn-login:hover {
            transform: translateY(-3px);
            box-shadow: 0 15px 35px rgba(0, 102, 204, 0.4);
            background: linear-gradient(135deg, #0052a3 0%, #0099cc 100%);
        }

        .btn-login:active {
            transform: translateY(-1px);
        }

        .btn-login::before {
            content: '';
            position: absolute;
            top: 0;
            left: -100%;
            width: 100%;
            height: 100%;
            background: linear-gradient(90deg, transparent, rgba(255, 255, 255, 0.3), transparent);
            transition: left 0.6s;
        }

        .btn-login:hover::before {
            left: 100%;
        }

        .btn-login::after {
            content: '';
            position: absolute;
            inset: 2px;
            background: inherit;
            border-radius: inherit;
            opacity: 0;
            transition: opacity 0.3s;
        }

        /* Loading State */
        .btn-login.loading {
            pointer-events: none;
            opacity: 0.8;
        }

        .btn-login.loading .btn-text {
            opacity: 0;
        }

        .btn-login.loading::after {
            content: '';
            position: absolute;
            width: 24px;
            height: 24px;
            border: 3px solid transparent;
            border-top: 3px solid white;
            border-radius: 50%;
            left: 50%;
            top: 50%;
            transform: translate(-50%, -50%);
            animation: spin 0.8s linear infinite;
            opacity: 1;
        }

        @keyframes spin {
            0% { transform: translate(-50%, -50%) rotate(0deg); }
            100% { transform: translate(-50%, -50%) rotate(360deg); }
        }

        /* Enhanced Alerts */
        .alert {
            border-radius: var(--border-radius-sm);
            border: none;
            padding: 1.2rem;
            margin-bottom: 2rem;
            animation: alertSlide 0.6s ease-out;
            position: relative;
            overflow: hidden;
        }

        @keyframes alertSlide {
            0% {
                opacity: 0;
                transform: translateY(-20px);
            }
            100% {
                opacity: 1;
                transform: translateY(0);
            }
        }

        .alert-danger {
            background: linear-gradient(135deg, var(--error-color), #c0392b);
            color: white;
            box-shadow: 0 8px 25px rgba(231, 76, 60, 0.3);
        }

        .invalid-feedback {
            display: block;
            color: var(--error-color);
            font-size: 0.9rem;
            margin-top: 0.8rem;
            animation: fadeInUp 0.4s ease-out;
            font-weight: 500;
        }

        @keyframes fadeInUp {
            from {
                opacity: 0;
                transform: translateY(10px);
            }
            to {
                opacity: 1;
                transform: translateY(0);
            }
        }

        .footer-text {
            text-align: center;
            margin-top: 2.5rem;
            color: var(--text-muted);
            font-size: 0.9rem;
            opacity: 0.7;
        }

        /* Enhanced Mobile Responsiveness */
        @media (max-width: 768px) {
            .login-container {
                padding: 15px;
                align-items: flex-start;
                padding-top: 10vh;
            }

            .login-card {
                padding: 2rem 1.5rem;
                margin: 10px 0;
                max-width: 100%;
                min-height: auto;
            }

            .login-title {
                font-size: 1.6rem;
            }

            .login-icon {
                width: 80px;
                height: 80px;
            }

            .login-icon i {
                font-size: 2rem;
            }

            .form-control {
                height: 55px;
                padding: 0 1rem 0 3rem;
            }

            .btn-login {
                height: 55px;
                font-size: 1rem;
            }
        }

        @media (max-width: 480px) {
            body, html {
                overflow-y: auto;
            }

            .login-container {
                padding: 10px;
                padding-top: 5vh;
                min-height: 100vh;
            }

            .login-card {
                padding: 1.5rem 1rem;
                border-radius: 15px;
            }

            .login-title {
                font-size: 1.4rem;
            }

            .login-subtitle {
                font-size: 0.9rem;
            }

            .form-control {
                height: 50px;
                font-size: 0.95rem;
            }

            .btn-login {
                height: 50px;
                font-size: 0.95rem;
            }

            .form-group {
                margin-bottom: 1.5rem;
            }
        }

        /* Success animations */
        @keyframes success {
            0% { transform: scale(1); }
            50% { transform: scale(1.05); background: var(--success-color); }
            100% { transform: scale(1); }
        }

        .success-animation {
            animation: success 0.6s ease-in-out;
        }

        /* Accessibility improvements */
        .form-control:focus,
        .btn-login:focus,
        .password-toggle:focus {
            outline: none;
        }

        /* High contrast mode support */
        @media (prefers-contrast: high) {
            .login-card {
                background: rgba(255, 255, 255, 1);
                border: 2px solid var(--text-dark);
            }
        }

        /* Reduced motion for accessibility */
        @media (prefers-reduced-motion: reduce) {
            * {
                animation-duration: 0.01ms !important;
                animation-iteration-count: 1 !important;
                transition-duration: 0.01ms !important;
            }
        }
    </style>
</head>

<body>
    <div class="bg-container">
        <div class="bg-overlay"></div>
        <div class="water-surface"></div>
        <div class="bubbles-container" id="bubbles"></div>
        <div class="swimmer"></div>
    </div>

    <div class="login-container">
        <div class="login-card">
            <div class="login-header">
                <div class="login-icon">
                    <i class="fas fa-swimming-pool"></i>
                </div>
                <h1 class="login-title">Swimming Pool Management</h1>
                <p class="login-subtitle">Welcome back! Please sign in to your account</p>
            </div>

            <?php if (!empty($login_err)): ?>
                <div class="alert alert-danger" role="alert">
                    <i class="fas fa-exclamation-triangle me-2"></i>
                    <?php echo htmlspecialchars($login_err); ?>
                </div>
            <?php endif; ?>

            <form action="<?php echo htmlspecialchars(BASE_URL . '/index.php'); ?>" method="post" id="loginForm">
                <div class="form-group">
                    <label for="username" class="form-label">Username</label>
                    <div class="input-wrapper">
                        <input 
                            type="text" 
                            id="username"
                            name="username" 
                            class="form-control <?php echo (!empty($username_err)) ? 'is-invalid' : ''; ?>" 
                            value="<?php echo htmlspecialchars($username); ?>"
                            placeholder="Enter your username"
                            autocomplete="username"
                            required>
                        <i class="fas fa-user input-icon"></i>
                    </div>
                    <?php if (!empty($username_err)): ?>
                        <div class="invalid-feedback">
                            <i class="fas fa-times-circle me-1"></i>
                            <?php echo htmlspecialchars($username_err); ?>
                        </div>
                    <?php endif; ?>
                </div>

                <div class="form-group">
                    <label for="password" class="form-label">Password</label>
                    <div class="input-wrapper">
                        <input 
                            type="password" 
                            id="password"
                            name="password" 
                            class="form-control <?php echo (!empty($password_err)) ? 'is-invalid' : ''; ?>"
                            placeholder="Enter your password"
                            autocomplete="current-password"
                            required>
                        <i class="fas fa-lock input-icon"></i>
                        <button type="button" class="password-toggle" id="passwordToggle" aria-label="Show password">
                            <i class="fas fa-eye" id="toggleIcon"></i>
                        </button>
                    </div>
                    <?php if (!empty($password_err)): ?>
                        <div class="invalid-feedback">
                            <i class="fas fa-times-circle me-1"></i>
                            <?php echo htmlspecialchars($password_err); ?>
                        </div>
                    <?php endif; ?>
                </div>

                <button type="submit" class="btn btn-login" id="loginBtn">
                    <span class="btn-text">Sign In</span>
                </button>
            </form>

            <div class="footer-text">
                <i class="fas fa-shield-alt me-1"></i>
                Secure login for authorized personnel only
            </div>
        </div>
    </div>

    <script>
        // Create dynamic bubbles
        function createBubbles() {
            const bubblesContainer = document.getElementById('bubbles');
            const bubbleCount = window.innerWidth < 768 ? 8 : 15;

            for (let i = 0; i < bubbleCount; i++) {
                const bubble = document.createElement('div');
                bubble.classList.add('bubble');
                
                const size = Math.random() * 60 + 20;
                bubble.style.width = size + 'px';
                bubble.style.height = size + 'px';
                bubble.style.left = Math.random() * 100 + '%';
                bubble.style.animationDelay = Math.random() * 6 + 's';
                bubble.style.animationDuration = (Math.random() * 4 + 6) + 's';
                
                bubblesContainer.appendChild(bubble);
            }
        }

        // Password toggle functionality
        document.getElementById('passwordToggle').addEventListener('click', function() {
            const passwordInput = document.getElementById('password');
            const toggleIcon = document.getElementById('toggleIcon');
            
            if (passwordInput.type === 'password') {
                passwordInput.type = 'text';
                toggleIcon.classList.remove('fa-eye');
                toggleIcon.classList.add('fa-eye-slash');
                this.setAttribute('aria-label', 'Hide password');
            } else {
                passwordInput.type = 'password';
                toggleIcon.classList.remove('fa-eye-slash');
                toggleIcon.classList.add('fa-eye');
                this.setAttribute('aria-label', 'Show password');
            }
        });

        // Enhanced form handling
        document.getElementById('loginForm').addEventListener('submit', function(e) {
            const btn = document.getElementById('loginBtn');
            const btnText = btn.querySelector('.btn-text');
            
            // Prevent double submission
            if (btn.classList.contains('loading')) {
                e.preventDefault();
                return false;
            }
            
            // Add loading state
            btn.classList.add('loading');
            btnText.textContent = 'Signing In...';
        });

        // Enhanced input animations
        document.querySelectorAll('.form-control').forEach(input => {
            input.addEventListener('focus', function() {
                const wrapper = this.closest('.input-wrapper');
                wrapper.style.transform = 'scale(1.02)';
                
                const label = this.closest('.form-group').querySelector('.form-label');
                label.style.color = 'var(--primary-color)';
                label.style.transform = 'translateX(5px)';
            });
            
            input.addEventListener('blur', function() {
                const wrapper = this.closest('.input-wrapper');
                wrapper.style.transform = 'scale(1)';
                
                const label = this.closest('.form-group').querySelector('.form-label');
                label.style.color = 'var(--text-dark)';
                label.style.transform = 'translateX(0)';
            });

            // Real-time validation feedback
            input.addEventListener('input', function() {
                if (this.classList.contains('is-invalid')) {
                    if (this.value.trim() !== '') {
                        this.classList.remove('is-invalid');
                        const feedback = this.closest('.form-group').querySelector('.invalid-feedback');
                        if (feedback) {
                            feedback.style.opacity = '0';
                            setTimeout(() => feedback.style.display = 'none', 300);
                        }
                    }
                }
            });
        });

        // Enhanced keyboard navigation
        document.addEventListener('keydown', function(e) {
            if (e.key === 'Enter') {
                const activeElement = document.activeElement;
                if (activeElement && activeElement.type === 'text') {
                    const form = activeElement.closest('form');
                    if (form) {
                        const passwordInput = form.querySelector('input[type="password"]');
                        if (passwordInput && activeElement.name === 'username') {
                            e.preventDefault();
                            passwordInput.focus();
                        }
                    }
                }
            }
        });

        // Page load animations
        window.addEventListener('load', function() {
            document.body.style.opacity = '0';
            document.body.style.transition = 'opacity 0.8s ease-in-out';
            
            setTimeout(() => {
                document.body.style.opacity = '1';
                createBubbles();
            }, 200);

            // Stagger animations for form elements
            const formElements = document.querySelectorAll('.form-group, .btn-login');
            formElements.forEach((element, index) => {
                element.style.opacity = '0';
                element.style.transform = 'translateY(20px)';
                
                setTimeout(() => {
                    element.style.transition = 'all 0.6s ease';
                    element.style.opacity = '1';
                    element.style.transform = 'translateY(0)';
                }, 1000 + (index * 200));
            });
        });

        // Enhanced error handling
        const alerts = document.querySelectorAll('.alert');
        alerts.forEach(alert => {
            // Auto-dismiss after 5 seconds
            setTimeout(() => {
                if (alert.parentNode) {
                    alert.style.opacity = '0';
                    alert.style.transform = 'translateY(-20px)';
                    setTimeout(() => alert.remove(), 300);
                }
            }, 5000);
        });

        // Add ripple effect to button
        document.getElementById('loginBtn').addEventListener('click', function(e) {
            const ripple = document.createElement('span');
            const rect = this.getBoundingClientRect();
            const size = Math.max(rect.width, rect.height);
            const x = e.clientX - rect.left - size / 2;
            const y = e.clientY - rect.top - size / 2;
            
            ripple.style.width = ripple.style.height = size + 'px';
            ripple.style.left = x + 'px';
            ripple.style.top = y + 'px';
            ripple.classList.add('ripple');
            
            this.appendChild(ripple);
            
            setTimeout(() => ripple.remove(), 600);
        });

        // Add ripple styles dynamically
        const style = document.createElement('style');
        style.textContent = `
            .ripple {
                position: absolute;
                border-radius: 50%;
                background: rgba(255, 255, 255, 0.6);
                transform: scale(0);
                animation: ripple 0.6s linear;
                pointer-events: none;
            }
            
            @keyframes ripple {
                to {
                    transform: scale(4);
                    opacity: 0;
                }
            }
        `;
        document.head.appendChild(style);

        // Responsive bubble adjustment
        let resizeTimer;
        window.addEventListener('resize', function() {
            clearTimeout(resizeTimer);
            resizeTimer = setTimeout(() => {
                const bubblesContainer = document.getElementById('bubbles');
                bubblesContainer.innerHTML = '';
                createBubbles();
            }, 250);
        });

        // Add subtle parallax effect on mouse move
        document.addEventListener('mousemove', function(e) {
            if (window.innerWidth > 768) {
                const mouseX = e.clientX / window.innerWidth;
                const mouseY = e.clientY / window.innerHeight;
                
                const card = document.querySelector('.login-card');
                const translateX = (mouseX - 0.5) * 20;
                const translateY = (mouseY - 0.5) * 20;
                
                card.style.transform = `translate(${translateX}px, ${translateY}px)`;
            }
        });

        // Reset card position when mouse leaves
        document.addEventListener('mouseleave', function() {
            const card = document.querySelector('.login-card');
            card.style.transform = 'translate(0px, 0px)';
        });

        // Add success animation on successful form submission
        if (window.location.search.includes('success')) {
            const card = document.querySelector('.login-card');
            card.classList.add('success-animation');
        }

        // Accessibility: Skip link for keyboard users
        const skipLink = document.createElement('a');
        skipLink.href = '#loginForm';
        skipLink.textContent = 'Skip to login form';
        skipLink.className = 'sr-only sr-only-focusable';
        skipLink.style.cssText = `
            position: absolute;
            left: -10000px;
            top: auto;
            width: 1px;
            height: 1px;
            overflow: hidden;
        `;
        skipLink.addEventListener('focus', function() {
            this.style.cssText = `
                position: absolute;
                left: 6px;
                top: 7px;
                z-index: 999999;
                background: #000;
                color: #fff;
                padding: 8px 16px;
                text-decoration: none;
                border-radius: 4px;
            `;
        });
        skipLink.addEventListener('blur', function() {
            this.style.cssText = `
                position: absolute;
                left: -10000px;
                top: auto;
                width: 1px;
                height: 1px;
                overflow: hidden;
            `;
        });
        document.body.insertBefore(skipLink, document.body.firstChild);
    </script>
</body>

</html>