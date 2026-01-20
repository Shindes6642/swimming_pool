<?php
require_once 'config.php'; // Your database connection

// --- NEW PASSWORDS ---
$admin_password = 'admin123';
$branch_admin_password = 'branch123';

// Hash the new passwords using the modern, secure BCRYPT algorithm
$hashed_admin_password = password_hash($admin_password, PASSWORD_DEFAULT);
$hashed_branch_password = password_hash($branch_admin_password, PASSWORD_DEFAULT);

// Update the admin user
$sql_admin = "UPDATE users SET password = ? WHERE username = 'admin@swim.com'";
$stmt_admin = $conn->prepare($sql_admin);
$stmt_admin->bind_param("s", $hashed_admin_password);
if ($stmt_admin->execute()) {
    echo "Admin password updated successfully to: <strong>" . htmlspecialchars($admin_password) . "</strong><br>";
} else {
    echo "Error updating admin password: " . $conn->error . "<br>";
}
$stmt_admin->close();

// Update the branch_admin user
$sql_branch = "UPDATE users SET password = ? WHERE username = 'akola@admin.com'";
$stmt_branch = $conn->prepare($sql_branch);
$stmt_branch->bind_param("s", $hashed_branch_password);
if ($stmt_branch->execute()) {
    echo "Branch admin password updated successfully to: <strong>" . htmlspecialchars($branch_admin_password) . "</strong><br>";
} else {
    echo "Error updating branch admin password: " . $conn->error . "<br>";
}
$stmt_branch->close();

$conn->close();
?>