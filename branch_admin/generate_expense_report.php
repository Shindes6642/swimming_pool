<?php
// Start output buffering immediately
ob_start();

// Standard includes for report generation - Fixed paths
session_start();

// Security check: ensure user is logged in as branch admin
if (!isset($_SESSION["loggedin"]) || $_SESSION["loggedin"] !== true || $_SESSION["role"] !== "branch_admin") {
    die("Access Denied. Please login as branch admin.");
}

require_once __DIR__ . '/../includes/db.php';
require_once __DIR__ . '/../tcpdf/tcpdf.php';

// Security check: ensure it's a POST request with required data
if ($_SERVER['REQUEST_METHOD'] !== 'POST' || empty($_POST['start_date']) || empty($_POST['end_date'])) {
    die("Invalid request. Please generate reports from the Expenses page.");
}

$pool_id = $_SESSION['pool_id'];
$start_date = $_POST['start_date'];
$end_date = $_POST['end_date'];

// Validate dates
if (!strtotime($start_date) || !strtotime($end_date)) {
    die("Invalid date format provided.");
}

// Ensure end date is not before start date
if (strtotime($end_date) < strtotime($start_date)) {
    die("End date cannot be before start date.");
}

// Fetch Branch Name & Logo
$pool_name = 'Branch';
$logo_path = '';
$stmt_pool = $conn->prepare("SELECT name, logo_path FROM swimming_pools WHERE id = ?");
if (!$stmt_pool) {
    die("Database error: " . $conn->error);
}
$stmt_pool->bind_param("i", $pool_id);
$stmt_pool->execute();
if ($res = $stmt_pool->get_result()) {
    if ($row = $res->fetch_assoc()) {
        $pool_name = htmlspecialchars($row['name']);
        if (!empty($row['logo_path']) && file_exists(__DIR__ . '/../' . $row['logo_path'])) {
            $logo_path = '../' . $row['logo_path']; // relative path for TCPDF
        }
    }
}
$stmt_pool->close();

// --- Fetch Expenses Data ---
$expenses = [];
$total_expenses = 0;
$sql = "SELECT e.*, s.name as staff_name 
        FROM expenses e 
        LEFT JOIN staff s ON e.staff_id = s.id 
        WHERE e.pool_id = ? AND e.date BETWEEN ? AND ? 
        ORDER BY e.date ASC";
$stmt = $conn->prepare($sql);
if (!$stmt) {
    die("Database error: " . $conn->error);
}
$stmt->bind_param("iss", $pool_id, $start_date, $end_date);
$stmt->execute();
$result = $stmt->get_result();
while ($row = $result->fetch_assoc()) {
    $expenses[] = $row;
    $total_expenses += floatval($row['amount']);
}
$stmt->close();
$conn->close();

// ===================================================================
// Enhanced Professional PDF Class with First-Page-Only Header
// (uses dejavusans for proper Unicode support including the ₹ symbol)
// ===================================================================
class ExpenseReportPDF extends TCPDF
{
    private $branchName = 'Branch';
    private $reportPeriod = '';
    private $logoPath = '';

    public function setBranchName($name)
    {
        $this->branchName = $name;
    }

    public function setReportPeriod($period)
    {
        $this->reportPeriod = $period;
    }

    public function setLogoPath($path)
    {
        $this->logoPath = $path;
    }

    public function Header()
    {
        // Only show full header on first page
        if ($this->getPage() == 1) {
            // Header background with gradient effect
            $this->SetFillColor(240, 248, 255);
            $this->Rect(10, 5, 190, 45, 'F');

            // Header border
            $this->SetLineStyle(array('width' => 1, 'cap' => 'butt', 'join' => 'miter', 'dash' => 0, 'color' => array(70, 130, 180)));
            $this->Rect(10, 5, 190, 45);

            // Logo with better positioning
            if (!empty($this->logoPath) && file_exists($this->logoPath)) {
                $this->Image($this->logoPath, 15, 10, 25, 25, '', '', '', false, 300, '', false, false, 0, false, false, false);
            }

            // Company Header with professional styling (DejaVu Sans used for Unicode)
            $this->SetFont('dejavusans', 'B', 18);
            $this->SetTextColor(70, 130, 180);
            $this->SetXY(45, 12);
            $this->Cell(0, 8, strtoupper($this->branchName), 0, true, 'L');

            $this->SetFont('dejavusans', '', 9);
            $this->SetTextColor(100, 100, 100);
            $this->SetXY(45, 20);
            $this->Cell(0, 4, 'Swimming Pool Management System', 0, true, 'L');

            // Report title with modern styling
            $this->SetFont('dejavusans', 'B', 16);
            $this->SetTextColor(50, 50, 50);
            $this->SetXY(10, 32);
            $this->Cell(190, 8, 'EXPENSE REPORT', 0, 0, 'C');

            $this->SetFont('dejavusans', '', 9);
            $this->SetTextColor(70, 130, 180);
            $this->SetXY(10, 40);
            $this->Cell(190, 6, $this->reportPeriod, 0, 0, 'C');

            // Report generation info
            $this->SetFont('dejavusans', '', 8);
            $this->SetTextColor(128, 128, 128);
            $this->SetXY(140, 8);
            $this->Cell(55, 4, 'Generated: ' . date('d M Y, H:i'), 0, 0, 'R');
            $this->SetXY(140, 12);
            $this->Cell(55, 4, 'Report ID: EXP-' . date('YmdHis'), 0, 0, 'R');

            // Reset text color
            $this->SetTextColor(0, 0, 0);
            $this->Ln(55);
        } else {
            // Minimal header for subsequent pages
            $this->SetFont('dejavusans', 'B', 10);
            $this->SetTextColor(70, 130, 180);
            $this->Cell(0, 8, $this->branchName . ' - Expense Report', 0, 1, 'C');

            $this->SetLineStyle(array('width' => 0.3, 'cap' => 'butt', 'join' => 'miter', 'dash' => 0, 'color' => array(70, 130, 180)));
            $this->Line(10, $this->GetY(), 200, $this->GetY());

            $this->SetTextColor(0, 0, 0);
            $this->Ln(10);
        }
    }

    public function Footer()
    {
        // Footer line
        $this->SetY(-22);
        $this->SetLineStyle(array('width' => 0.5, 'cap' => 'butt', 'join' => 'miter', 'dash' => 0, 'color' => array(70, 130, 180)));
        $this->Line(10, $this->GetY(), 200, $this->GetY());

        // Footer content
        $this->SetY(-18);
        $this->SetFont('dejavusans', 'I', 8);
        $this->SetTextColor(100, 100, 100);

        // Left footer
        $this->SetXY(10, -18);
        $this->Cell(60, 5, 'Swimming Pool Management', 0, false, 'L');
        $this->SetXY(10, -14);
        $this->Cell(60, 5, 'Confidential Document', 0, false, 'L');

        // Center footer - page numbers
        $this->SetXY(70, -16);
        $this->Cell(60, 8, 'Page ' . $this->getAliasNumPage() . ' of ' . $this->getAliasNbPages(), 0, false, 'C');

        // Right footer
        $this->SetXY(140, -18);
        $this->Cell(60, 5, 'Generated: ' . date('d M Y'), 0, false, 'R');
        $this->SetXY(140, -14);
        $this->Cell(60, 5, 'www.poolmanagement.com', 0, false, 'R');

        // Reset text color
        $this->SetTextColor(0, 0, 0);
    }

    public function addExpenseSummary($totalExpenses, $expenseCount, $startDate, $endDate)
    {
        // Expense Summary Section
        $this->SetFillColor(255, 248, 220);
        $this->SetFont('dejavusans', 'B', 12);
        $this->Cell(190, 10, 'EXPENSE SUMMARY', 1, 1, 'C', true);

        $this->SetFont('dejavusans', '', 10);
        $this->SetFillColor(254, 254, 254);

        // Summary statistics
        $period_days = (strtotime($endDate) - strtotime($startDate)) / (60 * 60 * 24) + 1;
        $avg_daily_expense = $period_days > 0 ? $totalExpenses / $period_days : 0;

        $this->Cell(63, 8, 'Total Expenses:', 'LTB', 0, 'L', true);
        $this->Cell(64, 8, 'Total Transactions:', 'TB', 0, 'L', true);
        $this->Cell(63, 8, 'Daily Average:', 'TBR', 1, 'L', true);

        $this->SetFont('dejavusans', 'B', 10);

        // Color code total expenses
        if ($totalExpenses > 50000) {
            $this->SetTextColor(220, 20, 60); // Red for high expenses
        } elseif ($totalExpenses > 20000) {
            $this->SetTextColor(255, 140, 0); // Orange for medium expenses
        } else {
            $this->SetTextColor(0, 128, 0); // Green for low expenses
        }

        $this->Cell(63, 8, '₹ ' . number_format($totalExpenses, 2), 'LB', 0, 'C');

        $this->SetTextColor(70, 130, 180);
        $this->Cell(64, 8, $expenseCount . ' items', 'B', 0, 'C');
        $this->Cell(63, 8, '₹ ' . number_format($avg_daily_expense, 2), 'BR', 1, 'C');

        $this->SetTextColor(0, 0, 0); // Reset color
        $this->Ln(8);
    }
}

// --- PDF Initialization with Enhanced Settings ---
// Use UTF-8 supporting font (DejaVu Sans) by default to ensure ₹ renders correctly
$pdf = new ExpenseReportPDF('P', PDF_UNIT, 'A4', true, 'UTF-8', false);
$pdf->SetCreator('Swimming Pool Management System');
$pdf->SetAuthor($pool_name);
$pdf->SetTitle('Expense Report - ' . $pool_name);
$pdf->SetSubject('Expense Report for period: ' . date('d M Y', strtotime($start_date)) . ' to ' . date('d M Y', strtotime($end_date)));
$pdf->SetKeywords('Swimming Pool, Expense Report, Financial');

// Set default font to DejaVu Sans (supports the ₹ symbol)
$pdf->SetFont('dejavusans', '', 10);

$pdf->setBranchName($pool_name);
$pdf->setReportPeriod('For the period: ' . date('d M, Y', strtotime($start_date)) . ' to ' . date('d M, Y', strtotime($end_date)));
if (!empty($logo_path)) {
    $pdf->setLogoPath(__DIR__ . '/' . $logo_path);
}

$pdf->SetMargins(10, 55, 10);
$pdf->SetAutoPageBreak(TRUE, 25);
$pdf->AddPage();

// Add expense summary
$pdf->addExpenseSummary($total_expenses, count($expenses), $start_date, $end_date);

// --- Enhanced Expense Table ---
$pdf->SetFont('dejavusans', 'B', 11);
$pdf->SetTextColor(70, 130, 180);
$pdf->Cell(190, 8, 'DETAILED EXPENSE RECORD', 0, 1, 'L');
$pdf->SetTextColor(0, 0, 0);

$html = '<style>
            .expense-header { background-color: #d32f2f; color: white; font-weight: bold; text-align: center; }
            .expense-row-even { background-color: #fff3e0; }
            .expense-row-odd { background-color: #ffffff; }
            .total-row { background-color: #f44336; color: white; font-weight: bold; }
            .amount-cell { text-align: right; font-family: monospace; font-weight: bold; }
            .date-cell { font-weight: bold; color: #1976d2; }
         </style>
         <table border="1" cellpadding="8" cellspacing="0" style="font-size: 9pt; border-collapse: collapse; border: 2px solid #d32f2f;">
            <tr class="expense-header">
                <th width="12%" style="border: 1px solid #fff; color: white;">Date</th>
                <th width="35%" style="border: 1px solid #fff; color: white;">Title / Description</th>
                <th width="20%" style="border: 1px solid #fff; color: white;">Logged By</th>
                <th width="15%" style="border: 1px solid #fff; color: white;">Amount (₹)</th>
                <th width="18%" style="border: 1px solid #fff; color: white;">Category</th>
            </tr>';

if (empty($expenses)) {
    $html .= '<tr>
                <td colspan="5" style="text-align: center; padding: 25px; border: 1px solid #dee2e6; color: #666; font-style: italic; background-color: #f8f9fa;">
                    No expenses recorded in the selected period
                </td>
              </tr>';
} else {
    $count = 1;
    foreach ($expenses as $expense) {
        $row_class = ($count % 2 == 0) ? 'expense-row-even' : 'expense-row-odd';

        // Determine expense category based on amount
        $category = '';
        $category_color = '';
        if ($expense['amount'] > 10000) {
            $category = 'Major Expense';
            $category_color = '#f44336';
        } elseif ($expense['amount'] > 5000) {
            $category = 'Medium Expense';
            $category_color = '#ff9800';
        } else {
            $category = 'Minor Expense';
            $category_color = '#4caf50';
        }

        $html .= '<tr class="' . $row_class . '">
                    <td class="date-cell" style="border: 1px solid #dee2e6;">' . date('d M, Y', strtotime($expense['date'])) . '</td>
                    <td style="border: 1px solid #dee2e6;">
                        <strong style="color: #1976d2;">' . htmlspecialchars($expense['title']) . '</strong><br>
                        <span style="color: #666; font-size: 8pt; font-style: italic;">' . htmlspecialchars($expense['description']) . '</span>
                    </td>
                    <td style="border: 1px solid #dee2e6;">
                        <span style="background-color: #e3f2fd; padding: 2px 6px; border-radius: 3px; font-size: 8pt;">
                            ' . htmlspecialchars($expense['staff_name'] ?? 'System') . '
                        </span>
                    </td>
                    <td class="amount-cell" style="border: 1px solid #dee2e6; color: #d32f2f;">₹ ' . number_format($expense['amount'], 2) . '</td>
                    <td style="border: 1px solid #dee2e6; text-align: center;">
                        <span style="background-color: ' . $category_color . '; color: white; padding: 2px 6px; border-radius: 3px; font-size: 7pt; font-weight: bold;">
                            ' . $category . '
                        </span>
                    </td>
                  </tr>';
        $count++;
    }
}

// Enhanced total row
$html .= '<tr class="total-row">
            <td colspan="3" style="text-align: right; border: 1px solid #fff; font-weight: bold; color: white; font-size: 11pt;">
                TOTAL EXPENSES:
            </td>
            <td class="amount-cell" style="border: 1px solid #fff; color: white; font-size: 12pt;">
                ₹ ' . number_format($total_expenses, 2) . '
            </td>
            <td style="border: 1px solid #fff; text-align: center; color: white;">
                ' . count($expenses) . ' Items
            </td>
          </tr>';

$html .= '</table>';

$pdf->writeHTML($html, true, false, true, false, '');

// PROFESSIONAL REPORT FOOTER SECTION (unchanged)

// Professional Report Footer Section
$pdf->Ln(15);

// Report Validation Section
$pdf->SetFillColor(245, 245, 245);
$pdf->SetFont('dejavusans', 'B', 10);
$pdf->Cell(190, 8, 'REPORT VALIDATION & NOTES', 1, 1, 'C', true);

$pdf->SetFont('dejavusans', '', 8);
$validation_html = '<table border="1" cellpadding="8" cellspacing="0" style="font-size: 8pt; border-collapse: collapse;">
                     <tr style="background-color: #f8f9fa;">
                        <td width="50%" style="border: 1px solid #dee2e6;">
                            <strong>Report Details:</strong><br>
                            • Report Type: Expense Report<br>
                            • Generated By: Swimming Pool Management System<br>
                            • Generation Time: ' . date('d M Y, H:i:s') . '<br>
                            • Data Period: ' . date('d M Y', strtotime($start_date)) . ' to ' . date('d M Y', strtotime($end_date)) . '<br>
                            • Total Records: ' . count($expenses) . ' expense entries
                        </td>
                        <td width="50%" style="border: 1px solid #dee2e6;">
                            <strong>Important Notes:</strong><br>
                            • This is an official system-generated report<br>
                            • All data is extracted from live database<br>
                            • For queries, contact pool administration<br>
                            • Report is confidential and for authorized use only<br>
                            • Amounts are displayed in Indian Rupees (₹)
                        </td>
                     </tr>
                   </table>';

$pdf->writeHTML($validation_html, true, false, true, false, '');

// Digital signature area
$pdf->Ln(8);
$pdf->SetFont('dejavusans', '', 8);
$pdf->SetTextColor(128, 128, 128);
$pdf->Cell(0, 6, '────────────────────────────────────────────────────────────────────────────────────────────────────────────────', 0, 1, 'C');
$pdf->Cell(0, 6, 'This document was electronically generated and requires no physical signature for authenticity.', 0, 1, 'C');
$pdf->Cell(0, 6, 'For verification, please contact: ' . $pool_name . ' Administration', 0, 1, 'C');

// --- Output the PDF with Enhanced Filename ---
$filename = 'ExpenseReport_' . preg_replace('/[^a-zA-Z0-9_\-]/', '_', $pool_name) . '_' . date('d-M-Y', strtotime($start_date)) . '_to_' . date('d-M-Y', strtotime($end_date)) . '.pdf';
ob_end_clean(); // Clean any previous output buffer
$pdf->Output($filename, 'I');
exit;
