<?php
// Start output buffering
ob_start();

// Bootstrap session, config, DB connection and security
require_once __DIR__ . '/header.php';
require_once __DIR__ . '/../includes/db.php';
require_once __DIR__ . '/../tcpdf/tcpdf.php';

// Ensure DB connection uses utf8mb4
if (isset($conn) && method_exists($conn, 'set_charset')) {
    $conn->set_charset('utf8mb4');
}

// Security & Input Validation
if ($_SERVER['REQUEST_METHOD'] !== 'POST' || empty($_POST['report_type']) || empty($_POST['staff_id'])) {
    die("Invalid Report Request. Please use the form on the staff's profile page.");
}

$pool_id = $_SESSION['pool_id'];
$staff_pk_id = (int)$_POST['staff_id'];
$report_type = $_POST['report_type'];
$start_date = $_POST['start_date'];
$end_date = $_POST['end_date'];

// Enhanced Staff and Branch Details Query
$data_sql = "SELECT 
                s.id, s.name as staff_name, s.role, s.salary, s.barcode, s.mobile_number, 
                s.gender, s.username, s.address, s.created_at, s.late_cut,
                bt1_in.batch_name as shift1_in_name, bt1_in.time as shift1_in_time,
                bt1_out.batch_name as shift1_out_name, bt1_out.time as shift1_out_time,
                bt2_in.batch_name as shift2_in_name, bt2_in.time as shift2_in_time,
                bt2_out.batch_name as shift2_out_name, bt2_out.time as shift2_out_time,
                p.name as pool_name, p.logo_path
             FROM staff s
             JOIN swimming_pools p ON s.pool_id = p.id
             LEFT JOIN batch_timings bt1_in ON s.shift1_in_id = bt1_in.id
             LEFT JOIN batch_timings bt1_out ON s.shift1_out_id = bt1_out.id
             LEFT JOIN batch_timings bt2_in ON s.shift2_in_id = bt2_in.id
             LEFT JOIN batch_timings bt2_out ON s.shift2_out_id = bt2_out.id
             WHERE s.id = ? AND s.pool_id = ?";

$stmt = $conn->prepare($data_sql);
if (!$stmt) {
    die("Database error: " . $conn->error);
}
$stmt->bind_param("ii", $staff_pk_id, $pool_id);
$stmt->execute();
$result = $stmt->get_result();
if ($result->num_rows === 0) {
    die("Staff member not found or you do not have permission to view this report.");
}
$staff_data = $result->fetch_assoc();
$stmt->close();

// Helper Functions
function calculateTimeDifference($start_time, $end_time)
{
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

function analyzeAttendancePattern($dates)
{
    if (empty($dates)) return [];

    $dayOfWeekCount = array_fill(0, 7, 0);
    $monthlyCount = [];

    foreach ($dates as $date) {
        $dayOfWeek = date('w', strtotime($date));
        $dayOfWeekCount[$dayOfWeek]++;

        $month = date('Y-m', strtotime($date));
        $monthlyCount[$month] = ($monthlyCount[$month] ?? 0) + 1;
    }

    $dayNames = ['Sunday', 'Monday', 'Tuesday', 'Wednesday', 'Thursday', 'Friday', 'Saturday'];
    $preferredDay = $dayNames[array_keys($dayOfWeekCount, max($dayOfWeekCount))[0]];

    return [
        'preferred_day' => $preferredDay,
        'day_distribution' => array_combine($dayNames, $dayOfWeekCount),
        'monthly_distribution' => $monthlyCount,
        'most_active_month' => !empty($monthlyCount) ? array_keys($monthlyCount, max($monthlyCount))[0] : 'N/A'
    ];
}

// Enhanced PDF Class with header only on first page
class StaffReportPDF extends TCPDF
{
    private $reportTitle = 'Comprehensive Staff Report';
    private $branchName = 'Branch';
    private $branchLogo = '';
    private $isFirstPage = true;

    public function setReportTitle($title)
    {
        $this->reportTitle = $title;
    }
    public function setBranchName($name)
    {
        $this->branchName = $name;
    }
    public function setBranchLogo($logoPath)
    {
        $this->branchLogo = $logoPath;
    }

    public function Header()
    {
        // Only show header on first page
        if (!$this->isFirstPage) {
            return;
        }

        // Professional header with gradient effect
        $this->SetFillColor(248, 249, 250);
        $this->Rect(10, 5, 190, 40, 'F');
        $this->SetDrawColor(200, 200, 200);
        $this->Rect(10, 5, 190, 40);

        // Logo
        if (!empty($this->branchLogo) && file_exists($this->branchLogo)) {
            $this->Image($this->branchLogo, 15, 8, 25, 25, '', '', '', false, 300, '', false, false, 0, false, false, false);
        }

        // Branch name - professional blue
        $this->SetFont('helvetica', 'B', 18);
        $this->SetTextColor(41, 128, 185);
        $this->SetXY(45, 10);
        $this->Cell(0, 8, $this->branchName, 0, 1, 'L');

        // Subtitle
        $this->SetFont('helvetica', '', 9);
        $this->SetTextColor(120, 120, 120);
        $this->SetXY(45, 18);
        $this->Cell(0, 5, 'Swimming Pool Management System', 0, 1, 'L');

        // Report title - centered
        $this->SetFont('helvetica', 'B', 14);
        $this->SetTextColor(52, 73, 94);
        $this->SetXY(10, 30);
        $this->Cell(190, 8, $this->reportTitle, 0, 0, 'C');

        // Generated info - right aligned
        $this->SetFont('helvetica', '', 8);
        $this->SetTextColor(149, 165, 166);
        $this->SetXY(140, 8);
        $this->Cell(55, 4, 'Generated: ' . date('d M Y, H:i'), 0, 0, 'R');
        $this->SetXY(140, 12);
        $this->Cell(55, 4, 'Report ID: STAFF-' . date('YmdHis'), 0, 0, 'R');

        $this->SetTextColor(0, 0, 0);
    }

    public function AddPage($orientation = '', $format = '', $keepmargins = false, $tocpage = false)
    {
        parent::AddPage($orientation, $format, $keepmargins, $tocpage);
        $this->isFirstPage = false; // Mark that first page has been added
    }

    public function Footer()
    {
        $this->SetY(-20);
        $this->SetDrawColor(200, 200, 200);
        $this->Line(10, $this->GetY(), 200, $this->GetY());

        $this->SetY(-15);
        $this->SetFont('helvetica', '', 8);
        $this->SetTextColor(120, 120, 120);

        $this->SetX(10);
        $this->Cell(60, 5, 'Swimming Pool Management System', 0, 0, 'L');

        $this->SetX(70);
        $this->Cell(60, 5, 'Page ' . $this->getAliasNumPage() . ' of ' . $this->getAliasNbPages(), 0, 0, 'C');

        $this->SetX(140);
        $this->Cell(60, 5, date('d M Y'), 0, 0, 'R');

        $this->SetTextColor(0, 0, 0);
    }

    public function addStaffInfo()
    {
        $s = isset($GLOBALS['staff_data']) ? $GLOBALS['staff_data'] : [];

        $this->SetFillColor(41, 128, 185);
        $this->SetTextColor(255, 255, 255);
        $this->SetFont('helvetica', 'B', 11);
        $this->Cell(190, 7, 'STAFF INFORMATION', 0, 1, 'C', true);

        $this->SetTextColor(0, 0, 0);
        $this->SetFont('helvetica', '', 8.5);
        $this->SetFillColor(248, 249, 250);

        $this->Cell(95, 5, 'Name: ' . substr($s['staff_name'] ?? 'N/A', 0, 30), 1, 0, 'L', true);
        $this->Cell(95, 5, 'Staff ID: ' . ($s['id'] ?? 'N/A'), 1, 1, 'L', true);
        $this->Cell(95, 5, 'Contact: ' . ($s['mobile_number'] ?? 'N/A'), 1, 0, 'L', true);
        $this->Cell(95, 5, 'Gender: ' . ucfirst($s['gender'] ?? 'N/A'), 1, 1, 'L', true);
        $this->Cell(95, 5, 'Role: ' . substr($s['role'] ?? 'N/A', 0, 25), 1, 0, 'L', true);
        $this->Cell(95, 5, 'Username: ' . substr($s['username'] ?? 'N/A', 0, 25), 1, 1, 'L', true);

        $this->SetFillColor(230, 240, 250);
        $this->Cell(95, 5, 'Joined Date: ' . (isset($s['created_at']) ? date('d M Y', strtotime($s['created_at'])) : 'N/A'), 1, 0, 'L', true);
        $this->Cell(95, 5, 'Salary: Rs.' . number_format($s['salary'] ?? 0, 0), 1, 1, 'L', true);

        $this->SetFillColor(255, 248, 220);
        if (!empty($s['shift1_in_time']) && !empty($s['shift1_out_time'])) {
            $shift1_info = 'In: ' . date('g:i A', strtotime($s['shift1_in_time'] ?? '00:00:00')) . ' - Out: ' . date('g:i A', strtotime($s['shift1_out_time'] ?? '00:00:00'));
            $this->Cell(190, 5, 'Shift 1: ' . $shift1_info, 1, 1, 'L', true);
        }
        if (!empty($s['shift2_in_time']) && !empty($s['shift2_out_time'])) {
            $shift2_info = 'In: ' . date('g:i A', strtotime($s['shift2_in_time'] ?? '00:00:00')) . ' - Out: ' . date('g:i A', strtotime($s['shift2_out_time'] ?? '00:00:00'));
            $this->Cell(190, 5, 'Shift 2: ' . $shift2_info, 1, 1, 'L', true);
        }

        $this->SetFillColor(240, 255, 240);
        $this->Cell(95, 5, 'Barcode: ' . ($s['barcode'] ?? 'N/A'), 1, 0, 'L', true);
        $this->Cell(95, 5, 'Late Cut: Rs.' . number_format($s['late_cut'] ?? 0, 0), 1, 1, 'L', true);

        $this->Ln(6);
    }

    public function addReportPeriod($startDate, $endDate)
    {
        $this->SetFillColor(255, 243, 205);
        $this->SetFont('helvetica', 'B', 10);
        $this->Cell(190, 6, 'Report Period: ' . date('d M Y', strtotime($startDate)) . ' to ' . date('d M Y', strtotime($endDate)), 0, 1, 'C', true);

        $start_dt = new DateTime($startDate);
        $end_dt = new DateTime($endDate);
        $period_days = $end_dt->diff($start_dt)->days + 1;

        $this->SetFont('helvetica', '', 8);
        $this->SetFillColor(240, 248, 255);
        $this->Cell(190, 5, 'Duration: ' . $period_days . ' days | Weekdays: ' . $this->calculateWeekdays($startDate, $endDate) . ' | Weekends: ' . ($period_days - $this->calculateWeekdays($startDate, $endDate)), 0, 1, 'C', true);
        $this->Ln(4);
    }

    private function calculateWeekdays($startDate, $endDate)
    {
        $start = new DateTime($startDate);
        $end = new DateTime($endDate);
        $weekdays = 0;

        while ($start <= $end) {
            $dayOfWeek = $start->format('w');
            if ($dayOfWeek != 0 && $dayOfWeek != 6) {
                $weekdays++;
            }
            $start->add(new DateInterval('P1D'));
        }
        return $weekdays;
    }

    public function addStatisticsCards($stats)
    {
        $this->SetFont('helvetica', 'B', 10);
        $this->SetFillColor(52, 152, 219);
        $this->SetTextColor(255, 255, 255);
        $this->Cell(190, 7, 'SUMMARY STATISTICS', 0, 1, 'C', true);

        $this->SetTextColor(0, 0, 0);
        $this->SetFont('helvetica', '', 8);

        $card_width = 47;
        $colors = [
            [46, 204, 113],
            [241, 196, 15],
            [52, 152, 219],
            [155, 89, 182]
        ];

        $x_pos = 10;
        $y_start = $this->GetY();

        for ($i = 0; $i < 4 && $i < count($stats); $i++) {
            $this->SetFillColor($colors[$i][0], $colors[$i][1], $colors[$i][2]);
            $this->SetXY($x_pos, $y_start);
            $this->Cell($card_width, 20, '', 1, 0, 'C', true);

            $this->SetXY($x_pos + 2, $y_start + 2);
            $this->SetTextColor(255, 255, 255);
            $this->SetFont('helvetica', 'B', 7);
            $this->Cell($card_width - 4, 4, $stats[$i]['label'], 0, 0, 'C');

            $this->SetXY($x_pos + 2, $y_start + 7);
            $this->SetFont('helvetica', 'B', 12);
            $this->Cell($card_width - 4, 7, $stats[$i]['value'], 0, 0, 'C');

            $this->SetXY($x_pos + 2, $y_start + 14);
            $this->SetFont('helvetica', '', 6);
            $this->Cell($card_width - 4, 4, $stats[$i]['subtitle'], 0, 0, 'C');

            $x_pos += $card_width + 1;
        }

        $this->SetY($y_start + 22);
        $this->SetTextColor(0, 0, 0);
        $this->Ln(2);
    }
}

// PDF Initialization
$pdf = new StaffReportPDF('P', PDF_UNIT, 'A4', true, 'UTF-8', false);
$pdf->SetCreator('Swimming Pool Management System');
$pdf->SetAuthor($staff_data['pool_name']);
$pdf->SetTitle('Comprehensive Staff Report - ' . $staff_data['staff_name']);
$pdf->setBranchName($staff_data['pool_name']);

if (!empty($staff_data['logo_path'])) {
    $pdf->setBranchLogo(__DIR__ . '/../' . ltrim($staff_data['logo_path'], '/'));
}

$pdf->SetMargins(10, 10, 10);
$pdf->SetAutoPageBreak(TRUE, 25);
$pdf->AddPage();

// Set Y position after header on first page only
$pdf->SetY(50);

$GLOBALS['staff_data'] = $staff_data;

// COMPREHENSIVE REPORT GENERATION
$pdf->setReportTitle('Comprehensive Staff Report (Attendance + Details)');
$pdf->addStaffInfo();
$pdf->addReportPeriod($start_date, $end_date);

// =============== ATTENDANCE DATA ===============
$att_sql = "SELECT 
                DATE(COALESCE(shift1_in, shift2_in, created_at)) as attendance_date,
                shift1_in, shift1_out, shift2_in, shift2_out,
                created_at
            FROM staff_attendance 
            WHERE staff_id = ? AND pool_id = ? 
                  AND DATE(COALESCE(shift1_in, shift2_in, created_at)) BETWEEN ? AND ? 
            ORDER BY attendance_date ASC";

$att_stmt = $conn->prepare($att_sql);
$att_stmt->bind_param("iiss", $staff_pk_id, $pool_id, $start_date, $end_date);
$att_stmt->execute();
$att_result = $att_stmt->get_result();

$attendanceData = [];
$shift1_count = $shift2_count = $total_sessions = 0;
$total_shift1_duration = $total_shift2_duration = 0;

while ($row = $att_result->fetch_assoc()) {
    if (!empty($row['attendance_date']) && $row['attendance_date'] !== '0000-00-00') {
        $attendanceData[] = $row;

        if ($row['shift1_in']) $shift1_count++;
        if ($row['shift2_in']) $shift2_count++;
        $total_sessions++;

        if ($row['shift1_in'] && $row['shift1_out']) {
            $duration = calculateTimeDifference($row['shift1_in'], $row['shift1_out']);
            if ($duration) $total_shift1_duration += $duration['total_minutes'];
        }

        if ($row['shift2_in'] && $row['shift2_out']) {
            $duration = calculateTimeDifference($row['shift2_in'], $row['shift2_out']);
            if ($duration) $total_shift2_duration += $duration['total_minutes'];
        }
    }
}
$att_stmt->close();

// =============== CALCULATE STATISTICS ===============
$attendance_count = count($attendanceData);
$start_dt = new DateTime($start_date);
$end_dt = new DateTime($end_date);
$period_days = $end_dt->diff($start_dt)->days + 1;

$weekdays = 0;
$current_dt = clone $start_dt;
while ($current_dt <= $end_dt) {
    $dayOfWeek = $current_dt->format('w');
    if ($dayOfWeek != 0 && $dayOfWeek != 6) {
        $weekdays++;
    }
    $current_dt->add(new DateInterval('P1D'));
}

$attendance_percentage = $weekdays > 0 ? round(($attendance_count / $weekdays) * 100, 1) : 0;
$avg_shift1_duration = $shift1_count > 0 ? round($total_shift1_duration / $shift1_count) : 0;
$avg_shift2_duration = $shift2_count > 0 ? round($total_shift2_duration / $shift2_count) : 0;

// =============== DISPLAY STATISTICS CARDS ===============
$stats = [
    ['label' => 'ATTENDANCE RATE', 'value' => $attendance_percentage . '%', 'subtitle' => $attendance_count . ' of ' . $weekdays . ' days'],
    ['label' => 'TOTAL SHIFTS', 'value' => ($shift1_count + $shift2_count), 'subtitle' => 'S1:' . $shift1_count . ' | S2:' . $shift2_count],
    ['label' => 'AVG HOURS/DAY', 'value' => round(($total_shift1_duration + $total_shift2_duration) / max($attendance_count, 1) / 60, 1) . 'h', 'subtitle' => 'Total work time'],
    ['label' => 'PERFORMANCE', 'value' => $attendance_percentage >= 80 ? 'Excellent' : ($attendance_percentage >= 70 ? 'Good' : 'Needs Improvement'), 'subtitle' => 'Overall rating']
];

$pdf->addStatisticsCards($stats);

// =============== SECTION 1: ATTENDANCE DETAILS ===============
$pdf->SetFont('helvetica', 'B', 11);
$pdf->SetFillColor(52, 152, 219);
$pdf->SetTextColor(255, 255, 255);
$pdf->Cell(190, 8, 'SECTION 1: ATTENDANCE HISTORY', 0, 1, 'C', true);
$pdf->SetTextColor(0, 0, 0);
$pdf->Ln(2);

if (!empty($attendanceData)) {
    $pdf->SetFont('helvetica', 'B', 7.5);
    $pdf->SetFillColor(52, 152, 219);
    $pdf->SetTextColor(255, 255, 255);

    $pdf->Cell(12, 6, '#', 1, 0, 'C', true);
    $pdf->Cell(23, 6, 'Date', 1, 0, 'C', true);
    $pdf->Cell(18, 6, 'Day', 1, 0, 'C', true);
    $pdf->Cell(21, 6, 'S1 In', 1, 0, 'C', true);
    $pdf->Cell(21, 6, 'S1 Out', 1, 0, 'C', true);
    $pdf->Cell(19, 6, 'S1 Dur', 1, 0, 'C', true);
    $pdf->Cell(21, 6, 'S2 In', 1, 0, 'C', true);
    $pdf->Cell(21, 6, 'S2 Out', 1, 0, 'C', true);
    $pdf->Cell(34, 6, 'S2 Duration', 1, 1, 'C', true);

    $pdf->SetTextColor(0, 0, 0);
    $pdf->SetFont('helvetica', '', 6.5);

    $count = 1;
    foreach ($attendanceData as $attendance) {
        $date_obj = new DateTime($attendance['attendance_date']);
        $fill = ($count % 2 == 0);
        $pdf->SetFillColor(248, 249, 250);

        $s1_duration = '---';
        if ($attendance['shift1_in'] && $attendance['shift1_out']) {
            $duration = calculateTimeDifference($attendance['shift1_in'], $attendance['shift1_out']);
            $s1_duration = $duration ? $duration['formatted'] : '---';
        }

        $s2_duration = '---';
        if ($attendance['shift2_in'] && $attendance['shift2_out']) {
            $duration = calculateTimeDifference($attendance['shift2_in'], $attendance['shift2_out']);
            $s2_duration = $duration ? $duration['formatted'] : '---';
        }

        $pdf->Cell(12, 5, $count, 1, 0, 'C', $fill);
        $pdf->Cell(23, 5, $date_obj->format('d M Y'), 1, 0, 'C', $fill);
        $pdf->Cell(18, 5, $date_obj->format('D'), 1, 0, 'C', $fill);
        $pdf->Cell(21, 5, $attendance['shift1_in'] ? date('g:i A', strtotime($attendance['shift1_in'])) : '---', 1, 0, 'C', $fill);
        $pdf->Cell(21, 5, $attendance['shift1_out'] ? date('g:i A', strtotime($attendance['shift1_out'])) : '---', 1, 0, 'C', $fill);
        $pdf->Cell(19, 5, $s1_duration, 1, 0, 'C', $fill);
        $pdf->Cell(21, 5, $attendance['shift2_in'] ? date('g:i A', strtotime($attendance['shift2_in'])) : '---', 1, 0, 'C', $fill);
        $pdf->Cell(21, 5, $attendance['shift2_out'] ? date('g:i A', strtotime($attendance['shift2_out'])) : '---', 1, 0, 'C', $fill);
        $pdf->Cell(34, 5, $s2_duration, 1, 1, 'C', $fill);

        $count++;
    }

    $total_hours_s1 = $total_shift1_duration > 0 ? round($total_shift1_duration / 60, 1) : 0;
    $total_hours_s2 = $total_shift2_duration > 0 ? round($total_shift2_duration / 60, 1) : 0;

    $pdf->SetFont('helvetica', 'B', 7.5);
    $pdf->SetFillColor(46, 204, 113);
    $pdf->SetTextColor(255, 255, 255);
    $pdf->Cell(53, 6, 'TOTALS', 1, 0, 'C', true);
    $pdf->Cell(19, 6, $total_hours_s1 . 'h', 1, 0, 'C', true);
    $pdf->Cell(42, 6, 'S2 Sessions: ' . $shift2_count, 1, 0, 'C', true);
    $pdf->Cell(34, 6, $total_hours_s2 . 'h', 1, 0, 'C', true);
    $pdf->Cell(42, 6, 'Total: ' . ($total_hours_s1 + $total_hours_s2) . 'h', 1, 1, 'C', true);
    $pdf->SetTextColor(0, 0, 0);
} else {
    $pdf->SetFillColor(254, 242, 242);
    $pdf->SetFont('helvetica', '', 10);
    $pdf->Cell(190, 10, 'No attendance records found in the selected period', 1, 1, 'C', true);
}

$pdf->Ln(5);

// Attendance Pattern Analysis
$attendance_date_list = array_column($attendanceData, 'attendance_date');
$patterns = analyzeAttendancePattern($attendance_date_list);

if (!empty($patterns)) {
    $pdf->SetFont('helvetica', 'B', 10);
    $pdf->SetFillColor(155, 89, 182);
    $pdf->SetTextColor(255, 255, 255);
    $pdf->Cell(190, 7, 'ATTENDANCE PATTERN ANALYSIS', 0, 1, 'C', true);

    $pdf->SetTextColor(0, 0, 0);
    $pdf->SetFont('helvetica', '', 8.5);

    $pdf->SetFillColor(240, 248, 255);
    $pdf->Cell(95, 5, 'Most Active Day: ' . $patterns['preferred_day'], 1, 0, 'L', true);
    $pdf->Cell(95, 5, 'Most Active Month: ' . $patterns['most_active_month'], 1, 1, 'L', true);

    $pdf->SetFillColor(255, 248, 240);
    $pdf->SetFont('helvetica', 'B', 8.5);
    $pdf->Cell(190, 5, 'Weekly Attendance Distribution', 1, 1, 'C', true);

    $pdf->SetFont('helvetica', '', 7.5);
    $days = ['Mon', 'Tue', 'Wed', 'Thu', 'Fri', 'Sat', 'Sun'];
    $dayValues = array_values($patterns['day_distribution']);

    for ($i = 1; $i <= 7; $i++) {
        $dayIndex = $i % 7;
        $pdf->Cell(27.14, 5, $days[$dayIndex - 1] . ': ' . $dayValues[$dayIndex], 1, 0, 'C', $i % 2 == 0);
    }
    $pdf->Ln(5);
}

$pdf->Ln(6);

// =============== SECTION 2: EXPENSE TRACKING ===============
$pdf->SetFont('helvetica', 'B', 11);
$pdf->SetFillColor(46, 204, 113);
$pdf->SetTextColor(255, 255, 255);
$pdf->Cell(190, 8, 'SECTION 2: EXPENSE MANAGEMENT', 0, 1, 'C', true);
$pdf->SetTextColor(0, 0, 0);
$pdf->Ln(2);

// Get expenses data
$exp_sql = "SELECT date, title, description, amount
            FROM expenses 
            WHERE staff_id = ? AND pool_id = ? 
                  AND DATE(date) BETWEEN ? AND ? 
            ORDER BY date DESC";

$exp_stmt = $conn->prepare($exp_sql);
$total_expenses = 0;
$all_expenses = [];

if ($exp_stmt) {
    $exp_stmt->bind_param("iiss", $staff_pk_id, $pool_id, $start_date, $end_date);
    $exp_stmt->execute();
    $exp_result = $exp_stmt->get_result();
    while ($row = $exp_result->fetch_assoc()) {
        $all_expenses[] = $row;
        $total_expenses += floatval($row['amount']);
    }
    $exp_stmt->close();
}

if (!empty($all_expenses)) {
    $pdf->SetFont('helvetica', 'B', 7.5);
    $pdf->SetFillColor(46, 204, 113);
    $pdf->SetTextColor(255, 255, 255);

    $pdf->Cell(25, 6, 'Date', 1, 0, 'C', true);
    $pdf->Cell(45, 6, 'Title', 1, 0, 'C', true);
    $pdf->Cell(90, 6, 'Description', 1, 0, 'C', true);
    $pdf->Cell(30, 6, 'Amount (Rs.)', 1, 1, 'C', true);

    $pdf->SetTextColor(0, 0, 0);
    $pdf->SetFont('helvetica', '', 7);

    foreach ($all_expenses as $index => $expense) {
        $fill = ($index % 2 == 0);
        $pdf->SetFillColor(248, 249, 250);

        $pdf->Cell(25, 5, date('d M Y', strtotime($expense['date'])), 1, 0, 'C', $fill);
        $pdf->Cell(45, 5, substr($expense['title'], 0, 25), 1, 0, 'L', $fill);
        $pdf->Cell(90, 5, substr($expense['description'] ?? 'N/A', 0, 50), 1, 0, 'L', $fill);
        $pdf->Cell(30, 5, number_format($expense['amount'], 0), 1, 1, 'R', $fill);
    }

    $pdf->SetFont('helvetica', 'B', 8);
    $pdf->SetFillColor(46, 204, 113);
    $pdf->SetTextColor(255, 255, 255);
    $pdf->Cell(160, 6, 'TOTAL EXPENSES (' . count($all_expenses) . ' entries)', 1, 0, 'C', true);
    $pdf->Cell(30, 6, 'Rs.' . number_format($total_expenses, 0), 1, 1, 'R', true);
    $pdf->SetTextColor(0, 0, 0);
} else {
    $pdf->SetFillColor(254, 242, 242);
    $pdf->SetFont('helvetica', '', 10);
    $pdf->Cell(190, 10, 'No expense records found for this staff member in the selected period', 1, 1, 'C', true);
}

$pdf->Ln(6);

// =============== SECTION 3: OVERALL PERFORMANCE SUMMARY ===============
$pdf->SetFont('helvetica', 'B', 11);
$pdf->SetFillColor(52, 73, 94);
$pdf->SetTextColor(255, 255, 255);
$pdf->Cell(190, 8, 'SECTION 3: OVERALL PERFORMANCE SUMMARY', 0, 1, 'C', true);
$pdf->SetTextColor(0, 0, 0);
$pdf->Ln(2);

$pdf->SetFont('helvetica', '', 8.5);
$pdf->SetFillColor(240, 248, 255);

$performance_grade = $attendance_percentage >= 90 ? 'A - Outstanding' : ($attendance_percentage >= 80 ? 'B - Excellent' : ($attendance_percentage >= 70 ? 'C - Good' : ($attendance_percentage >= 60 ? 'D - Satisfactory' : 'E - Needs Improvement')));
$punctuality = $attendance_percentage >= 85 ? 'Excellent' : ($attendance_percentage >= 75 ? 'Good' : 'Needs Improvement');
$work_duration = round((strtotime($end_date) - strtotime($staff_data['created_at'])) / 86400);
$avg_daily_hours = $attendance_count > 0 ? round(($total_shift1_duration + $total_shift2_duration) / $attendance_count / 60, 1) : 0;

$pdf->Cell(95, 5, 'Performance Grade: ' . $performance_grade, 1, 0, 'L', true);
$pdf->Cell(95, 5, 'Punctuality: ' . $punctuality, 1, 1, 'L', true);
$pdf->Cell(95, 5, 'Work Duration: ' . $work_duration . ' days', 1, 0, 'L', true);
$pdf->Cell(95, 5, 'Avg Daily Hours: ' . $avg_daily_hours . 'h', 1, 1, 'L', true);
$pdf->Cell(95, 5, 'Total Shifts: ' . ($shift1_count + $shift2_count), 1, 0, 'L', true);
$pdf->Cell(95, 5, 'Monthly Salary: Rs.' . number_format($staff_data['salary'], 0), 1, 1, 'L', true);
$pdf->Cell(95, 5, 'Total Expenses: Rs.' . number_format($total_expenses, 0), 1, 0, 'L', true);
$pdf->Cell(95, 5, 'Expense Entries: ' . count($all_expenses), 1, 1, 'L', true);

$pdf->Ln(5);

// =============== RECOMMENDATIONS ===============
$pdf->SetFont('helvetica', 'B', 10);
$pdf->SetFillColor(46, 204, 113);
$pdf->SetTextColor(255, 255, 255);
$pdf->Cell(190, 7, 'RECOMMENDATIONS & ACTION ITEMS', 0, 1, 'C', true);

$pdf->SetTextColor(0, 0, 0);
$pdf->SetFont('helvetica', '', 8.5);

$recommendations = [];
if ($attendance_percentage < 70) {
    $recommendations[] = '• Improve attendance - Consider counseling or schedule adjustments';
}
if ($shift2_count == 0 && !empty($staff_data['shift2_in_time'])) {
    $recommendations[] = '• Encourage utilization of assigned second shift';
}
if ($attendance_percentage >= 90) {
    $recommendations[] = '• Outstanding performance - Consider for promotion or rewards';
}
if ($avg_daily_hours < 6 && ($shift1_count + $shift2_count > 0)) {
    $recommendations[] = '• Review shift completion - Some shifts appear incomplete';
}
if ($total_expenses > ($staff_data['salary'] * 0.5)) {
    $recommendations[] = '• High expense ratio - Review expense management';
}
if (empty($recommendations)) {
    $recommendations[] = '• Staff performing satisfactorily - maintain current standards';
}

foreach ($recommendations as $rec) {
    $pdf->SetFillColor(255, 255, 240);
    $pdf->Cell(190, 5, $rec, 1, 1, 'L', true);
}

$pdf->Ln(6);

// =============== REPORT FOOTER ===============
$pdf->SetFont('helvetica', 'B', 10);
$pdf->SetFillColor(52, 73, 94);
$pdf->SetTextColor(255, 255, 255);
$pdf->Cell(190, 7, 'REPORT CERTIFICATION & VERIFICATION', 0, 1, 'C', true);

$pdf->SetTextColor(0, 0, 0);
$pdf->SetFont('helvetica', '', 8);
$pdf->SetFillColor(248, 249, 250);

$pdf->Cell(63, 5, 'Report Type: Comprehensive Staff', 1, 0, 'L', true);
$pdf->Cell(64, 5, 'Generated: ' . date('d M Y, H:i:s'), 1, 0, 'L', true);
$pdf->Cell(63, 5, 'System Version: v2.1.0', 1, 1, 'L', true);

$pdf->Cell(63, 5, 'Staff: ' . substr($staff_data['staff_name'], 0, 20), 1, 0, 'L', true);
$pdf->Cell(64, 5, 'Staff ID: ' . $staff_data['id'], 1, 0, 'L', true);
$pdf->Cell(63, 5, 'Branch: ' . substr($staff_data['pool_name'], 0, 20), 1, 1, 'L', true);

$pdf->Cell(127, 5, 'Period: ' . date('d M Y', strtotime($start_date)) . ' to ' . date('d M Y', strtotime($end_date)), 1, 0, 'L', true);
$pdf->Cell(63, 5, 'Data Source: Live Database', 1, 1, 'L', true);

$pdf->SetFillColor(240, 255, 240);
$pdf->Cell(95, 5, 'Report Status: Verified & Complete', 1, 0, 'L', true);
$pdf->Cell(95, 5, 'Data Accuracy: Real-time Query', 1, 1, 'L', true);

$pdf->Ln(4);

$pdf->SetFont('helvetica', 'I', 7.5);
$pdf->SetTextColor(120, 120, 120);
$pdf->Cell(0, 3, 'This is a system-generated comprehensive staff report with real-time data extraction.', 0, 1, 'C');
$pdf->Cell(0, 3, 'For queries or assistance, contact: ' . substr($staff_data['pool_name'], 0, 40) . ' Administration', 0, 1, 'C');
$pdf->Cell(0, 3, 'Report generated by Swimming Pool Management System - Professional Edition', 0, 1, 'C');

$pdf->Ln(2);
$pdf->SetFont('helvetica', 'B', 7);
$pdf->SetTextColor(220, 20, 60);
$pdf->Cell(0, 3, 'CONFIDENTIAL: This report contains personal staff information. Handle per data protection policies.', 0, 1, 'C');

// Output PDF
$staff_name_clean = preg_replace('/[^a-zA-Z0-9_\-]/', '_', $staff_data['staff_name']);
$filename = 'Comprehensive_Staff_Report_' . $staff_data['id'] . '_' . $staff_name_clean . '_' . date('d-M-Y_Hi') . '.pdf';

ob_end_clean();
$pdf->Output($filename, 'I');
$conn->close();
exit;