<?php
// 1. Start output buffering immediately to catch any stray output
ob_start();

// 2. Bootstrap session and security - Fixed path issue
session_start();

// 3. Database connection - Direct connection instead of requiring header
require_once __DIR__ . '/../includes/db.php';
require_once __DIR__ . '/../tcpdf/tcpdf.php';

// 4. Security Check - Ensure user is logged in as branch_admin
if (!isset($_SESSION["loggedin"]) || $_SESSION["loggedin"] !== true || $_SESSION["role"] !== "branch_admin") {
    die("Access Denied. Please login as branch admin.");
}

// 5. Only accept POST requests
if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    die("Invalid request method. Please access reports from the Reports Center.");
}

// 6. Ensure a report type was submitted
if (empty($_POST['report_type'])) {
    die("Invalid Report Type. Please select a report to generate.");
}

$pool_id     = $_SESSION['pool_id'];
$report_type = $_POST['report_type'];
$pool_name   = 'Your Branch'; // Default branch name
$logo_file   = ''; // full filesystem path to logo for TCPDF (empty if none)

// 7. Fetch Branch Name & Logo securely using a prepared statement
if ($stmt = $conn->prepare("SELECT name, logo_path FROM swimming_pools WHERE id = ?")) {
    $stmt->bind_param("i", $pool_id);
    $stmt->execute();
    $res = $stmt->get_result();
    if ($row = $res->fetch_assoc()) {
        $pool_name = htmlspecialchars($row['name']);
        if (!empty($row['logo_path'])) {
            // Build absolute path to the logo file on disk for TCPDF
            $possible = __DIR__ . '/../' . $row['logo_path'];
            if (file_exists($possible)) {
                $logo_file = $possible;
            }
        }
    }
    $stmt->close();
}

// ===================================================================
// Enhanced Custom PDF Class with Header/Footer improvements
// - Big title header only on first page
// - Compact header on subsequent pages
// ===================================================================
class ReportPDF extends TCPDF
{
    private $reportTitle = 'Report';
    private $branchName  = 'Branch';
    private $logoPath    = '';

    public function setReportTitle($title)
    {
        $this->reportTitle = $title;
    }
    public function setBranchName($name)
    {
        $this->branchName  = $name;
    }
    public function setLogoPath($path)
    {
        $this->logoPath = $path;
    }

    // Page header: large on first page, compact thereafter
    public function Header()
    {
        // Large header only on the very first page
        if ($this->page == 1) {
            // Header background
            $this->SetFillColor(240, 248, 255); // Light blue background
            $this->Rect(0, 0, $this->getPageWidth(), 50, 'F');

            // Logo positioning
            $logo_width = 0;
            if (!empty($this->logoPath) && file_exists($this->logoPath)) {
                $logo_width = 25;
                $this->Image($this->logoPath, 15, 8, 22, 22, '', '', 'T', false, 300, '', false, false, 0, false, false, false);
            }

            // Main title
            $this->SetFont('helvetica', 'B', 18);
            $this->SetTextColor(25, 25, 112);
            $this->SetXY(15 + $logo_width + 5, 10);
            $this->Cell(0, 8, 'Swimming Pool Management System', 0, 1, 'L');

            // Branch name
            $this->SetFont('helvetica', 'B', 14);
            $this->SetTextColor(70, 130, 180);
            $this->SetXY(15 + $logo_width + 5, 20);
            $this->Cell(0, 6, $this->branchName, 0, 1, 'L');

            // Report title
            $this->SetFont('helvetica', 'B', 12);
            $this->SetTextColor(105, 105, 105);
            $this->SetXY(15 + $logo_width + 5, 28);
            $this->Cell(0, 6, $this->reportTitle, 0, 1, 'L');

            // Timestamp
            $this->SetFont('helvetica', 'I', 9);
            $this->SetTextColor(128, 128, 128);
            $this->SetXY(15 + $logo_width + 5, 36);
            $this->Cell(0, 5, 'Generated on: ' . date('F j, Y \a\t g:i A'), 0, 1, 'L');

            // Company info box on right
            $this->SetFillColor(248, 249, 250);
            $this->SetDrawColor(220, 220, 220);
            $this->Rect($this->getPageWidth() - 80, 8, 65, 25, 'DF');

            $this->SetFont('helvetica', 'B', 9);
            $this->SetTextColor(52, 58, 64);
            $this->SetXY($this->getPageWidth() - 77, 12);
            $this->Cell(0, 5, 'Report Center', 0, 1, 'L');

            $this->SetFont('helvetica', '', 8);
            $this->SetTextColor(73, 80, 87);
            $this->SetXY($this->getPageWidth() - 77, 18);
            $this->Cell(0, 4, 'Professional Reports', 0, 1, 'L');
            $this->SetXY($this->getPageWidth() - 77, 22);
            $this->Cell(0, 4, 'Data Analytics', 0, 1, 'L');
            $this->SetXY($this->getPageWidth() - 77, 26);
            $this->Cell(0, 4, 'Business Intelligence', 0, 1, 'L');

            $this->SetTextColor(0, 0, 0);
            $this->Ln(5);
        } else {
            // Compact header for subsequent pages
            $this->SetFillColor(248, 249, 250);
            $this->Rect(0, 0, $this->getPageWidth(), 25, 'F');

            $this->SetFont('helvetica', 'B', 12);
            $this->SetTextColor(25, 25, 112);
            $this->SetXY(15, 8);
            $this->Cell(0, 6, $this->branchName . ' - ' . $this->reportTitle, 0, 1, 'L');

            $this->SetFont('helvetica', 'I', 8);
            $this->SetTextColor(128, 128, 128);
            $this->SetXY(15, 16);
            $this->Cell(0, 5, 'Continued', 0, 1, 'L');

            $this->SetTextColor(0, 0, 0);
            $this->Ln(3);
        }
    }

    // Footer unchanged other than layout assurance
    public function Footer()
    {
        $this->SetY(-25);

        // Footer background
        $this->SetFillColor(248, 249, 250);
        $this->Rect(0, $this->GetY() - 5, $this->getPageWidth(), 30, 'F');

        // Footer separator line
        $this->SetDrawColor(220, 220, 220);
        $this->Line(15, $this->GetY() - 2, $this->getPageWidth() - 15, $this->GetY() - 2);

        // Footer content
        $this->SetFont('helvetica', 'I', 8);
        $this->SetTextColor(108, 117, 125);

        // Left side - System info
        $this->SetXY(15, $this->GetY() + 2);
        $this->Cell(0, 5, 'Swimming Pool Management System', 0, 1, 'L');
        $this->SetXY(15, $this->GetY());
        $this->Cell(0, 5, 'Professional Business Reports', 0, 1, 'L');

        // Center - Additional info
        $center_x = ($this->getPageWidth() / 2) - 40;
        $this->SetXY($center_x, $this->GetY() - 10);
        $this->SetFont('helvetica', '', 7);
        $this->Cell(80, 5, 'Confidential Business Document', 0, 1, 'C');
        $this->SetXY($center_x, $this->GetY());
        $this->Cell(80, 5, 'For Internal Use Only', 0, 1, 'C');

        // Right - Page info
        $this->SetXY($this->getPageWidth() - 60, $this->GetY() - 10);
        $this->SetFont('helvetica', '', 8);
        $this->SetTextColor(108, 117, 125);
        $this->Cell(0, 5, 'Page ' . $this->getAliasNumPage() . ' of ' . $this->getAliasNbPages(), 0, 1, 'R');
        $this->SetXY($this->getPageWidth() - 60, $this->GetY());
        $this->Cell(0, 5, date('d-m-Y h:i A'), 0, 1, 'R');

        $this->SetTextColor(0, 0, 0);
    }
}

// ===================================================================
// Helper Functions for Attendance Analysis
// ===================================================================

function calculateTimeDifference($start_time, $end_time) {
    if (!$start_time || !$end_time) return null;
    
    $start = strtotime($start_time);
    $end = strtotime($end_time);
    
    if ($end <= $start) return null;
    
    $diff = $end - $start;
    $hours = floor($diff / 3600);
    $minutes = floor(($diff % 3600) / 60);
    
    return [
        'hours' => $hours,
        'minutes' => $minutes,
        'total_minutes' => floor($diff / 60),
        'formatted' => sprintf('%dh %02dm', $hours, $minutes)
    ];
}

function getMemberBatchTimings($conn, $pool_id) {
    $timings = [];
    $stmt = $conn->prepare("SELECT id, batch_name, time FROM member_batch_timings WHERE pool_id = ? ORDER BY time");
    if ($stmt) {
        $stmt->bind_param("i", $pool_id);
        $stmt->execute();
        $result = $stmt->get_result();
        while ($row = $result->fetch_assoc()) {
            $timings[$row['id']] = [
                'name' => $row['batch_name'],
                'time' => $row['time']
            ];
        }
        $stmt->close();
    }
    return $timings;
}

function getStaffBatchTimings($conn, $pool_id) {
    $timings = [];
    $stmt = $conn->prepare("SELECT id, batch_name, time FROM batch_timings WHERE pool_id = ? ORDER BY time");
    if ($stmt) {
        $stmt->bind_param("i", $pool_id);
        $stmt->execute();
        $result = $stmt->get_result();
        while ($row = $result->fetch_assoc()) {
            $timings[$row['id']] = [
                'name' => $row['batch_name'],
                'time' => $row['time']
            ];
        }
        $stmt->close();
    }
    return $timings;
}

function analyzeAttendanceStatus($in_time, $out_time, $expected_in, $expected_out, $late_threshold_minutes = 15) {
    $status = 'present';
    $notes = [];
    
    if (!$in_time && !$out_time) {
        return ['status' => 'absent', 'notes' => ['No attendance record']];
    }
    
    if ($in_time && $expected_in) {
        $in_timestamp = strtotime($in_time);
        $expected_in_timestamp = strtotime($expected_in);
        $late_minutes = ($in_timestamp - $expected_in_timestamp) / 60;
        
        if ($late_minutes > $late_threshold_minutes) {
            $status = 'late';
            $notes[] = 'Late by ' . round($late_minutes) . ' min';
        }
    }
    
    if ($out_time && $expected_out) {
        $out_timestamp = strtotime($out_time);
        $expected_out_timestamp = strtotime($expected_out);
        $early_minutes = ($expected_out_timestamp - $out_timestamp) / 60;
        
        if ($early_minutes > $late_threshold_minutes) {
            $notes[] = 'Left ' . round($early_minutes) . ' min early';
        }
    }
    
    if (!$out_time && $in_time) {
        $notes[] = 'No check-out record';
    }
    
    return ['status' => $status, 'notes' => $notes];
}

// ===================================================================
// Main Switch to Handle Different Report Types
// ===================================================================
$pdf = new ReportPDF('P', PDF_UNIT, 'A4', true, 'UTF-8', false);
$pdf->SetCreator('Swimming Pool Management System');

// Layout: ensure header area has space before content
$pdf->SetMargins(15, 70, 15);      // left, top, right (top large enough for header)
$pdf->SetHeaderMargin(10);         // header margin
$pdf->SetFooterMargin(30);         // footer reserve
$pdf->SetAutoPageBreak(true, 30);  // bottom reserve

$pdf->setBranchName($pool_name);
$pdf->setLogoPath($logo_file);

// Common CSS: adjusted header-row to use solid background (gradients often not supported well by TCPDF)
$common_styles = '
<style>
    table { border-collapse: collapse; width: 100%; font-family: helvetica; }
    .header-row {
        background-color: #0066cc;
        color: #ffffff;
        font-weight: bold;
        text-align: center;
        font-size: 8pt;
        border: 1px solid #005bb5;
    }
    .data-row {
        border: 1px solid #dee2e6;
        font-size: 8pt;
    }
    .data-row:nth-child(even) {
        background-color: #f8f9fa;
    }
    .data-row:nth-child(odd) {
        background-color: #ffffff;
    }
    .summary-row {
        background-color: #e9ecef;
        font-weight: bold;
        border: 2px solid #6c757d;
    }
    .positive-amount { color: #28a745; }
    .negative-amount { color: #dc3545; }
    .warning-amount { color: #ffc107; }
    .text-center { text-align: center; }
    .text-right { text-align: right; }
    .section-header {
        background-color: #e3f2fd;
        color: #1565c0;
        font-weight: bold;
        font-size: 12pt;
        padding: 8px;
        margin: 10px 0;
        border-left: 4px solid #2196f3;
    }
    .status-present { background-color: #d4edda; color: #155724; }
    .status-late { background-color: #fff3cd; color: #856404; }
    .status-absent { background-color: #f8d7da; color: #721c24; }
    .status-early { background-color: #cce5ff; color: #004080; }
</style>';

// -------------------------------------------------------------------
// Start switch: generate each report type's content
// -------------------------------------------------------------------
switch ($report_type) {

    case 'branch_earnings':
        $start = $_POST['start_date'] ?? date('Y-m-01');
        $end   = $_POST['end_date'] ?? date('Y-m-t');
        $pdf->setReportTitle('Financial Summary Report (' . date('d M Y', strtotime($start)) . ' - ' . date('d M Y', strtotime($end)) . ')');
        // Landscape for more space
        $pdf->AddPage('L', 'A4');
        // Increase top margin for landscape since header uses vertical space
        $pdf->SetMargins(15, 45, 15); // left, top, right
        $pdf->SetHeaderMargin(10);

        // --- 1. FETCH & CALCULATE DETAILED EARNINGS WITH DUE AMOUNTS ---
        $income_details = [];
        $total_revenue = 0;

        // Fixed query with proper error handling
        $income_sql = "
            (SELECT m.member_id, m.name, m.contact, m.course_type, m.plan, m.start_date, m.end_date, 
                    m.total_fee, m.discount_applied, m.paid_fee, m.payment_method, m.paid_cash, m.paid_online, 
                    m.remaining_fee as due_amount, m.created_at as payment_date, 'Registration' as type
             FROM members m WHERE m.pool_id = ? AND DATE(m.created_at) BETWEEN ? AND ?)
            UNION ALL
            (SELECT m.member_id, m.name, m.contact, m.course_type, r.plan, r.start_date, r.end_date, 
                    COALESCE(cf.renewal_fee, r.paid_fee) as total_fee, 0 as discount_applied, r.paid_fee, r.payment_method, 
                    r.paid_cash, r.paid_online, 
                    0 as due_amount,
                    r.date as payment_date, 'Renewal' as type
             FROM renewals r 
             JOIN members m ON r.member_id = m.id 
             LEFT JOIN course_fees cf ON r.plan = cf.plan AND m.course_type = cf.course_type AND cf.pool_id = r.pool_id
             WHERE r.pool_id = ? AND DATE(r.date) BETWEEN ? AND ?)
            
            UNION ALL
            (SELECT COALESCE(ph.member_id, '') as member_id, COALESCE(m.name, 'Unknown') as name, COALESCE(m.contact, '') as contact,
                    COALESCE(m.course_type, '') as course_type,
                    COALESCE(ph.description, 'Payment') as plan, COALESCE(m.start_date, '') as start_date, COALESCE(m.end_date, '') as end_date,
                    ph.amount_paid as total_fee, 0 as discount_applied,
                    ph.amount_paid as paid_fee, ph.payment_method, ph.paid_cash, ph.paid_online,
                    0 as due_amount, ph.payment_date as payment_date, ph.payment_type as type
             FROM payment_history ph
             LEFT JOIN members m ON ph.member_pk_id = m.id
             WHERE ph.pool_id = ? AND DATE(ph.payment_date) BETWEEN ? AND ?)
            ORDER BY payment_date ASC";

        $stmt_income = $conn->prepare($income_sql);
        if (!$stmt_income) {
            die("Database error: " . $conn->error);
        }

        $stmt_income->bind_param("issississ", $pool_id, $start, $end, $pool_id, $start, $end, $pool_id, $start, $end);
        $stmt_income->execute();
        $result_income = $stmt_income->get_result();

        $total_due_amount = 0;

        while ($row = $result_income->fetch_assoc()) {
            $row['due_amount'] = max(0, floatval($row['due_amount']));
            $income_details[] = $row;
            $total_revenue += floatval($row['paid_fee']);
            $total_due_amount += floatval($row['due_amount']);
        }
        $stmt_income->close();

        // --- 2. FETCH & CALCULATE DETAILED EXPENSES ---
        $expense_details = [];
        $total_expenses = 0;
        $stmt_expenses = $conn->prepare("SELECT date, title, description, amount FROM expenses WHERE pool_id = ? AND date BETWEEN ? AND ? ORDER BY date ASC");
        if ($stmt_expenses) {
            $stmt_expenses->bind_param("iss", $pool_id, $start, $end);
            $stmt_expenses->execute();
            $result_expenses = $stmt_expenses->get_result();
            while ($row = $result_expenses->fetch_assoc()) {
                $expense_details[] = $row;
                $total_expenses += floatval($row['amount']);
            }
            $stmt_expenses->close();
        }

        // --- 3. CALCULATE NET TOTAL ---
        $net_total = $total_revenue - $total_expenses;
        $net_total_color = $net_total >= 0 ? '#28a745' : '#dc3545';

        // --- 4. GENERATE PDF HTML WITH BETTER LAYOUT ---
        $html = $common_styles;

        // Income Section
        $html .= '<div class="section-header">Income Transactions Summary (Total Records: ' . count($income_details) . ')</div>';
        $html .= '<table class="report-table" cellpadding="3" cellspacing="0">';
        $html .= '<tr class="header-row">
                    <th width="6%">Date</th>
                    <th width="5%">ID</th>
                    <th width="12%">Member Name</th>
                    <th width="8%">Contact</th>
                    <th width="10%">Course</th>
                    <th width="7%">Type</th>
                    <th width="8%">Plan</th>
                    <th width="8%">Duration</th>
                    <th width="6%">Total Fee</th>
                    <th width="5%">Disc.</th>
                    <th width="7%">Method</th>
                    <th width="6%">Online</th>
                    <th width="5%">Cash</th>
                    <th width="7%">Paid</th>
                  </tr>';

        if (empty($income_details)) {
            $html .= '<tr class="data-row"><td colspan="14" class="text-center" style="padding: 20px; color: #6c757d;">No income transactions recorded in this period.</td></tr>';
        } else {
            foreach ($income_details as $item) {
                $payment_method_text = !empty($item['payment_method']) ? ucfirst($item['payment_method']) : '';

                $html .= '<tr class="data-row">
                            <td>' . date('d-m', strtotime($item['payment_date'])) . '</td>
                            <td class="text-center"><strong>' . htmlspecialchars($item['member_id']) . '</strong></td>
                            <td>' . htmlspecialchars(substr($item['name'], 0, 15)) . '</td>
                            <td>' . htmlspecialchars($item['contact']) . '</td>
                            <td>' . htmlspecialchars(substr($item['course_type'], 0, 12)) . '</td>
                            <td><span style="background: ' . ($item['type'] == 'Registration' ? '#e8f5e8' : '#fff3cd') . '; padding: 2px 4px; border-radius: 3px; font-size: 7pt;">' . htmlspecialchars($item['type']) . '</span></td>
                            <td>' . htmlspecialchars($item['plan']) . '</td>
                            <td class="text-center">' . (empty($item['start_date']) ? '-' : date('d/m', strtotime($item['start_date']))) . ' - ' . (empty($item['end_date']) ? '-' : date('d/m', strtotime($item['end_date']))) . '</td>
                            <td class="text-right">Rs ' . number_format($item['total_fee'], 0) . '</td>
                            <td class="text-right">Rs ' . number_format($item['discount_applied'], 0) . '</td>
                            <td class="text-center">' . $payment_method_text . '</td>
                            <td class="text-right">Rs ' . number_format($item['paid_online'], 0) . '</td>
                            <td class="text-right">Rs ' . number_format($item['paid_cash'], 0) . '</td>
                            <td class="text-right positive-amount"><strong>Rs ' . number_format($item['paid_fee'], 0) . '</strong></td>
                          </tr>';
            }
        }
        $html .= '<tr class="summary-row">
                    <td colspan="13" class="text-right" style="padding: 8px;"><strong>Total Revenue Collected</strong></td>
                    <td class="text-right positive-amount" style="font-size: 10pt;"><strong>Rs ' . number_format($total_revenue, 2) . '</strong></td>
                  </tr>';
        $html .= '</table>';

        // Expense Section
        $html .= '<br><div class="section-header">Expense Details Summary (Total Records: ' . count($expense_details) . ')</div>';
        $html .= '<table class="report-table" cellpadding="5" cellspacing="0">';
        $html .= '<tr class="header-row">
                    <th width="15%">Date</th>
                    <th width="25%">Title</th>
                    <th width="40%">Description</th>
                    <th width="20%">Amount (Rs)</th>
                  </tr>';

        if (empty($expense_details)) {
            $html .= '<tr class="data-row"><td colspan="4" class="text-center" style="padding: 20px; color: #6c757d;">No expenses recorded in this period.</td></tr>';
        } else {
            foreach ($expense_details as $item) {
                $html .= '<tr class="data-row">
                            <td>' . date('d M, Y', strtotime($item['date'])) . '</td>
                            <td><strong>' . htmlspecialchars($item['title']) . '</strong></td>
                            <td>' . htmlspecialchars($item['description']) . '</td>
                            <td class="text-right negative-amount"><strong>Rs ' . number_format($item['amount'], 2) . '</strong></td>
                          </tr>';
            }
        }
        $html .= '<tr class="summary-row">
                    <td colspan="3" class="text-right" style="padding: 8px;"><strong>Total Expenses</strong></td>
                    <td class="text-right negative-amount" style="font-size: 10pt;"><strong>Rs ' . number_format($total_expenses, 2) . '</strong></td>
                  </tr>';
        $html .= '</table>';

        // Final Summary Section
        $html .= '<br><div class="section-header">Financial Summary & Analysis</div>';
        $html .= '<table class="report-table" cellpadding="10" cellspacing="0" style="font-size: 12pt;">';
        $html .= '<tr style="background-color:#e8f5e9;"><td width="70%"><strong>Total Revenue Collected</strong></td><td width="30%" class="text-right positive-amount"><strong>Rs ' . number_format($total_revenue, 2) . '</strong></td></tr>';
        $html .= '<tr style="background-color:#fff3e0;"><td><strong>Total Outstanding Due</strong></td><td class="text-right warning-amount"><strong>Rs ' . number_format($total_due_amount, 2) . '</strong></td></tr>';
        $html .= '<tr style="background-color:#ffebee;"><td><strong>Total Expenses</strong></td><td class="text-right negative-amount"><strong>Rs ' . number_format($total_expenses, 2) . '</strong></td></tr>';
        $html .= '<tr style="background-color:#e3f2fd; font-size: 14pt;">
                    <td><strong>Net Profit / Loss (from collected revenue)</strong></td>
                    <td class="text-right" style="color:' . $net_total_color . ';"><strong>Rs ' . number_format($net_total, 2) . '</strong></td>
                  </tr>';
        $html .= '<tr style="background-color:#f3e5f5; font-size: 14pt;">
                    <td><strong>Potential Revenue (if all dues collected)</strong></td>
                    <td class="text-right" style="color: #7b1fa2;"><strong>Rs ' . number_format($total_revenue + $total_due_amount, 2) . '</strong></td>
                  </tr>';
        $html .= '</table>';

        $pdf->writeHTML($html, true, false, true, false, '');
        break;

    case 'active_members':
        $pdf->setReportTitle('Active Members List (As of ' . date('d M Y') . ')');
        $pdf->AddPage();
        $stmt = $conn->prepare("SELECT member_id, name, contact, plan, end_date FROM members WHERE pool_id = ? AND status='active' AND end_date >= CURDATE() ORDER BY name");
        if (!$stmt) {
            die("Database error: " . $conn->error);
        }
        $stmt->bind_param("i", $pool_id);
        $stmt->execute();
        $result = $stmt->get_result();

        $html = $common_styles;
        $html .= '<div class="section-header">Active Members Directory</div>';
        $html .= '<table class="report-table" cellpadding="5" cellspacing="0">';
        $html .= '<tr class="header-row">
                    <th width="15%">Member ID</th>
                    <th width="30%">Full Name</th>
                    <th width="20%">Contact</th>
                    <th width="20%">Plan Type</th>
                    <th width="15%">Expiry Date</th>
                  </tr>';

        $count = 0;
        while ($r = $result->fetch_assoc()) {
            $count++;
            $days_left = (strtotime($r['end_date']) - time()) / (24 * 3600);
            $expiry_color = $days_left <= 7 ? 'color: #dc3545; font-weight: bold;' : ($days_left <= 30 ? 'color: #ffc107;' : 'color: #28a745;');

            $html .= '<tr class="data-row">
                        <td class="text-center"><strong>' . htmlspecialchars($r['member_id']) . '</strong></td>
                        <td>' . htmlspecialchars($r['name']) . '</td>
                        <td>' . htmlspecialchars($r['contact']) . '</td>
                        <td><span style="background: #e3f2fd; padding: 2px 6px; border-radius: 12px; font-size: 8pt;">' . htmlspecialchars($r['plan']) . '</span></td>
                        <td class="text-center" style="' . $expiry_color . '">' . date('d M, Y', strtotime($r['end_date'])) . '</td>
                      </tr>';
        }

        if ($count == 0) {
            $html .= '<tr class="data-row"><td colspan="5" class="text-center" style="padding: 20px; color: #6c757d;">No active members found.</td></tr>';
        }

        $html .= '<tr class="summary-row">
                    <td colspan="4" class="text-right"><strong>Total Active Members</strong></td>
                    <td class="text-center positive-amount"><strong>' . $count . '</strong></td>
                  </tr>';
        $html .= '</table>';

        $pdf->writeHTML($html, true, false, true, false, '');
        $stmt->close();
        break;

    case 'expired_members':
        $pdf->setReportTitle('Expired Members List');
        $pdf->AddPage();
        $stmt = $conn->prepare("SELECT member_id, name, contact, plan, end_date FROM members WHERE pool_id = ? AND end_date < CURDATE() ORDER BY end_date DESC");
        if (!$stmt) {
            die("Database error: " . $conn->error);
        }
        $stmt->bind_param("i", $pool_id);
        $stmt->execute();
        $result = $stmt->get_result();

        $html = $common_styles;
        $html .= '<div class="section-header">Expired Members Directory</div>';
        $html .= '<table class="report-table" cellpadding="5" cellspacing="0">';
        $html .= '<tr class="header-row">
                    <th width="15%">Member ID</th>
                    <th width="30%">Full Name</th>
                    <th width="20%">Contact</th>
                    <th width="20%">Plan Type</th>
                    <th width="15%">Expired On</th>
                  </tr>';

        $count = 0;
        while ($r = $result->fetch_assoc()) {
            $count++;
            $days_expired = (time() - strtotime($r['end_date'])) / (24 * 3600);
            $expired_class = $days_expired > 60 ? 'background-color: #ffebee;' : 'background-color: #fff3e0;';

            $html .= '<tr class="data-row" style="' . $expired_class . '">
                        <td class="text-center"><strong>' . htmlspecialchars($r['member_id']) . '</strong></td>
                        <td>' . htmlspecialchars($r['name']) . '</td>
                        <td>' . htmlspecialchars($r['contact']) . '</td>
                        <td><span style="background: #ffcdd2; padding: 2px 6px; border-radius: 12px; font-size: 8pt; color: #d32f2f;">' . htmlspecialchars($r['plan']) . '</span></td>
                        <td class="text-center negative-amount"><strong>' . date('d M, Y', strtotime($r['end_date'])) . '</strong></td>
                      </tr>';
        }

        if ($count == 0) {
            $html .= '<tr class="data-row"><td colspan="5" class="text-center" style="padding: 20px; color: #6c757d;">No expired members found.</td></tr>';
        }

        $html .= '<tr class="summary-row">
                    <td colspan="4" class="text-right"><strong>Total Expired Members</strong></td>
                    <td class="text-center negative-amount"><strong>' . $count . '</strong></td>
                  </tr>';
        $html .= '</table>';

        $pdf->writeHTML($html, true, false, true, false, '');
        $stmt->close();
        break;

    case 'new_registrations':
        $start = $_POST['start_date'] ?? date('Y-m-01');
        $end   = $_POST['end_date'] ?? date('Y-m-t');
        $pdf->setReportTitle('New Member Registrations (' . date('d M Y', strtotime($start)) . ' - ' . date('d M Y', strtotime($end)) . ')');
        $pdf->AddPage();
        $stmt = $conn->prepare("SELECT member_id, name, contact, plan, created_at FROM members WHERE pool_id = ? AND DATE(created_at) BETWEEN ? AND ? ORDER BY created_at");
        if (!$stmt) {
            die("Database error: " . $conn->error);
        }
        $stmt->bind_param("iss", $pool_id, $start, $end);
        $stmt->execute();
        $result = $stmt->get_result();

        $html = $common_styles;
        $html .= '<div class="section-header">New Member Registrations</div>';
        $html .= '<table class="report-table" cellpadding="5" cellspacing="0">';
        $html .= '<tr class="header-row">
                    <th width="15%">Member ID</th>
                    <th width="30%">Full Name</th>
                    <th width="20%">Contact</th>
                    <th width="20%">Plan Type</th>
                    <th width="15%">Registration Date</th>
                  </tr>';

        $count = 0;
        while ($r = $result->fetch_assoc()) {
            $count++;
            $registration_day = date('N', strtotime($r['created_at'])); // 1=Monday, 7=Sunday
            $weekend_class = ($registration_day >= 6) ? 'background-color: #fff3e0;' : '';

            $html .= '<tr class="data-row" style="' . $weekend_class . '">
                        <td class="text-center"><strong>' . htmlspecialchars($r['member_id']) . '</strong></td>
                        <td>' . htmlspecialchars($r['name']) . '</td>
                        <td>' . htmlspecialchars($r['contact']) . '</td>
                        <td><span style="background: #e8f5e9; padding: 2px 6px; border-radius: 12px; font-size: 8pt; color: #2e7d32;">' . htmlspecialchars($r['plan']) . '</span></td>
                        <td class="text-center positive-amount">' . date('d M, Y', strtotime($r['created_at'])) . '</td>
                      </tr>';
        }

        if ($count == 0) {
            $html .= '<tr class="data-row"><td colspan="5" class="text-center" style="padding: 20px; color: #6c757d;">No new registrations found in this period.</td></tr>';
        }

        $html .= '<tr class="summary-row">
                    <td colspan="4" class="text-right"><strong>Total New Registrations</strong></td>
                    <td class="text-center positive-amount"><strong>' . $count . '</strong></td>
                  </tr>';
        $html .= '</table>';

        $pdf->writeHTML($html, true, false, true, false, '');
        $stmt->close();
        break;

    case 'member_attendance':
        // Enhanced Member Attendance Report with Dual Batch System
        $month_input = $_POST['month'] ?? date('Y-m');
        list($year, $month) = explode('-', $month_input);
        $pdf->setReportTitle('Member Attendance Report for ' . date('F Y', strtotime($month_input)));
        $pdf->AddPage('L'); // Landscape for better view
        $pdf->SetMargins(15, 45, 15);
        $pdf->SetHeaderMargin(10);

        // Get batch timings for members
        $batch_timings = getMemberBatchTimings($conn, $pool_id);

        // Get members with their batch assignments
        $stmt_members = $conn->prepare("
            SELECT m.id, m.member_id, m.name, m.shift_type, 
                   m.batch_time1_id, m.batch_time2_id,
                   bt1.batch_name as batch1_name, bt1.time as batch1_time,
                   bt2.batch_name as batch2_name, bt2.time as batch2_time
            FROM members m 
            LEFT JOIN member_batch_timings bt1 ON m.batch_time1_id = bt1.id
            LEFT JOIN member_batch_timings bt2 ON m.batch_time2_id = bt2.id
            WHERE m.pool_id = ? AND m.status = 'active'
            ORDER BY m.name
        ");
        if (!$stmt_members) {
            die("Database error: " . $conn->error);
        }
        $stmt_members->bind_param("i", $pool_id);
        $stmt_members->execute();
        $members = $stmt_members->get_result();

        // Get detailed attendance records
        $stmt_att = $conn->prepare("
            SELECT member_id, 
                   DATE(COALESCE(`date`, created_at)) as attendance_date,
                   batch1_in, batch1_out, batch2_in, batch2_out,
                   created_at, `time`
            FROM attendance 
            WHERE pool_id = ? AND YEAR(DATE(COALESCE(`date`, created_at))) = ? 
                  AND MONTH(DATE(COALESCE(`date`, created_at))) = ?
            ORDER BY attendance_date, created_at
        ");
        if (!$stmt_att) {
            die("Database error: " . $conn->error);
        }
        $stmt_att->bind_param("iii", $pool_id, $year, $month);
        $stmt_att->execute();
        $att_result = $stmt_att->get_result();

        // Build attendance lookup
        $attendance_lookup = [];
        while ($a = $att_result->fetch_assoc()) {
            $member_key = (string)$a['member_id'];
            $date_key = $a['attendance_date'];
            if (!isset($attendance_lookup[$member_key])) {
                $attendance_lookup[$member_key] = [];
            }
            if (!isset($attendance_lookup[$member_key][$date_key])) {
                $attendance_lookup[$member_key][$date_key] = [];
            }
            $attendance_lookup[$member_key][$date_key][] = $a;
        }

        $days = cal_days_in_month(CAL_GREGORIAN, $month, $year);
        
        $html = $common_styles;
        $html .= '<div class="section-header">Enhanced Member Attendance Report - ' . date('F Y', strtotime($month_input)) . '</div>';

        // Summary table first
        $html .= '<div style="margin-bottom: 20px;">
                    <div style="background: #f8f9fa; padding: 10px; border-radius: 5px; font-size: 9pt;">
                        <strong>Report Period:</strong> ' . date('F Y', strtotime($month_input)) . ' | 
                        <strong>Total Days:</strong> ' . $days . ' | 
                        <strong>Dual Batch System Supported</strong>
                    </div>
                  </div>';

        // Detailed member-wise attendance
        $overall_stats = [
            'total_members' => 0,
            'total_present_days' => 0,
            'total_batch1_attendance' => 0,
            'total_batch2_attendance' => 0,
            'total_late_entries' => 0,
            'total_early_leaves' => 0
        ];

        while ($member = $members->fetch_assoc()) {
            $overall_stats['total_members']++;
            $member_stats = [
                'present_days' => 0,
                'batch1_attendance' => 0,
                'batch2_attendance' => 0,
                'late_count' => 0,
                'early_leave_count' => 0
            ];

            $html .= '<div style="background: #e3f2fd; padding: 8px; margin: 15px 0; border-left: 4px solid #1976d2; font-weight: bold; font-size: 10pt;">
                        Member: ' . htmlspecialchars($member['name']) . ' (ID: ' . htmlspecialchars($member['member_id']) . ')
                        - ' . htmlspecialchars($member['shift_type'] ?? 'Single Batch') . '
                      </div>';

            if ($member['shift_type'] == '2 Batches' || (!empty($member['batch_time1_id']) && !empty($member['batch_time2_id']))) {
                $html .= '<div style="font-size: 8pt; color: #666; margin-bottom: 10px;">
                            Batch 1: ' . htmlspecialchars($member['batch1_name'] ?? 'Not Assigned') . ' (' . htmlspecialchars($member['batch1_time'] ?? 'N/A') . ') | 
                            Batch 2: ' . htmlspecialchars($member['batch2_name'] ?? 'Not Assigned') . ' (' . htmlspecialchars($member['batch2_time'] ?? 'N/A') . ')
                          </div>';
            } else {
                $html .= '<div style="font-size: 8pt; color: #666; margin-bottom: 10px;">
                            Single Batch: ' . htmlspecialchars($member['batch1_name'] ?? 'Not Assigned') . ' (' . htmlspecialchars($member['batch1_time'] ?? 'N/A') . ')
                          </div>';
            }

            $html .= '<table class="report-table" cellpadding="3" cellspacing="0" style="font-size: 7pt; margin-bottom: 15px;">';
            $html .= '<tr class="header-row">
                        <th width="8%">Date</th>
                        <th width="10%">Day</th>
                        <th width="12%">Batch 1 In</th>
                        <th width="12%">Batch 1 Out</th>
                        <th width="8%">B1 Duration</th>
                        <th width="12%">Batch 2 In</th>
                        <th width="12%">Batch 2 Out</th>
                        <th width="8%">B2 Duration</th>
                        <th width="8%">Status</th>
                        <th width="10%">Notes</th>
                      </tr>';

            for ($d = 1; $d <= $days; $d++) {
                $current_date = sprintf('%04d-%02d-%02d', $year, $month, $d);
                $date_obj = DateTime::createFromFormat('Y-m-d', $current_date);
                $day_name = $date_obj->format('D');
                $is_weekend = in_array($day_name, ['Sat', 'Sun']);

                $member_key = (string)$member['member_id'];
                $attendance_records = $attendance_lookup[$member_key][$current_date] ?? [];

                $batch1_in = $batch1_out = $batch2_in = $batch2_out = '---';
                $batch1_duration = $batch2_duration = '---';
                $status = 'Absent';
                $notes = [];
                $row_class = 'status-absent';

                if (!empty($attendance_records)) {
                    $day_present = false;
                    
                    // Process all attendance records for this date
                    foreach ($attendance_records as $record) {
                        if ($record['batch1_in']) {
                            $batch1_in = date('g:i A', strtotime($record['batch1_in']));
                            $day_present = true;
                            $member_stats['batch1_attendance']++;
                        }
                        if ($record['batch1_out']) {
                            $batch1_out = date('g:i A', strtotime($record['batch1_out']));
                        }
                        if ($record['batch2_in']) {
                            $batch2_in = date('g:i A', strtotime($record['batch2_in']));
                            $day_present = true;
                            $member_stats['batch2_attendance']++;
                        }
                        if ($record['batch2_out']) {
                            $batch2_out = date('g:i A', strtotime($record['batch2_out']));
                        }
                    }

                    if ($day_present) {
                        $member_stats['present_days']++;
                        $status = 'Present';
                        $row_class = 'status-present';

                        // Calculate durations
                        if ($batch1_in !== '---' && $batch1_out !== '---') {
                            $duration = calculateTimeDifference(
                                $attendance_records[0]['batch1_in'],
                                $attendance_records[0]['batch1_out']
                            );
                            if ($duration) {
                                $batch1_duration = $duration['formatted'];
                            }
                        }

                        if ($batch2_in !== '---' && $batch2_out !== '---') {
                            $duration = calculateTimeDifference(
                                $attendance_records[0]['batch2_in'],
                                $attendance_records[0]['batch2_out']
                            );
                            if ($duration) {
                                $batch2_duration = $duration['formatted'];
                            }
                        }

                        // Analyze attendance patterns
                        if ($member['batch1_time'] && $batch1_in !== '---') {
                            $expected_time = date('Y-m-d') . ' ' . $member['batch1_time'];
                            $actual_time = $attendance_records[0]['batch1_in'];
                            if (strtotime($actual_time) > strtotime($expected_time) + (15 * 60)) {
                                $notes[] = 'B1 Late';
                                $member_stats['late_count']++;
                                $row_class = 'status-late';
                            }
                        }

                        if ($member['batch2_time'] && $batch2_in !== '---') {
                            $expected_time = date('Y-m-d') . ' ' . $member['batch2_time'];
                            $actual_time = $attendance_records[0]['batch2_in'];
                            if (strtotime($actual_time) > strtotime($expected_time) + (15 * 60)) {
                                $notes[] = 'B2 Late';
                                $member_stats['late_count']++;
                                if ($row_class !== 'status-late') $row_class = 'status-late';
                            }
                        }

                        // Check for incomplete sessions
                        if ($batch1_in !== '---' && $batch1_out === '---') {
                            $notes[] = 'B1 No checkout';
                        }
                        if ($batch2_in !== '---' && $batch2_out === '---') {
                            $notes[] = 'B2 No checkout';
                        }
                    }
                }

                $weekend_style = $is_weekend ? 'border-left: 3px solid #ffc107;' : '';
                $html .= '<tr class="data-row ' . $row_class . '" style="' . $weekend_style . '">
                            <td class="text-center">' . $d . '</td>
                            <td class="text-center">' . $day_name . '</td>
                            <td class="text-center"><strong>' . $batch1_in . '</strong></td>
                            <td class="text-center"><strong>' . $batch1_out . '</strong></td>
                            <td class="text-center">' . $batch1_duration . '</td>
                            <td class="text-center"><strong>' . $batch2_in . '</strong></td>
                            <td class="text-center"><strong>' . $batch2_out . '</strong></td>
                            <td class="text-center">' . $batch2_duration . '</td>
                            <td class="text-center"><strong>' . $status . '</strong></td>
                            <td style="font-size: 6pt;">' . implode(', ', $notes) . '</td>
                          </tr>';
            }

            // Member summary row
            $attendance_rate = $days > 0 ? round(($member_stats['present_days'] / $days) * 100) : 0;
            $batch1_rate = $days > 0 ? round(($member_stats['batch1_attendance'] / $days) * 100) : 0;
            $batch2_rate = $days > 0 ? round(($member_stats['batch2_attendance'] / $days) * 100) : 0;

            $html .= '<tr class="summary-row">
                        <td colspan="10" style="padding: 8px; font-size: 8pt;">
                            <strong>Member Summary:</strong> 
                            Present Days: <span class="positive-amount">' . $member_stats['present_days'] . '/' . $days . ' (' . $attendance_rate . '%)</span> | 
                            Batch 1: <span class="positive-amount">' . $member_stats['batch1_attendance'] . ' (' . $batch1_rate . '%)</span> | 
                            Batch 2: <span class="positive-amount">' . $member_stats['batch2_attendance'] . ' (' . $batch2_rate . '%)</span> | 
                            Late Entries: <span class="warning-amount">' . $member_stats['late_count'] . '</span>
                        </td>
                      </tr>';
            $html .= '</table>';

            // Update overall stats
            $overall_stats['total_present_days'] += $member_stats['present_days'];
            $overall_stats['total_batch1_attendance'] += $member_stats['batch1_attendance'];
            $overall_stats['total_batch2_attendance'] += $member_stats['batch2_attendance'];
            $overall_stats['total_late_entries'] += $member_stats['late_count'];
        }

        // Overall summary
        $overall_attendance_rate = $overall_stats['total_members'] > 0 && $days > 0 ? 
            round(($overall_stats['total_present_days'] / ($overall_stats['total_members'] * $days)) * 100) : 0;

        $html .= '<div class="section-header">Overall Attendance Summary</div>';
        $html .= '<table class="report-table" cellpadding="8" cellspacing="0" style="font-size: 10pt;">';
        $html .= '<tr style="background-color: #e8f5e9;">
                    <td width="50%"><strong>Total Active Members</strong></td>
                    <td width="50%" class="text-right positive-amount"><strong>' . $overall_stats['total_members'] . '</strong></td>
                  </tr>';
        $html .= '<tr style="background-color: #e3f2fd;">
                    <td><strong>Overall Attendance Rate</strong></td>
                    <td class="text-right" style="color: #1976d2;"><strong>' . $overall_attendance_rate . '%</strong></td>
                  </tr>';
        $html .= '<tr style="background-color: #f3e5f5;">
                    <td><strong>Total Batch 1 Attendances</strong></td>
                    <td class="text-right positive-amount"><strong>' . $overall_stats['total_batch1_attendance'] . '</strong></td>
                  </tr>';
        $html .= '<tr style="background-color: #fff3e0;">
                    <td><strong>Total Batch 2 Attendances</strong></td>
                    <td class="text-right positive-amount"><strong>' . $overall_stats['total_batch2_attendance'] . '</strong></td>
                  </tr>';
        $html .= '<tr style="background-color: #ffebee;">
                    <td><strong>Total Late Entries</strong></td>
                    <td class="text-right warning-amount"><strong>' . $overall_stats['total_late_entries'] . '</strong></td>
                  </tr>';
        $html .= '</table>';

        // Legend
        $html .= '<br/><div style="background: #f8f9fa; padding: 15px; border-radius: 5px; font-size: 8pt;">
                    <strong>Legend:</strong> 
                    <span class="status-present" style="padding: 2px 4px; margin: 0 5px;">Present</span> | 
                    <span class="status-late" style="padding: 2px 4px; margin: 0 5px;">Late Entry</span> | 
                    <span class="status-absent" style="padding: 2px 4px; margin: 0 5px;">Absent</span> | 
                    <span style="border-left: 3px solid #ffc107; padding-left: 5px; margin: 0 5px;">Weekend Days</span><br/>
                    <strong>Notes:</strong> B1/B2 = Batch 1/2, Duration calculated from in/out times, Late threshold: 15 minutes
                  </div>';

        $pdf->writeHTML($html, true, false, true, false, '');
        $stmt_members->close();
        $stmt_att->close();
        break;

    case 'staff_attendance':
        // Enhanced Staff Attendance Report with Multi-Shift Support
        $month_input = $_POST['month'] ?? date('Y-m');
        list($year, $month) = explode('-', $month_input);
        $pdf->setReportTitle('Staff Attendance Report for ' . date('F Y', strtotime($month_input)));
        $pdf->AddPage('L'); // Landscape for detailed view
        $pdf->SetMargins(15, 45, 15);
        $pdf->SetHeaderMargin(10);

        // Get staff batch timings
        $staff_timings = getStaffBatchTimings($conn, $pool_id);

        // Get staff with their shift assignments
        $stmt_staff = $conn->prepare("
            SELECT s.id, s.name, s.role, s.shift_time,
                   s.shift1_in_id, s.shift1_out_id, s.shift2_in_id, s.shift2_out_id,
                   bt1.batch_name as shift1_in_name, bt1.time as shift1_in_time,
                   bt2.batch_name as shift1_out_name, bt2.time as shift1_out_time,
                   bt3.batch_name as shift2_in_name, bt3.time as shift2_in_time,
                   bt4.batch_name as shift2_out_name, bt4.time as shift2_out_time
            FROM staff s
            LEFT JOIN batch_timings bt1 ON s.shift1_in_id = bt1.id
            LEFT JOIN batch_timings bt2 ON s.shift1_out_id = bt2.id
            LEFT JOIN batch_timings bt3 ON s.shift2_in_id = bt3.id
            LEFT JOIN batch_timings bt4 ON s.shift2_out_id = bt4.id
            WHERE s.pool_id = ? 
            ORDER BY s.name
        ");
        if (!$stmt_staff) {
            die("Database error: " . $conn->error);
        }
        $stmt_staff->bind_param("i", $pool_id);
        $stmt_staff->execute();
        $staff_result = $stmt_staff->get_result();

        // Get detailed staff attendance records
        $stmt_att = $conn->prepare("
            SELECT staff_id,
                   DATE(COALESCE(shift1_in, shift2_in, in_time, created_at)) as attendance_date,
                   shift1_in, shift1_out, shift2_in, shift2_out,
                   in_time, out_time, created_at
            FROM staff_attendance 
            WHERE pool_id = ? 
              AND YEAR(DATE(COALESCE(shift1_in, shift2_in, in_time, created_at))) = ? 
              AND MONTH(DATE(COALESCE(shift1_in, shift2_in, in_time, created_at))) = ?
            ORDER BY staff_id, attendance_date
        ");
        if (!$stmt_att) {
            die("Database error: " . $conn->error);
        }
        $stmt_att->bind_param("iii", $pool_id, $year, $month);
        $stmt_att->execute();
        $att_result = $stmt_att->get_result();

        // Build staff attendance lookup
        $staff_attendance_lookup = [];
        while ($a = $att_result->fetch_assoc()) {
            $staff_key = $a['staff_id'];
            $date_key = $a['attendance_date'];
            if (!isset($staff_attendance_lookup[$staff_key])) {
                $staff_attendance_lookup[$staff_key] = [];
            }
            if (!isset($staff_attendance_lookup[$staff_key][$date_key])) {
                $staff_attendance_lookup[$staff_key][$date_key] = [];
            }
            $staff_attendance_lookup[$staff_key][$date_key][] = $a;
        }

        $days = cal_days_in_month(CAL_GREGORIAN, $month, $year);

        $html = $common_styles;
        $html .= '<div class="section-header">Enhanced Staff Attendance Report - ' . date('F Y', strtotime($month_input)) . '</div>';

        $html .= '<div style="margin-bottom: 20px;">
                    <div style="background: #f8f9fa; padding: 10px; border-radius: 5px; font-size: 9pt;">
                        <strong>Report Period:</strong> ' . date('F Y', strtotime($month_input)) . ' | 
                        <strong>Total Working Days:</strong> ' . $days . ' | 
                        <strong>Multi-Shift System Supported</strong>
                    </div>
                  </div>';

        $overall_staff_stats = [
            'total_staff' => 0,
            'total_present_days' => 0,
            'total_late_entries' => 0,
            'total_early_leaves' => 0,
            'total_overtime_hours' => 0
        ];

        while ($staff = $staff_result->fetch_assoc()) {
            $overall_staff_stats['total_staff']++;
            $staff_stats = [
                'present_days' => 0,
                'late_entries' => 0,
                'early_leaves' => 0,
                'total_hours' => 0,
                'shift1_hours' => 0,
                'shift2_hours' => 0
            ];

            $html .= '<div style="background: #e3f2fd; padding: 8px; margin: 15px 0; border-left: 4px solid #1976d2; font-weight: bold; font-size: 10pt;">
                        Staff: ' . htmlspecialchars($staff['name']) . ' - ' . htmlspecialchars($staff['role']) . '
                      </div>';

            // Show shift information
            $shift_info = [];
            if ($staff['shift1_in_time'] && $staff['shift1_out_time']) {
                $shift_info[] = 'Shift 1: ' . date('g:i A', strtotime($staff['shift1_in_time'])) . ' - ' . date('g:i A', strtotime($staff['shift1_out_time']));
            }
            if ($staff['shift2_in_time'] && $staff['shift2_out_time']) {
                $shift_info[] = 'Shift 2: ' . date('g:i A', strtotime($staff['shift2_in_time'])) . ' - ' . date('g:i A', strtotime($staff['shift2_out_time']));
            }
            
            if (!empty($shift_info)) {
                $html .= '<div style="font-size: 8pt; color: #666; margin-bottom: 10px;">' . implode(' | ', $shift_info) . '</div>';
            }

            $html .= '<table class="report-table" cellpadding="3" cellspacing="0" style="font-size: 7pt; margin-bottom: 15px;">';
            $html .= '<tr class="header-row">
                        <th width="8%">Date</th>
                        <th width="8%">Day</th>
                        <th width="10%">Shift 1 In</th>
                        <th width="10%">Shift 1 Out</th>
                        <th width="8%">S1 Duration</th>
                        <th width="10%">Shift 2 In</th>
                        <th width="10%">Shift 2 Out</th>
                        <th width="8%">S2 Duration</th>
                        <th width="8%">Total Hours</th>
                        <th width="8%">Status</th>
                        <th width="12%">Notes</th>
                      </tr>';

            for ($d = 1; $d <= $days; $d++) {
                $current_date = sprintf('%04d-%02d-%02d', $year, $month, $d);
                $date_obj = DateTime::createFromFormat('Y-m-d', $current_date);
                $day_name = $date_obj->format('D');
                $is_weekend = in_array($day_name, ['Sat', 'Sun']);

                $attendance_records = $staff_attendance_lookup[$staff['id']][$current_date] ?? [];

                $shift1_in = $shift1_out = $shift2_in = $shift2_out = '---';
                $shift1_duration = $shift2_duration = $total_duration = '---';
                $status = 'Absent';
                $notes = [];
                $row_class = 'status-absent';
                $daily_hours = 0;

                if (!empty($attendance_records)) {
                    $day_present = false;
                    
                    // Process attendance records for this date
                    foreach ($attendance_records as $record) {
                        // Handle shift-based attendance
                        if ($record['shift1_in']) {
                            $shift1_in = date('g:i A', strtotime($record['shift1_in']));
                            $day_present = true;
                        }
                        if ($record['shift1_out']) {
                            $shift1_out = date('g:i A', strtotime($record['shift1_out']));
                        }
                        if ($record['shift2_in']) {
                            $shift2_in = date('g:i A', strtotime($record['shift2_in']));
                            $day_present = true;
                        }
                        if ($record['shift2_out']) {
                            $shift2_out = date('g:i A', strtotime($record['shift2_out']));
                        }

                        // Fallback to legacy in_time/out_time if shift data not available
                        if (!$record['shift1_in'] && !$record['shift2_in'] && $record['in_time']) {
                            $shift1_in = date('g:i A', strtotime($record['in_time']));
                            $day_present = true;
                        }
                        if (!$record['shift1_out'] && !$record['shift2_out'] && $record['out_time']) {
                            $shift1_out = date('g:i A', strtotime($record['out_time']));
                        }
                    }

                    if ($day_present) {
                        $staff_stats['present_days']++;
                        $status = 'Present';
                        $row_class = 'status-present';

                        // Calculate shift 1 duration
                        if ($shift1_in !== '---' && $shift1_out !== '---') {
                            $s1_in_time = $attendance_records[0]['shift1_in'] ?? $attendance_records[0]['in_time'];
                            $s1_out_time = $attendance_records[0]['shift1_out'] ?? $attendance_records[0]['out_time'];
                            
                            if ($s1_in_time && $s1_out_time) {
                                $duration = calculateTimeDifference($s1_in_time, $s1_out_time);
                                if ($duration) {
                                    $shift1_duration = $duration['formatted'];
                                    $daily_hours += $duration['total_minutes'];
                                    $staff_stats['shift1_hours'] += $duration['total_minutes'];
                                }
                            }
                        }

                        // Calculate shift 2 duration
                        if ($shift2_in !== '---' && $shift2_out !== '---') {
                            $s2_in_time = $attendance_records[0]['shift2_in'];
                            $s2_out_time = $attendance_records[0]['shift2_out'];
                            
                            if ($s2_in_time && $s2_out_time) {
                                $duration = calculateTimeDifference($s2_in_time, $s2_out_time);
                                if ($duration) {
                                    $shift2_duration = $duration['formatted'];
                                    $daily_hours += $duration['total_minutes'];
                                    $staff_stats['shift2_hours'] += $duration['total_minutes'];
                                }
                            }
                        }

                        // Calculate total daily hours
                        if ($daily_hours > 0) {
                            $total_hours = floor($daily_hours / 60);
                            $total_minutes = $daily_hours % 60;
                            $total_duration = sprintf('%dh %02dm', $total_hours, $total_minutes);
                            $staff_stats['total_hours'] += $daily_hours;
                        }

                        // Analyze attendance patterns for lateness
                        if ($staff['shift1_in_time'] && $shift1_in !== '---') {
                            $expected_time = $current_date . ' ' . $staff['shift1_in_time'];
                            $actual_time = $attendance_records[0]['shift1_in'] ?? $attendance_records[0]['in_time'];
                            if ($actual_time && strtotime($actual_time) > strtotime($expected_time) + (15 * 60)) {
                                $late_minutes = round((strtotime($actual_time) - strtotime($expected_time)) / 60);
                                $notes[] = 'S1 Late (' . $late_minutes . 'min)';
                                $staff_stats['late_entries']++;
                                $row_class = 'status-late';
                            }
                        }

                        if ($staff['shift2_in_time'] && $shift2_in !== '---') {
                            $expected_time = $current_date . ' ' . $staff['shift2_in_time'];
                            $actual_time = $attendance_records[0]['shift2_in'];
                            if ($actual_time && strtotime($actual_time) > strtotime($expected_time) + (15 * 60)) {
                                $late_minutes = round((strtotime($actual_time) - strtotime($expected_time)) / 60);
                                $notes[] = 'S2 Late (' . $late_minutes . 'min)';
                                $staff_stats['late_entries']++;
                                if ($row_class !== 'status-late') $row_class = 'status-late';
                            }
                        }

                        // Check for early leaves
                        if ($staff['shift1_out_time'] && $shift1_out !== '---') {
                            $expected_time = $current_date . ' ' . $staff['shift1_out_time'];
                            $actual_time = $attendance_records[0]['shift1_out'] ?? $attendance_records[0]['out_time'];
                            if ($actual_time && strtotime($actual_time) < strtotime($expected_time) - (15 * 60)) {
                                $early_minutes = round((strtotime($expected_time) - strtotime($actual_time)) / 60);
                                $notes[] = 'S1 Early (' . $early_minutes . 'min)';
                                $staff_stats['early_leaves']++;
                            }
                        }

                        if ($staff['shift2_out_time'] && $shift2_out !== '---') {
                            $expected_time = $current_date . ' ' . $staff['shift2_out_time'];
                            $actual_time = $attendance_records[0]['shift2_out'];
                            if ($actual_time && strtotime($actual_time) < strtotime($expected_time) - (15 * 60)) {
                                $early_minutes = round((strtotime($expected_time) - strtotime($actual_time)) / 60);
                                $notes[] = 'S2 Early (' . $early_minutes . 'min)';
                                $staff_stats['early_leaves']++;
                            }
                        }

                        // Check for incomplete shifts
                        if ($shift1_in !== '---' && $shift1_out === '---') {
                            $notes[] = 'S1 No checkout';
                        }
                        if ($shift2_in !== '---' && $shift2_out === '---') {
                            $notes[] = 'S2 No checkout';
                        }

                        // Check for overtime (more than 9 hours per day)
                        if ($daily_hours > 540) { // 9 hours = 540 minutes
                            $overtime_hours = ($daily_hours - 540) / 60;
                            $notes[] = 'OT: ' . round($overtime_hours, 1) . 'h';
                        }
                    }
                }

                $weekend_style = $is_weekend ? 'border-left: 3px solid #ffc107;' : '';
                $html .= '<tr class="data-row ' . $row_class . '" style="' . $weekend_style . '">
                            <td class="text-center">' . $d . '</td>
                            <td class="text-center">' . $day_name . '</td>
                            <td class="text-center"><strong>' . $shift1_in . '</strong></td>
                            <td class="text-center"><strong>' . $shift1_out . '</strong></td>
                            <td class="text-center">' . $shift1_duration . '</td>
                            <td class="text-center"><strong>' . $shift2_in . '</strong></td>
                            <td class="text-center"><strong>' . $shift2_out . '</strong></td>
                            <td class="text-center">' . $shift2_duration . '</td>
                            <td class="text-center"><strong>' . $total_duration . '</strong></td>
                            <td class="text-center"><strong>' . $status . '</strong></td>
                            <td style="font-size: 6pt;">' . implode(', ', $notes) . '</td>
                          </tr>';
            }

            // Staff member summary
            $attendance_rate = $days > 0 ? round(($staff_stats['present_days'] / $days) * 100) : 0;
            $avg_hours_per_day = $staff_stats['present_days'] > 0 ? round($staff_stats['total_hours'] / $staff_stats['present_days'] / 60, 1) : 0;
            $total_hours = round($staff_stats['total_hours'] / 60, 1);
            $shift1_total_hours = round($staff_stats['shift1_hours'] / 60, 1);
            $shift2_total_hours = round($staff_stats['shift2_hours'] / 60, 1);

            $html .= '<tr class="summary-row">
                        <td colspan="11" style="padding: 8px; font-size: 8pt;">
                            <strong>' . htmlspecialchars($staff['name']) . ' Summary:</strong> 
                            Present: <span class="positive-amount">' . $staff_stats['present_days'] . '/' . $days . ' (' . $attendance_rate . '%)</span> | 
                            Total Hours: <span class="positive-amount">' . $total_hours . 'h</span> | 
                            Shift 1: <span class="positive-amount">' . $shift1_total_hours . 'h</span> | 
                            Shift 2: <span class="positive-amount">' . $shift2_total_hours . 'h</span> | 
                            Late: <span class="warning-amount">' . $staff_stats['late_entries'] . '</span> | 
                            Early Leave: <span class="warning-amount">' . $staff_stats['early_leaves'] . '</span> | 
                            Avg Hours/Day: <strong>' . $avg_hours_per_day . 'h</strong>
                        </td>
                      </tr>';
            $html .= '</table>';

            // Update overall stats
            $overall_staff_stats['total_present_days'] += $staff_stats['present_days'];
            $overall_staff_stats['total_late_entries'] += $staff_stats['late_entries'];
            $overall_staff_stats['total_early_leaves'] += $staff_stats['early_leaves'];
            $overall_staff_stats['total_overtime_hours'] += max(0, ($staff_stats['total_hours'] - ($staff_stats['present_days'] * 480)) / 60); // 8 hours = 480 minutes standard
        }

        // Overall staff summary
        $overall_attendance_rate = $overall_staff_stats['total_staff'] > 0 && $days > 0 ? 
            round(($overall_staff_stats['total_present_days'] / ($overall_staff_stats['total_staff'] * $days)) * 100) : 0;

        $html .= '<div class="section-header">Overall Staff Attendance Summary</div>';
        $html .= '<table class="report-table" cellpadding="8" cellspacing="0" style="font-size: 10pt;">';
        $html .= '<tr style="background-color: #e8f5e9;">
                    <td width="50%"><strong>Total Staff Members</strong></td>
                    <td width="50%" class="text-right positive-amount"><strong>' . $overall_staff_stats['total_staff'] . '</strong></td>
                  </tr>';
        $html .= '<tr style="background-color: #e3f2fd;">
                    <td><strong>Overall Attendance Rate</strong></td>
                    <td class="text-right" style="color: #1976d2;"><strong>' . $overall_attendance_rate . '%</strong></td>
                  </tr>';
        $html .= '<tr style="background-color: #fff3e0;">
                    <td><strong>Total Late Entries</strong></td>
                    <td class="text-right warning-amount"><strong>' . $overall_staff_stats['total_late_entries'] . '</strong></td>
                  </tr>';
        $html .= '<tr style="background-color: #ffebee;">
                    <td><strong>Total Early Leaves</strong></td>
                    <td class="text-right warning-amount"><strong>' . $overall_staff_stats['total_early_leaves'] . '</strong></td>
                  </tr>';
        $html .= '<tr style="background-color: #f3e5f5;">
                    <td><strong>Total Overtime Hours</strong></td>
                    <td class="text-right" style="color: #7b1fa2;"><strong>' . round($overall_staff_stats['total_overtime_hours'], 1) . 'h</strong></td>
                  </tr>';
        $html .= '</table>';

        // Legend for staff attendance
        $html .= '<br/><div style="background: #f8f9fa; padding: 15px; border-radius: 5px; font-size: 8pt;">
                    <strong>Legend:</strong> 
                    <span class="status-present" style="padding: 2px 4px; margin: 0 5px;">Present</span> | 
                    <span class="status-late" style="padding: 2px 4px; margin: 0 5px;">Late Entry</span> | 
                    <span class="status-absent" style="padding: 2px 4px; margin: 0 5px;">Absent</span> | 
                    <span style="border-left: 3px solid #ffc107; padding-left: 5px; margin: 0 5px;">Weekend Days</span><br/>
                    <strong>Notes:</strong> S1/S2 = Shift 1/2, OT = Overtime (>9h/day), Late/Early threshold: 15 minutes, Duration calculated from actual check-in/check-out times
                  </div>';

        $pdf->writeHTML($html, true, false, true, false, '');
        $stmt_staff->close();
        $stmt_att->close();
        break;

    case 'due_report':
        // Branch-level Due Report
        $pdf->setReportTitle('Due Report - Outstanding Member Dues');
        $pdf->AddPage();

        $html = $common_styles;
        $html .= '<div class="section-header">Outstanding Dues Report - ' . htmlspecialchars($pool_name) . '</div>';
        $html .= '<div style="text-align: center; margin: 10px 0; font-size: 10pt; color: #6c757d;">
                    Report Generated: ' . date('d M Y \a\t g:i A') . '
                  </div>';

        $html .= '<table class="report-table" cellpadding="5" cellspacing="0">';
        $html .= '<tr class="header-row">
                    <th width="12%">Member ID</th>
                    <th width="25%">Member Name</th>
                    <th width="15%">Contact</th>
                    <th width="15%">Plan Type</th>
                    <th width="12%">End Date</th>
                    <th width="12%">Due Amount (Rs)</th>
                    <th width="9%">Days Overdue</th>
                  </tr>';

        $total_due = 0;
        $count = 0;
        $stmt_due = $conn->prepare("SELECT member_id, name, contact, plan, end_date, remaining_fee FROM members WHERE pool_id = ? AND remaining_fee > 0 ORDER BY remaining_fee DESC, end_date ASC");
        if ($stmt_due) {
            $stmt_due->bind_param("i", $pool_id);
            $stmt_due->execute();
            $res_due = $stmt_due->get_result();
            if ($res_due->num_rows == 0) {
                $html .= '<tr class="data-row"><td colspan="7" class="text-center" style="padding: 20px; color: #28a745;">No outstanding dues found.</td></tr>';
            } else {
                while ($drow = $res_due->fetch_assoc()) {
                    $count++;
                    $due_amt = (float)$drow['remaining_fee'];
                    $end_dt = $drow['end_date'];
                    $days_overdue = 0;
                    $priority_class = '';

                    if (!empty($end_dt) && strtotime($end_dt) < time()) {
                        $days_overdue = (int)floor((time() - strtotime($end_dt)) / 86400);
                        if ($days_overdue > 60) {
                            $priority_class = 'background-color: #ffebee;';
                        } elseif ($days_overdue > 30) {
                            $priority_class = 'background-color: #fff3e0;';
                        } else {
                            $priority_class = 'background-color: #f3e5f5;';
                        }
                    }

                    $total_due += $due_amt;

                    $urgency_text = $days_overdue > 60 ? 'High' : ($days_overdue > 30 ? 'Medium' : 'Low');

                    $html .= '<tr class="data-row" style="' . $priority_class . '">
                                <td class="text-center"><strong>' . htmlspecialchars($drow['member_id']) . '</strong></td>
                                <td>' . htmlspecialchars($drow['name']) . '</td>
                                <td>' . htmlspecialchars($drow['contact']) . '</td>
                                <td><span style="background: #e1f5fe; padding: 2px 6px; border-radius: 12px; font-size: 8pt;">' . htmlspecialchars($drow['plan']) . '</span></td>
                                <td class="text-center">' . (!empty($end_dt) ? date('d M Y', strtotime($end_dt)) : '-') . '</td>
                                <td class="text-right negative-amount"><strong>Rs ' . number_format($due_amt, 2) . '</strong></td>
                                <td class="text-center"><strong>' . $days_overdue . '</strong> (' . $urgency_text . ')</td>
                              </tr>';
                }
            }
            $stmt_due->close();
        } else {
            $html .= '<tr class="data-row"><td colspan="7" class="text-center" style="padding: 20px; color: #dc3545;">Unable to generate due report. Please try again.</td></tr>';
        }

        // Summary
        $html .= '<tr class="summary-row">
                    <td colspan="5" class="text-right" style="padding: 10px;"><strong>Total Outstanding Amount</strong></td>
                    <td class="text-right negative-amount" style="font-size: 12pt;"><strong>Rs ' . number_format($total_due, 2) . '</strong></td>
                    <td class="text-center" style="font-weight: bold;">' . $count . ' Members</td>
                  </tr>';
        $html .= '</table>';

        // Priority legend
        if ($count > 0) {
            $html .= '<br/><div style="background: #f8f9fa; padding: 15px; border-radius: 8px; border-left: 4px solid #007bff;">
                        <h4 style="margin: 0 0 10px 0; color: #495057;">Priority Legend</h4>
                        <div style="display: flex; justify-content: space-between; font-size: 9pt;">
                            <span>High: >60 days overdue</span>
                            <span>Medium: 30-60 days overdue</span>
                            <span>Low: <30 days overdue</span>
                        </div>
                      </div>';
        }

        $pdf->writeHTML($html, true, false, true, false, '');
        break;

    default:
        die("Invalid report type selected.");
}

// Clean (erase) the output buffer and turn off output buffering
ob_end_clean();

// Close and output PDF document
$filename = $report_type . '_report_' . preg_replace('/[^a-zA-Z0-9_\-]/', '_', $pool_name) . '_' . date('Y-m-d') . '.pdf';
$pdf->Output($filename, 'I');

// Close DB connection and exit
$conn->close();
exit;