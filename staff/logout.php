<?php
// logout.php
require_once __DIR__ . '/config.php'; // ensures BASE_URL and session started

// Destroy all session data safely
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

// Unset all session variables
$_SESSION = [];

// Destroy the session cookie (if exists)
if (ini_get("session.use_cookies")) {
    $params = session_get_cookie_params();
    setcookie(session_name(), '', time() - 42000,
        $params["path"], $params["domain"],
        $params["secure"], $params["httponly"]
    );
}

// Finally destroy the session
session_destroy();

// Redirect to landing page
header("Location: " . rtrim(BASE_URL, '/') . "/index.php?message=Logged+out");
exit;
