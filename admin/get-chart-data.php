<?php
// Include essential files and start session
require_once '../config.php';
header('Content-Type: application/json');

// --- Security Check & Initialization ---
if (!isset($_SESSION["loggedin"]) || $_SESSION["loggedin"] !== true || $_SESSION["role"] !== 'admin') {
    echo json_encode(['error' => 'Authentication Failed.']);
    exit;
}
$response = [];
$conn = new mysqli(DB_SERVER, DB_USERNAME, DB_PASSWORD, DB_NAME);

// Determine which chart data is being requested
$chart_type = isset($_GET['chart']) ? $_GET['chart'] : '';

switch ($chart_type) {

    case 'members_per_branch':
        // Corrected SQL: LEFT JOIN ensures all pools are listed, even with 0 members.
        $sql = "SELECT p.name as branch_name, COUNT(m.id) as member_count
                FROM swimming_pools p
                LEFT JOIN members m ON p.id = m.pool_id
                GROUP BY p.name ORDER BY member_count DESC";

        $result = $conn->query($sql);
        $labels = [];
        $data = [];
        while ($row = $result->fetch_assoc()) {
            $labels[] = $row['branch_name'];
            $data[] = $row['member_count'];
        }
        $response = ['labels' => $labels, 'data' => $data];
        break;

    case 'earnings_per_branch':
        // Corrected SQL: LEFT JOIN ensures all pools are listed, even with 0 earnings.
        $sql = "
            SELECT p.name as branch_name, COALESCE(SUM(t.total_paid), 0) as branch_total
            FROM swimming_pools p
            LEFT JOIN (
                SELECT pool_id, paid_fee as total_paid FROM members
                UNION ALL
                SELECT pool_id, paid_fee as total_paid FROM renewals
            ) as t ON p.id = t.pool_id
            GROUP BY p.name ORDER BY branch_total DESC
        ";

        $result = $conn->query($sql);
        $labels = [];
        $data = [];
        while ($row = $result->fetch_assoc()) {
            $labels[] = $row['branch_name'];
            $data[] = $row['branch_total'];
        }
        $response = ['labels' => $labels, 'data' => $data];
        break;

    default:
        $response = ['error' => 'Invalid chart type requested.'];
        break;
}

$conn->close();
echo json_encode($response);
