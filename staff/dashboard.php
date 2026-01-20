<?php
// staff/dashboard.php
require_once __DIR__ . '/auth.php';
require_once __DIR__ . '/../config.php';

// Helper for preparing statements
function dash_prepare($sql)
{
    if (function_exists('db_prepare')) return db_prepare($sql);
    global $conn;
    return ($conn instanceof mysqli) ? $conn->prepare($sql) : false;
}

$pool_id = (int) ($_SESSION['pool_id'] ?? 0);
$today   = date('Y-m-d');
// ✅ Fix time format (12-hour with AM/PM)
$current_time = date('h:i A');

// --- Active members count ---
$members_count = 0;
$stmt = dash_prepare("SELECT COUNT(*) AS c FROM members WHERE pool_id = ? AND status = 'active'");
if ($stmt) {
    $stmt->bind_param('i', $pool_id);
    if ($stmt->execute()) {
        $res = $stmt->get_result();
        if ($res && ($row = $res->fetch_assoc())) {
            $members_count = (int)$row['c'];
        }
    }
    $stmt->close();
}

// --- Today's expenses ---
$expenses_total = 0;
$stmt = dash_prepare("SELECT IFNULL(SUM(amount),0) AS total FROM expenses WHERE pool_id = ? AND date = ?");
if ($stmt) {
    $stmt->bind_param('is', $pool_id, $today);
    if ($stmt->execute()) {
        $res = $stmt->get_result();
        if ($res && ($row = $res->fetch_assoc())) {
            $expenses_total = (int)$row['total'];
        }
    }
    $stmt->close();
}

// --- Staff present today ---
$present_member = 0;
$stmt = dash_prepare("SELECT COUNT(*) AS c FROM attendance WHERE pool_id = ? AND date = ? AND status = 'present'");
if ($stmt) {
    $stmt->bind_param('is', $pool_id, $today);
    if ($stmt->execute()) {
        $res = $stmt->get_result();
        if ($res && ($row = $res->fetch_assoc())) {
            $present_member = (int)$row['c'];
        }
    }
    $stmt->close();
}

// --- This week's attendance rate ---
$attendance_rate = 0;
$week_start = date('Y-m-d', strtotime('monday this week'));
$week_end = date('Y-m-d', strtotime('sunday this week'));
$stmt = dash_prepare("SELECT 
    COUNT(CASE WHEN status = 'present' THEN 1 END) as present_count,
    COUNT(*) as total_records
    FROM attendance 
    WHERE pool_id = ? AND date BETWEEN ? AND ?");
if ($stmt) {
    $stmt->bind_param('iss', $pool_id, $week_start, $week_end);
    if ($stmt->execute()) {
        $res = $stmt->get_result();
        if ($res && ($row = $res->fetch_assoc())) {
            $total = (int)$row['total_records'];
            $present = (int)$row['present_count'];
            $attendance_rate = $total > 0 ? round(($present / $total) * 100) : 0;
        }
    }
    $stmt->close();
}

// --- Recent activities (latest 5 records) ---
$recent_activities = [];
$stmt = dash_prepare("
    SELECT 'expense' as type, description as title, amount, date, created_at 
    FROM expenses 
    WHERE pool_id = ? 
    UNION ALL
    SELECT 'attendance' as type, CONCAT('Attendance marked for member ID: ', member_id) as title, 0 as amount, date, created_at
    FROM attendance 
    WHERE pool_id = ? AND created_at IS NOT NULL
    ORDER BY created_at DESC 
    LIMIT 5
");
if ($stmt) {
    $stmt->bind_param('ii', $pool_id, $pool_id);
    if ($stmt->execute()) {
        $res = $stmt->get_result();
        while ($res && ($row = $res->fetch_assoc())) {
            $recent_activities[] = $row;
        }
    }
    $stmt->close();
}

include __DIR__ . '/header.php';
include __DIR__ . '/sidebar.php';
?>

<style>
    /* Dashboard Specific Styles */
    .dashboard-container {
        flex: 1;
        padding: 20px;
        /* ✅ Changed to light gradient */
        background: linear-gradient(135deg, #f9fafb 0%, #e9f0f9 100%);
        min-height: 100vh;
    }

    .dashboard-header {
        background: rgba(255, 255, 255, 0.95);
        padding: 25px;
        border-radius: 15px;
        box-shadow: 0 8px 32px rgba(0, 0, 0, 0.1);
        margin-bottom: 30px;
        backdrop-filter: blur(10px);
    }

    .welcome-text {
        font-size: 2rem;
        font-weight: 600;
        color: #2d3748;
        margin: 0 0 10px 0;
    }

    .date-time {
        color: #718096;
        font-size: 1rem;
        display: flex;
        align-items: center;
        gap: 15px;
    }

    .stats-grid {
        display: grid;
        grid-template-columns: repeat(auto-fit, minmax(280px, 1fr));
        gap: 20px;
        margin-bottom: 30px;
    }

    .stat-card {
        background: rgba(255, 255, 255, 0.95);
        padding: 25px;
        border-radius: 15px;
        box-shadow: 0 8px 32px rgba(0, 0, 0, 0.1);
        backdrop-filter: blur(10px);
        transition: all 0.3s ease;
        border: 1px solid rgba(255, 255, 255, 0.2);
    }

    .stat-card:hover {
        transform: translateY(-5px);
        box-shadow: 0 12px 40px rgba(0, 0, 0, 0.15);
    }

    .stat-header {
        display: flex;
        align-items: center;
        margin-bottom: 15px;
    }

    .stat-icon {
        width: 45px;
        height: 45px;
        border-radius: 12px;
        display: flex;
        align-items: center;
        justify-content: center;
        margin-right: 15px;
        font-size: 20px;
        color: white;
    }

    .stat-icon.members {
        background: linear-gradient(135deg, #667eea, #764ba2);
    }

    .stat-icon.expenses {
        background: linear-gradient(135deg, #f093fb, #f5576c);
    }

    .stat-icon.attendance {
        background: linear-gradient(135deg, #4facfe, #00f2fe);
    }

    .stat-icon.rate {
        background: linear-gradient(135deg, #43e97b, #38f9d7);
    }

    .stat-title {
        font-size: 0.9rem;
        color: #718096;
        font-weight: 500;
        margin: 0;
    }

    .stat-value {
        font-size: 2.2rem;
        font-weight: 700;
        color: #2d3748;
        margin: 5px 0;
    }

    .stat-change {
        font-size: 0.8rem;
        color: #48bb78;
        display: flex;
        align-items: center;
        gap: 5px;
    }

    .content-grid {
        display: grid;
        grid-template-columns: 2fr 1fr;
        gap: 20px;
        margin-bottom: 20px;
    }

    .quick-actions,
    .recent-activity {
        background: rgba(255, 255, 255, 0.95);
        padding: 25px;
        border-radius: 15px;
        box-shadow: 0 8px 32px rgba(0, 0, 0, 0.1);
        backdrop-filter: blur(10px);
    }

    .section-title {
        font-size: 1.3rem;
        font-weight: 600;
        color: #2d3748;
        margin-bottom: 20px;
        display: flex;
        align-items: center;
        gap: 10px;
    }

    .actions-grid {
        display: grid;
        grid-template-columns: repeat(auto-fit, minmax(200px, 1fr));
        gap: 15px;
    }

    .action-card {
        display: flex;
        align-items: center;
        padding: 15px;
        background: #f8f9fa;
        border-radius: 10px;
        text-decoration: none;
        color: #2d3748;
        transition: all 0.3s ease;
        border: 2px solid transparent;
    }

    .action-card:hover {
        background: #e2e8f0;
        transform: translateY(-2px);
        border-color: #667eea;
        color: #667eea;
        text-decoration: none;
    }

    .action-icon {
        width: 35px;
        height: 35px;
        border-radius: 8px;
        background: #667eea;
        color: white;
        display: flex;
        align-items: center;
        justify-content: center;
        margin-right: 12px;
        font-size: 16px;
    }

    .action-text {
        font-weight: 500;
        font-size: 0.95rem;
    }

    .activity-item {
        display: flex;
        align-items: flex-start;
        padding: 12px 0;
        border-bottom: 1px solid #e2e8f0;
    }

    .activity-item:last-child {
        border-bottom: none;
    }

    .activity-icon {
        width: 30px;
        height: 30px;
        border-radius: 6px;
        display: flex;
        align-items: center;
        justify-content: center;
        margin-right: 12px;
        font-size: 14px;
        color: white;
        flex-shrink: 0;
    }

    .activity-icon.expense {
        background: #f093fb;
    }

    .activity-icon.attendance {
        background: #4facfe;
    }

    .activity-details h6 {
        margin: 0 0 4px 0;
        font-size: 0.9rem;
        color: #2d3748;
        font-weight: 500;
    }

    .activity-details p {
        margin: 0;
        font-size: 0.8rem;
        color: #718096;
    }

    .no-activities {
        text-align: center;
        color: #a0aec0;
        font-style: italic;
        padding: 20px;
    }

    /* Responsive Design */
    @media (max-width: 768px) {
        .dashboard-container {
            padding: 15px;
        }

        .dashboard-header {
            padding: 20px;
            text-align: center;
        }

        .welcome-text {
            font-size: 1.5rem;
        }

        .date-time {
            justify-content: center;
            flex-wrap: wrap;
        }

        .stats-grid {
            grid-template-columns: 1fr;
            gap: 15px;
        }

        .content-grid {
            grid-template-columns: 1fr;
            gap: 15px;
        }

        .actions-grid {
            grid-template-columns: 1fr;
        }

        .stat-card,
        .quick-actions,
        .recent-activity {
            padding: 20px;
        }

        .stat-value {
            font-size: 1.8rem;
        }
    }

    @media (max-width: 480px) {
        .dashboard-container {
            padding: 10px;
        }

        .dashboard-header {
            padding: 15px;
        }

        .welcome-text {
            font-size: 1.3rem;
        }

        .stat-card {
            padding: 15px;
        }

        .stat-value {
            font-size: 1.6rem;
        }

        .action-card {
            padding: 12px;
        }
    }
</style>

<div class="dashboard-container">
    <!-- Header Section -->
    <div class="dashboard-header">
        <h1 class="welcome-text">Welcome back, <?php echo htmlspecialchars($_SESSION['staff_name'] ?? 'Staff'); ?>!</h1>
        <div class="date-time">
            <span>📅 <?php echo date('l, F j, Y'); ?></span>
            <span>⏰ <?php echo $current_time; ?></span>
        </div>
    </div>

    <!-- Statistics Cards -->
    <div class="stats-grid">
        <div class="stat-card">
            <div class="stat-header">
                <div class="stat-icon members">👥</div>
                <div>
                    <h4 class="stat-title">Active Members</h4>
                </div>
            </div>
            <div class="stat-value"><?php echo number_format($members_count); ?></div>
            <div class="stat-change">
                <span>📊 Total registered members</span>
            </div>
        </div>

        <div class="stat-card">
            <div class="stat-header">
                <div class="stat-icon expenses">💰</div>
                <div>
                    <h4 class="stat-title">Today's Expenses</h4>
                </div>
            </div>
            <div class="stat-value">₹<?php echo number_format($expenses_total); ?></div>
            <div class="stat-change">
                <span>📈 Daily expenditure</span>
            </div>
        </div>

        <div class="stat-card">
            <div class="stat-header">
                <div class="stat-icon attendance">✅</div>
                <div>
                    <h4 class="stat-title">Members Present Today</h4>
                </div>
            </div>
            <div class="stat-value"><?php echo number_format($present_member); ?></div>
            <div class="stat-change">
                <span>🎯 Current attendance</span>
            </div>
        </div>

        <div class="stat-card">
            <div class="stat-header">
                <div class="stat-icon rate">📊</div>
                <div>
                    <h4 class="stat-title">Weekly Attendance Rate</h4>
                </div>
            </div>
            <div class="stat-value"><?php echo $attendance_rate; ?>%</div>
            <div class="stat-change">
                <span>📅 This week's performance</span>
            </div>
        </div>
    </div>

    <!-- Content Grid -->
    <div class="content-grid">
        <!-- Quick Actions -->
        <div class="quick-actions">
            <h2 class="section-title">
                <span>🚀</span>
                Quick Actions
            </h2>
            <div class="actions-grid">
                <a href="<?php echo rtrim(BASE_URL, '/'); ?>/branch_admin/add-member.php" class="action-card">
                    <div class="action-icon">👤</div>
                    <div class="action-text">Add New Member</div>
                </a>

                <a href="<?php echo rtrim(BASE_URL, '/'); ?>/branch_admin/manage-members.php" class="action-card">
                    <div class="action-icon">👥</div>
                    <div class="action-text">Manage Members</div>
                </a>

                <a href="<?php echo rtrim(BASE_URL, '/'); ?>/branch_admin/member_attendance.php" class="action-card">
                    <div class="action-icon">📋</div>
                    <div class="action-text">Mark Attendance</div>
                </a>

                <a href="<?php echo rtrim(BASE_URL, '/'); ?>/branch_admin/manage-expenses.php" class="action-card">
                    <div class="action-icon">💳</div>
                    <div class="action-text">Manage Expenses</div>
                </a>
            </div>
        </div>

        <!-- Recent Activity -->
        <div class="recent-activity">
            <h2 class="section-title">
                <span>📊</span>
                Recent Activity
            </h2>

            <?php if (!empty($recent_activities)): ?>
                <?php foreach ($recent_activities as $activity): ?>
                    <div class="activity-item">
                        <div class="activity-icon <?php echo $activity['type']; ?>">
                            <?php echo $activity['type'] === 'expense' ? '💰' : '✅'; ?>
                        </div>
                        <div class="activity-details">
                            <h6><?php echo htmlspecialchars(substr($activity['title'], 0, 30)); ?><?php echo strlen($activity['title']) > 30 ? '...' : ''; ?></h6>
                            <p>
                                <?php if ($activity['type'] === 'expense' && $activity['amount'] > 0): ?>
                                    ₹<?php echo number_format($activity['amount']); ?> •
                                <?php endif; ?>
                                <?php echo date('M j, Y', strtotime($activity['date'])); ?>
                            </p>
                        </div>
                    </div>
                <?php endforeach; ?>
            <?php else: ?>
                <div class="no-activities">
                    <p>No recent activities found</p>
                </div>
            <?php endif; ?>
        </div>
    </div>
</div>

<?php include __DIR__ . '/footer.php'; ?>
