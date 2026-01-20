<?php
// Include essential files and start session
require_once '../config.php';
header('Content-Type: application/json');

// --- Security Check & Initialization ---
if (!isset($_SESSION["loggedin"]) || $_SESSION["loggedin"] !== true || !isset($_SESSION["pool_id"])) {
    echo json_encode(['error' => 'Authentication Failed.']);
    exit;
}
$pool_id = $_SESSION["pool_id"];
$response = [];
$conn = new mysqli(DB_SERVER, DB_USERNAME, DB_PASSWORD, DB_NAME);

// Determine which chart data is being requested
$chart_type = isset($_GET['chart']) ? $_GET['chart'] : '';

switch ($chart_type) {

    case 'monthly_earnings':
        // --- MODIFIED QUERY for Monthly Earnings ---
        // This query now finds all months where there is data, rather than just the last 6.
        $sql = "
            SELECT SUM(total) as monthly_total, month_year
            FROM (
                SELECT paid_fee as total, DATE_FORMAT(created_at, '%b %Y') as month_year FROM members WHERE pool_id = ?
                UNION ALL
                SELECT paid_fee as total, DATE_FORMAT(date, '%b %Y') as month_year FROM renewals WHERE pool_id = ?
            ) as transactions
            GROUP BY month_year
            ORDER BY STR_TO_DATE(CONCAT('01-', month_year), '%d-%b %Y') DESC
            LIMIT 6
        ";
        
        $earnings_data = [];
        if ($stmt = $conn->prepare($sql)) {
            $stmt->bind_param("ii", $pool_id, $pool_id);
            $stmt->execute();
            $result = $stmt->get_result();
            while($row = $result->fetch_assoc()) {
                // Store data in a way that can be easily reversed for chronological order
                $earnings_data[$row['month_year']] = $row['monthly_total'];
            }
        }
        
        // Reverse the data to show chronologically on the chart
        $earnings_data = array_reverse($earnings_data, true);

        $response = [
            'labels' => array_keys($earnings_data),
            'data' => array_values($earnings_data)
        ];
        break;

    case 'plan_popularity':
        // --- Data for Plan Popularity Chart ---
        $plan_data = [];
        $sql = "SELECT plan, COUNT(id) as count FROM members WHERE pool_id = ? GROUP BY plan";
        if ($stmt = $conn->prepare($sql)) {
            $stmt->bind_param("i", $pool_id);
            $stmt->execute();
            $result = $stmt->get_result();
            while($row = $result->fetch_assoc()){
                $plan_data[$row['plan']] = $row['count'];
            }
        }

        $response = [
            'labels' => array_keys($plan_data),
            'data' => array_values($plan_data)
        ];
        break;
    
    default:
        $response = ['error' => 'Invalid chart type requested.'];
        break;
}

$conn->close();
echo json_encode($response);