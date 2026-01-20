<?php
// generate-id-card.php
// ----------------------------------------------------------------------------
// Completely reconstructed layout with professional design and optimal space utilization
// All backend logic (auth, DB fetch, barcode generation, PDF creation) remains unchanged
// ----------------------------------------------------------------------------

ob_start();
require_once '../config.php';
require_once '../tcpdf/tcpdf.php';

// Picqer Barcode includes
require_once __DIR__ . '/../barcode-library/src/Exceptions/BarcodeException.php';
require_once __DIR__ . '/../barcode-library/src/Types/TypeInterface.php';
require_once __DIR__ . '/../barcode-library/src/Barcode.php';
require_once __DIR__ . '/../barcode-library/src/BarcodeBar.php';
require_once __DIR__ . '/../barcode-library/src/Types/TypeCode128.php';
require_once __DIR__ . '/../barcode-library/src/Renderers/RendererInterface.php';
require_once __DIR__ . '/../barcode-library/src/Renderers/PngRenderer.php';
require_once __DIR__ . '/../barcode-library/src/BarcodeGenerator.php';
require_once __DIR__ . '/../barcode-library/src/BarcodeGeneratorPNG.php';

// Ensure session is only started once
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

// Authentication & pool check (unchanged backend logic)
if (
    !isset($_SESSION['loggedin']) ||
    $_SESSION['loggedin'] !== true ||
    !isset($_SESSION['pool_id'])
) {
    ob_end_clean();
    die('Access Denied. Please login.');
}
$pool_id = $_SESSION['pool_id'];

// Validate member ID (unchanged backend logic)
$member_id = isset($_GET['id']) ? (int)$_GET['id'] : 0;
if ($member_id <= 0) {
    ob_end_clean();
    die('Invalid member ID.');
}

// Fetch data from database (unchanged backend logic)
$conn = new mysqli(DB_SERVER, DB_USERNAME, DB_PASSWORD, DB_NAME);
if ($conn->connect_error) {
    ob_end_clean();
    die('Database connection error.');
}
$sql = "
  SELECT
    m.name,
    m.member_id,
    m.photo,
    m.plan,
    m.end_date,
    m.contact,
    m.created_at,
    p.name       AS pool_name,
    p.logo_path
  FROM members m
  JOIN swimming_pools p ON m.pool_id = p.id
  WHERE m.id      = ?
    AND m.pool_id = ?
";
$stmt = $conn->prepare($sql);
if (!$stmt) {
    $conn->close();
    ob_end_clean();
    die('Database error (prepare failed).');
}
$stmt->bind_param('ii', $member_id, $pool_id);
$stmt->execute();
$result = $stmt->get_result();
if ($result->num_rows === 0) {
    $stmt->close();
    $conn->close();
    ob_end_clean();
    die('Member not found or permission denied.');
}
$data = $result->fetch_assoc();
$stmt->close();
$conn->close();

// Normalize fields + image paths (unchanged backend logic)
$member_name    = $data['name']       ?? 'Member Name';
$member_card_id = $data['member_id']  ?? '';

$uploads    = __DIR__ . '/../uploads/members/';
$photo_file = $uploads . ($data['photo'] ?? '');
if (empty($data['photo']) || !file_exists($photo_file)) {
    $photo_file = $uploads . 'default.png';
}

$pool_name  = $data['pool_name'] ?? 'Branch';
$logo_cand  = __DIR__ . '/../' . ltrim($data['logo_path'] ?? '', '/');
$logo_file  = file_exists($logo_cand) ? $logo_cand : '';

$plan       = $data['plan']       ?? '-';
$valid_till = !empty($data['end_date'])
    ? date('d/m/Y', strtotime($data['end_date']))
    : '-';
$contact    = $data['contact']    ?? '-';
$member_since = !empty($data['created_at'])
    ? date('d M, Y', strtotime($data['created_at']))
    : '-';

// Generate barcode PNG (unchanged backend logic)
// Check if GD extension is available
if (!extension_loaded('gd')) {
    ob_end_clean();
    die('GD extension is required for barcode generation. Please enable GD extension in PHP.');
}

$generator   = new Picqer\Barcode\BarcodeGeneratorPNG();
$barcode_str = (string)$member_card_id;
$barcode_png = $generator->getBarcode(
    $barcode_str,
    $generator::TYPE_CODE_128,
    1,    // Changed from 1.5 to 1 to fix deprecated float conversion
    35    // Optimized height for professional appearance
);

// Suppress minor warnings/notices during PDF creation
$old_error = error_reporting();
error_reporting($old_error & ~E_WARNING & ~E_NOTICE & ~E_DEPRECATED);

// Create TCPDF (90×60 mm) - unchanged
$pdf = new TCPDF('L', 'mm', [90, 60], true, 'UTF-8', false);
$pdf->setPrintHeader(false);
$pdf->setPrintFooter(false);
$pdf->SetMargins(2, 2, 2);
$pdf->SetAutoPageBreak(false);
$pdf->AddPage();

// === REDESIGNED LAYOUT CONSTANTS - Professional ID Card Standards ===
$card_w = 90;           // Total card width
$card_h = 60;           // Total card height
$margin = 2;            // Card margin

// Header section - streamlined for better proportion
$header_h = 12;         // Reduced header height for better balance
$header_y = 0;

// Photo section - larger photo for better identification
$photo_size = 28;       // Increased to 28x28mm for better visibility and security
$photo_x = 4;           // Left margin for photo
$photo_y = $header_h + 1.5; // Below header with minimal gap

// Main content area - recalculated for larger photo
$content_x = $photo_x + $photo_size + 2.5; // Start after larger photo + gap
$content_y = $photo_y;    // Align with photo top
$content_w = $card_w - $content_x - 2; // Use remaining width efficiently
$content_h = $photo_size + 3;  // Extend content area to utilize full space

// Contact/Member info section - positioned after main content
$contact_y = $content_y + $content_h + 1; // After main content
$contact_h = 6;           // Height for contact information section

// Barcode section - moved to bottom with optimized spacing
$barcode_y = $contact_y + $contact_h + 0.5; // Slightly reduced gap for better visual balance
$barcode_w = 50;          // Slightly smaller for bottom positioning
$barcode_h = 5;           // Compact height for bottom area
$barcode_x = ($card_w - $barcode_w) / 2; // Center horizontally

// Footer section - minimal space after barcode
$footer_y = $barcode_y + $barcode_h + 1; // After barcode
$footer_h = $card_h - $footer_y - 1;     // Use remaining space

// === CARD BACKGROUND AND BORDER ===
// Clean white background with professional border
$pdf->SetFillColor(255, 255, 255);
$pdf->Rect(0, 0, $card_w, $card_h, 'F');

// Professional border with rounded corners effect
$pdf->SetDrawColor(200, 200, 200);
$pdf->SetLineWidth(0.3);
$pdf->RoundedRect(1, 1, $card_w - 2, $card_h - 2, 1.5, '1111', 'D');

// === HEADER SECTION - Modern gradient design ===
// Primary header background with professional blue gradient
$pdf->SetFillColor(41, 128, 185);  // Professional blue
$pdf->Rect(0, $header_y, $card_w, $header_h, 'F');

// Secondary gradient strip for depth
$pdf->SetFillColor(52, 152, 219);  // Lighter blue
$pdf->Rect(0, $header_y, $card_w, $header_h * 0.4, 'F');

// Pool logo positioning - optimized for visibility
if ($logo_file) {
    $logo_size = $header_h - 2;
    $pdf->Image($logo_file, 2, $header_y + 1, $logo_size, $logo_size);
    $title_x = 2 + $logo_size + 2; // Position title after logo
} else {
    $title_x = 4; // No logo, start from margin
}

// Header title - professional typography
$pdf->SetFont('helvetica', 'B', 9);
$pdf->SetTextColor(255, 255, 255);
$pdf->SetXY($title_x, $header_y + 1.5);
$pdf->Cell($card_w - $title_x - 2, 4, 'POOL MEMBERSHIP CARD', 0, 0, 'L');

// Pool name subtitle
$pdf->SetFont('helvetica', '', 6.5);
$pdf->SetXY($title_x, $header_y + 6);
$pdf->Cell($card_w - $title_x - 2, 3, strtoupper($pool_name), 0, 0, 'L');

// === PHOTO SECTION - Professional ID photo with frame ===
// Photo frame background
$pdf->SetFillColor(248, 248, 248);
$pdf->SetDrawColor(180, 180, 180);
$pdf->SetLineWidth(0.5);
$pdf->RoundedRect(
    $photo_x - 0.5,
    $photo_y - 0.5,
    $photo_size + 1,
    $photo_size + 1,
    1,
    '1111',
    'DF'
);

// Member photo
$pdf->Image($photo_file, $photo_x, $photo_y, $photo_size, $photo_size);

// === MEMBER INFORMATION SECTION - Optimized layout ===
$pdf->SetTextColor(0, 0, 0);
$info_y = $content_y; // Start at same level as photo

// Member name - prominent display
$pdf->SetFont('helvetica', 'B', 11);
$pdf->SetXY($content_x, $info_y);
$name_lines = $pdf->MultiCell($content_w, 4, strtoupper($member_name), 0, 'L', false, 0);
$info_y += (substr_count($member_name, "\n") + 1) * 4 + 1; // Dynamic spacing based on name length

// Member ID section - clear hierarchy
$pdf->SetFont('helvetica', '', 7);
$pdf->SetTextColor(90, 90, 90);
$pdf->SetXY($content_x, $info_y);
$pdf->Cell($content_w, 3, 'MEMBER ID', 0, 0, 'L');

$pdf->SetFont('helvetica', 'B', 13);
$pdf->SetTextColor(0, 0, 0);
$pdf->SetXY($content_x, $info_y + 3);
$pdf->Cell($content_w, 4, $member_card_id, 0, 0, 'L');
$info_y += 8;

// Enhanced two-column layout with better spacing utilization
$col_w = $content_w / 2; // Split available width evenly

// Plan (left column) - improved typography and spacing
$pdf->SetFont('helvetica', '', 7);
$pdf->SetTextColor(85, 85, 85);
$pdf->SetXY($content_x, $info_y);
$pdf->Cell($col_w, 3, 'PLAN', 0, 0, 'L');
$pdf->SetFont('helvetica', 'B', 9);
$pdf->SetTextColor(0, 0, 0);
$pdf->SetXY($content_x, $info_y + 3);
$pdf->Cell($col_w, 4, $plan, 0, 0, 'L');

// Valid Thru (right column) - enhanced readability
$pdf->SetFont('helvetica', '', 7);
$pdf->SetTextColor(85, 85, 85);
$pdf->SetXY($content_x + $col_w, $info_y);
$pdf->Cell($col_w, 3, 'VALID THRU', 0, 0, 'L');
$pdf->SetFont('helvetica', 'B', 9);
$pdf->SetTextColor(0, 0, 0);
$pdf->SetXY($content_x + $col_w, $info_y + 3);
$pdf->Cell($col_w, 4, $valid_till, 0, 0, 'L');

// Additional member information utilizing the extra space from larger photo
$info_y += 8; // Move down for next section

// Contact and Member Since in the main content area - better organized
$pdf->SetFont('helvetica', '', 6.5);
$pdf->SetTextColor(85, 85, 85);

// Contact section
$pdf->SetXY($content_x, $info_y);
$pdf->Cell($col_w, 2.5, 'CONTACT', 0, 0, 'L');
$pdf->SetFont('helvetica', 'B', 8);
$pdf->SetTextColor(0, 0, 0);
$pdf->SetXY($content_x, $info_y + 2.5);
$pdf->Cell($col_w, 3, $contact, 0, 0, 'L');

// Member Since section
$pdf->SetFont('helvetica', '', 6.5);
$pdf->SetTextColor(85, 85, 85);
$pdf->SetXY($content_x + $col_w, $info_y);
$pdf->Cell($col_w, 2.5, 'MEMBER SINCE', 0, 0, 'L');
$pdf->SetFont('helvetica', 'B', 8);
$pdf->SetTextColor(0, 0, 0);
$pdf->SetXY($content_x + $col_w, $info_y + 2.5);
$pdf->Cell($col_w, 3, $member_since, 0, 0, 'L');

// === BARCODE SECTION - Moved to bottom for improved visual flow ===
// Position barcode after all contact information for better organization
$pdf->Image('@' . $barcode_png, $barcode_x, $barcode_y, $barcode_w, $barcode_h, 'PNG');

// Barcode number - clean positioning below barcode
$pdf->SetFont('helvetica', '', 6);
$pdf->SetTextColor(100, 100, 100);
$pdf->SetXY($barcode_x, $barcode_y + $barcode_h + 0.5);
$pdf->Cell($barcode_w, 2, $barcode_str, 0, 0, 'C');

// === FOOTER SECTION - Simplified design ===
// Card ownership notice positioned at absolute bottom
$pdf->SetFont('helvetica', 'I', 4);
$pdf->SetTextColor(120, 120, 120);
$pdf->SetXY(2, $card_h - 2);
$pdf->Cell(
    $card_w - 4,
    1.5,
    "Property of {$pool_name} - Report loss to branch office",
    0,
    0,
    'C'
);

// Cleanup & output (unchanged backend logic)
if (ob_get_length()) ob_end_clean();
error_reporting($old_error);
$pdf->Output("ID-Card-{$member_card_id}.pdf", 'I');
exit;
