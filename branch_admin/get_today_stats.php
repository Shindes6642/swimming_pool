<?php
// get_today_stats.php - returns JSON statistics for the current pool
if (session_status() === PHP_SESSION_NONE) session_start();
if (!ob_get_level()) ob_start();

// Attempt to include DB connection from common locations
if (file_exists(__DIR__ . '/includes/db.php')) {
    include_once __DIR__ . '/includes/db.php';
} elseif (file_exists(__DIR__ . '/../includes/db.php')) {
    include_once __DIR__ . '/../includes/db.php';
} elseif (file_exists(__DIR__ . '/config.php')) {
    include_once __DIR__ . '/config.php';
}

// Helper to send JSON and exit
function sendJsonResponse($data = [])
{
    while (ob_get_level() > 0) @ob_end_clean();
    header('Content-Type: application/json; charset=utf-8');
    echo json_encode($data);
    if (isset($GLOBALS['conn']) && $GLOBALS['conn'] instanceof mysqli) @$GLOBALS['conn']->close();
    exit;
}

// Ensure we have a mysqli connection or DB constants
if (!isset($conn) || !($conn instanceof mysqli)) {
    if (defined('DB_SERVER') && defined('DB_USERNAME') && defined('DB_PASSWORD') && defined('DB_NAME')) {
        $conn = new mysqli(DB_SERVER, DB_USERNAME, DB_PASSWORD, DB_NAME);
        if ($conn->connect_errno) {
            sendJsonResponse(['success' => false, 'message' => 'Database connection failed', 'error' => $conn->connect_error]);
        }
        $conn->set_charset('utf8mb4');
    } else {
        sendJsonResponse(['success' => false, 'message' => 'Database configuration not found']);
    }
}

// Ensure pool is selected in session
if (!isset($_SESSION['pool_id'])) {
    sendJsonResponse(['success' => false, 'message' => 'Pool not selected in session']);
}
$pool_id = (int) $_SESSION['pool_id'];
$today = date('Y-m-d');

try {
    // 1) Today's member attendance count using in_time
    $today_count = 0;
    $sql = "SELECT COUNT(*) AS today_count FROM attendance WHERE pool_id = ? AND DATE(in_time) = ?";
    $stmt = $conn->prepare($sql);
    if ($stmt) {
        $stmt->bind_param('is', $pool_id, $today);
        $stmt->execute();
        $res = $stmt->get_result();
        $row = $res->fetch_assoc();
        $today_count = (int)($row['today_count'] ?? 0);
        $stmt->close();
    }

    // 2) Total members
    $member_count = 0;
    $sql = "SELECT COUNT(*) AS member_count FROM members WHERE pool_id = ?";
    $stmt = $conn->prepare($sql);
    if ($stmt) {
        $stmt->bind_param('i', $pool_id);
        $stmt->execute();
        $res = $stmt->get_result();
        $row = $res->fetch_assoc();
        $member_count = (int)($row['member_count'] ?? 0);
        $stmt->close();
    }

    // 3) Active members
    $active_count = 0;
    $sql = "SELECT COUNT(*) AS active_count FROM members WHERE pool_id = ? AND LOWER(status) = 'active'";
    $stmt = $conn->prepare($sql);
    if ($stmt) {
        $stmt->bind_param('i', $pool_id);
        $stmt->execute();
        $res = $stmt->get_result();
        $row = $res->fetch_assoc();
        $active_count = (int)($row['active_count'] ?? 0);
        $stmt->close();
    }

    // 4) Staff present today
    $staff_today = 0;
    $sql = "SELECT COUNT(*) AS staff_today FROM staff_attendance WHERE pool_id = ? AND DATE(in_time) = ?";
    $stmt = $conn->prepare($sql);
    if ($stmt) {
        $stmt->bind_param('is', $pool_id, $today);
        $stmt->execute();
        $res = $stmt->get_result();
        $row = $res->fetch_assoc();
        $staff_today = (int)($row['staff_today'] ?? 0);
        $stmt->close();
    }

    // 5) Optionally, last 5 attendance entries (members)
    $recent = [];
    $sql = "SELECT a.id, a.member_id, a.name, a.in_time, m.photo
            FROM attendance a
            LEFT JOIN members m ON m.member_id = a.member_id
            WHERE a.pool_id = ?
            ORDER BY a.in_time DESC
            LIMIT 5";
    $stmt = $conn->prepare($sql);
    if ($stmt) {
        $stmt->bind_param('i', $pool_id);
        $stmt->execute();
        $res = $stmt->get_result();
        while ($row = $res->fetch_assoc()) {
            $recent[] = $row;
        }
        $stmt->close();
    }

    $response = [
        'success' => true,
        'date' => $today,
        'timestamp' => date('Y-m-d H:i:s'),
        'today_attendance_count' => $today_count,
        'member_count' => $member_count,
        'active_member_count' => $active_count,
        'staff_present_today' => $staff_today,
        'recent_attendances' => $recent
    ];

    sendJsonResponse($response);
} catch (Exception $e) {
    sendJsonResponse(['success' => false, 'message' => 'Failed to gather stats', 'error' => $e->getMessage()]);
}
