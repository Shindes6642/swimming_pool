<?php
// reports.php: Enhanced Global Reports Center with comprehensive analytics
if (session_status() === PHP_SESSION_NONE) session_start();
include __DIR__ . '/header.php';
include __DIR__ . '/sidebar.php';

// Database connection
$conn = new mysqli(DB_SERVER, DB_USERNAME, DB_PASSWORD, DB_NAME);
if ($conn->connect_errno) {
    die("Database connection failed: " . $conn->connect_error);
}

// Fetch branches for filter dropdown
$branches = [];
$result = $conn->query("SELECT id, name, address, phone FROM swimming_pools ORDER BY name");
if ($result) {
    while ($row = $result->fetch_assoc()) {
        $branches[] = $row;
    }
}

// Enhanced statistics calculation
$today = date('Y-m-d');
$yesterday = date('Y-m-d', strtotime('-1 day'));
$this_month = date('Y-m');
$last_month = date('Y-m', strtotime('-1 month'));
$this_year = date('Y');
$stats = [];

// Today's revenue from multiple sources
$today_revenue_query = "
    SELECT 
        COALESCE(SUM(CASE WHEN DATE(created_at) = '$today' THEN paid_fee ELSE 0 END), 0) as member_revenue,
        COALESCE(SUM(CASE WHEN DATE(date) = '$today' THEN paid_fee ELSE 0 END), 0) as renewal_revenue
    FROM 
        (SELECT created_at, paid_fee FROM members 
         UNION ALL 
         SELECT date as created_at, paid_fee FROM renewals) as combined_revenue
";
$today_result = $conn->query($today_revenue_query);
if ($today_result) {
    $today_data = $today_result->fetch_assoc();
    $stats['today_revenue'] = ($today_data['member_revenue'] + $today_data['renewal_revenue']);
} else {
    $stats['today_revenue'] = 0;
}

// Yesterday's revenue for comparison
$yesterday_revenue_query = "
    SELECT 
        COALESCE(SUM(CASE WHEN DATE(created_at) = '$yesterday' THEN paid_fee ELSE 0 END), 0) as member_revenue,
        COALESCE(SUM(CASE WHEN DATE(date) = '$yesterday' THEN paid_fee ELSE 0 END), 0) as renewal_revenue
    FROM 
        (SELECT created_at, paid_fee FROM members 
         UNION ALL 
         SELECT date as created_at, paid_fee FROM renewals) as combined_revenue
";
$yesterday_result = $conn->query($yesterday_revenue_query);
if ($yesterday_result) {
    $yesterday_data = $yesterday_result->fetch_assoc();
    $stats['yesterday_revenue'] = ($yesterday_data['member_revenue'] + $yesterday_data['renewal_revenue']);
} else {
    $stats['yesterday_revenue'] = 0;
}

// This month's revenue
$month_revenue_query = "
    SELECT 
        COALESCE(SUM(CASE WHEN DATE_FORMAT(created_at, '%Y-%m') = '$this_month' THEN paid_fee ELSE 0 END), 0) as member_revenue,
        COALESCE(SUM(CASE WHEN DATE_FORMAT(date, '%Y-%m') = '$this_month' THEN paid_fee ELSE 0 END), 0) as renewal_revenue
    FROM 
        (SELECT created_at, paid_fee FROM members 
         UNION ALL 
         SELECT date as created_at, paid_fee FROM renewals) as combined_revenue
";
$month_result = $conn->query($month_revenue_query);
if ($month_result) {
    $month_data = $month_result->fetch_assoc();
    $stats['month_revenue'] = ($month_data['member_revenue'] + $month_data['renewal_revenue']);
} else {
    $stats['month_revenue'] = 0;
}

// This year's revenue
$year_revenue_query = "
    SELECT 
        COALESCE(SUM(CASE WHEN YEAR(created_at) = '$this_year' THEN paid_fee ELSE 0 END), 0) as member_revenue,
        COALESCE(SUM(CASE WHEN YEAR(date) = '$this_year' THEN paid_fee ELSE 0 END), 0) as renewal_revenue
    FROM 
        (SELECT created_at, paid_fee FROM members 
         UNION ALL 
         SELECT date as created_at, paid_fee FROM renewals) as combined_revenue
";
$year_result = $conn->query($year_revenue_query);
if ($year_result) {
    $year_data = $year_result->fetch_assoc();
    $stats['year_revenue'] = ($year_data['member_revenue'] + $year_data['renewal_revenue']);
} else {
    $stats['year_revenue'] = 0;
}

// Member statistics
$member_stats_query = "
    SELECT 
        COUNT(*) as total_members,
        SUM(CASE WHEN status = 'active' THEN 1 ELSE 0 END) as active_members,
        SUM(CASE WHEN status = 'inactive' THEN 1 ELSE 0 END) as inactive_members,
        SUM(CASE WHEN DATE(created_at) = '$today' THEN 1 ELSE 0 END) as today_registrations
    FROM members
";
$member_result = $conn->query($member_stats_query);
if ($member_result) {
    $member_data = $member_result->fetch_assoc();
    $stats['total_members'] = $member_data['total_members'];
    $stats['active_members'] = $member_data['active_members'];
    $stats['inactive_members'] = $member_data['inactive_members'];
    $stats['today_registrations'] = $member_data['today_registrations'];
} else {
    $stats['total_members'] = $stats['active_members'] = $stats['inactive_members'] = $stats['today_registrations'] = 0;
}

// Renewal statistics
$renewal_stats_query = "
    SELECT 
        COUNT(*) as total_renewals,
        SUM(CASE WHEN DATE(date) = '$today' THEN 1 ELSE 0 END) as today_renewals,
        SUM(CASE WHEN DATE_FORMAT(date, '%Y-%m') = '$this_month' THEN 1 ELSE 0 END) as month_renewals
    FROM renewals
";
$renewal_result = $conn->query($renewal_stats_query);
if ($renewal_result) {
    $renewal_data = $renewal_result->fetch_assoc();
    $stats['total_renewals'] = $renewal_data['total_renewals'];
    $stats['today_renewals'] = $renewal_data['today_renewals'];
    $stats['month_renewals'] = $renewal_data['month_renewals'];
} else {
    $stats['total_renewals'] = $stats['today_renewals'] = $stats['month_renewals'] = 0;
}

// Payment method analysis
$payment_method_query = "
    SELECT 
        payment_method,
        COUNT(*) as count,
        SUM(amount_paid) as total_amount
    FROM payment_history 
    WHERE DATE_FORMAT(payment_date, '%Y-%m') = '$this_month'
    GROUP BY payment_method
";
$payment_methods = [];
$payment_result = $conn->query($payment_method_query);
if ($payment_result) {
    while ($row = $payment_result->fetch_assoc()) {
        $payment_methods[] = $row;
    }
}

// Branch performance
$branch_performance_query = "
    SELECT 
        p.name as branch_name,
        COUNT(m.id) as member_count,
        SUM(m.paid_fee) as total_revenue,
        COUNT(CASE WHEN DATE(m.created_at) = '$today' THEN 1 END) as today_members
    FROM swimming_pools p
    LEFT JOIN members m ON p.id = m.pool_id
    GROUP BY p.id, p.name
    ORDER BY total_revenue DESC
";
$branch_performance = [];
$branch_perf_result = $conn->query($branch_performance_query);
if ($branch_perf_result) {
    while ($row = $branch_perf_result->fetch_assoc()) {
        $branch_performance[] = $row;
    }
}

// Recent comprehensive transactions
$recent_transactions_query = "
    SELECT 
        'Registration' as type,
        m.name as member_name,
        m.phone as member_phone,
        p.name as branch_name,
        m.paid_fee as amount,
        m.payment_method,
        m.created_at as transaction_date
    FROM members m
    JOIN swimming_pools p ON m.pool_id = p.id
    WHERE DATE(m.created_at) >= DATE_SUB(CURDATE(), INTERVAL 7 DAYS)
    
    UNION ALL
    
    SELECT 
        'Renewal' as type,
        m.name as member_name,
        m.phone as member_phone,
        p.name as branch_name,
        r.paid_fee as amount,
        r.payment_method,
        r.date as transaction_date
    FROM renewals r
    JOIN members m ON r.member_id = m.id
    JOIN swimming_pools p ON r.pool_id = p.id
    WHERE DATE(r.date) >= DATE_SUB(CURDATE(), INTERVAL 7 DAYS)
    
    ORDER BY transaction_date DESC
    LIMIT 10
";

$recent_transactions = [];
$recent_result = $conn->query($recent_transactions_query);
if ($recent_result) {
    while ($row = $recent_result->fetch_assoc()) {
        $recent_transactions[] = $row;
    }
}

// Calculate percentage changes
$today_change = $stats['yesterday_revenue'] > 0 ?
    (($stats['today_revenue'] - $stats['yesterday_revenue']) / $stats['yesterday_revenue']) * 100 : 0;

$stats['total_branches'] = count($branches);

$conn->close();
?>

<!-- Enhanced CSS for modern UI -->
<style>
    :root {
        --primary-gradient: linear-gradient(135deg, #667eea 0%, #764ba2 100%);
        --success-gradient: linear-gradient(135deg, #4facfe 0%, #00f2fe 100%);
        --warning-gradient: linear-gradient(135deg, #fa709a 0%, #fee140 100%);
        --info-gradient: linear-gradient(135deg, #a8edea 0%, #fed6e3 100%);
        --danger-gradient: linear-gradient(135deg, #ff9a9e 0%, #fecfef 100%);
        --dark-gradient: linear-gradient(135deg, #2c3e50 0%, #34495e 100%);
    }

    body {
        background-color: #f8f9fa;
        font-family: 'Segoe UI', Tahoma, Geneva, Verdana, sans-serif;
    }

    .reports-dashboard {
        background: var(--primary-gradient);
        border-radius: 20px;
        padding: 2.5rem;
        margin-bottom: 2rem;
        color: white;
        box-shadow: 0 15px 40px rgba(0, 0, 0, 0.15);
        position: relative;
        overflow: hidden;
    }

    .reports-dashboard::before {
        content: '';
        position: absolute;
        top: -50%;
        right: -50%;
        width: 200%;
        height: 200%;
        background: radial-gradient(circle, rgba(255, 255, 255, 0.1) 0%, transparent 70%);
        pointer-events: none;
    }

    .stats-card {
        background: rgba(255, 255, 255, 0.15);
        backdrop-filter: blur(15px);
        border-radius: 16px;
        padding: 2rem 1.5rem;
        text-align: center;
        transition: all 0.4s ease;
        border: 1px solid rgba(255, 255, 255, 0.2);
        position: relative;
        overflow: hidden;
    }

    .stats-card::before {
        content: '';
        position: absolute;
        top: 0;
        left: -100%;
        width: 100%;
        height: 100%;
        background: linear-gradient(90deg, transparent, rgba(255, 255, 255, 0.1), transparent);
        transition: left 0.5s ease;
    }

    .stats-card:hover::before {
        left: 100%;
    }

    .stats-card:hover {
        transform: translateY(-8px) scale(1.02);
        background: rgba(255, 255, 255, 0.2);
        box-shadow: 0 20px 40px rgba(0, 0, 0, 0.2);
    }

    .stats-number {
        font-size: 2.8rem;
        font-weight: 800;
        margin-bottom: 0.5rem;
        color: #fff;
        text-shadow: 0 2px 4px rgba(0, 0, 0, 0.3);
    }

    .stats-label {
        font-size: 0.95rem;
        opacity: 0.95;
        text-transform: uppercase;
        letter-spacing: 1.2px;
        font-weight: 500;
    }

    .stats-change {
        font-size: 0.8rem;
        margin-top: 0.5rem;
        padding: 0.2rem 0.5rem;
        border-radius: 12px;
        display: inline-block;
        font-weight: 600;
    }

    .stats-change.positive {
        background: rgba(39, 174, 96, 0.2);
        color: #27ae60;
    }

    .stats-change.negative {
        background: rgba(231, 76, 60, 0.2);
        color: #e74c3c;
    }

    .report-card {
        border: none;
        border-radius: 20px;
        box-shadow: 0 8px 30px rgba(0, 0, 0, 0.12);
        transition: all 0.4s ease;
        overflow: hidden;
        background: white;
    }

    .report-card:hover {
        box-shadow: 0 15px 50px rgba(0, 0, 0, 0.18);
        transform: translateY(-5px);
    }

    .report-card .card-header {
        background: var(--success-gradient);
        color: white;
        border: none;
        padding: 2rem 1.5rem;
        font-weight: 600;
    }

    .report-card .card-body {
        padding: 2.5rem;
        background: linear-gradient(135deg, #ffffff 0%, #f8f9fa 100%);
    }

    .btn-modern {
        border-radius: 30px;
        padding: 14px 32px;
        font-weight: 600;
        text-transform: uppercase;
        letter-spacing: 1.2px;
        transition: all 0.4s ease;
        border: none;
        position: relative;
        overflow: hidden;
        font-size: 0.9rem;
    }

    .btn-modern::before {
        content: '';
        position: absolute;
        top: 0;
        left: -100%;
        width: 100%;
        height: 100%;
        background: linear-gradient(90deg, transparent, rgba(255, 255, 255, 0.2), transparent);
        transition: left 0.5s ease;
    }

    .btn-modern:hover::before {
        left: 100%;
    }

    .btn-primary-modern {
        background: var(--primary-gradient);
        color: white;
    }

    .btn-primary-modern:hover {
        background: linear-gradient(135deg, #764ba2 0%, #667eea 100%);
        transform: translateY(-3px);
        box-shadow: 0 10px 25px rgba(102, 126, 234, 0.4);
    }

    .btn-secondary-modern {
        background: var(--info-gradient);
        color: #333;
    }

    .btn-secondary-modern:hover {
        background: linear-gradient(135deg, #fed6e3 0%, #a8edea 100%);
        transform: translateY(-3px);
        box-shadow: 0 10px 25px rgba(168, 237, 234, 0.4);
    }

    .btn-info-modern {
        background: var(--success-gradient);
        color: white;
    }

    .btn-info-modern:hover {
        background: linear-gradient(135deg, #00f2fe 0%, #4facfe 100%);
        transform: translateY(-3px);
        box-shadow: 0 10px 25px rgba(79, 172, 254, 0.4);
    }

    .btn-warning-modern {
        background: var(--warning-gradient);
        color: white;
    }

    .btn-warning-modern:hover {
        transform: translateY(-3px);
        box-shadow: 0 10px 25px rgba(250, 112, 154, 0.4);
    }

    .btn-danger-modern {
        background: var(--danger-gradient);
        color: white;
    }

    .btn-danger-modern:hover {
        transform: translateY(-3px);
        box-shadow: 0 10px 25px rgba(255, 154, 158, 0.4);
    }

    .btn-outline-primary,
    .btn-outline-warning,
    .btn-outline-info,
    .btn-outline-success {
        border-width: 2px;
        font-weight: 600;
        transition: all 0.3s ease;
    }

    .form-control-modern {
        border-radius: 12px;
        border: 2px solid #e9ecef;
        padding: 14px 18px;
        transition: all 0.3s ease;
        font-size: 0.95rem;
    }

    .form-control-modern:focus {
        border-color: #667eea;
        box-shadow: 0 0 0 0.2rem rgba(102, 126, 234, 0.25);
        transform: scale(1.02);
    }

    .performance-table {
        background: white;
        border-radius: 16px;
        overflow: hidden;
        box-shadow: 0 8px 30px rgba(0, 0, 0, 0.1);
    }

    .performance-table .table {
        margin-bottom: 0;
        font-size: 0.9rem;
    }

    .performance-table .table thead th {
        background: var(--dark-gradient);
        color: white;
        border: none;
        font-weight: 700;
        text-transform: uppercase;
        letter-spacing: 1px;
        font-size: 0.8rem;
        padding: 1rem;
    }

    .performance-table .table tbody tr {
        transition: all 0.3s ease;
    }

    .performance-table .table tbody tr:hover {
        background: linear-gradient(135deg, #f8f9fa 0%, #e9ecef 100%);
        transform: scale(1.01);
    }

    .performance-table .table tbody td {
        padding: 1rem;
        vertical-align: middle;
        border-bottom: 1px solid #f1f3f4;
    }

    .page-title {
        color: #2c3e50;
        font-weight: 300;
        margin-bottom: 0.5rem;
        font-size: 2.5rem;
    }

    .page-subtitle {
        color: #7f8c8d;
        font-size: 1.2rem;
        margin-bottom: 0;
    }

    .quick-actions,
    .analytics-section {
        background: white;
        border-radius: 20px;
        padding: 2.5rem;
        box-shadow: 0 8px 30px rgba(0, 0, 0, 0.08);
        margin-bottom: 2rem;
    }

    .section-title {
        color: #2c3e50;
        font-weight: 700;
        margin-bottom: 2rem;
        position: relative;
        padding-bottom: 15px;
        font-size: 1.5rem;
    }

    .section-title:after {
        content: '';
        position: absolute;
        bottom: 0;
        left: 0;
        width: 60px;
        height: 4px;
        background: var(--primary-gradient);
        border-radius: 2px;
    }

    .metric-card {
        background: white;
        border-radius: 16px;
        padding: 1.5rem;
        text-align: center;
        box-shadow: 0 4px 20px rgba(0, 0, 0, 0.08);
        border-left: 4px solid #3498db;
        transition: all 0.3s ease;
    }

    .metric-card:hover {
        transform: translateY(-5px);
        box-shadow: 0 8px 30px rgba(0, 0, 0, 0.15);
    }

    .metric-number {
        font-size: 2rem;
        font-weight: 800;
        color: #2c3e50;
        margin-bottom: 0.5rem;
    }

    .metric-label {
        color: #7f8c8d;
        font-size: 0.9rem;
        text-transform: uppercase;
        letter-spacing: 1px;
        font-weight: 600;
    }

    .transaction-item {
        background: white;
        border-radius: 12px;
        padding: 1rem;
        margin-bottom: 0.5rem;
        box-shadow: 0 2px 10px rgba(0, 0, 0, 0.05);
        transition: all 0.3s ease;
        border-left: 4px solid transparent;
    }

    .transaction-item:hover {
        transform: translateX(5px);
        box-shadow: 0 4px 20px rgba(0, 0, 0, 0.1);
    }

    .transaction-item.registration {
        border-left-color: #3498db;
    }

    .transaction-item.renewal {
        border-left-color: #f39c12;
    }

    .badge-modern {
        padding: 0.5rem 1rem;
        border-radius: 20px;
        font-weight: 600;
        font-size: 0.8rem;
    }

    @media (max-width: 768px) {
        .reports-dashboard {
            padding: 1.5rem;
        }

        .stats-number {
            font-size: 2rem;
        }

        .page-title {
            font-size: 2rem;
        }

        .btn-modern {
            padding: 12px 20px;
            font-size: 0.8rem;
        }
    }

    .loading-overlay {
        position: fixed;
        top: 0;
        left: 0;
        width: 100%;
        height: 100%;
        background: rgba(255, 255, 255, 0.9);
        display: flex;
        justify-content: center;
        align-items: center;
        z-index: 9999;
        transition: opacity 0.3s ease;
    }

    .loading-spinner {
        width: 60px;
        height: 60px;
        border: 4px solid #f3f3f3;
        border-top: 4px solid #667eea;
        border-radius: 50%;
        animation: spin 1s linear infinite;
    }

    @keyframes spin {
        0% {
            transform: rotate(0deg);
        }

        100% {
            transform: rotate(360deg);
        }
    }

    .fade-in {
        animation: fadeIn 0.8s ease-in;
    }

    @keyframes fadeIn {
        from {
            opacity: 0;
            transform: translateY(30px);
        }

        to {
            opacity: 1;
            transform: translateY(0);
        }
    }
</style>

<div class="content-wrapper">
    <section class="content-header">
        <div class="container-fluid">
            <h1 class="page-title">Advanced Reports Center</h1>
            <p class="page-subtitle">Comprehensive financial analytics and business intelligence dashboard</p>
        </div>
    </section>

    <section class="content">
        <div class="container-fluid">
            <!-- Enhanced Dashboard Stats -->
            <div class="reports-dashboard fade-in">
                <h2 class="mb-4" style="font-weight: 300; font-size: 2rem;">Business Overview</h2>
                <div class="row">
                    <div class="col-lg-3 col-md-6 mb-4">
                        <div class="stats-card">
                            <div class="stats-number">₹<?php echo number_format($stats['today_revenue'], 0); ?></div>
                            <div class="stats-label">Today's Revenue</div>
                            <?php if ($today_change != 0): ?>
                                <div class="stats-change <?php echo $today_change >= 0 ? 'positive' : 'negative'; ?>">
                                    <i class="fas fa-<?php echo $today_change >= 0 ? 'arrow-up' : 'arrow-down'; ?>"></i>
                                    <?php echo number_format(abs($today_change), 1); ?>% vs yesterday
                                </div>
                            <?php endif; ?>
                        </div>
                    </div>
                    <div class="col-lg-3 col-md-6 mb-4">
                        <div class="stats-card">
                            <div class="stats-number">₹<?php echo number_format($stats['month_revenue'], 0); ?></div>
                            <div class="stats-label">This Month</div>
                            <div class="stats-change positive">
                                <i class="fas fa-calendar-alt"></i>
                                <?php echo date('F Y'); ?>
                            </div>
                        </div>
                    </div>
                    <div class="col-lg-3 col-md-6 mb-4">
                        <div class="stats-card">
                            <div class="stats-number"><?php echo number_format($stats['active_members']); ?></div>
                            <div class="stats-label">Active Members</div>
                            <div class="stats-change positive">
                                <i class="fas fa-users"></i>
                                <?php echo $stats['today_registrations']; ?> new today
                            </div>
                        </div>
                    </div>
                    <div class="col-lg-3 col-md-6 mb-4">
                        <div class="stats-card">
                            <div class="stats-number">₹<?php echo number_format($stats['year_revenue'], 0); ?></div>
                            <div class="stats-label">Year Revenue</div>
                            <div class="stats-change positive">
                                <i class="fas fa-chart-line"></i>
                                <?php echo date('Y'); ?> Total
                            </div>
                        </div>
                    </div>
                </div>
            </div>

            <!-- Enhanced Quick Actions -->
            <div class="quick-actions fade-in">
                <h3 class="section-title">Quick Report Generation</h3>
                <div class="row">
                    <div class="col-lg-3 col-md-6 mb-3">
                        <form action="generate-report.php" method="post" target="_blank">
                            <input type="hidden" name="report_type" value="daily_summary">
                            <button type="submit" class="btn btn-secondary-modern btn-modern btn-lg btn-block">
                                <i class="fas fa-calendar-day mr-2"></i>
                                Today's Summary
                            </button>
                        </form>
                    </div>
                    <div class="col-lg-3 col-md-6 mb-3">
                        <form action="generate-report.php" method="post" target="_blank">
                            <input type="hidden" name="report_type" value="monthly_summary">
                            <input type="hidden" name="month" value="<?php echo date('Y-m'); ?>">
                            <button type="submit" class="btn btn-primary-modern btn-modern btn-lg btn-block">
                                <i class="fas fa-calendar-alt mr-2"></i>
                                Monthly Report
                            </button>
                        </form>
                    </div>
                    <div class="col-lg-3 col-md-6 mb-3">
                        <form action="generate-report.php" method="post" target="_blank">
                            <input type="hidden" name="report_type" value="all_branches_summary">
                            <button type="submit" class="btn btn-info-modern btn-modern btn-lg btn-block">
                                <i class="fas fa-building mr-2"></i>
                                All Branches
                            </button>
                        </form>
                    </div>
                    <div class="col-lg-3 col-md-6 mb-3">
                        <button class="btn btn-warning-modern btn-modern btn-lg btn-block" onclick="generateCustomDateRange()">
                            <i class="fas fa-chart-bar mr-2"></i>
                            Custom Range
                        </button>
                    </div>
                </div>
            </div>

            <div class="row">
                <!-- Enhanced Custom Reports -->
                <div class="col-lg-8">
                    <div class="card report-card fade-in">
                        <div class="card-header">
                            <h3 class="card-title mb-0">
                                <i class="fas fa-sliders-h mr-2"></i>
                                Advanced Custom Reports
                            </h3>
                        </div>
                        <div class="card-body">
                            <form action="generate-report.php" method="post" target="_blank" id="customReportForm">
                                <input type="hidden" name="report_type" value="branch_earnings_datewise">

                                <div class="row">
                                    <div class="col-md-12 form-group">
                                        <label for="branch_id" class="font-weight-bold">
                                            <i class="fas fa-map-marker-alt mr-1"></i>
                                            Select Branch:
                                        </label>
                                        <select name="branch_id" id="branch_id" class="form-control form-control-modern" required>
                                            <option value="">Choose a Branch...</option>
                                            <?php foreach ($branches as $branch): ?>
                                                <option value="<?php echo $branch['id']; ?>"
                                                    data-address="<?php echo htmlspecialchars($branch['address'] ?? 'N/A'); ?>"
                                                    data-phone="<?php echo htmlspecialchars($branch['phone'] ?? 'N/A'); ?>">
                                                    <?php echo htmlspecialchars($branch['name'], ENT_QUOTES, 'UTF-8'); ?>
                                                </option>
                                            <?php endforeach; ?>
                                        </select>
                                        <div id="branchInfo" class="mt-2" style="display: none;">
                                            <small class="text-muted">
                                                <i class="fas fa-info-circle mr-1"></i>
                                                <span id="branchDetails"></span>
                                            </small>
                                        </div>
                                    </div>
                                </div>

                                <div class="row">
                                    <div class="col-md-6 form-group">
                                        <label for="start_date" class="font-weight-bold">
                                            <i class="fas fa-calendar mr-1"></i>
                                            From Date:
                                        </label>
                                        <input type="date" name="start_date" id="start_date" class="form-control form-control-modern" required>
                                    </div>
                                    <div class="col-md-6 form-group">
                                        <label for="end_date" class="font-weight-bold">
                                            <i class="fas fa-calendar-check mr-1"></i>
                                            To Date:
                                        </label>
                                        <input type="date" name="end_date" id="end_date" class="form-control form-control-modern" required>
                                    </div>
                                </div>

                                <div class="row">
                                    <div class="col-md-12">
                                        <div class="btn-group btn-group-toggle mb-3" data-toggle="buttons">
                                            <label class="btn btn-outline-info btn-sm active">
                                                <input type="radio" name="date_preset" value="custom" checked> Custom Range
                                            </label>
                                            <label class="btn btn-outline-info btn-sm">
                                                <input type="radio" name="date_preset" value="today"> Today
                                            </label>
                                            <label class="btn btn-outline-info btn-sm">
                                                <input type="radio" name="date_preset" value="week"> This Week
                                            </label>
                                            <label class="btn btn-outline-info btn-sm">
                                                <input type="radio" name="date_preset" value="month"> This Month
                                            </label>
                                        </div>
                                    </div>
                                </div>

                                <div class="row mt-4">
                                    <div class="col-md-12">
                                        <button type="submit" class="btn btn-info-modern btn-modern btn-lg btn-block">
                                            <i class="fas fa-file-pdf mr-2"></i>
                                            Generate Detailed Report
                                        </button>
                                    </div>
                                </div>
                            </form>
                        </div>
                    </div>
                </div>

                <!-- Enhanced Analytics Panel -->
                <div class="col-lg-4">
                    <div class="analytics-section fade-in">
                        <h4 class="section-title" style="font-size: 1.2rem;">Key Metrics</h4>

                        <div class="metric-card mb-3">
                            <div class="metric-number"><?php echo $stats['total_members']; ?></div>
                            <div class="metric-label">Total Members</div>
                        </div>

                        <div class="metric-card mb-3" style="border-left-color: #f39c12;">
                            <div class="metric-number"><?php echo $stats['total_renewals']; ?></div>
                            <div class="metric-label">Total Renewals</div>
                        </div>

                        <div class="metric-card mb-3" style="border-left-color: #e74c3c;">
                            <div class="metric-number"><?php echo $stats['inactive_members']; ?></div>
                            <div class="metric-label">Inactive Members</div>
                        </div>

                        <div class="metric-card" style="border-left-color: #27ae60;">
                            <div class="metric-number"><?php echo $stats['total_branches']; ?></div>
                            <div class="metric-label">Active Branches</div>
                        </div>
                    </div>
                </div>
            </div>

            <!-- Branch Performance Table -->
            <?php if (!empty($branch_performance)): ?>
                <div class="row mt-4">
                    <div class="col-12">
                        <div class="performance-table fade-in">
                            <div class="card-header" style="background: var(--dark-gradient); color: white; padding: 1.5rem;">
                                <h4 class="mb-0">
                                    <i class="fas fa-chart-line mr-2"></i>
                                    Branch Performance Analysis
                                </h4>
                            </div>
                            <div class="table-responsive">
                                <table class="table">
                                    <thead>
                                        <tr>
                                            <th>Branch Name</th>
                                            <th>Total Members</th>
                                            <th>Today's Registrations</th>
                                            <th>Total Revenue</th>
                                            <th>Performance</th>
                                        </tr>
                                    </thead>
                                    <tbody>
                                        <?php foreach ($branch_performance as $branch): ?>
                                            <tr>
                                                <td>
                                                    <strong><?php echo htmlspecialchars($branch['branch_name']); ?></strong>
                                                </td>
                                                <td>
                                                    <span class="badge badge-primary badge-modern"><?php echo $branch['member_count'] ?? 0; ?></span>
                                                </td>
                                                <td>
                                                    <span class="badge badge-success badge-modern"><?php echo $branch['today_members'] ?? 0; ?></span>
                                                </td>
                                                <td>
                                                    <strong class="text-success">₹<?php echo number_format($branch['total_revenue'] ?? 0, 2); ?></strong>
                                                </td>
                                                <td>
                                                    <?php
                                                    $revenue = $branch['total_revenue'] ?? 0;
                                                    if ($revenue > 100000) {
                                                        echo '<span class="badge badge-success">Excellent</span>';
                                                    } elseif ($revenue > 50000) {
                                                        echo '<span class="badge badge-warning">Good</span>';
                                                    } else {
                                                        echo '<span class="badge badge-secondary">Average</span>';
                                                    }
                                                    ?>
                                                </td>
                                            </tr>
                                        <?php endforeach; ?>
                                    </tbody>
                                </table>
                            </div>
                        </div>
                    </div>
                </div>
            <?php endif; ?>

            <!-- Recent Transactions -->
            <div class="row mt-4">
                <div class="col-lg-8">
                    <div class="card report-card fade-in">
                        <div class="card-header">
                            <h4 class="mb-0">
                                <i class="fas fa-history mr-2"></i>
                                Recent Transactions (Last 7 Days)
                            </h4>
                        </div>
                        <div class="card-body" style="max-height: 400px; overflow-y: auto;">
                            <?php if (!empty($recent_transactions)): ?>
                                <?php foreach ($recent_transactions as $transaction): ?>
                                    <div class="transaction-item <?php echo strtolower($transaction['type']); ?>">
                                        <div class="row align-items-center">
                                            <div class="col-md-4">
                                                <strong><?php echo htmlspecialchars($transaction['member_name']); ?></strong><br>
                                                <small class="text-muted">
                                                    <i class="fas fa-phone mr-1"></i>
                                                    <?php echo htmlspecialchars($transaction['member_phone'] ?? 'N/A'); ?>
                                                </small>
                                            </div>
                                            <div class="col-md-3">
                                                <small class="text-muted"><?php echo htmlspecialchars($transaction['branch_name']); ?></small><br>
                                                <span class="badge badge-<?php echo $transaction['type'] === 'Registration' ? 'primary' : 'warning'; ?> badge-modern">
                                                    <?php echo $transaction['type']; ?>
                                                </span>
                                            </div>
                                            <div class="col-md-3">
                                                <strong class="text-success">₹<?php echo number_format($transaction['amount'], 2); ?></strong><br>
                                                <small class="text-muted">
                                                    <i class="fas fa-<?php echo $transaction['payment_method'] === 'online' ? 'credit-card' : 'money-bill-wave'; ?> mr-1"></i>
                                                    <?php echo ucfirst($transaction['payment_method'] ?? 'Cash'); ?>
                                                </small>
                                            </div>
                                            <div class="col-md-2 text-right">
                                                <small class="text-muted">
                                                    <?php echo date('M d', strtotime($transaction['transaction_date'])); ?><br>
                                                    <?php echo date('H:i', strtotime($transaction['transaction_date'])); ?>
                                                </small>
                                            </div>
                                        </div>
                                    </div>
                                <?php endforeach; ?>
                            <?php else: ?>
                                <div class="text-center py-4">
                                    <i class="fas fa-info-circle fa-3x text-muted mb-3"></i>
                                    <h5 class="text-muted">No Recent Transactions</h5>
                                    <p class="text-muted">No transactions found in the last 7 days</p>
                                </div>
                            <?php endif; ?>
                        </div>
                    </div>
                </div>

                <!-- Payment Methods Analysis -->
                <div class="col-lg-4">
                    <div class="card report-card fade-in">
                        <div class="card-header">
                            <h4 class="mb-0">
                                <i class="fas fa-chart-pie mr-2"></i>
                                Payment Methods (This Month)
                            </h4>
                        </div>
                        <div class="card-body">
                            <?php if (!empty($payment_methods)): ?>
                                <?php
                                $total_payment_amount = array_sum(array_column($payment_methods, 'total_amount'));
                                foreach ($payment_methods as $method):
                                    $percentage = $total_payment_amount > 0 ? ($method['total_amount'] / $total_payment_amount) * 100 : 0;
                                ?>
                                    <div class="mb-3">
                                        <div class="d-flex justify-content-between mb-1">
                                            <small class="font-weight-bold">
                                                <i class="fas fa-<?php echo $method['payment_method'] === 'online' ? 'credit-card' : 'money-bill-wave'; ?> mr-1"></i>
                                                <?php echo ucfirst($method['payment_method'] ?? 'Unknown'); ?>
                                            </small>
                                            <small class="text-muted">
                                                ₹<?php echo number_format($method['total_amount'], 0); ?>
                                            </small>
                                        </div>
                                        <div class="progress" style="height: 8px;">
                                            <div class="progress-bar <?php echo $method['payment_method'] === 'online' ? 'bg-success' : 'bg-warning'; ?>"
                                                style="width: <?php echo $percentage; ?>%"></div>
                                        </div>
                                        <small class="text-muted"><?php echo number_format($percentage, 1); ?>% (<?php echo $method['count']; ?> transactions)</small>
                                    </div>
                                <?php endforeach; ?>
                            <?php else: ?>
                                <div class="text-center py-3">
                                    <i class="fas fa-info-circle fa-2x text-muted mb-2"></i>
                                    <p class="text-muted">No payment data available for this month</p>
                                </div>
                            <?php endif; ?>
                        </div>
                    </div>
                </div>
            </div>

            <!-- Advanced Report Options -->
            <div class="row mt-4">
                <div class="col-12">
                    <div class="card report-card fade-in">
                        <div class="card-header">
                            <h3 class="card-title mb-0">
                                <i class="fas fa-tools mr-2"></i>
                                Specialized Report Options
                            </h3>
                        </div>
                        <div class="card-body">
                            <div class="row">
                                <div class="col-lg-3 col-md-6 mb-3">
                                    <form action="generate-report.php" method="post" target="_blank">
                                        <input type="hidden" name="report_type" value="member_payments_summary">
                                        <button type="submit" class="btn btn-outline-primary btn-modern btn-block">
                                            <i class="fas fa-users mr-2"></i>
                                            Member Payments Analysis
                                        </button>
                                    </form>
                                </div>
                                <div class="col-lg-3 col-md-6 mb-3">
                                    <form action="generate-report.php" method="post" target="_blank">
                                        <input type="hidden" name="report_type" value="overdue_payments">
                                        <button type="submit" class="btn btn-outline-warning btn-modern btn-block">
                                            <i class="fas fa-exclamation-triangle mr-2"></i>
                                            Overdue Payments Report
                                        </button>
                                    </form>
                                </div>
                                <div class="col-lg-3 col-md-6 mb-3">
                                    <form action="generate-report.php" method="post" target="_blank">
                                        <input type="hidden" name="report_type" value="payment_methods_summary">
                                        <button type="submit" class="btn btn-outline-info btn-modern btn-block">
                                            <i class="fas fa-credit-card mr-2"></i>
                                            Payment Methods Report
                                        </button>
                                    </form>
                                </div>
                                <div class="col-lg-3 col-md-6 mb-3">
                                    <form action="generate-report.php" method="post" target="_blank">
                                        <input type="hidden" name="report_type" value="branch_comparison">
                                        <button type="submit" class="btn btn-outline-success btn-modern btn-block">
                                            <i class="fas fa-balance-scale mr-2"></i>
                                            Branch Comparison Report
                                        </button>
                                    </form>
                                </div>
                            </div>

                            <!-- Additional specialized reports -->
                            <div class="row mt-3">
                                <div class="col-lg-4 col-md-6 mb-3">
                                    <button class="btn btn-outline-secondary btn-modern btn-block" onclick="generateMembershipTrends()">
                                        <i class="fas fa-chart-area mr-2"></i>
                                        Membership Trends
                                    </button>
                                </div>
                                <div class="col-lg-4 col-md-6 mb-3">
                                    <button class="btn btn-outline-dark btn-modern btn-block" onclick="generateRevenueProjection()">
                                        <i class="fas fa-chart-line mr-2"></i>
                                        Revenue Projection
                                    </button>
                                </div>
                                <div class="col-lg-4 col-md-6 mb-3">
                                    <button class="btn btn-outline-danger btn-modern btn-block" onclick="generateAuditReport()">
                                        <i class="fas fa-clipboard-check mr-2"></i>
                                        Audit Report
                                    </button>
                                </div>
                            </div>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </section>
</div>

<!-- Loading Overlay -->
<div class="loading-overlay" id="loadingOverlay" style="display: none;">
    <div class="loading-spinner"></div>
</div>

<!-- Enhanced JavaScript -->
<script>
    document.addEventListener('DOMContentLoaded', function() {
        // Auto-populate dates
        const today = new Date();
        const thirtyDaysAgo = new Date(today.getTime() - (30 * 24 * 60 * 60 * 1000));

        document.getElementById('end_date').valueAsDate = today;
        document.getElementById('start_date').valueAsDate = thirtyDaysAgo;

        // Animate stats cards
        animateStatsCards();

        // Branch selection handler
        document.getElementById('branch_id').addEventListener('change', function() {
            const selectedOption = this.options[this.selectedIndex];
            const branchInfo = document.getElementById('branchInfo');
            const branchDetails = document.getElementById('branchDetails');

            if (selectedOption.value) {
                const address = selectedOption.getAttribute('data-address');
                const phone = selectedOption.getAttribute('data-phone');
                branchDetails.innerHTML = `Address: ${address} | Phone: ${phone}`;
                branchInfo.style.display = 'block';
            } else {
                branchInfo.style.display = 'none';
            }
        });

        // Date preset handlers
        const datePresets = document.querySelectorAll('input[name="date_preset"]');
        datePresets.forEach(preset => {
            preset.addEventListener('change', function() {
                if (this.checked) {
                    setDatePreset(this.value);
                }
            });
        });

        // Form submission handler with loading
        document.getElementById('customReportForm').addEventListener('submit', function() {
            showLoading();
            setTimeout(hideLoading, 3000); // Hide loading after 3 seconds
        });
    });

    function animateStatsCards() {
        const cards = document.querySelectorAll('.stats-card');
        cards.forEach((card, index) => {
            card.style.opacity = '0';
            card.style.transform = 'translateY(30px)';
            setTimeout(() => {
                card.style.transition = 'all 0.6s ease';
                card.style.opacity = '1';
                card.style.transform = 'translateY(0)';
            }, index * 150);
        });
    }

    function setDatePreset(preset) {
        const startDate = document.getElementById('start_date');
        const endDate = document.getElementById('end_date');
        const today = new Date();

        switch (preset) {
            case 'today':
                startDate.valueAsDate = today;
                endDate.valueAsDate = today;
                break;
            case 'week':
                const weekAgo = new Date(today.getTime() - (7 * 24 * 60 * 60 * 1000));
                startDate.valueAsDate = weekAgo;
                endDate.valueAsDate = today;
                break;
            case 'month':
                const monthStart = new Date(today.getFullYear(), today.getMonth(), 1);
                startDate.valueAsDate = monthStart;
                endDate.valueAsDate = today;
                break;
        }
    }

    function showLoading() {
        document.getElementById('loadingOverlay').style.display = 'flex';
    }

    function hideLoading() {
        document.getElementById('loadingOverlay').style.display = 'none';
    }

    // Date validation
    document.getElementById('start_date').addEventListener('change', function() {
        const startDate = new Date(this.value);
        const endDate = new Date(document.getElementById('end_date').value);

        if (endDate && startDate > endDate) {
            showAlert('Start date cannot be later than end date', 'warning');
            this.value = '';
        }
    });

    document.getElementById('end_date').addEventListener('change', function() {
        const endDate = new Date(this.value);
        const startDate = new Date(document.getElementById('start_date').value);
        const today = new Date();

        if (endDate > today) {
            showAlert('End date cannot be in the future', 'warning');
            this.value = today.toISOString().split('T')[0];
        }

        if (startDate && endDate < startDate) {
            showAlert('End date cannot be earlier than start date', 'warning');
            this.value = '';
        }
    });

    function showAlert(message, type = 'info') {
        // Create toast notification
        const toast = document.createElement('div');
        toast.className = `alert alert-${type} alert-dismissible fade show position-fixed`;
        toast.style.cssText = 'top: 20px; right: 20px; z-index: 9999; min-width: 300px;';
        toast.innerHTML = `
        ${message}
        <button type="button" class="close" data-dismiss="alert">
            <span>&times;</span>
        </button>
    `;

        document.body.appendChild(toast);

        // Auto remove after 5 seconds
        setTimeout(() => {
            if (toast.parentNode) {
                toast.parentNode.removeChild(toast);
            }
        }, 5000);
    }

    // Specialized report functions
    function generateCustomDateRange() {
        const startDate = document.getElementById('start_date').value;
        const endDate = document.getElementById('end_date').value;

        if (!startDate || !endDate) {
            showAlert('Please select both start and end dates', 'warning');
            return;
        }

        const form = document.createElement('form');
        form.method = 'POST';
        form.action = 'generate-report.php';
        form.target = '_blank';

        const fields = [{
                name: 'report_type',
                value: 'custom_date_range'
            },
            {
                name: 'start_date',
                value: startDate
            },
            {
                name: 'end_date',
                value: endDate
            }
        ];

        fields.forEach(field => {
            const input = document.createElement('input');
            input.type = 'hidden';
            input.name = field.name;
            input.value = field.value;
            form.appendChild(input);
        });

        document.body.appendChild(form);
        showLoading();
        form.submit();
        document.body.removeChild(form);
        setTimeout(hideLoading, 2000);
    }

    function generateMembershipTrends() {
        showAlert('Generating membership trends report...', 'info');
        // Implementation for membership trends report
        setTimeout(() => {
            window.open('generate-report.php', '_blank');
        }, 1000);
    }

    function generateRevenueProjection() {
        showAlert('Generating revenue projection report...', 'info');
        // Implementation for revenue projection report
        setTimeout(() => {
            window.open('generate-report.php', '_blank');
        }, 1000);
    }

    function generateAuditReport() {
        showAlert('Generating comprehensive audit report...', 'info');
        // Implementation for audit report
        setTimeout(() => {
            window.open('generate-report.php', '_blank');
        }, 1000);
    }

    // Auto-refresh stats every 5 minutes
    setInterval(function() {
        // You can implement AJAX call here to refresh stats
        console.log('Auto-refreshing stats...');
    }, 300000);

    // Smooth scrolling for internal links
    document.querySelectorAll('a[href^="#"]').forEach(anchor => {
        anchor.addEventListener('click', function(e) {
            e.preventDefault();
            const target = document.querySelector(this.getAttribute('href'));
            if (target) {
                target.scrollIntoView({
                    behavior: 'smooth',
                    block: 'start'
                });
            }
        });
    });

    // Print functionality
    function printReport() {
        window.print();
    }

    // Export functionality (placeholder)
    function exportToExcel() {
        showAlert('Excel export functionality will be implemented soon', 'info');
    }

    // Keyboard shortcuts
    document.addEventListener('keydown', function(e) {
        if (e.ctrlKey && e.key === 'r') {
            e.preventDefault();
            location.reload();
        }
        if (e.ctrlKey && e.key === 'p') {
            e.preventDefault();
            printReport();
        }
    });

    // Add tooltips to buttons
    document.addEventListener('DOMContentLoaded', function() {
        const buttons = document.querySelectorAll('.btn-modern');
        buttons.forEach(button => {
            button.setAttribute('data-toggle', 'tooltip');
            button.setAttribute('data-placement', 'top');

            if (button.textContent.includes('Today')) {
                button.setAttribute('title', 'Generate today\'s comprehensive financial summary');
            } else if (button.textContent.includes('Monthly')) {
                button.setAttribute('title', 'Generate current month\'s detailed report');
            } else if (button.textContent.includes('Custom')) {
                button.setAttribute('title', 'Generate report for selected date range');
            }
        });

        // Initialize tooltips if Bootstrap is available
        if (typeof $().tooltip === 'function') {
            $('[data-toggle="tooltip"]').tooltip();
        }
    });
</script>

<?php include __DIR__ . '/../footer.php'; ?>