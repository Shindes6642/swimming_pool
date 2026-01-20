<?php
// generate_staff_id.php
// ----------------------------------------------------------------------------
// Professional Staff ID Card with optimized space utilization
// Standard business card layout with comprehensive information display
// ----------------------------------------------------------------------------

ob_start();

// --- STEP 1: INCLUDE CONFIG BEFORE OUTPUT ---
require_once '../config.php';
require_once '../tcpdf/tcpdf.php';

// Include barcode dependencies
require_once __DIR__ . '/../barcode-library/src/Exceptions/BarcodeException.php';
require_once __DIR__ . '/../barcode-library/src/BarcodeBar.php';
require_once __DIR__ . '/../barcode-library/src/Barcode.php';
require_once __DIR__ . '/../barcode-library/src/Types/TypeInterface.php';
require_once __DIR__ . '/../barcode-library/src/Types/TypeCode128.php';
require_once __DIR__ . '/../barcode-library/src/Renderers/RendererInterface.php';
require_once __DIR__ . '/../barcode-library/src/Renderers/PngRenderer.php';
require_once __DIR__ . '/../barcode-library/src/BarcodeGenerator.php';
require_once __DIR__ . '/../barcode-library/src/BarcodeGeneratorPNG.php';

// --- STEP 2: SESSION & ACCESS CHECK ---
if (
    !isset($_SESSION["loggedin"]) || $_SESSION["loggedin"] !== true ||
    !isset($_SESSION["role"]) || $_SESSION["role"] !== 'branch_admin' ||
    !isset($_SESSION["pool_id"])
) {
    ob_end_clean();
    die("Access Denied. Please login.");
}
$pool_id = $_SESSION["pool_id"];

// --- STEP 3: VALIDATE INPUT ---
$staff_id_pk = isset($_GET['id']) ? (int)$_GET['id'] : 0;
if ($staff_id_pk === 0) {
    ob_end_clean();
    die("Invalid Staff ID provided.");
}

// --- STEP 4: ENHANCED STAFF DATA FETCH WITH ROBUST CONNECTION HANDLING ---
$conn = new mysqli(DB_SERVER, DB_USERNAME, DB_PASSWORD, DB_NAME);

if ($conn->connect_error) {
    ob_end_clean();
    die('Database connection error: ' . $conn->connect_error);
}

$sql = "
    SELECT 
        s.id, s.name, s.role, s.salary, s.barcode, s.photo, s.mobile_number,
        s.created_at, s.pool_id, s.address, s.gender,
        p.name as pool_name,
        p.logo_path,
        bt1_in.time as shift1_in,
        bt1_out.time as shift1_out,
        bt2_in.time as shift2_in,
        bt2_out.time as shift2_out
    FROM staff s
    JOIN swimming_pools p ON s.pool_id = p.id
    LEFT JOIN batch_timings bt1_in ON s.shift1_in_id = bt1_in.id
    LEFT JOIN batch_timings bt1_out ON s.shift1_out_id = bt1_out.id
    LEFT JOIN batch_timings bt2_in ON s.shift2_in_id = bt2_in.id
    LEFT JOIN batch_timings bt2_out ON s.shift2_out_id = bt2_out.id
    WHERE s.id = ? AND s.pool_id = ?
";

$stmt = $conn->prepare($sql);
if (!$stmt) {
    ob_end_clean();
    die('Database error (prepare failed): ' . $conn->error);
}

$stmt->bind_param("ii", $staff_id_pk, $pool_id);
$stmt->execute();
$result = $stmt->get_result();

if ($result->num_rows === 0) {
    $stmt->close();
    ob_end_clean();
    die("Staff member not found or you do not have permission to view this record.");
}

$data = $result->fetch_assoc();
$stmt->close();

// --- STEP 5: NORMALIZE DATA FIELDS ---
$staff_name = $data['name'] ?? 'Staff Member';
$staff_id_display = $data['id'] ?? '';
$staff_role = $data['role'] ?? 'Staff';
$staff_contact = $data['mobile_number'] ?? 'Not Available';
$staff_address = $data['address'] ?? 'Address Not Available';
$staff_gender = $data['gender'] ?? '';
$pool_name = $data['pool_name'] ?? 'Swimming Pool';
$staff_since = !empty($data['created_at'])
    ? date('d M, Y', strtotime($data['created_at']))
    : 'N/A';

// Handle staff photo with fallback system
$uploads_staff = __DIR__ . '/../uploads/staff/';
$photo_file = $uploads_staff . ($data['photo'] ?? '');
if (empty($data['photo']) || !file_exists($photo_file)) {
    $photo_file = $uploads_staff . 'default.png';
    if (!file_exists($photo_file)) {
        $photo_file = __DIR__ . '/../uploads/members/default.png';
    }
}

// Handle pool logo
$logo_cand = __DIR__ . '/../' . ltrim($data['logo_path'] ?? '', '/');
$logo_file = file_exists($logo_cand) ? $logo_cand : '';

// Format shift timings for display
$shift1_timing = '';
$shift2_timing = '';

if (!empty($data['shift1_in']) && !empty($data['shift1_out'])) {
    $shift1_timing = date('h:i A', strtotime($data['shift1_in'])) . ' - ' . date('h:i A', strtotime($data['shift1_out']));
}

if (!empty($data['shift2_in']) && !empty($data['shift2_out'])) {
    $shift2_timing = date('h:i A', strtotime($data['shift2_in'])) . ' - ' . date('h:i A', strtotime($data['shift2_out']));
}

// --- STEP 6: GENERATE BARCODE ---
$generator = new Picqer\Barcode\BarcodeGeneratorPNG();
$numeric_staff_id = (string)$staff_id_display;
$barcode_image_data = $generator->getBarcode(
    $numeric_staff_id,
    $generator::TYPE_CODE_128,
    1.8,  // Increased width for better scanning
    32    // Optimal height for professional appearance
);

// --- STEP 7: OPTIMIZED FULL-SPACE UTILIZATION LAYOUT ---
$old_error = error_reporting();
error_reporting($old_error & ~E_WARNING & ~E_NOTICE & ~E_DEPRECATED);

$pdf = new TCPDF('L', 'mm', [90, 60], true, 'UTF-8', false);
$pdf->setPrintHeader(false);
$pdf->setPrintFooter(false);
$pdf->SetMargins(0, 0, 0);
$pdf->SetAutoPageBreak(false);
$pdf->AddPage();

// === COMPREHENSIVE SPACE UTILIZATION SYSTEM ===
$card_w = 90;
$card_h = 60;
$safe_margin = 2;

// Header section - professional authority design
$header_h = 14;
$header_y = 0;

// Content area calculations for maximum utilization
$content_start_y = $header_h;
$available_content_h = $card_h - $header_h - 2; // Reserve 2mm for bottom margin

// Photo dimensions optimized for space efficiency
$photo_size = 28;
$photo_x = $safe_margin;
$photo_y = $content_start_y + 1;

// Information panel positioned to utilize all available space
$info_x = $photo_x + $photo_size + 2;
$info_y = $photo_y;
$info_w = $card_w - $info_x - $safe_margin;
$info_h = 30; // Expanded information area

// Work schedule section positioned below photo area
$schedule_y = $photo_y + $photo_size + 2;
$schedule_h = 8;
$schedule_w = $card_w - (2 * $safe_margin);

// Barcode and footer utilizing remaining space
$barcode_y = $schedule_y + $schedule_h + 1;
$barcode_w = 50;
$barcode_h = 5.5;
$barcode_x = ($card_w - $barcode_w) / 2;

$footer_y = $barcode_y + $barcode_h + 1;

// === CARD FOUNDATION WITH PROFESSIONAL STYLING ===
$pdf->SetFillColor(255, 255, 255);
$pdf->Rect(0, 0, $card_w, $card_h, 'F');

// Professional border with enhanced visibility
$pdf->SetDrawColor(160, 160, 160);
$pdf->SetLineWidth(0.5);
$pdf->RoundedRect(0.5, 0.5, $card_w - 1, $card_h - 1, 2, '1111', 'D');

// === ENHANCED HEADER DESIGN ===
// Primary header background with gradient effect
$pdf->SetFillColor(25, 118, 210); // Professional blue
$pdf->Rect(0, $header_y, $card_w, $header_h, 'F');

// Gradient accent for visual depth
$pdf->SetFillColor(33, 150, 243); // Lighter blue accent
$pdf->Rect(0, $header_y, $card_w, $header_h * 0.4, 'F');

// Subtle pattern overlay for premium appearance
$pdf->SetFillColor(255, 255, 255, true);
$pdf->SetAlpha(0.1);
$pdf->Rect(0, $header_y, $card_w, $header_h, 'F');
$pdf->SetAlpha(1);

// Logo integration with optimal sizing
if ($logo_file) {
    $logo_size = $header_h - 3;
    $logo_y = $header_y + 1.5;
    $pdf->Image($logo_file, 3, $logo_y, $logo_size, $logo_size);
    $header_text_x = 3 + $logo_size + 2;
} else {
    $header_text_x = 4;
}

// Header title with enhanced typography
$pdf->SetFont('helvetica', 'B', 10);
$pdf->SetTextColor(255, 255, 255);
$pdf->SetXY($header_text_x, $header_y + 2);
$pdf->Cell($card_w - $header_text_x - 3, 4, 'STAFF IDENTIFICATION CARD', 0, 0, 'L');

// Pool name with professional styling
$pdf->SetFont('helvetica', '', 7);
$pdf->SetXY($header_text_x, $header_y + 7);
$pdf->Cell($card_w - $header_text_x - 3, 3, strtoupper($pool_name), 0, 0, 'L');

// Security element - subtle watermark effect
$pdf->SetTextColor(255, 255, 255, true);
$pdf->SetAlpha(0.15);
$pdf->SetFont('helvetica', 'B', 4);
$pdf->SetXY($card_w - 25, $header_y + $header_h - 3);
$pdf->Cell(22, 2, 'AUTHORIZED PERSONNEL', 0, 0, 'R');
$pdf->SetAlpha(1);

// === PROFESSIONAL PHOTO SECTION ===
// Enhanced photo frame with layered styling
$pdf->SetFillColor(248, 248, 248);
$pdf->SetDrawColor(180, 180, 180);
$pdf->SetLineWidth(0.8);
$pdf->RoundedRect(
    $photo_x - 1,
    $photo_y - 1,
    $photo_size + 2,
    $photo_size + 2,
    1.5,
    '1111',
    'DF'
);

// Inner photo border for professional appearance
$pdf->SetDrawColor(220, 220, 220);
$pdf->SetLineWidth(0.3);
$pdf->RoundedRect(
    $photo_x - 0.3,
    $photo_y - 0.3,
    $photo_size + 0.6,
    $photo_size + 0.6,
    1,
    '1111',
    'D'
);

$pdf->Image($photo_file, $photo_x, $photo_y, $photo_size, $photo_size);

// === COMPREHENSIVE INFORMATION SECTION ===
$pdf->SetTextColor(0, 0, 0);
$current_info_y = $info_y;

// Staff name with enhanced prominence
$pdf->SetFont('helvetica', 'B', 11);
$pdf->SetXY($info_x, $current_info_y);
$pdf->MultiCell($info_w, 4, strtoupper($staff_name), 0, 'L', false, 1);
$current_info_y += 5;

// Staff ID with professional formatting
$pdf->SetFont('helvetica', '', 7);
$pdf->SetTextColor(100, 100, 100);
$pdf->SetXY($info_x, $current_info_y);
$pdf->Cell($info_w, 2.5, 'STAFF IDENTIFICATION NUMBER', 0, 0, 'L');

$pdf->SetFont('helvetica', 'B', 10);
$pdf->SetTextColor(0, 0, 0);
$pdf->SetXY($info_x, $current_info_y + 2.5);
$pdf->Cell($info_w, 3.5, $numeric_staff_id, 0, 0, 'L');
$current_info_y += 7;

// Information grid system for optimal space usage
$grid_col_w = $info_w / 2;
$grid_row_h = 6;

// Row 1: Role and Department
$pdf->SetFont('helvetica', '', 6.5);
$pdf->SetTextColor(100, 100, 100);
$pdf->SetXY($info_x, $current_info_y);
$pdf->Cell($grid_col_w, 2, 'POSITION', 0, 0, 'L');
$pdf->SetXY($info_x + $grid_col_w, $current_info_y);
$pdf->Cell($grid_col_w, 2, 'CONTACT NUMBER', 0, 0, 'L');

$pdf->SetFont('helvetica', 'B', 7.5);
$pdf->SetTextColor(0, 0, 0);
$pdf->SetXY($info_x, $current_info_y + 2);
$pdf->Cell($grid_col_w, 3, strtoupper($staff_role), 0, 0, 'L');
$pdf->SetXY($info_x + $grid_col_w, $current_info_y + 2);
$pdf->Cell($grid_col_w, 3, $staff_contact, 0, 0, 'L');
$current_info_y += $grid_row_h;

// Row 2: Employment details and additional information
$pdf->SetFont('helvetica', '', 6.5);
$pdf->SetTextColor(100, 100, 100);
$pdf->SetXY($info_x, $current_info_y);
$pdf->Cell($grid_col_w, 2, 'EMPLOYMENT DATE', 0, 0, 'L');
$pdf->SetXY($info_x + $grid_col_w, $current_info_y);
$pdf->Cell($grid_col_w, 2, 'DEPARTMENT', 0, 0, 'L');

$pdf->SetFont('helvetica', 'B', 7.5);
$pdf->SetTextColor(0, 0, 0);
$pdf->SetXY($info_x, $current_info_y + 2);
$pdf->Cell($grid_col_w, 3, $staff_since, 0, 0, 'L');
$pdf->SetXY($info_x + $grid_col_w, $current_info_y + 2);
$pdf->Cell($grid_col_w, 3, 'OPERATIONS', 0, 0, 'L');
$current_info_y += $grid_row_h;

// Additional information section utilizing remaining space
if (!empty($staff_address) && $staff_address !== 'Address Not Available') {
    $pdf->SetFont('helvetica', '', 6.5);
    $pdf->SetTextColor(100, 100, 100);
    $pdf->SetXY($info_x, $current_info_y);
    $pdf->Cell($info_w, 2, 'RESIDENTIAL ADDRESS', 0, 0, 'L');

    $pdf->SetFont('helvetica', 'B', 6.5);
    $pdf->SetTextColor(0, 0, 0);
    $pdf->SetXY($info_x, $current_info_y + 2);
    $pdf->MultiCell($info_w, 2.5, strtoupper($staff_address), 0, 'L', false, 1);
}

// === ENHANCED WORK SCHEDULE SECTION ===
// Professional background with subtle gradient
$pdf->SetFillColor(245, 248, 250);
$pdf->SetDrawColor(200, 200, 200);
$pdf->SetLineWidth(0.4);
$pdf->RoundedRect($safe_margin, $schedule_y, $schedule_w, $schedule_h, 1.2, '1111', 'DF');

// Schedule header with enhanced styling
$pdf->SetFont('helvetica', 'B', 7.5);
$pdf->SetTextColor(30, 30, 30);
$pdf->SetXY($safe_margin + 2, $schedule_y + 1);
$pdf->Cell($schedule_w - 4, 2.5, 'WORK SCHEDULE', 0, 0, 'C');

// Detailed schedule information
$schedule_content_y = $schedule_y + 3.5;
$shift_row_h = 2.2;

if (!empty($shift1_timing) || !empty($shift2_timing)) {
    $pdf->SetFont('helvetica', '', 6);
    $pdf->SetTextColor(80, 80, 80);

    if (!empty($shift1_timing)) {
        $pdf->SetXY($safe_margin + 3, $schedule_content_y);
        $pdf->Cell(15, $shift_row_h, 'SHIFT 1:', 0, 0, 'L');
        $pdf->SetFont('helvetica', 'B', 7);
        $pdf->SetTextColor(0, 0, 0);
        $pdf->SetXY($safe_margin + 18, $schedule_content_y);
        $pdf->Cell($schedule_w - 21, $shift_row_h, $shift1_timing, 0, 0, 'L');
        $schedule_content_y += $shift_row_h;
    }

    if (!empty($shift2_timing)) {
        $pdf->SetFont('helvetica', '', 6);
        $pdf->SetTextColor(80, 80, 80);
        $pdf->SetXY($safe_margin + 3, $schedule_content_y);
        $pdf->Cell(15, $shift_row_h, 'SHIFT 2:', 0, 0, 'L');
        $pdf->SetFont('helvetica', 'B', 7);
        $pdf->SetTextColor(0, 0, 0);
        $pdf->SetXY($safe_margin + 18, $schedule_content_y);
        $pdf->Cell($schedule_w - 21, $shift_row_h, $shift2_timing, 0, 0, 'L');
    }
} else {
    $pdf->SetFont('helvetica', 'I', 6);
    $pdf->SetTextColor(120, 120, 120);
    $pdf->SetXY($safe_margin + 3, $schedule_content_y);
    $pdf->Cell($schedule_w - 6, $shift_row_h, 'Working hours as assigned by management', 0, 0, 'C');
}

// === PROFESSIONAL BARCODE INTEGRATION ===
// Barcode background for enhanced visibility
$pdf->SetFillColor(255, 255, 255);
$pdf->SetDrawColor(240, 240, 240);
$pdf->SetLineWidth(0.3);
$pdf->RoundedRect($barcode_x - 1, $barcode_y - 0.5, $barcode_w + 2, $barcode_h + 2, 0.8, '1111', 'DF');

$pdf->Image('@' . $barcode_image_data, $barcode_x, $barcode_y, $barcode_w, $barcode_h, 'PNG');

// Barcode identification with enhanced formatting
$pdf->SetFont('helvetica', '', 6);
$pdf->SetTextColor(80, 80, 80);
$pdf->SetXY($barcode_x, $barcode_y + $barcode_h + 0.5);
$pdf->Cell($barcode_w, 2, 'ID: ' . $numeric_staff_id, 0, 0, 'C');

// === COMPREHENSIVE FOOTER SECTION ===
$pdf->SetFont('helvetica', 'I', 4.5);
$pdf->SetTextColor(100, 100, 100);
$pdf->SetXY($safe_margin, $footer_y);
$pdf->Cell(
    $card_w - (2 * $safe_margin),
    2,
    "Official Staff Identification - Property of {$pool_name} - Report if lost or damaged",
    0,
    0,
    'C'
);

// Security footer with validation code
$pdf->SetFont('helvetica', '', 3.5);
$pdf->SetXY($safe_margin, $footer_y + 1.5);
$validation_code = 'VAL-' . date('Ymd') . '-' . substr(md5($numeric_staff_id . $pool_name), 0, 6);
$pdf->Cell(
    $card_w - (2 * $safe_margin),
    1.5,
    "Validation Code: {$validation_code} | Valid for current employment period only",
    0,
    0,
    'C'
);

// === SECURITY FEATURES ===
// Micro-text security border
$pdf->SetFont('helvetica', '', 2);
$pdf->SetTextColor(200, 200, 200);
for ($i = 0; $i < 20; $i++) {
    $x_pos = 3 + ($i * 4);
    if ($x_pos < $card_w - 10) {
        $pdf->SetXY($x_pos, 1);
        $pdf->Cell(3, 1, 'SEC', 0, 0, 'C');
    }
}

// --- STEP 8: CLEANUP & OUTPUT ---
if (ob_get_length()) ob_end_clean();
error_reporting($old_error);

$conn->close();

$pdf->Output('Staff-ID-Card-' . $numeric_staff_id . '.pdf', 'I');
exit;
