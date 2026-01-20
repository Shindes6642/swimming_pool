<?php
include("../includes/db.php");
session_start();

header('Content-Type: application/json');

if (!isset($_SESSION['username']) || $_SESSION['role'] != 'branch_admin') {
    echo json_encode(['success' => false, 'message' => 'Unauthorized access']);
    exit();
}

if (!isset($_POST['member_id']) || empty($_POST['member_id'])) {
    echo json_encode(['success' => false, 'message' => 'Member ID is required']);
    exit();
}

$member_id = mysqli_real_escape_string($conn, $_POST['member_id']);

$get_pool_id = mysqli_fetch_assoc(mysqli_query($conn, "SELECT pool_id FROM branch_admins WHERE username = '{$_SESSION['username']}'"));
$pool_id = $get_pool_id['pool_id'];

$query = "SELECT remaining_fee, name, contact, plan FROM members WHERE member_id='$member_id' AND pool_id=$pool_id";
$result = mysqli_query($conn, $query);

if ($result && mysqli_num_rows($result) > 0) {
    $member = mysqli_fetch_assoc($result);
    echo json_encode([
        'success' => true,
        'remaining_fee' => $member['remaining_fee'],
        'name' => $member['name'],
        'contact' => $member['contact'],
        'plan' => $member['plan']
    ]);
} else {
    echo json_encode(['success' => false, 'message' => 'Member not found']);
}

mysqli_close($conn);
?>