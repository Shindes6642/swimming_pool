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
if ($_SERVER['REQUEST_METHOD'] !== 'POST' || empty($_POST['report_type']) || empty($_POST['member_id'])) {
    die("Invalid Report Request. Please use the form on the member's profile page.");
}

$pool_id = $_SESSION['pool_id'];
$member_pk_id = (int)$_POST['member_id'];
$report_type = $_POST['report_type'];
$start_date = $_POST['start_date'];
$end_date = $_POST['end_date'];

// Enhanced Member and Branch Details Query
$data_sql = "SELECT 
                m.name as member_name, m.member_id, m.contact, m.address, m.plan, m.course_type,
                m.total_fee, m.paid_fee, m.paid_cash, m.paid_online, m.remaining_fee, m.discount_applied,
                m.start_date, m.end_date, m.status, m.shift_type, m.gender, m.profession,
                m.batch_time1_id, m.batch_time2_id, m.created_at,
                bt1.batch_name as batch1_name, bt1.time as batch1_time,
                bt2.batch_name as batch2_name, bt2.time as batch2_time,
                p.name as pool_name, p.logo_path
             FROM members m
             JOIN swimming_pools p ON m.pool_id = p.id
             LEFT JOIN member_batch_timings bt1 ON m.batch_time1_id = bt1.id
             LEFT JOIN member_batch_timings bt2 ON m.batch_time2_id = bt2.id
             WHERE m.id = ? AND m.pool_id = ?";

$stmt = $conn->prepare($data_sql);
if (!$stmt) {
    die("Database error: " . $conn->error);
}
$stmt->bind_param("ii", $member_pk_id, $pool_id);
$stmt->execute();
$result = $stmt->get_result();
if ($result->num_rows === 0) {
    die("Member not found or you do not have permission to view this report.");
}
$member_data = $result->fetch_assoc();
$stmt->close();

// Compute remaining due
$total_remaining_due = 0.0;
if (isset($member_data['remaining_fee']) && $member_data['remaining_fee'] !== null && $member_data['remaining_fee'] !== '') {
    $total_remaining_due = floatval($member_data['remaining_fee']);
} else {
    $total_fee = isset($member_data['total_fee']) ? floatval($member_data['total_fee']) : 0.0;
    $paid_fee = isset($member_data['paid_fee']) ? floatval($member_data['paid_fee']) : 0.0;
    $total_remaining_due = max(0.0, $total_fee - $paid_fee);
}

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
class MemberReportPDF extends TCPDF
{
    private $reportTitle = 'Comprehensive Member Report';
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
        $this->Cell(55, 4, 'Report ID: RPT-' . date('YmdHis'), 0, 0, 'R');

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

    public function addMemberInfo()
    {
        $m = isset($GLOBALS['member_data']) ? $GLOBALS['member_data'] : [];

        $this->SetFillColor(41, 128, 185);
        $this->SetTextColor(255, 255, 255);
        $this->SetFont('helvetica', 'B', 11);
        $this->Cell(190, 7, 'MEMBER INFORMATION', 0, 1, 'C', true);

        $this->SetTextColor(0, 0, 0);
        $this->SetFont('helvetica', '', 8.5);
        $this->SetFillColor(248, 249, 250);

        $this->Cell(95, 5, 'Name: ' . substr($m['member_name'] ?? 'N/A', 0, 30), 1, 0, 'L', true);
        $this->Cell(95, 5, 'Member ID: ' . ($m['member_id'] ?? 'N/A'), 1, 1, 'L', true);
        $this->Cell(95, 5, 'Contact: ' . ($m['contact'] ?? 'N/A'), 1, 0, 'L', true);
        $this->Cell(95, 5, 'Gender: ' . ucfirst($m['gender'] ?? 'N/A'), 1, 1, 'L', true);
        $this->Cell(95, 5, 'Profession: ' . substr($m['profession'] ?? 'N/A', 0, 25), 1, 0, 'L', true);
        $this->Cell(95, 5, 'Status: ' . ucfirst($m['status'] ?? 'N/A'), 1, 1, 'L', true);

        $this->SetFillColor(230, 240, 250);
        $this->Cell(95, 5, 'Plan: ' . substr($m['plan'] ?? 'N/A', 0, 30), 1, 0, 'L', true);
        $this->Cell(95, 5, 'Course Type: ' . substr($m['course_type'] ?? 'N/A', 0, 25), 1, 1, 'L', true);
        $this->Cell(95, 5, 'Start Date: ' . (isset($m['start_date']) ? date('d M Y', strtotime($m['start_date'])) : 'N/A'), 1, 0, 'L', true);
        $this->Cell(95, 5, 'End Date: ' . (isset($m['end_date']) ? date('d M Y', strtotime($m['end_date'])) : 'N/A'), 1, 1, 'L', true);

        $this->SetFillColor(255, 248, 220);
        if ($m['shift_type'] === '2 Batches' || (!empty($m['batch1_name']) && !empty($m['batch2_name']))) {
            $batch1_info = substr($m['batch1_name'], 0, 15) . ' (' . date('g:i A', strtotime($m['batch1_time'] ?? '00:00:00')) . ')';
            $batch2_info = substr($m['batch2_name'], 0, 15) . ' (' . date('g:i A', strtotime($m['batch2_time'] ?? '00:00:00')) . ')';
            $this->Cell(95, 5, 'Batch 1: ' . $batch1_info, 1, 0, 'L', true);
            $this->Cell(95, 5, 'Batch 2: ' . $batch2_info, 1, 1, 'L', true);
        } else {
            $batch1_info = substr($m['batch1_name'] ?? '', 0, 15) . ' (' . date('g:i A', strtotime($m['batch1_time'] ?? '00:00:00')) . ')';
            $this->Cell(95, 5, 'Single Batch: ' . $batch1_info, 1, 0, 'L', true);
            $this->Cell(95, 5, 'Shift Type: ' . ($m['shift_type'] ?? '1 Batch'), 1, 1, 'L', true);
        }

        $this->SetFillColor(240, 255, 240);
        $this->Cell(95, 5, 'Total Fee: Rs.' . number_format($m['total_fee'] ?? 0, 2), 1, 0, 'L', true);
        $this->Cell(95, 5, 'Paid Fee: Rs.' . number_format($m['paid_fee'] ?? 0, 2), 1, 1, 'L', true);
        $this->Cell(95, 5, 'Outstanding Due: Rs.' . number_format($GLOBALS['total_remaining_due'], 2), 1, 0, 'L', true);
        $this->Cell(95, 5, 'Discount Applied: Rs.' . number_format($m['discount_applied'] ?? 0, 2), 1, 1, 'L', true);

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
$pdf = new MemberReportPDF('P', PDF_UNIT, 'A4', true, 'UTF-8', false);
$pdf->SetCreator('Swimming Pool Management System');
$pdf->SetAuthor($member_data['pool_name']);
$pdf->SetTitle('Comprehensive Report - ' . $member_data['member_name']);
$pdf->setBranchName($member_data['pool_name']);

if (!empty($member_data['logo_path'])) {
    $pdf->setBranchLogo(__DIR__ . '/../' . ltrim($member_data['logo_path'], '/'));
}

$pdf->SetMargins(10, 10, 10);
$pdf->SetAutoPageBreak(TRUE, 25);
$pdf->AddPage();

// Set Y position after header on first page only
$pdf->SetY(50);

$GLOBALS['member_data'] = $member_data;
$GLOBALS['total_remaining_due'] = $total_remaining_due;

// COMPREHENSIVE REPORT GENERATION
$pdf->setReportTitle('Comprehensive Member Report (Attendance + Payments)');
$pdf->addMemberInfo();
$pdf->addReportPeriod($start_date, $end_date);

// =============== ATTENDANCE DATA ===============
$att_sql = "SELECT 
                DATE(COALESCE(`date`, created_at)) as attendance_date,
                batch1_in, batch1_out, batch2_in, batch2_out,
                `time`, created_at,
                CASE 
                    WHEN batch1_in IS NOT NULL AND batch2_in IS NOT NULL THEN 2
                    WHEN batch1_in IS NOT NULL OR batch2_in IS NOT NULL THEN 1
                    ELSE 0
                END as batch_count
            FROM attendance 
            WHERE member_id = ? AND pool_id = ? 
                  AND DATE(COALESCE(`date`, created_at)) BETWEEN ? AND ? 
            ORDER BY attendance_date ASC";

$att_stmt = $conn->prepare($att_sql);
$att_stmt->bind_param("siss", $member_data['member_id'], $pool_id, $start_date, $end_date);
$att_stmt->execute();
$att_result = $att_stmt->get_result();

$attendanceData = [];
$batch1_count = $batch2_count = $total_sessions = 0;
$total_batch1_duration = $total_batch2_duration = 0;

while ($row = $att_result->fetch_assoc()) {
    if (!empty($row['attendance_date']) && $row['attendance_date'] !== '0000-00-00') {
        $attendanceData[] = $row;

        if ($row['batch1_in']) $batch1_count++;
        if ($row['batch2_in']) $batch2_count++;
        $total_sessions++;

        if ($row['batch1_in'] && $row['batch1_out']) {
            $duration = calculateTimeDifference($row['batch1_in'], $row['batch1_out']);
            if ($duration) $total_batch1_duration += $duration['total_minutes'];
        }

        if ($row['batch2_in'] && $row['batch2_out']) {
            $duration = calculateTimeDifference($row['batch2_in'], $row['batch2_out']);
            if ($duration) $total_batch2_duration += $duration['total_minutes'];
        }
    }
}
$att_stmt->close();

// =============== PAYMENT DATA ===============
$total_cash_paid = 0.0;
$total_online_paid = 0.0;
$payment_count = 0;
$all_payments = [];

// Registration payment
$reg_sql = "SELECT created_at as payment_date, 'Registration' as type, plan as description, 
                   paid_cash, paid_online, paid_fee as total_amount,
                   CONCAT('REG-', member_id) as receipt_no, 'Initial Registration' as notes
            FROM members WHERE id = ? AND DATE(created_at) BETWEEN ? AND ?";
$reg_stmt = $conn->prepare($reg_sql);
$reg_stmt->bind_param("iss", $member_pk_id, $start_date, $end_date);
$reg_stmt->execute();
$reg_result = $reg_stmt->get_result();
while ($row = $reg_result->fetch_assoc()) {
    $all_payments[] = $row;
    $total_cash_paid += floatval($row['paid_cash']);
    $total_online_paid += floatval($row['paid_online']);
    $payment_count++;
}
$reg_stmt->close();

// Renewals
$ren_sql = "SELECT date as payment_date, 'Renewal' as type, plan as description,
                   paid_cash, paid_online, paid_fee as total_amount, receipt_no, 'Membership Renewal' as notes
            FROM renewals WHERE member_id = ? AND DATE(date) BETWEEN ? AND ? ORDER BY date ASC";
$ren_stmt = $conn->prepare($ren_sql);
$ren_stmt->bind_param("iss", $member_pk_id, $start_date, $end_date);
$ren_stmt->execute();
$ren_result = $ren_stmt->get_result();
while ($row = $ren_result->fetch_assoc()) {
    $all_payments[] = $row;
    $total_cash_paid += floatval($row['paid_cash']);
    $total_online_paid += floatval($row['paid_online']);
    $payment_count++;
}
$ren_stmt->close();

// Payment history
$ph_sql = "SELECT payment_date, payment_type as type, description,
                  paid_cash, paid_online, amount_paid as total_amount, receipt_no, 'Due Payment Collection' as notes
           FROM payment_history
           WHERE pool_id = ? AND member_pk_id = ? AND DATE(payment_date) BETWEEN ? AND ?
           ORDER BY payment_date ASC";
$ph_stmt = $conn->prepare($ph_sql);
if ($ph_stmt) {
    $ph_stmt->bind_param("iiss", $pool_id, $member_pk_id, $start_date, $end_date);
    $ph_stmt->execute();
    $ph_result = $ph_stmt->get_result();
    while ($row = $ph_result->fetch_assoc()) {
        $all_payments[] = $row;
        $total_cash_paid += floatval($row['paid_cash']);
        $total_online_paid += floatval($row['paid_online']);
        $payment_count++;
    }
    $ph_stmt->close();
}

usort($all_payments, function ($a, $b) {
    return strtotime($a['payment_date']) - strtotime($b['payment_date']);
});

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
$avg_batch1_duration = $batch1_count > 0 ? round($total_batch1_duration / $batch1_count) : 0;
$avg_batch2_duration = $batch2_count > 0 ? round($total_batch2_duration / $batch2_count) : 0;
$grand_total_payments = $total_cash_paid + $total_online_paid;

// =============== DISPLAY STATISTICS CARDS ===============
$stats = [
    ['label' => 'ATTENDANCE RATE', 'value' => $attendance_percentage . '%', 'subtitle' => $attendance_count . ' of ' . $weekdays . ' days'],
    ['label' => 'TOTAL SESSIONS', 'value' => ($batch1_count + $batch2_count), 'subtitle' => 'B1:' . $batch1_count . ' | B2:' . $batch2_count],
    ['label' => 'TOTAL PAYMENTS', 'value' => 'Rs.' . number_format($grand_total_payments, 0), 'subtitle' => $payment_count . ' transactions'],
    ['label' => 'OUTSTANDING', 'value' => 'Rs.' . number_format($total_remaining_due, 0), 'subtitle' => $total_remaining_due > 0 ? 'Pending' : 'Clear']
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
    $pdf->Cell(21, 6, 'B1 In', 1, 0, 'C', true);
    $pdf->Cell(21, 6, 'B1 Out', 1, 0, 'C', true);
    $pdf->Cell(19, 6, 'B1 Dur', 1, 0, 'C', true);
    $pdf->Cell(21, 6, 'B2 In', 1, 0, 'C', true);
    $pdf->Cell(21, 6, 'B2 Out', 1, 0, 'C', true);
    $pdf->Cell(34, 6, 'B2 Duration', 1, 1, 'C', true);

    $pdf->SetTextColor(0, 0, 0);
    $pdf->SetFont('helvetica', '', 6.5);

    $count = 1;
    foreach ($attendanceData as $attendance) {
        $date_obj = new DateTime($attendance['attendance_date']);
        $fill = ($count % 2 == 0);
        $pdf->SetFillColor(248, 249, 250);

        $b1_duration = '---';
        if ($attendance['batch1_in'] && $attendance['batch1_out']) {
            $duration = calculateTimeDifference($attendance['batch1_in'], $attendance['batch1_out']);
            $b1_duration = $duration ? $duration['formatted'] : '---';
        }

        $b2_duration = '---';
        if ($attendance['batch2_in'] && $attendance['batch2_out']) {
            $duration = calculateTimeDifference($attendance['batch2_in'], $attendance['batch2_out']);
            $b2_duration = $duration ? $duration['formatted'] : '---';
        }

        $pdf->Cell(12, 5, $count, 1, 0, 'C', $fill);
        $pdf->Cell(23, 5, $date_obj->format('d M Y'), 1, 0, 'C', $fill);
        $pdf->Cell(18, 5, $date_obj->format('D'), 1, 0, 'C', $fill);
        $pdf->Cell(21, 5, $attendance['batch1_in'] ? date('g:i A', strtotime($attendance['batch1_in'])) : '---', 1, 0, 'C', $fill);
        $pdf->Cell(21, 5, $attendance['batch1_out'] ? date('g:i A', strtotime($attendance['batch1_out'])) : '---', 1, 0, 'C', $fill);
        $pdf->Cell(19, 5, $b1_duration, 1, 0, 'C', $fill);
        $pdf->Cell(21, 5, $attendance['batch2_in'] ? date('g:i A', strtotime($attendance['batch2_in'])) : '---', 1, 0, 'C', $fill);
        $pdf->Cell(21, 5, $attendance['batch2_out'] ? date('g:i A', strtotime($attendance['batch2_out'])) : '---', 1, 0, 'C', $fill);
        $pdf->Cell(34, 5, $b2_duration, 1, 1, 'C', $fill);

        $count++;
    }

    $total_hours_b1 = $total_batch1_duration > 0 ? round($total_batch1_duration / 60, 1) : 0;
    $total_hours_b2 = $total_batch2_duration > 0 ? round($total_batch2_duration / 60, 1) : 0;

    $pdf->SetFont('helvetica', 'B', 7.5);
    $pdf->SetFillColor(46, 204, 113);
    $pdf->SetTextColor(255, 255, 255);
    $pdf->Cell(53, 6, 'TOTALS', 1, 0, 'C', true);
    $pdf->Cell(19, 6, $total_hours_b1 . 'h', 1, 0, 'C', true);
    $pdf->Cell(42, 6, 'B2 Sessions: ' . $batch2_count, 1, 0, 'C', true);
    $pdf->Cell(34, 6, $total_hours_b2 . 'h', 1, 0, 'C', true);
    $pdf->Cell(42, 6, 'Total: ' . ($total_hours_b1 + $total_hours_b2) . 'h', 1, 1, 'C', true);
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

// =============== SECTION 2: PAYMENT HISTORY ===============
$pdf->SetFont('helvetica', 'B', 11);
$pdf->SetFillColor(46, 204, 113);
$pdf->SetTextColor(255, 255, 255);
$pdf->Cell(190, 8, 'SECTION 2: PAYMENT HISTORY', 0, 1, 'C', true);
$pdf->SetTextColor(0, 0, 0);
$pdf->Ln(2);

if (!empty($all_payments)) {
    $pdf->SetFont('helvetica', 'B', 7.5);
    $pdf->SetFillColor(46, 204, 113);
    $pdf->SetTextColor(255, 255, 255);

    $pdf->Cell(20, 6, 'Date', 1, 0, 'C', true);
    $pdf->Cell(28, 6, 'Receipt No.', 1, 0, 'C', true);
    $pdf->Cell(22, 6, 'Type', 1, 0, 'C', true);
    $pdf->Cell(38, 6, 'Description', 1, 0, 'C', true);
    $pdf->Cell(24, 6, 'Cash', 1, 0, 'C', true);
    $pdf->Cell(24, 6, 'Online', 1, 0, 'C', true);
    $pdf->Cell(34, 6, 'Total', 1, 1, 'C', true);

    $pdf->SetTextColor(0, 0, 0);
    $pdf->SetFont('helvetica', '', 6.5);

    $running_total = 0;
    foreach ($all_payments as $index => $payment) {
        $fill = ($index % 2 == 0);
        $pdf->SetFillColor(248, 249, 250);
        $running_total += floatval($payment['total_amount']);

        $pdf->Cell(20, 5, date('d M Y', strtotime($payment['payment_date'])), 1, 0, 'C', $fill);
        $pdf->Cell(28, 5, substr($payment['receipt_no'] ?? 'N/A', 0, 12), 1, 0, 'L', $fill);
        $pdf->Cell(22, 5, substr($payment['type'], 0, 10), 1, 0, 'C', $fill);
        $pdf->Cell(38, 5, substr($payment['description'] ?? 'Payment', 0, 18), 1, 0, 'L', $fill);
        $pdf->Cell(24, 5, number_format($payment['paid_cash'], 0), 1, 0, 'R', $fill);
        $pdf->Cell(24, 5, number_format($payment['paid_online'], 0), 1, 0, 'R', $fill);
        $pdf->Cell(34, 5, number_format($payment['total_amount'], 0), 1, 1, 'R', $fill);
    }

    $pdf->SetFont('helvetica', 'B', 7.5);
    $pdf->SetFillColor(46, 204, 113);
    $pdf->SetTextColor(255, 255, 255);
    $pdf->Cell(108, 6, 'TOTAL PAYMENTS (' . $payment_count . ' transactions)', 1, 0, 'C', true);
    $pdf->Cell(24, 6, number_format($total_cash_paid, 0), 1, 0, 'R', true);
    $pdf->Cell(24, 6, number_format($total_online_paid, 0), 1, 0, 'R', true);
    $pdf->Cell(34, 6, number_format($grand_total_payments, 0), 1, 1, 'R', true);

    $pdf->SetTextColor(0, 0, 0);
    $pdf->Ln(5);

    // Outstanding balance with color coding
    if ($GLOBALS['total_remaining_due'] > 0) {
        $urgency_color = $GLOBALS['total_remaining_due'] > 5000 ? [231, 76, 60] : ($GLOBALS['total_remaining_due'] > 1000 ? [255, 152, 0] : [241, 196, 15]);
        $pdf->SetFillColor($urgency_color[0], $urgency_color[1], $urgency_color[2]);
        $pdf->SetTextColor(255, 255, 255);
        $pdf->SetFont('helvetica', 'B', 10);
        $pdf->Cell(190, 8, 'OUTSTANDING BALANCE: Rs.' . number_format($GLOBALS['total_remaining_due'], 2), 1, 1, 'C', true);

        $pdf->SetFont('helvetica', '', 8);
        $urgency_text = $GLOBALS['total_remaining_due'] > 5000 ? 'HIGH PRIORITY - Immediate attention required' : ($GLOBALS['total_remaining_due'] > 1000 ? 'MEDIUM PRIORITY - Follow up needed' : 'LOW PRIORITY - Regular follow up');
        $pdf->Cell(190, 5, $urgency_text, 1, 1, 'C', true);
    } else {
        $pdf->SetFillColor(46, 204, 113);
        $pdf->SetTextColor(255, 255, 255);
        $pdf->SetFont('helvetica', 'B', 10);
        $pdf->Cell(190, 8, 'ACCOUNT FULLY PAID - NO OUTSTANDING BALANCE', 1, 1, 'C', true);
        $pdf->SetFont('helvetica', '', 8);
        $pdf->Cell(190, 5, 'Member in good financial standing', 1, 1, 'C', true);
    }
    $pdf->SetTextColor(0, 0, 0);

    // Payment analytics
    $pdf->Ln(5);
    $pdf->SetFont('helvetica', 'B', 10);
    $pdf->SetFillColor(155, 89, 182);
    $pdf->SetTextColor(255, 255, 255);
    $pdf->Cell(190, 7, 'PAYMENT BEHAVIOR ANALYTICS', 0, 1, 'C', true);

    $pdf->SetTextColor(0, 0, 0);
    $pdf->SetFont('helvetica', '', 8.5);
    $pdf->SetFillColor(248, 249, 250);

    $first_payment = !empty($all_payments) ? strtotime($all_payments[0]['payment_date']) : 0;
    $last_payment = !empty($all_payments) ? strtotime(end($all_payments)['payment_date']) : 0;
    $payment_span_days = $first_payment && $last_payment ? round(($last_payment - $first_payment) / 86400) : 0;
    $avg_frequency = $payment_count > 1 && $payment_span_days > 0 ? round($payment_span_days / ($payment_count - 1)) : 0;
    $cash_percentage = ($total_cash_paid + $total_online_paid) > 0 ? round(($total_cash_paid / ($total_cash_paid + $total_online_paid)) * 100, 1) : 0;
    $avg_payment_amount = $payment_count > 0 ? ($grand_total_payments / $payment_count) : 0;

    $pdf->Cell(95, 5, 'Total Transactions: ' . $payment_count, 1, 0, 'L', true);
    $pdf->Cell(95, 5, 'Average Payment: Rs.' . number_format($avg_payment_amount, 2), 1, 1, 'L', true);
    $pdf->Cell(95, 5, 'Cash Preference: ' . $cash_percentage . '%', 1, 0, 'L', true);
    $pdf->Cell(95, 5, 'Online Preference: ' . (100 - $cash_percentage) . '%', 1, 1, 'L', true);
    $pdf->Cell(95, 5, 'Payment Frequency: Every ' . $avg_frequency . ' days', 1, 0, 'L', true);
    $pdf->Cell(95, 5, 'Payment Span: ' . $payment_span_days . ' days', 1, 1, 'L', true);
} else {
    $pdf->SetFillColor(254, 242, 242);
    $pdf->SetFont('helvetica', '', 10);
    $pdf->Cell(190, 10, 'No payment records found in the selected period', 1, 1, 'C', true);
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

$performance_grade = $attendance_percentage >= 80 ? 'A - Excellent' : ($attendance_percentage >= 70 ? 'B - Good' : ($attendance_percentage >= 60 ? 'C - Average' : 'D - Needs Improvement'));
$financial_status = $total_remaining_due == 0 ? 'Clear' : ($total_remaining_due <= 1000 ? 'Minor Dues' : 'Outstanding Dues');
$engagement_level = ($batch1_count + $batch2_count) >= $weekdays ? 'High' : (($batch1_count + $batch2_count) >= ($weekdays * 0.6) ? 'Moderate' : 'Low');
$membership_duration = round((strtotime($end_date) - strtotime($member_data['start_date'])) / 86400);

$pdf->Cell(95, 5, 'Performance Grade: ' . $performance_grade, 1, 0, 'L', true);
$pdf->Cell(95, 5, 'Financial Status: ' . $financial_status, 1, 1, 'L', true);
$pdf->Cell(95, 5, 'Engagement Level: ' . $engagement_level, 1, 0, 'L', true);
$pdf->Cell(95, 5, 'Membership Duration: ' . $membership_duration . ' days', 1, 1, 'L', true);
$pdf->Cell(95, 5, 'Total Sessions: ' . ($batch1_count + $batch2_count), 1, 0, 'L', true);
$pdf->Cell(95, 5, 'Total Paid: Rs.' . number_format($grand_total_payments, 0), 1, 1, 'L', true);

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
    $recommendations[] = '• Improve attendance - Consider motivational programs or schedule adjustments';
}
if ($total_remaining_due > 0) {
    $recommendations[] = '• Clear outstanding dues of Rs.' . number_format($total_remaining_due, 2);
}
if ($batch2_count == 0 && $member_data['shift_type'] === '2 Batches') {
    $recommendations[] = '• Encourage utilization of second batch sessions';
}
if ($attendance_percentage >= 80) {
    $recommendations[] = '• Excellent member - Consider loyalty rewards or referral programs';
}
if (empty($recommendations)) {
    $recommendations[] = '• Member performing well - maintain current engagement level';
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

$pdf->Cell(63, 5, 'Report Type: Comprehensive', 1, 0, 'L', true);
$pdf->Cell(64, 5, 'Generated: ' . date('d M Y, H:i:s'), 1, 0, 'L', true);
$pdf->Cell(63, 5, 'System Version: v2.1.0', 1, 1, 'L', true);

$pdf->Cell(63, 5, 'Member: ' . substr($member_data['member_name'], 0, 20), 1, 0, 'L', true);
$pdf->Cell(64, 5, 'Member ID: ' . $member_data['member_id'], 1, 0, 'L', true);
$pdf->Cell(63, 5, 'Branch: ' . substr($member_data['pool_name'], 0, 20), 1, 1, 'L', true);

$pdf->Cell(127, 5, 'Period: ' . date('d M Y', strtotime($start_date)) . ' to ' . date('d M Y', strtotime($end_date)), 1, 0, 'L', true);
$pdf->Cell(63, 5, 'Data Source: Live Database', 1, 1, 'L', true);

$pdf->SetFillColor(240, 255, 240);
$pdf->Cell(95, 5, 'Report Status: Verified & Complete', 1, 0, 'L', true);
$pdf->Cell(95, 5, 'Data Accuracy: Real-time Query', 1, 1, 'L', true);

$pdf->Ln(4);

$pdf->SetFont('helvetica', 'I', 7.5);
$pdf->SetTextColor(120, 120, 120);
$pdf->Cell(0, 3, 'This is a system-generated comprehensive report with real-time data extraction.', 0, 1, 'C');
$pdf->Cell(0, 3, 'For queries or assistance, contact: ' . substr($member_data['pool_name'], 0, 40) . ' Administration', 0, 1, 'C');
$pdf->Cell(0, 3, 'Report generated by Swimming Pool Management System - Professional Edition', 0, 1, 'C');

$pdf->Ln(2);
$pdf->SetFont('helvetica', 'B', 7);
$pdf->SetTextColor(220, 20, 60);
$pdf->Cell(0, 3, 'CONFIDENTIAL: This report contains personal member information. Handle per data protection policies.', 0, 1, 'C');

// Output PDF
$member_name_clean = preg_replace('/[^a-zA-Z0-9_\-]/', '_', $member_data['member_name']);
$filename = 'Comprehensive_Report_' . $member_data['member_id'] . '_' . $member_name_clean . '_' . date('d-M-Y_Hi') . '.pdf';

ob_end_clean();
$pdf->Output($filename, 'I');
$conn->close();
exit;
