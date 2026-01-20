<?php
session_start();
header('Content-Type: application/json');

// Security checks
if (!isset($_SESSION['user_id']) || $_SESSION['role'] !== 'branch_admin') {
    echo json_encode(['status' => 'error', 'message' => 'Unauthorized']);
    exit();
}

if (!isset($_POST['member_id']) || !isset($_POST['access_status'])) {
    echo json_encode(['status' => 'error', 'message' => 'Invalid data']);
    exit();
}

// Ensure your database connection script is included
include '../includes/db.php';

$member_id = (int)$_POST['member_id'];
$access_status = (int)$_POST['access_status']; // 1 for enabled, 0 for disabled
$pool_id = $_SESSION['pool_id'];

// Ensure the access status is either 0 or 1
if ($access_status !== 0 && $access_status !== 1) {
    echo json_encode(['status' => 'error', 'message' => 'Invalid access status value.']);
    exit();
}

// **MODIFIED LOGIC STARTS HERE**

// Determine the new status based on the access toggle.
// If access is disabled (0), status becomes 'inactive'.
// If access is enabled (1), status becomes 'active'.
$new_status = $access_status === 1 ? 'active' : 'inactive';

// Prepare and execute the update query to modify both columns
// We also check pool_id to make sure a branch admin can't modify a member from another branch
$stmt = $conn->prepare("UPDATE members SET access_enabled = ?, status = ? WHERE id = ? AND pool_id = ?");
// The types for bind_param are: i for integer, s for string
$stmt->bind_param("isii", $access_status, $new_status, $member_id, $pool_id);

// **MODIFIED LOGIC ENDS HERE**

if ($stmt->execute()) {
    // Check if any row was actually affected to confirm the update
    if ($stmt->affected_rows > 0) {
        echo json_encode(['status' => 'success', 'message' => 'Access and status updated successfully.']);
    } else {
        // This can happen if the member is not in the branch or if the data was already the same
        echo json_encode(['status' => 'error', 'message' => 'Member not found in this branch or no change was made.']);
    }
} else {
    echo json_encode(['status' => 'error', 'message' => 'Database update failed.']);
}

$stmt->close();
$conn->close();
