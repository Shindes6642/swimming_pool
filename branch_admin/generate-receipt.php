<?php
// Start output buffering
ob_start();

// Start session and security check
session_start();

// Security Check
if (!isset($_SESSION["loggedin"]) || $_SESSION["loggedin"] !== true || !isset($_SESSION["pool_id"])) {
    die("Access Denied. Please login.");
}

// Include essential files - Fixed paths
require_once __DIR__ . '/../includes/db.php';
require_once __DIR__ . '/../tcpdf/tcpdf.php';

$pool_id = $_SESSION["pool_id"];

// --- Validate URL parameters ---
$type = isset($_GET['type']) ? $_GET['type'] : '';
$id   = isset($_GET['id'])   ? (int)$_GET['id'] : 0;

if (empty($type) || $id === 0) {
    die("Invalid request parameters.");
}

// Validate type parameter
if (!in_array($type, ['registration', 'renewal'])) {
    die("Invalid receipt type specified.");
}

// --- Fetch Pool Details ---
$pool_info = null;
$pool_sql  = "SELECT name, address, logo_path FROM swimming_pools WHERE id = ?";
$ps = $conn->prepare($pool_sql);
if (!$ps) {
    die("Database error: " . $conn->error);
}
$ps->bind_param("i", $pool_id);
$ps->execute();
$res = $ps->get_result();
$pool_info = $res->fetch_assoc();
$ps->close();

if (!$pool_info) {
    die("Could not retrieve pool information.");
}

// --- Fetch Payment Data ---
$data = null;
if ($type === 'registration') {
    $sql = "SELECT m.id AS receipt_id, m.member_id, m.name, m.plan, m.created_at AS payment_date, 
                   m.paid_fee, m.payment_method, m.paid_cash, m.paid_online
            FROM members m
            WHERE m.id = ? AND m.pool_id = ?";
    $stmt = $conn->prepare($sql);
    if (!$stmt) {
        die("Database error: " . $conn->error);
    }
    $stmt->bind_param("ii", $id, $pool_id);
    $stmt->execute();
    $res = $stmt->get_result();
    if ($res->num_rows === 1) {
        $data = $res->fetch_assoc();
        $data['receipt_no'] = 'REG-' . $data['receipt_id'];
        $data['type'] = 'Registration Fee';
    }
    $stmt->close();
} elseif ($type === 'renewal') {
    $sql = "SELECT r.id AS receipt_id, r.receipt_no, r.plan, r.date AS payment_date, 
                   r.paid_fee, r.payment_method, r.paid_cash, r.paid_online, m.name, m.member_id
            FROM renewals r
            JOIN members m ON r.member_id = m.id
            WHERE r.id = ? AND r.pool_id = ?";
    $stmt = $conn->prepare($sql);
    if (!$stmt) {
        die("Database error: " . $conn->error);
    }
    $stmt->bind_param("ii", $id, $pool_id);
    $stmt->execute();
    $res = $stmt->get_result();
    if ($res->num_rows === 1) {
        $data = $res->fetch_assoc();
        $data['type'] = 'Renewal Fee';
    }
    $stmt->close();
}

$conn->close();

if (!$data) {
    die("Could not find the requested payment record or permission denied.");
}

// === Start PDF Generation ===

class ReceiptPDF extends TCPDF
{
    public $pool_info;

    public function setPoolInfo($info)
    {
        $this->pool_info = $info;
    }

    public function Header()
    {
        // Header background
        $this->SetFillColor(240, 248, 255);
        $this->Rect(0, 0, $this->getPageWidth(), 45, 'F');

        // Logo
        if (!empty($this->pool_info['logo_path'])) {
            $logo_path = __DIR__ . '/../' . ltrim($this->pool_info['logo_path'], '/');
            if (file_exists($logo_path)) {
                $this->Image($logo_path, 15, 8, 20, 20, '', '', '', false, 300, '', false, false, 0, false, false, false);
            }
        }

        // Title
        $this->SetFont('helvetica', 'B', 20);
        $this->SetTextColor(70, 130, 180);
        $this->SetXY(45, 10);
        $this->Cell(0, 10, 'PAYMENT RECEIPT', 0, false, 'L');

        // Pool Name & Address
        $this->SetFont('helvetica', 'B', 14);
        $this->SetTextColor(25, 25, 112);
        $this->SetXY(45, 20);
        $this->Cell(0, 6, htmlspecialchars($this->pool_info['name']), 0, false, 'L');

        $this->SetFont('helvetica', '', 10);
        $this->SetTextColor(105, 105, 105);
        $this->SetXY(45, 28);
        $this->Cell(0, 5, htmlspecialchars($this->pool_info['address']), 0, false, 'L');

        // Divider line
        $this->SetDrawColor(70, 130, 180);
        $this->SetLineWidth(1);
        $this->Line(15, 40, $this->getPageWidth() - 15, 40);

        $this->SetTextColor(0, 0, 0); // Reset color
        $this->Ln(8);
    }

    public function Footer()
    {
        $this->SetY(-25);

        // Footer background
        $this->SetFillColor(248, 249, 250);
        $this->Rect(0, $this->GetY() - 5, $this->getPageWidth(), 30, 'F');

        // Footer line
        $this->SetDrawColor(220, 220, 220);
        $this->Line(15, $this->GetY() - 2, $this->getPageWidth() - 15, $this->GetY() - 2);

        $this->SetFont('helvetica', 'I', 9);
        $this->SetTextColor(108, 117, 125);
        $this->Cell(0, 6, 'Thank you for choosing ' . htmlspecialchars($this->pool_info['name']) . '.', 0, false, 'C');
        $this->Ln(4);
        $this->SetFont('helvetica', 'I', 8);
        $this->Cell(0, 5, 'This is a computer-generated receipt and requires no signature.', 0, false, 'C');

        $this->SetTextColor(0, 0, 0); // Reset color
    }
}

$pdf = new ReceiptPDF(PDF_PAGE_ORIENTATION, PDF_UNIT, PDF_PAGE_FORMAT, true, 'UTF-8', false);
$pdf->setPoolInfo($pool_info);

// Set metadata
$pdf->SetCreator('Swimming Pool Management System');
$pdf->SetTitle('Payment Receipt - ' . $data['receipt_no']);
$pdf->SetSubject('Payment Receipt');

// Increase top margin to clear header overlap
$pdf->SetMargins(15, 50, 15);
$pdf->SetHeaderMargin(10);
$pdf->SetFooterMargin(30);
$pdf->SetAutoPageBreak(TRUE, 35);
$pdf->AddPage();

// Small gap after header
$pdf->Ln(5);

// Receipt content styling
$html = '<style>
    .receipt-table { 
        border-collapse: collapse; 
        width: 100%; 
        font-family: helvetica;
        margin-bottom: 20px;
    }
    .info-row td { 
        padding: 8px; 
        border: 1px solid #dee2e6;
        font-size: 11pt;
    }
    .info-label { 
        font-weight: bold; 
        width: 140px; 
        background-color: #f8f9fa;
        color: #495057; 
    }
    .details-header { 
        background-color: #007bff; 
        color: #fff; 
        padding: 10px; 
        font-weight: bold;
        text-align: center;
    }
    .details-row td { 
        padding: 8px; 
        border: 1px solid #dee2e6;
        font-size: 10pt;
    }
    .total-row { 
        background-color: #28a745; 
        color: white;
        font-weight: bold; 
        font-size: 12pt;
    }
    .amount-cell {
        text-align: right;
        font-family: monospace;
        font-weight: bold;
    }
    .receipt-header {
        background-color: #e3f2fd;
        padding: 15px;
        border-radius: 5px;
        margin-bottom: 15px;
        border-left: 4px solid #2196f3;
    }
</style>';

// Receipt Header Info
$html .= '<div class="receipt-header">
            <h3 style="margin: 0 0 10px 0; color: #1976d2;">Receipt Information</h3>
            <p style="margin: 0; color: #666;">Receipt generated on: ' . date('d M Y \a\t g:i A') . '</p>
          </div>';

// Basic Information Table
$html .= '<table class="receipt-table">';
$html .= '<tr class="info-row">';
$html .= '<td class="info-label">Receipt No:</td>';
$html .= '<td>' . htmlspecialchars($data['receipt_no']) . '</td>';
$html .= '<td class="info-label">Date:</td>';
$html .= '<td>' . date('d M, Y', strtotime($data['payment_date'])) . '</td>';
$html .= '</tr>';

$html .= '<tr class="info-row">';
$html .= '<td class="info-label">Member Name:</td>';
$html .= '<td>' . htmlspecialchars($data['name']) . '</td>';
$html .= '<td class="info-label">Member ID:</td>';
$html .= '<td>' . htmlspecialchars($data['member_id']) . '</td>';
$html .= '</tr>';

$html .= '<tr class="info-row">';
$html .= '<td class="info-label">Payment Method:</td>';
$html .= '<td>' . htmlspecialchars(ucfirst($data['payment_method'] ?? 'Cash')) . '</td>';
$html .= '<td class="info-label">Transaction Type:</td>';
$html .= '<td>' . htmlspecialchars($data['type']) . '</td>';
$html .= '</tr>';
$html .= '</table>';

// Payment Details Table
$html .= '<table class="receipt-table">';
$html .= '<tr class="details-header">';
$html .= '<th>Description</th>';
$html .= '<th width="20%">Cash Payment (₹)</th>';
$html .= '<th width="20%">Online Payment (₹)</th>';
$html .= '<th width="20%">Total Amount (₹)</th>';
$html .= '</tr>';

$html .= '<tr class="details-row">';
$html .= '<td>' . htmlspecialchars($data['type']) . ' for ' . htmlspecialchars($data['plan']) . ' Plan</td>';
$html .= '<td class="amount-cell">' . number_format($data['paid_cash'] ?? 0, 2) . '</td>';
$html .= '<td class="amount-cell">' . number_format($data['paid_online'] ?? 0, 2) . '</td>';
$html .= '<td class="amount-cell">' . number_format($data['paid_fee'], 2) . '</td>';
$html .= '</tr>';

$html .= '<tr class="total-row">';
$html .= '<td style="text-align: right; padding: 12px;"><strong>TOTAL PAID:</strong></td>';
$html .= '<td class="amount-cell" style="padding: 12px;">' . number_format($data['paid_cash'] ?? 0, 2) . '</td>';
$html .= '<td class="amount-cell" style="padding: 12px;">' . number_format($data['paid_online'] ?? 0, 2) . '</td>';
$html .= '<td class="amount-cell" style="padding: 12px; font-size: 14pt;">₹ ' . number_format($data['paid_fee'], 2) . '</td>';
$html .= '</tr>';
$html .= '</table>';

// Add terms and conditions
$html .= '<div style="margin-top: 20px; padding: 10px; background-color: #fff3cd; border-radius: 5px; border-left: 4px solid #ffc107;">
            <h4 style="margin: 0 0 8px 0; color: #856404;">Terms & Conditions:</h4>
            <ul style="margin: 0; padding-left: 20px; color: #856404; font-size: 9pt;">
                <li>This receipt is valid for the specified period only.</li>
                <li>Please keep this receipt for your records.</li>
                <li>No refunds will be provided after 48 hours of payment.</li>
                <li>Contact administration for any discrepancies.</li>
            </ul>
          </div>';

$pdf->writeHTML($html, true, false, true, false, '');

// Clean output buffer and generate PDF
ob_end_clean();
$filename = 'Receipt-' . preg_replace('/[^a-zA-Z0-9_\-]/', '_', $data['receipt_no']) . '.pdf';
$pdf->Output($filename, 'I');
exit;
