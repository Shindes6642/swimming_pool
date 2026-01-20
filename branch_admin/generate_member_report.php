<?php
// Start output buffering and session
ob_start();
session_start();

// Security check
if (!isset($_SESSION["loggedin"]) || $_SESSION["loggedin"] !== true || $_SESSION["role"] !== "branch_admin") {
    die("Access Denied. Please login as branch admin.");
}

// Include required files
require_once __DIR__ . '/../tcpdf/tcpdf.php';
require_once __DIR__ . '/../includes/db.php';

// Validate request
if (!isset($_GET['month'])) {
    die("Unauthorized Access or Invalid Request.");
}

$pool_id = $_SESSION['pool_id'];
$month_year = $_GET['month']; // e.g., '2025-07'

// Validate month format
if (!preg_match('/^\d{4}-\d{2}$/', $month_year)) {
    die("Invalid month format. Expected YYYY-MM.");
}

list($year, $month) = explode('-', $month_year);

// Validate year and month ranges
if ($year < 2020 || $year > 2030 || $month < 1 || $month > 12) {
    die("Invalid year or month provided.");
}

// --- Fetch Branch Details (including logo) ---
$branch_query = $conn->prepare("SELECT name, logo_path FROM swimming_pools WHERE id = ?");
if (!$branch_query) {
    die("Database error: " . $conn->error);
}
$branch_query->bind_param("i", $pool_id);
$branch_query->execute();
$branch_result = $branch_query->get_result();
$branch_data = $branch_result->fetch_assoc();
$branch_query->close();

if (!$branch_data) {
    die("Branch not found.");
}

$branch_name = $branch_data['name'] ?? 'Branch';
$branch_logo = !empty($branch_data['logo_path']) ? '../' . ltrim($branch_data['logo_path'], '/') : '';

// Fetch all members of the branch
$members_query = $conn->prepare("SELECT id, name FROM members WHERE pool_id = ? ORDER BY name");
if (!$members_query) {
    die("Database error: " . $conn->error);
}
$members_query->bind_param("i", $pool_id);
$members_query->execute();
$members_result = $members_query->get_result();
$members = $members_result->fetch_all(MYSQLI_ASSOC);
$members_query->close();

// Fetch all attendance records for the selected month
$attendance_query = $conn->prepare(
    "SELECT member_id, DAY(date) as day 
     FROM attendance 
     WHERE pool_id = ? AND YEAR(date) = ? AND MONTH(date) = ?"
);
if (!$attendance_query) {
    die("Database error: " . $conn->error);
}
$attendance_query->bind_param("iii", $pool_id, $year, $month);
$attendance_query->execute();
$attendance_result = $attendance_query->get_result();
$attendance_data = [];
while ($row = $attendance_result->fetch_assoc()) {
    $attendance_data[$row['member_id']][] = $row['day'];
}
$attendance_query->close();

// Calculate statistics
$total_members = count($members);
$days_in_month = cal_days_in_month(CAL_GREGORIAN, $month, $year);
$total_possible_attendances = $total_members * $days_in_month;
$total_actual_attendances = 0;
foreach ($attendance_data as $member_attendances) {
    $total_actual_attendances += count($member_attendances);
}
$overall_attendance_percentage = $total_possible_attendances > 0 ?
    round(($total_actual_attendances / $total_possible_attendances) * 100, 2) : 0;

// --- PDF Generation ---
class MYPDF extends TCPDF
{
    private $branchName;
    private $branchLogo;
    private $monthYear;
    private $statistics;

    public function setBranchInfo($name, $logo, $monthYear, $stats)
    {
        $this->branchName = $name;
        $this->branchLogo = $logo;
        $this->monthYear = $monthYear;
        $this->statistics = $stats;
    }

    public function Header()
    {
        // Header background
        $this->SetFillColor(240, 248, 255); // Light blue background
        $this->Rect(0, 0, $this->getPageWidth(), 50, 'F');

        // Logo
        if (!empty($this->branchLogo) && file_exists($this->branchLogo)) {
            $this->Image($this->branchLogo, 15, 10, 20, 20, '', '', '', false, 300, '', false, false, 0, false, false, false);
        }

        // Main Title
        $this->SetFont('helvetica', 'B', 18);
        $this->SetTextColor(25, 25, 112); // Dark blue
        $this->SetXY(50, 12);
        $this->Cell(0, 8, 'Monthly Member Attendance Report', 0, 1, 'L');

        // Branch Name
        $this->SetFont('helvetica', 'B', 14);
        $this->SetTextColor(70, 130, 180); // Steel blue
        $this->SetXY(50, 22);
        $this->Cell(0, 6, $this->branchName, 0, 1, 'L');

        // Month/Year
        $this->SetFont('helvetica', '', 12);
        $this->SetTextColor(105, 105, 105); // Dim gray
        $this->SetXY(50, 30);
        $this->Cell(0, 6, 'Report Period: ' . date('F Y', strtotime($this->monthYear . '-01')), 0, 1, 'L');

        // Generation Date
        $this->SetFont('helvetica', 'I', 9);
        $this->SetXY(50, 37);
        $this->Cell(0, 5, 'Generated on: ' . date('F j, Y \a\t g:i A'), 0, 1, 'L');

        // Statistics Box
        if ($this->statistics) {
            $this->SetFillColor(248, 249, 250); // Very light gray
            $this->SetDrawColor(220, 220, 220); // Light gray border
            $this->Rect($this->getPageWidth() - 85, 10, 70, 30, 'DF');

            $this->SetFont('helvetica', 'B', 10);
            $this->SetTextColor(52, 58, 64); // Dark gray
            $this->SetXY($this->getPageWidth() - 82, 14);
            $this->Cell(0, 5, 'Quick Statistics', 0, 1, 'L');

            $this->SetFont('helvetica', '', 8);
            $this->SetTextColor(73, 80, 87); // Medium gray
            $this->SetXY($this->getPageWidth() - 82, 20);
            $this->Cell(0, 4, 'Total Members: ' . $this->statistics['total_members'], 0, 1, 'L');
            $this->SetXY($this->getPageWidth() - 82, 24);
            $this->Cell(0, 4, 'Days in Month: ' . $this->statistics['days_in_month'], 0, 1, 'L');
            $this->SetXY($this->getPageWidth() - 82, 28);
            $this->Cell(0, 4, 'Overall Attendance: ' . $this->statistics['attendance_rate'] . '%', 0, 1, 'L');
            $this->SetXY($this->getPageWidth() - 82, 32);
            $this->Cell(0, 4, 'Total Present Days: ' . $this->statistics['total_present'], 0, 1, 'L');
        }

        $this->SetTextColor(0, 0, 0); // Reset to black
        $this->Ln(8);
    }

    public function Footer()
    {
        $this->SetY(-20);

        // Footer background
        $this->SetFillColor(248, 249, 250);
        $this->Rect(0, $this->GetY() - 5, $this->getPageWidth(), 25, 'F');

        // Footer line
        $this->SetDrawColor(220, 220, 220);
        $this->Line(15, $this->GetY() - 2, $this->getPageWidth() - 15, $this->GetY() - 2);

        $this->SetFont('helvetica', 'I', 8);
        $this->SetTextColor(108, 117, 125);

        // Left side - System info
        $this->SetXY(15, $this->GetY());
        $this->Cell(0, 10, 'Swimming Pool Management System', 0, 0, 'L');

        // Center - Legend
        $legend_x = ($this->getPageWidth() / 2) - 30;
        $this->SetXY($legend_x, $this->GetY());
        $this->SetFont('helvetica', 'B', 8);
        $this->Cell(0, 5, 'Legend: ', 0, 1, 'L');
        $this->SetXY($legend_x, $this->GetY() + 2);
        $this->SetFont('helvetica', '', 7);
        $this->SetTextColor(0, 128, 0);
        $this->Cell(8, 3, 'P', 1, 0, 'C');
        $this->SetTextColor(108, 117, 125);
        $this->Cell(15, 3, ' Present', 0, 0, 'L');
        $this->SetTextColor(220, 53, 69);
        $this->Cell(8, 3, 'A', 1, 0, 'C');
        $this->SetTextColor(108, 117, 125);
        $this->Cell(15, 3, ' Absent', 0, 0, 'L');

        // Right side - Page number
        $this->SetXY($this->getPageWidth() - 50, $this->GetY() - 5);
        $this->SetTextColor(108, 117, 125);
        $this->SetFont('helvetica', '', 8);
        $this->Cell(0, 10, 'Page ' . $this->getAliasNumPage() . ' of ' . $this->getAliasNbPages(), 0, 0, 'R');

        $this->SetTextColor(0, 0, 0); // Reset to black
    }
}

// Initialize PDF
$pdf = new MYPDF('L', PDF_UNIT, 'A4', true, 'UTF-8', false);
$pdf->SetCreator('Swimming Pool Management System');
$pdf->SetTitle('Member Attendance Report - ' . date('F Y', strtotime($month_year . '-01')));
$pdf->SetSubject('Monthly Attendance Report');
$pdf->SetKeywords('attendance, swimming, members, report');

// Set margins - increased top margin for enhanced header
$pdf->SetMargins(15, 58, 15);
$pdf->SetAutoPageBreak(true, 25);

// Pass statistics to PDF
$statistics = [
    'total_members' => $total_members,
    'days_in_month' => $days_in_month,
    'attendance_rate' => $overall_attendance_percentage,
    'total_present' => $total_actual_attendances
];

$pdf->setBranchInfo($branch_name, $branch_logo, $month_year, $statistics);
$pdf->AddPage();

// --- Enhanced Table Generation ---

// Calculate proper column widths based on page width
$page_width = $pdf->getPageWidth() - 30; // Account for margins
$name_width = 60; // Fixed width for member name
$total_width = 25; // Fixed width for total column
$available_width = $page_width - $name_width - $total_width;
$day_width = $available_width / $days_in_month;

// Ensure minimum day column width
if ($day_width < 8) {
    $day_width = 8;
}

// Start table HTML
$html = '<style>
    .attendance-table {
        border-collapse: collapse;
        width: 100%;
        font-family: helvetica;
    }
    .header-cell {
        background: linear-gradient(135deg, #4facfe 0%, #00f2fe 100%);
        color: white;
        font-weight: bold;
        text-align: center;
        font-size: 7pt;
        padding: 4px 2px;
        border: 1px solid #0066cc;
        vertical-align: middle;
    }
    .member-name-cell {
        background-color: #f8f9fa;
        font-weight: bold;
        font-size: 8pt;
        padding: 4px 6px;
        border: 1px solid #dee2e6;
        vertical-align: middle;
        text-align: left;
    }
    .day-cell-present {
        background-color: #d4edda;
        color: #155724;
        font-weight: bold;
        text-align: center;
        font-size: 7pt;
        padding: 3px;
        border: 1px solid #c3e6cb;
    }
    .day-cell-absent {
        background-color: #f8d7da;
        color: #721c24;
        text-align: center;
        font-size: 7pt;
        padding: 3px;
        border: 1px solid #f5c6cb;
    }
    .total-cell {
        background-color: #e2e3e5;
        font-weight: bold;
        text-align: center;
        font-size: 8pt;
        padding: 4px;
        border: 1px solid #ced4da;
    }
    .weekend-day {
        background-color: #fff3cd !important;
        border-color: #ffeaa7 !important;
    }
</style>';

$html .= '<table class="attendance-table" cellpadding="0" cellspacing="0">';

// Table Header
$html .= '<thead><tr>';
$html .= '<th class="header-cell" width="' . $name_width . '">Member Name</th>';

for ($i = 1; $i <= $days_in_month; $i++) {
    $date = DateTime::createFromFormat('Y-m-d', $year . '-' . sprintf('%02d', $month) . '-' . sprintf('%02d', $i));
    $day_name = $date->format('D');
    $weekend_class = (in_array($day_name, ['Sat', 'Sun'])) ? ' weekend-day' : '';

    $html .= '<th class="header-cell' . $weekend_class . '" width="' . $day_width . '">';
    $html .= '<div style="font-size: 8pt;">' . $i . '</div>';
    $html .= '<div style="font-size: 5pt; color: #e6f3ff;">' . $day_name . '</div>';
    $html .= '</th>';
}
$html .= '<th class="header-cell" width="' . $total_width . '">Total<br/><span style="font-size: 5pt;">Days</span></th>';
$html .= '</tr></thead>';

// Table Body
$html .= '<tbody>';
$row_counter = 0;
foreach ($members as $member) {
    $row_counter++;
    $row_bg = ($row_counter % 2 == 0) ? 'background-color: #ffffff;' : 'background-color: #fafafa;';

    $html .= '<tr style="' . $row_bg . '">';

    // Member name with improved styling
    $member_name = htmlspecialchars($member['name']);
    if (strlen($member_name) > 20) {
        $member_name = substr($member_name, 0, 17) . '...';
    }
    $html .= '<td class="member-name-cell">';
    $html .= '<div style="font-weight: bold; color: #495057;">' . $member_name . '</div>';
    $html .= '</td>';

    // Daily attendance
    $total_days = 0;
    for ($day = 1; $day <= $days_in_month; $day++) {
        $date = DateTime::createFromFormat('Y-m-d', $year . '-' . sprintf('%02d', $month) . '-' . sprintf('%02d', $day));
        $day_name = $date->format('D');
        $is_weekend = in_array($day_name, ['Sat', 'Sun']);

        $is_present = isset($attendance_data[$member['id']]) && in_array($day, $attendance_data[$member['id']]);

        if ($is_present) {
            $cell_class = 'day-cell-present';
            $cell_content = '<strong>●</strong>'; // Use bullet instead of P for better visual
            $total_days++;
        } else {
            $cell_class = 'day-cell-absent';
            $cell_content = '○'; // Empty circle for absent
        }

        if ($is_weekend) {
            $cell_class .= ' weekend-day';
        }

        $html .= '<td class="' . $cell_class . '">' . $cell_content . '</td>';
    }

    // Total column with percentage
    $attendance_percentage = $days_in_month > 0 ? round(($total_days / $days_in_month) * 100) : 0;
    $percentage_color = $attendance_percentage >= 80 ? '#28a745' : ($attendance_percentage >= 60 ? '#ffc107' : '#dc3545');

    $html .= '<td class="total-cell">';
    $html .= '<div style="font-size: 10pt; color: ' . $percentage_color . ';">' . $total_days . '</div>';
    $html .= '<div style="font-size: 6pt; color: #6c757d;">(' . $attendance_percentage . '%)</div>';
    $html .= '</td>';

    $html .= '</tr>';
}
$html .= '</tbody></table>';

// Add summary section
$html .= '<div style="margin-top: 20px; padding: 15px; background-color: #f8f9fa; border-radius: 5px; border-left: 4px solid #007bff;">';
$html .= '<h4 style="color: #495057; margin: 0 0 10px 0; font-size: 12pt;">Monthly Summary</h4>';
$html .= '<table style="width: 100%; font-size: 9pt;">';
$html .= '<tr>';
$html .= '<td><strong>Total Members:</strong> ' . $total_members . '</td>';
$html .= '<td><strong>Days in Month:</strong> ' . $days_in_month . '</td>';
$html .= '<td><strong>Possible Attendances:</strong> ' . $total_possible_attendances . '</td>';
$html .= '</tr>';
$html .= '<tr>';
$html .= '<td><strong>Actual Attendances:</strong> ' . $total_actual_attendances . '</td>';
$html .= '<td><strong>Overall Rate:</strong> <span style="color: #007bff;">' . $overall_attendance_percentage . '%</span></td>';
$html .= '<td><strong>Report Generated:</strong> ' . date('M j, Y') . '</td>';
$html .= '</tr>';
$html .= '</table>';
$html .= '</div>';

// Write HTML to PDF
$pdf->writeHTML($html, true, false, true, false, '');

// Output the PDF
$filename = 'attendance_report_' . preg_replace('/[^a-zA-Z0-9_\-]/', '_', $branch_name) . '_' . $month_year . '.pdf';
ob_end_clean();
$pdf->Output($filename, 'I');

$conn->close();
