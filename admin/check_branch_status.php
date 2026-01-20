<?php
/**
 * Middleware to check branch status for branch_admin and staff roles
 * Include this file at the top of protected pages in branch_admin and staff directories
 * 
 * Usage: include '../check_branch_status.php';
 */

// Only check if user is logged in
if (!isset($_SESSION["loggedin"]) || $_SESSION["loggedin"] !== true) {
    // Not logged in, skip check (will be handled by auth check)
    return;
}

// Only check for branch_admin and staff roles
if (!isset($_SESSION["role"]) || !in_array($_SESSION["role"], ['branch_admin', 'staff'])) {
    // Not a branch role, skip check
    return;
}

// Get pool_id from session
$pool_id_to_check = isset($_SESSION["pool_id"]) ? (int)$_SESSION["pool_id"] : 0;

if ($pool_id_to_check > 0) {
    // Check branch status
    $status_check_sql = "SELECT status, name FROM swimming_pools WHERE id = ? LIMIT 1";
    
    if ($status_stmt = $conn->prepare($status_check_sql)) {
        $status_stmt->bind_param("i", $pool_id_to_check);
        
        if ($status_stmt->execute()) {
            $status_stmt->store_result();
            
            if ($status_stmt->num_rows === 1) {
                $status_stmt->bind_result($branch_status, $branch_name);
                $status_stmt->fetch();
                
                // If branch is disabled, logout user immediately
                if ($branch_status == 0) {
                    $status_stmt->close();
                    
                    // Store error message
                    $_SESSION["branch_disabled_message"] = "Your branch '" . htmlspecialchars($branch_name) . "' has been disabled by the administrator. Please contact support for assistance.";
                    
                    // Destroy session
                    session_unset();
                    session_destroy();
                    
                    // Start new session for error message
                    session_start();
                    $_SESSION["login_error"] = "Access Denied! Your branch has been disabled by the administrator. Please contact support for assistance.";
                    
                    // Redirect to login page
                    header("Location: " . BASE_URL . "/index.php");
                    exit;
                }
            }
        }
        $status_stmt->close();
    }
}
?>