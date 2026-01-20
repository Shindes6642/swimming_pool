<?php
require_once '../config.php';
require_once '../tcpdf/tcpdf.php';

// Security check for admin role
if (!isset($_SESSION["loggedin"]) || $_SESSION["loggedin"] !== true || $_SESSION["role"] !== 'admin') {
    die("Access Denied. Please login as admin.");
}

// Custom PDF class to create a branded header and footer
class GlobalReportPDF extends TCPDF
{
    public $report_title;
    public $report_subtitle = '';

    public function setReportDetails($title, $subtitle = '')
    {
        $this->report_title = $title;
        $this->report_subtitle = $subtitle;
    }

    public function Header()
    {
        // Company logo
        $image_file = K_PATH_IMAGES . 'logo.png';
        if (file_exists($image_file)) {
            $this->Image($image_file, 15, 10, 25, '', 'PNG', '', 'T', false, 300, '', false, false, 0, false, false, false);
        }
        
        // Main title
        $this->SetFont('helvetica', 'B', 20);
        $this->SetTextColor(44, 62, 80);
        $this->Cell(0, 15, 'Global Business Report', 0, true, 'C', 0, '', 0, false, 'M', 'M');
        
        // Subtitle
        $this->SetFont('helvetica', 'I', 12);
        $this->SetTextColor(52, 73, 94);
        $this->Cell(0, 10, $this->report_subtitle, 0, true, 'C', 0, '', 0, false, 'M', 'M');
        
        // Generated date and time
        $this->SetFont('helvetica', '', 8);
        $this->SetTextColor(127, 140, 141);
        $this->Cell(0, 5, 'Generated on: ' . date('d M, Y H:i:s'), 0, true, 'C', 0, '', 0, false, 'M', 'M');
        
        // Line separator
        $this->SetDrawColor(189, 195, 199);
        $this->Line(15, 40, $this->getPageWidth() - 15, 40);
    }

    public function Footer()
    {
        // Line separator
        $this->SetY(-25);
        $this->SetDrawColor(189, 195, 199);
        $this->Line(15, $this->GetY(), $this->getPageWidth() - 15, $this->GetY());
        
        // Footer content
        $this->SetY(-20);
        $this->SetFont('helvetica', 'I', 8);
        $this->SetTextColor(127, 140, 141);
        
        // Left: Company name
        $this->Cell(0, 10, 'Global Business Management System', 0, false, 'L');
        
        // Right: Page number
        $this->Cell(0, 10, 'Page ' . $this->getAliasNumPage() . ' of ' . $this->getAliasNbPages(), 0, false, 'R');
    }
}

// Initialize PDF with enhanced settings
$pdf = new GlobalReportPDF(PDF_PAGE_ORIENTATION, PDF_UNIT, PDF_PAGE_FORMAT, true, 'UTF-8', false);
$pdf->SetCreator('Global Business Management System');
$pdf->SetAuthor('Admin Panel');
$pdf->SetSubject('Business Report');
$pdf->SetMargins(15, 45, 15);
$pdf->SetHeaderMargin(5);
$pdf->SetFooterMargin(15);
$pdf->SetAutoPageBreak(TRUE, 25);

// Database connection
$conn = new mysqli(DB_SERVER, DB_USERNAME, DB_PASSWORD, DB_NAME);
if ($conn->connect_error) {
    die("Connection failed: " . $conn->connect_error);
}

// Initialize variables
$report_type = $_POST['report_type'] ?? 'none';
$start_date = '';
$end_date = '';
$branch_id = null;
$report_title = 'Invalid Report';
$report_subtitle = '';
$html_content = '';

// Determine parameters based on report type
if ($report_type === 'daily_summary') {
    $report_title = "Today's Comprehensive Financial Summary";
    $start_date = date('Y-m-d');
    $end_date = date('Y-m-d');
    $report_subtitle = 'Daily Report for: ' . date('l, d M Y');
    
} elseif ($report_type === 'branch_earnings_datewise') {
    $report_title = 'Branch-wise Detailed Financial Analysis';
    $start_date = $_POST['start_date'] ?? date('Y-m-d');
    $end_date = $_POST['end_date'] ?? date('Y-m-d');
    $branch_id = (int)($_POST['branch_id'] ?? 0);

    if ($branch_id > 0) {
        $branch_stmt = $conn->prepare("SELECT name, address, phone FROM swimming_pools WHERE id = ?");
        $branch_stmt->bind_param("i", $branch_id);
        $branch_stmt->execute();
        $branch_result = $branch_stmt->get_result();
        
        if ($branch_data = $branch_result->fetch_assoc()) {
            $branch_name = $branch_data['name'];
            $branch_address = $branch_data['address'] ?? 'N/A';
            $branch_phone = $branch_data['phone'] ?? 'N/A';
            
            $report_subtitle = 'Branch: ' . htmlspecialchars($branch_name) . ' | Period: ' . 
                             date('d M Y', strtotime($start_date)) . ' to ' . date('d M Y', strtotime($end_date));
        }
        $branch_stmt->close();
    }
    
} elseif ($report_type === 'monthly_summary') {
    $month = $_POST['month'] ?? date('Y-m');
    $report_title = 'Monthly Financial Summary';
    $start_date = $month . '-01';
    $end_date = date('Y-m-t', strtotime($start_date));
    $report_subtitle = 'Monthly Report for: ' . date('F Y', strtotime($start_date));
    
} elseif ($report_type === 'all_branches_summary') {
    $report_title = 'All Branches Comprehensive Summary';
    $start_date = date('Y-m-d');
    $end_date = date('Y-m-d');
    $report_subtitle = 'All Branches Report for: ' . date('d M Y');
}

// Set PDF details
$pdf->setReportDetails($report_title, $report_subtitle);
$pdf->SetTitle($report_title);
$pdf->AddPage();

// Initialize totals
$total_earnings = 0;
$total_registrations = 0;
$total_renewals = 0;
$registration_amount = 0;
$renewal_amount = 0;

if (!empty($start_date) && !empty($end_date)) {
    // Build main transaction query
    $sql_registrations = "SELECT 'Registration' as type, m.created_at as date, p.name as branch, 
                         m.name as member, m.phone as phone, m.paid_fee as amount, m.payment_method 
                         FROM members m 
                         JOIN swimming_pools p ON m.pool_id = p.id 
                         WHERE DATE(m.created_at) BETWEEN ? AND ?";
                         
    $sql_renewals = "SELECT 'Renewal' as type, r.date as date, p.name as branch, 
                    m.name as member, m.phone as phone, r.paid_fee as amount, r.payment_method 
                    FROM renewals r 
                    JOIN swimming_pools p ON r.pool_id = p.id 
                    JOIN members m ON r.member_id = m.id 
                    WHERE DATE(r.date) BETWEEN ? AND ?";

    // Add branch filter if specific branch selected
    if ($branch_id) {
        $sql_registrations .= " AND m.pool_id = ?";
        $sql_renewals .= " AND r.pool_id = ?";
    }

    $sql = $sql_registrations . " UNION ALL " . $sql_renewals . " ORDER BY date DESC, type ASC";

    if ($stmt = $conn->prepare($sql)) {
        // Bind parameters
        if ($branch_id) {
            $stmt->bind_param("ssissi", $start_date, $end_date, $branch_id, $start_date, $end_date, $branch_id);
        } else {
            $stmt->bind_param("ssss", $start_date, $end_date, $start_date, $end_date);
        }
        
        $stmt->execute();
        $result = $stmt->get_result();

        // Start building HTML content
        $html_content = '<style>
            .report-header { background-color: #34495e; color: white; padding: 15px; margin-bottom: 20px; }
            .section-title { color: #2c3e50; font-size: 16px; font-weight: bold; margin: 20px 0 10px 0; border-bottom: 2px solid #3498db; padding-bottom: 5px; }
            .summary-table { background-color: #ecf0f1; margin-bottom: 15px; }
            .summary-table td { padding: 8px; font-weight: bold; }
            .data-table { border-collapse: collapse; width: 100%; font-size: 9px; }
            .data-table th { background-color: #3498db; color: white; padding: 8px; text-align: center; font-weight: bold; }
            .data-table td { padding: 6px; border-bottom: 1px solid #bdc3c7; }
            .total-row { background-color: #e8f5e8; font-weight: bold; }
            .registration-row { background-color: #e8f4fd; }
            .renewal-row { background-color: #fff2e8; }
        </style>';

        // Report header with branch info if applicable
        if ($branch_id && isset($branch_name)) {
            $html_content .= '<div class="report-header">
                <h3>Branch Information</h3>
                <table style="width:100%; color:white;">
                    <tr><td><strong>Branch Name:</strong> ' . htmlspecialchars($branch_name) . '</td></tr>';
            if (isset($branch_address)) {
                $html_content .= '<tr><td><strong>Address:</strong> ' . htmlspecialchars($branch_address) . '</td></tr>';
            }
            if (isset($branch_phone)) {
                $html_content .= '<tr><td><strong>Phone:</strong> ' . htmlspecialchars($branch_phone) . '</td></tr>';
            }
            $html_content .= '</table></div>';
        }

        if ($result->num_rows > 0) {
            // Process transactions and calculate totals
            $transactions = [];
            while ($row = $result->fetch_assoc()) {
                $transactions[] = $row;
                $total_earnings += $row['amount'];
                
                if ($row['type'] === 'Registration') {
                    $total_registrations++;
                    $registration_amount += $row['amount'];
                } else {
                    $total_renewals++;
                    $renewal_amount += $row['amount'];
                }
            }

            // Summary section
            $html_content .= '<h3 class="section-title">Executive Summary</h3>
                <table class="summary-table" style="width:100%; margin-bottom:15px;">
                    <tr>
                        <td style="background-color:#e8f5e8;"><strong>Total Transactions:</strong></td>
                        <td style="background-color:#e8f5e8;"><strong>' . count($transactions) . '</strong></td>
                        <td style="background-color:#e8f5e8;"><strong>Total Revenue:</strong></td>
                        <td style="background-color:#e8f5e8;"><strong>₹' . number_format($total_earnings, 2) . '</strong></td>
                    </tr>
                    <tr>
                        <td style="background-color:#e8f4fd;">Total Registrations:</td>
                        <td style="background-color:#e8f4fd;">' . $total_registrations . '</td>
                        <td style="background-color:#e8f4fd;">Registration Revenue:</td>
                        <td style="background-color:#e8f4fd;">₹' . number_format($registration_amount, 2) . '</td>
                    </tr>
                    <tr>
                        <td style="background-color:#fff2e8;">Total Renewals:</td>
                        <td style="background-color:#fff2e8;">' . $total_renewals . '</td>
                        <td style="background-color:#fff2e8;">Renewal Revenue:</td>
                        <td style="background-color:#fff2e8;">₹' . number_format($renewal_amount, 2) . '</td>
                    </tr>
                </table>';

            // Detailed transactions table
            $html_content .= '<h3 class="section-title">Detailed Transaction History</h3>
                <table class="data-table" border="1" cellpadding="4" cellspacing="0">
                    <thead>
                        <tr>
                            <th style="width:8%;">S.No</th>
                            <th style="width:10%;">Date</th>
                            <th style="width:15%;">Branch</th>
                            <th style="width:20%;">Member Name</th>
                            <th style="width:12%;">Phone</th>
                            <th style="width:10%;">Type</th>
                            <th style="width:10%;">Payment Method</th>
                            <th style="width:15%;">Amount</th>
                        </tr>
                    </thead>
                    <tbody>';

            $sr_no = 1;
            foreach ($transactions as $row) {
                $row_class = ($row['type'] === 'Registration') ? 'registration-row' : 'renewal-row';
                $html_content .= '<tr class="' . $row_class . '">
                    <td style="text-align:center;">' . $sr_no++ . '</td>
                    <td style="text-align:center;">' . date('d-m-Y', strtotime($row['date'])) . '</td>
                    <td>' . htmlspecialchars($row['branch']) . '</td>
                    <td>' . htmlspecialchars($row['member']) . '</td>
                    <td style="text-align:center;">' . htmlspecialchars($row['phone'] ?? 'N/A') . '</td>
                    <td style="text-align:center;">' . htmlspecialchars($row['type']) . '</td>
                    <td style="text-align:center;">' . htmlspecialchars($row['payment_method'] ?? 'Cash') . '</td>
                    <td style="text-align:right;">₹' . number_format($row['amount'], 2) . '</td>
                </tr>';
            }

            $html_content .= '</tbody>
                <tfoot>
                    <tr class="total-row">
                        <td colspan="7" style="text-align:right; font-weight:bold; font-size:11px;">GRAND TOTAL:</td>
                        <td style="text-align:right; font-weight:bold; font-size:11px;">₹' . number_format($total_earnings, 2) . '</td>
                    </tr>
                </tfoot>
                </table>';

        } else {
            $html_content .= '<div style="text-align:center; padding:30px; background-color:#f8f9fa; border:1px solid #dee2e6; border-radius:5px;">
                <h3 style="color:#6c757d;">No Data Found</h3>
                <p style="color:#6c757d;">No transactions found for the selected criteria and date range.</p>
                <p style="font-size:12px; color:#6c757d;">Period: ' . date('d M Y', strtotime($start_date)) . ' to ' . date('d M Y', strtotime($end_date)) . '</p>
            </div>';
        }
        $stmt->close();
    }

    // Payment History Analysis (Fixed the $pool_id issue)
    $payment_history_query = "SELECT 
        SUM(amount_paid) AS total_paid, 
        SUM(paid_cash) AS total_cash, 
        SUM(paid_online) AS total_online,
        COUNT(*) as total_transactions
        FROM payment_history 
        WHERE DATE(payment_date) BETWEEN ? AND ?";
    
    // Add branch filter for payment history if branch is selected
    if ($branch_id) {
        $payment_history_query .= " AND pool_id = ?";
    }

    if ($ph_stmt = $conn->prepare($payment_history_query)) {
        if ($branch_id) {
            $ph_stmt->bind_param("ssi", $start_date, $end_date, $branch_id);
        } else {
            $ph_stmt->bind_param("ss", $start_date, $end_date);
        }
        
        $ph_stmt->execute();
        $ph_result = $ph_stmt->get_result();
        
        if ($ph_row = $ph_result->fetch_assoc()) {
            $ph_total_paid = $ph_row['total_paid'] ?? 0;
            $ph_total_cash = $ph_row['total_cash'] ?? 0;
            $ph_total_online = $ph_row['total_online'] ?? 0;
            $ph_total_transactions = $ph_row['total_transactions'] ?? 0;
        } else {
            $ph_total_paid = $ph_total_cash = $ph_total_online = $ph_total_transactions = 0;
        }
        $ph_stmt->close();
    }

    // Add payment history section if data exists
    if ($ph_total_paid > 0 || $ph_total_transactions > 0) {
        $html_content .= '<h3 class="section-title" style="margin-top:25px;">Payment History Analysis</h3>
            <table border="1" cellpadding="8" cellspacing="0" style="width:70%; margin:0 auto; font-size:11px;">
                <thead>
                    <tr style="background-color:#2c3e50; color:white;">
                        <th style="padding:10px;">Payment Method</th>
                        <th style="padding:10px;">Amount</th>
                        <th style="padding:10px;">Percentage</th>
                    </tr>
                </thead>
                <tbody>
                    <tr style="background-color:#e8f4fd;">
                        <td style="padding:8px;"><strong>Cash Payments</strong></td>
                        <td style="text-align:right; padding:8px;">₹' . number_format($ph_total_cash, 2) . '</td>
                        <td style="text-align:center; padding:8px;">' . ($ph_total_paid > 0 ? number_format(($ph_total_cash/$ph_total_paid)*100, 1) : 0) . '%</td>
                    </tr>
                    <tr style="background-color:#fff2e8;">
                        <td style="padding:8px;"><strong>Online Payments</strong></td>
                        <td style="text-align:right; padding:8px;">₹' . number_format($ph_total_online, 2) . '</td>
                        <td style="text-align:center; padding:8px;">' . ($ph_total_paid > 0 ? number_format(($ph_total_online/$ph_total_paid)*100, 1) : 0) . '%</td>
                    </tr>
                    <tr style="background-color:#e8f5e8; font-weight:bold;">
                        <td style="padding:8px;"><strong>Total from Payment History</strong></td>
                        <td style="text-align:right; padding:8px;"><strong>₹' . number_format($ph_total_paid, 2) . '</strong></td>
                        <td style="text-align:center; padding:8px;"><strong>100%</strong></td>
                    </tr>
                </tbody>
            </table>
            <p style="text-align:center; margin-top:10px; font-size:10px; color:#7f8c8d;">
                Total Payment History Transactions: ' . $ph_total_transactions . '
            </p>';
    }

    // Add financial reconciliation summary
    if ($total_earnings > 0 || $ph_total_paid > 0) {
        $variance = $ph_total_paid - $total_earnings;
        $variance_percentage = $total_earnings > 0 ? (($variance / $total_earnings) * 100) : 0;
        
        $html_content .= '<h3 class="section-title" style="margin-top:25px;">Financial Reconciliation</h3>
            <table border="1" cellpadding="8" cellspacing="0" style="width:80%; margin:0 auto; font-size:11px;">
                <tr style="background-color:#3498db; color:white;">
                    <td style="padding:10px; width:60%;"><strong>Description</strong></td>
                    <td style="padding:10px; width:40%; text-align:right;"><strong>Amount</strong></td>
                </tr>
                <tr style="background-color:#e8f4fd;">
                    <td style="padding:8px;">Total from Members/Renewals</td>
                    <td style="text-align:right; padding:8px;">₹' . number_format($total_earnings, 2) . '</td>
                </tr>
                <tr style="background-color:#fff2e8;">
                    <td style="padding:8px;">Total from Payment History</td>
                    <td style="text-align:right; padding:8px;">₹' . number_format($ph_total_paid, 2) . '</td>
                </tr>
                <tr style="background-color:' . ($variance >= 0 ? '#e8f5e8' : '#ffeee8') . ';">
                    <td style="padding:8px;"><strong>Variance</strong></td>
                    <td style="text-align:right; padding:8px;"><strong>₹' . number_format($variance, 2) . '</strong></td>
                </tr>
            </table>';
            
        if (abs($variance) > 0.01) {
            $html_content .= '<p style="text-align:center; margin-top:10px; padding:10px; background-color:#fff3cd; border:1px solid #ffeaa7; font-size:10px;">
                <strong>Note:</strong> There is a variance of ₹' . number_format(abs($variance), 2) . ' between the two calculation methods. 
                Please review the data for any discrepancies.
            </p>';
        }
    }
    
} else {
    $html_content = '<div style="text-align:center; padding:30px; background-color:#f8d7da; border:1px solid #f5c6cb; border-radius:5px; color:#721c24;">
        <h3>Error: Invalid Report Parameters</h3>
        <p>Please go back and select valid report criteria.</p>
    </div>';
}

// Generate footer with report metadata
$html_content .= '<div style="margin-top:30px; padding:15px; background-color:#f8f9fa; border-top:2px solid #3498db; font-size:9px; color:#6c757d;">
    <table style="width:100%;">
        <tr>
            <td><strong>Report Generated:</strong> ' . date('d M Y, H:i:s') . '</td>
            <td style="text-align:right;"><strong>Generated By:</strong> ' . ($_SESSION['username'] ?? 'Admin') . '</td>
        </tr>
        <tr>
            <td><strong>Report Period:</strong> ' . date('d M Y', strtotime($start_date)) . ' to ' . date('d M Y', strtotime($end_date)) . '</td>
            <td style="text-align:right;"><strong>System:</strong> Global Business Management</td>
        </tr>
    </table>
</div>';

// Output PDF
$pdf->SetFont('helvetica', '', 9);
$pdf->writeHTML($html_content, true, false, true, false, '');
$pdf->Output($report_title . '_' . date('Y-m-d') . '.pdf', 'I');

$conn->close();
?>