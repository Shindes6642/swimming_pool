<?php
// Include the new header and sidebar
include 'header.php';
include 'sidebar.php';

// Check if database connection exists
if (!isset($conn) || $conn->connect_error) {
    die("Database connection failed: " . (isset($conn) ? $conn->connect_error : "Connection not established"));
}

// Check if pool_id is set
if (!isset($pool_id) || empty($pool_id)) {
    die("Error: Pool ID not found. Please check your session.");
}

// -- Fetch the main statistics (the small boxes at the top) --
$total_members = $active_members = $inactive_members = $total_earnings = $today_earnings = $monthly_earnings_current = 0;
$recent_registrations = $pending_renewals = $expired_members = 0;

// Get total members for this pool
$sql = "SELECT COUNT(id) as count FROM members WHERE pool_id = ?";
$stmt = $conn->prepare($sql);
if (!$stmt) {
    die("Prepare failed: " . $conn->error);
}
$stmt->bind_param("i", $pool_id);
if (!$stmt->execute()) {
    die("Execute failed: " . $stmt->error);
}
$result = $stmt->get_result();
if ($result && $row = $result->fetch_assoc()) {
    $total_members = $row['count'];
}
$stmt->close();

// Get active members for this pool
$sql = "SELECT COUNT(id) as count FROM members WHERE pool_id = ? AND status = 'active'";
$stmt = $conn->prepare($sql);
if (!$stmt) {
    die("Prepare failed: " . $conn->error);
}
$stmt->bind_param("i", $pool_id);
if ($stmt->execute()) {
    $result = $stmt->get_result();
    if ($result && $row = $result->fetch_assoc()) {
        $active_members = $row['count'];
    }
}
$stmt->close();

// Get inactive members for this pool
$sql = "SELECT COUNT(id) as count FROM members WHERE pool_id = ? AND status = 'inactive'";
$stmt = $conn->prepare($sql);
if ($stmt) {
    $stmt->bind_param("i", $pool_id);
    if ($stmt->execute()) {
        $result = $stmt->get_result();
        if ($result && $row = $result->fetch_assoc()) {
            $inactive_members = $row['count'];
        }
    }
    $stmt->close();
}

// Get expired members (check if expiry_date column exists)
$sql = "SHOW COLUMNS FROM members LIKE 'expiry_date'";
$result = $conn->query($sql);
if ($result && $result->num_rows > 0) {
    $sql = "SELECT COUNT(id) as count FROM members WHERE pool_id = ? AND expiry_date < CURDATE()";
    $stmt = $conn->prepare($sql);
    if ($stmt) {
        $stmt->bind_param("i", $pool_id);
        if ($stmt->execute()) {
            $result = $stmt->get_result();
            if ($result && $row = $result->fetch_assoc()) {
                $expired_members = $row['count'];
            }
        }
        $stmt->close();
    }
}

// Get recent registrations (last 7 days)
$sql = "SELECT COUNT(id) as count FROM members WHERE pool_id = ? AND created_at >= DATE_SUB(CURDATE(), INTERVAL 7 DAY)";
$stmt = $conn->prepare($sql);
if ($stmt) {
    $stmt->bind_param("i", $pool_id);
    if ($stmt->execute()) {
        $result = $stmt->get_result();
        if ($result && $row = $result->fetch_assoc()) {
            $recent_registrations = $row['count'];
        }
    }
    $stmt->close();
}

// Get total earnings for this pool
$sql = "SELECT SUM(paid_fee) as total FROM members WHERE pool_id = ?";
$stmt = $conn->prepare($sql);
if ($stmt) {
    $stmt->bind_param("i", $pool_id);
    if ($stmt->execute()) {
        $result = $stmt->get_result();
        if ($result && $row = $result->fetch_assoc()) {
            $total_earnings = $row['total'] ?? 0;
        }
    }
    $stmt->close();
}

// Get today's earnings
$sql = "SELECT SUM(paid_fee) as total FROM members WHERE pool_id = ? AND DATE(created_at) = CURDATE()";
$stmt = $conn->prepare($sql);
if ($stmt) {
    $stmt->bind_param("i", $pool_id);
    if ($stmt->execute()) {
        $result = $stmt->get_result();
        if ($result && $row = $result->fetch_assoc()) {
            $today_earnings = $row['total'] ?? 0;
        }
    }
    $stmt->close();
}

// Get current month earnings
$sql = "SELECT SUM(paid_fee) as total FROM members WHERE pool_id = ? AND MONTH(created_at) = MONTH(CURDATE()) AND YEAR(created_at) = YEAR(CURDATE())";
$stmt = $conn->prepare($sql);
if ($stmt) {
    $stmt->bind_param("i", $pool_id);
    if ($stmt->execute()) {
        $result = $stmt->get_result();
        if ($result && $row = $result->fetch_assoc()) {
            $monthly_earnings_current = $row['total'] ?? 0;
        }
    }
    $stmt->close();
}

// Get staff count (check if staff table exists)
$total_staff = 0;
$sql = "SHOW TABLES LIKE 'staff'";
$result = $conn->query($sql);
if ($result && $result->num_rows > 0) {
    $sql = "SELECT COUNT(id) as count FROM staff WHERE pool_id = ?";
    $stmt = $conn->prepare($sql);
    if ($stmt) {
        $stmt->bind_param("i", $pool_id);
        if ($stmt->execute()) {
            $result = $stmt->get_result();
            if ($result && $row = $result->fetch_assoc()) {
                $total_staff = $row['count'] ?? 0;
            }
        }
        $stmt->close();
    }
}

// --- SEARCH LOGIC ---
$search_query = isset($_GET['query']) ? trim($_GET['query']) : '';
$member_results = [];
$staff_results = [];

if (!empty($search_query)) {
    $search_term = "%" . $search_query . "%";

    // Search Members - check if columns exist first
    $member_columns = ['id', 'member_id', 'name', 'contact', 'status', 'plan', 'created_at'];
    $member_select = [];
    $member_where = [];
    
    // Check which columns exist in members table
    $sql = "SHOW COLUMNS FROM members";
    $result = $conn->query($sql);
    $existing_columns = [];
    if ($result) {
        while ($row = $result->fetch_assoc()) {
            $existing_columns[] = $row['Field'];
        }
    }
    
    foreach ($member_columns as $column) {
        if (in_array($column, $existing_columns)) {
            $member_select[] = $column;
            if (in_array($column, ['member_id', 'name', 'contact', 'status', 'plan'])) {
                $member_where[] = "$column LIKE ?";
            }
        }
    }
    
    if (!empty($member_select) && !empty($member_where)) {
        $member_sql = "SELECT " . implode(', ', $member_select) . " FROM members 
                       WHERE pool_id = ? AND (" . implode(' OR ', $member_where) . ")";
        $stmt_member = $conn->prepare($member_sql);
        if ($stmt_member) {
            $bind_params = array_merge([$pool_id], array_fill(0, count($member_where), $search_term));
            $types = str_repeat('s', count($bind_params));
            $types[0] = 'i'; // pool_id is integer
            
            $stmt_member->bind_param($types, ...$bind_params);
            if ($stmt_member->execute()) {
                $result_member = $stmt_member->get_result();
                while ($row = $result_member->fetch_assoc()) {
                    $member_results[] = $row;
                }
            }
            $stmt_member->close();
        }
    }

    // Search Staff - check if staff table exists
    $sql = "SHOW TABLES LIKE 'staff'";
    $result = $conn->query($sql);
    if ($result && $result->num_rows > 0) {
        $staff_sql = "SELECT id, name, mobile_number, role FROM staff 
                      WHERE pool_id = ? AND (name LIKE ? OR mobile_number LIKE ? OR role LIKE ?)";
        $stmt_staff = $conn->prepare($staff_sql);
        if ($stmt_staff) {
            $stmt_staff->bind_param("isss", $pool_id, $search_term, $search_term, $search_term);
            if ($stmt_staff->execute()) {
                $result_staff = $stmt_staff->get_result();
                while ($row = $result_staff->fetch_assoc()) {
                    $staff_results[] = $row;
                }
            }
            $stmt_staff->close();
        }
    }
}

// --- FETCH MONTHLY EARNINGS FOR THE LAST 12 MONTHS ---
$monthly_earnings = [];

// Check if renewals table exists
$renewals_exists = false;
$sql = "SHOW TABLES LIKE 'renewals'";
$result = $conn->query($sql);
if ($result && $result->num_rows > 0) {
    $renewals_exists = true;
}

if ($renewals_exists) {
    $earnings_sql = "
        SELECT 
            DATE_FORMAT(payment_date, '%Y-%m') AS month,
            SUM(amount_paid) AS monthly_total
        FROM (
            -- New member registration fees from the last 12 months
            SELECT created_at AS payment_date, paid_fee AS amount_paid
            FROM members
            WHERE pool_id = ? AND created_at >= DATE_SUB(CURDATE(), INTERVAL 12 MONTH)
            
            UNION ALL
            
            -- Renewal fees from the last 12 months
            SELECT date AS payment_date, paid_fee AS amount_paid
            FROM renewals
            WHERE pool_id = ? AND date >= DATE_SUB(CURDATE(), INTERVAL 12 MONTH)
        ) AS combined_payments
        GROUP BY month
        ORDER BY month DESC";
    
    $stmt_earnings = $conn->prepare($earnings_sql);
    if ($stmt_earnings) {
        $stmt_earnings->bind_param("ii", $pool_id, $pool_id);
        if ($stmt_earnings->execute()) {
            $result_earnings = $stmt_earnings->get_result();
            while ($row = $result_earnings->fetch_assoc()) {
                $monthly_earnings[] = $row;
            }
        }
        $stmt_earnings->close();
    }
} else {
    // If renewals table doesn't exist, just use members data
    $earnings_sql = "
        SELECT 
            DATE_FORMAT(created_at, '%Y-%m') AS month,
            SUM(paid_fee) AS monthly_total
        FROM members
        WHERE pool_id = ? AND created_at >= DATE_SUB(CURDATE(), INTERVAL 12 MONTH)
        GROUP BY month
        ORDER BY month DESC";
    
    $stmt_earnings = $conn->prepare($earnings_sql);
    if ($stmt_earnings) {
        $stmt_earnings->bind_param("i", $pool_id);
        if ($stmt_earnings->execute()) {
            $result_earnings = $stmt_earnings->get_result();
            while ($row = $result_earnings->fetch_assoc()) {
                $monthly_earnings[] = $row;
            }
        }
        $stmt_earnings->close();
    }
}

// Get recent activities (last 10 members joined)
$recent_activities = [];
$activity_sql = "SELECT name, created_at, plan, paid_fee FROM members WHERE pool_id = ? ORDER BY created_at DESC LIMIT 10";
$stmt_activity = $conn->prepare($activity_sql);
if ($stmt_activity) {
    $stmt_activity->bind_param("i", $pool_id);
    if ($stmt_activity->execute()) {
        $result_activity = $stmt_activity->get_result();
        while ($row = $result_activity->fetch_assoc()) {
            $recent_activities[] = $row;
        }
    }
    $stmt_activity->close();
}

// Close connection at the end
if (isset($conn)) {
    $conn->close();
}
?>

<!-- Enhanced Custom Styles for the Dashboard -->
<style>
    .search-card {
        background: linear-gradient(135deg, #6f42c1 0%, #007bff 100%);
        color: white;
        border-radius: 1rem;
        box-shadow: 0 15px 35px rgba(0, 0, 0, 0.1);
        border: none;
        position: relative;
        overflow: hidden;
    }

    .search-card::before {
        content: '';
        position: absolute;
        top: -50%;
        left: -50%;
        width: 200%;
        height: 200%;
        background: linear-gradient(45deg, transparent, rgba(255, 255, 255, 0.1), transparent);
        transform: rotate(45deg);
        transition: all 0.6s;
    }

    .search-card:hover::before {
        animation: shine 1.5s infinite;
    }

    @keyframes shine {
        0% { transform: translateX(-100%) translateY(-100%) rotate(45deg); }
        100% { transform: translateX(100%) translateY(100%) rotate(45deg); }
    }

    .search-card .form-control {
        border-radius: 0.75rem 0 0 0.75rem;
        border: 2px solid rgba(255, 255, 255, 0.2);
        background: rgba(255, 255, 255, 0.9);
        font-size: 1.1rem;
        padding: 12px 20px;
    }

    .search-card .form-control:focus {
        border-color: #ffc107;
        box-shadow: 0 0 0 0.2rem rgba(255, 193, 7, 0.25);
    }

    .search-card .btn-search {
        border-radius: 0 0.75rem 0.75rem 0;
        background: linear-gradient(45deg, #ffc107, #ffb300);
        border: 2px solid #ffc107;
        color: #333;
        font-weight: 600;
        padding: 12px 25px;
        transition: all 0.3s ease;
    }

    .search-card .btn-search:hover {
        background: linear-gradient(45deg, #e0a800, #d39e00);
        border-color: #d39e00;
        transform: translateY(-2px);
        box-shadow: 0 5px 15px rgba(255, 193, 7, 0.4);
    }

    .results-card {
        border: none;
        border-radius: 1rem;
        box-shadow: 0 10px 25px rgba(0, 0, 0, 0.08);
    }

    .results-card .card-header {
        background: linear-gradient(135deg, #f8f9fa, #e9ecef);
        border-radius: 1rem 1rem 0 0;
        border-bottom: 2px solid #dee2e6;
        font-weight: bold;
        color: #495057;
    }

    .small-box {
        border-radius: 1rem;
        box-shadow: 0 8px 25px rgba(0, 0, 0, 0.1);
        transition: all 0.3s ease;
        border: none;
        overflow: hidden;
        position: relative;
    }

    .small-box:hover {
        transform: translateY(-5px);
        box-shadow: 0 15px 35px rgba(0, 0, 0, 0.15);
    }

    .small-box .inner h3 {
        font-size: 2.2rem;
        font-weight: 700;
        margin: 0;
    }

    .small-box .inner p {
        font-size: 1rem;
        font-weight: 500;
        margin: 5px 0 0;
    }

    .small-box .icon {
        font-size: 4rem;
        opacity: 0.8;
        transition: all 0.3s ease;
    }

    .small-box:hover .icon {
        opacity: 1;
        transform: scale(1.1);
    }

    .card {
        border: none;
        border-radius: 1rem;
        box-shadow: 0 8px 25px rgba(0, 0, 0, 0.08);
        transition: all 0.3s ease;
    }

    .card:hover {
        box-shadow: 0 15px 35px rgba(0, 0, 0, 0.12);
    }

    .card-header {
        border-radius: 1rem 1rem 0 0 !important;
        border-bottom: 2px solid rgba(0, 0, 0, 0.05);
        font-weight: 600;
    }

    .table {
        border-radius: 0.5rem;
        overflow: hidden;
    }

    .table th {
        border-top: none;
        background-color: #f8f9fa;
        font-weight: 600;
        color: #495057;
        font-size: 0.9rem;
        text-transform: uppercase;
        letter-spacing: 0.5px;
    }

    .table td {
        vertical-align: middle;
        font-weight: 500;
    }

    .table-hover tbody tr:hover {
        background-color: rgba(0, 123, 255, 0.04);
    }

    .badge {
        font-size: 0.8rem;
        font-weight: 500;
        padding: 0.5rem 0.75rem;
        border-radius: 0.5rem;
    }

    .btn-info {
        background: linear-gradient(45deg, #17a2b8, #138496);
        border: none;
        border-radius: 0.5rem;
        font-weight: 500;
        transition: all 0.3s ease;
    }

    .btn-info:hover {
        background: linear-gradient(45deg, #138496, #117a8b);
        transform: translateY(-1px);
        box-shadow: 0 3px 10px rgba(23, 162, 184, 0.3);
    }

    .content-header h1 {
        color: #2c3e50;
        font-weight: 700;
        font-size: 2.5rem;
    }

    .activity-item {
        padding: 1rem;
        border-radius: 0.75rem;
        background: linear-gradient(135deg, #fff, #f8f9fa);
        border-left: 4px solid #007bff;
        margin-bottom: 1rem;
        transition: all 0.3s ease;
    }

    .activity-item:hover {
        background: linear-gradient(135deg, #f8f9fa, #e9ecef);
        box-shadow: 0 5px 15px rgba(0, 0, 0, 0.08);
    }

    .stats-highlight {
        background: linear-gradient(135deg, #667eea 0%, #764ba2 100%);
        color: white;
    }

    .stats-earnings {
        background: linear-gradient(135deg, #f093fb 0%, #f5576c 100%);
        color: white;
    }

    .stats-members {
        background: linear-gradient(135deg, #4facfe 0%, #00f2fe 100%);
        color: white;
    }

    .stats-activity {
        background: linear-gradient(135deg, #43e97b 0%, #38f9d7 100%);
        color: white;
    }
</style>

<div class="content-wrapper">
    <div class="content-header">
        <div class="container-fluid">
            <div class="row mb-2">
                <div class="col-sm-6">
                    <h1 class="m-0"><i class="fas fa-tachometer-alt"></i> Branch Dashboard</h1>
                    <p class="text-muted">Comprehensive overview of your fitness center operations</p>
                </div>
                <div class="col-sm-6">
                    <ol class="breadcrumb float-sm-right">
                        <li class="breadcrumb-item"><a href="dashboard.php">Home</a></li>
                        <li class="breadcrumb-item active">Dashboard</li>
                    </ol>
                </div>
            </div>
        </div>
    </div>

    <section class="content">
        <div class="container-fluid">
            <!-- Enhanced Universal Search Bar -->
            <div class="row">
                <div class="col-12 mb-4">
                    <div class="card search-card p-4">
                        <div class="card-body text-center">
                            <h2 class="card-title mb-3"><i class="fas fa-search-plus"></i> Universal Search Hub</h2>
                            <p class="card-text mb-4">Instantly locate members or staff using ID, Name, Contact, Plan, Status, or any keyword</p>
                            <form action="dashboard.php" method="GET">
                                <div class="input-group input-group-lg">
                                    <input type="search" name="query" class="form-control" placeholder="Search by Name, ID, Contact, Plan, Status..." value="<?php echo htmlspecialchars($search_query); ?>">
                                    <div class="input-group-append">
                                        <button type="submit" class="btn btn-search">
                                            <i class="fas fa-search"></i> Search Now
                                        </button>
                                    </div>
                                </div>
                            </form>
                            <?php if (!empty($search_query)): ?>
                                <div class="mt-3">
                                    <a href="dashboard.php" class="btn btn-outline-light btn-sm">
                                        <i class="fas fa-times"></i> Clear Search
                                    </a>
                                </div>
                            <?php endif; ?>
                        </div>
                    </div>
                </div>
            </div>

            <!-- Enhanced Search Results Section -->
            <?php if (!empty($search_query)): ?>
                <div class="row">
                    <div class="col-12 mb-4">
                        <div class="card results-card">
                            <div class="card-header">
                                <h3 class="card-title"><i class="fas fa-search"></i> Search Results for "<?php echo htmlspecialchars($search_query); ?>"</h3>
                                <div class="card-tools">
                                    <span class="badge badge-info">
                                        <?php echo count($member_results) + count($staff_results); ?> Results Found
                                    </span>
                                </div>
                            </div>
                            <div class="card-body">
                                <?php if (empty($member_results) && empty($staff_results)): ?>
                                    <div class="alert alert-warning text-center">
                                        <i class="fas fa-exclamation-triangle"></i>
                                        <h5>No Results Found</h5>
                                        <p>Try searching with different keywords or check the spelling.</p>
                                    </div>
                                <?php else: ?>
                                    <?php if (!empty($member_results)): ?>
                                        <h5><i class="fas fa-users"></i> Members Found (<?php echo count($member_results); ?>)</h5>
                                        <div class="table-responsive">
                                            <table class="table table-hover">
                                                <thead>
                                                    <tr>
                                                        <th>Member ID</th>
                                                        <th>Name</th>
                                                        <th>Contact</th>
                                                        <th>Plan</th>
                                                        <th>Status</th>
                                                        <th>Joined</th>
                                                        <th>Actions</th>
                                                    </tr>
                                                </thead>
                                                <tbody>
                                                    <?php foreach ($member_results as $member): ?>
                                                        <tr>
                                                            <td><strong><?php echo htmlspecialchars($member['member_id'] ?? '#' . $member['id']); ?></strong></td>
                                                            <td><?php echo htmlspecialchars($member['name']); ?></td>
                                                            <td><i class="fas fa-phone"></i> <?php echo htmlspecialchars($member['contact'] ?? 'N/A'); ?></td>
                                                            <td><span class="badge badge-info"><?php echo htmlspecialchars($member['plan'] ?? 'N/A'); ?></span></td>
                                                            <td><span class="badge <?php echo ($member['status'] ?? '') == 'active' ? 'badge-success' : 'badge-danger'; ?>"><?php echo ucfirst($member['status'] ?? 'Unknown'); ?></span></td>
                                                            <td><?php echo isset($member['created_at']) ? date('M d, Y', strtotime($member['created_at'])) : 'N/A'; ?></td>
                                                            <td>
                                                                <a href="view-member.php?id=<?php echo $member['id']; ?>" class="btn btn-sm btn-info" title="View Details">
                                                                    <i class="fas fa-eye"></i>
                                                                </a>
                                                                <a href="edit-member.php?id=<?php echo $member['id']; ?>" class="btn btn-sm btn-warning" title="Edit">
                                                                    <i class="fas fa-edit"></i>
                                                                </a>
                                                            </td>
                                                        </tr>
                                                    <?php endforeach; ?>
                                                </tbody>
                                            </table>
                                        </div>
                                        <hr>
                                    <?php endif; ?>
                                    <?php if (!empty($staff_results)): ?>
                                        <h5><i class="fas fa-user-tie"></i> Staff Found (<?php echo count($staff_results); ?>)</h5>
                                        <div class="table-responsive">
                                            <table class="table table-hover">
                                                <thead>
                                                    <tr>
                                                        <th>Staff ID</th>
                                                        <th>Name</th>
                                                        <th>Contact</th>
                                                        <th>Role</th>
                                                        <th>Joined</th>
                                                        <th>Actions</th>
                                                    </tr>
                                                </thead>
                                                <tbody>
                                                    <?php foreach ($staff_results as $staff): ?>
                                                        <tr>
                                                            <td><strong>#<?php echo $staff['id']; ?></strong></td>
                                                            <td><?php echo htmlspecialchars($staff['name']); ?></td>
                                                            <td><i class="fas fa-phone"></i> <?php echo htmlspecialchars($staff['mobile_number']); ?></td>
                                                            <td><span class="badge badge-primary"><?php echo htmlspecialchars($staff['role']); ?></span></td>
                                                            <td><?php echo isset($staff['created_at']) ? date('M d, Y', strtotime($staff['created_at'])) : 'N/A'; ?></td>
                                                            <td>
                                                                <a href="view-staff.php?id=<?php echo $staff['id']; ?>" class="btn btn-sm btn-info" title="View Details">
                                                                    <i class="fas fa-eye"></i>
                                                                </a>
                                                                <a href="edit-staff.php?id=<?php echo $staff['id']; ?>" class="btn btn-sm btn-warning" title="Edit">
                                                                    <i class="fas fa-edit"></i>
                                                                </a>
                                                            </td>
                                                        </tr>
                                                    <?php endforeach; ?>
                                                </tbody>
                                            </table>
                                        </div>
                                    <?php endif; ?>
                                <?php endif; ?>
                            </div>
                        </div>
                    </div>
                </div>
            <?php endif; ?>

            <!-- Enhanced Stats Boxes -->
            <div class="row">
                <div class="col-lg-3 col-md-6 col-sm-6 col-12">
                    <div class="small-box stats-members">
                        <div class="inner">
                            <h3><?php echo number_format($total_members); ?></h3>
                            <p>Total Members</p>
                            <small><?php echo $recent_registrations; ?> joined this week</small>
                        </div>
                        <div class="icon"><i class="fas fa-users"></i></div>
                        <a href="manage-members.php" class="small-box-footer">
                            View All Members <i class="fas fa-arrow-circle-right"></i>
                        </a>
                    </div>
                </div>
                <div class="col-lg-3 col-md-6 col-sm-6 col-12">
                    <div class="small-box stats-activity">
                        <div class="inner">
                            <h3><?php echo number_format($active_members); ?></h3>
                            <p>Active Members</p>
                            <small><?php echo $inactive_members; ?> inactive</small>
                        </div>
                        <div class="icon"><i class="fas fa-user-check"></i></div>
                        <a href="manage-members.php?status=active" class="small-box-footer">
                            View Active <i class="fas fa-arrow-circle-right"></i>
                        </a>
                    </div>
                </div>
                <div class="col-lg-3 col-md-6 col-sm-6 col-12">
                    <div class="small-box stats-earnings">
                        <div class="inner">
                            <h3>₹<?php echo number_format($total_earnings); ?></h3>
                            <p>Total Earnings</p>
                            <small>₹<?php echo number_format($today_earnings); ?> today</small>
                        </div>
                        <div class="icon"><i class="fas fa-rupee-sign"></i></div>
                        <a href="reports.php" class="small-box-footer">
                            View Details <i class="fas fa-arrow-circle-right"></i>
                        </a>
                    </div>
                </div>
                <div class="col-lg-3 col-md-6 col-sm-6 col-12">
                    <div class="small-box stats-highlight">
                        <div class="inner">
                            <h3><?php echo number_format($total_staff); ?></h3>
                            <p>Staff Members</p>
                            <small>Total Staff Members</small>
                        </div>
                        <div class="icon"><i class="fas fa-user-tie"></i></div>
                        <a href="manage-staff.php" class="small-box-footer">
                            View Staff <i class="fas fa-arrow-circle-right"></i>
                        </a>
                    </div>
                </div>
            </div>

            <!-- Additional Stats Row -->
            <div class="row">
                <div class="col-lg-4 col-md-6">
                    <div class="info-box">
                        <span class="info-box-icon bg-info"><i class="fas fa-calendar-plus"></i></span>
                        <div class="info-box-content">
                            <span class="info-box-text">This Month Earnings</span>
                            <span class="info-box-number">₹<?php echo number_format($monthly_earnings_current); ?></span>
                            <div class="progress">
                                <div class="progress-bar bg-info" style="width: 70%"></div>
                            </div>
                            <span class="progress-description">
                                70% of monthly target achieved
                            </span>
                        </div>
                    </div>
                </div>
                <div class="col-lg-4 col-md-6">
                    <div class="info-box">
                        <span class="info-box-icon bg-warning"><i class="fas fa-exclamation-triangle"></i></span>
                        <div class="info-box-content">
                            <span class="info-box-text">Expiring Soon</span>
                            <span class="info-box-number"><?php echo $expired_members; ?></span>
                            <a href="manage-members.php?status=expired" class="btn btn-sm btn-warning mt-1">
                                <i class="fas fa-eye"></i> View Details
                            </a>
                        </div>
                    </div>
                </div>
                <div class="col-lg-4 col-md-6">
                    <div class="info-box">
                        <span class="info-box-icon bg-success"><i class="fas fa-user-plus"></i></span>
                        <div class="info-box-content">
                            <span class="info-box-text">New This Week</span>
                            <span class="info-box-number"><?php echo $recent_registrations; ?></span>
                            <a href="add-member.php" class="btn btn-sm btn-success mt-1">
                                <i class="fas fa-plus"></i> Add Member
                            </a>
                        </div>
                    </div>
                </div>
            </div>

            <div class="row">
                <!-- Monthly Earnings Chart -->
                <div class="col-lg-8">
                    <div class="card card-primary">
                        <div class="card-header">
                            <h3 class="card-title"><i class="fas fa-chart-line"></i> Monthly Earnings Breakdown</h3>
                            <div class="card-tools">
                                <button type="button" class="btn btn-tool" data-card-widget="collapse">
                                    <i class="fas fa-minus"></i>
                                </button>
                            </div>
                        </div>
                        <div class="card-body">
                            <div class="table-responsive">
                                <table class="table table-hover text-nowrap">
                                    <thead>
                                        <tr>
                                            <th><i class="fas fa-calendar"></i> Month</th>
                                            <th class="text-right"><i class="fas fa-rupee-sign"></i> Earnings</th>
                                            <th class="text-center">Growth</th>
                                        </tr>
                                    </thead>
                                    <tbody>
                                        <?php if (empty($monthly_earnings)): ?>
                                            <tr>
                                                <td colspan="3" class="text-center">
                                                    <div class="alert alert-info">
                                                        <i class="fas fa-info-circle"></i>
                                                        No earnings recorded in the last 12 months.
                                                    </div>
                                                </td>
                                            </tr>
                                        <?php else: ?>
                                            <?php 
                                            $previous_earning = 0;
                                            foreach ($monthly_earnings as $index => $earning): 
                                                $current_earning = $earning['monthly_total'];
                                                $growth = $previous_earning > 0 ? (($current_earning - $previous_earning) / $previous_earning) * 100 : 0;
                                                $growth_class = $growth > 0 ? 'text-success' : ($growth < 0 ? 'text-danger' : 'text-muted');
                                                $growth_icon = $growth > 0 ? 'fas fa-arrow-up' : ($growth < 0 ? 'fas fa-arrow-down' : 'fas fa-minus');
                                            ?>
                                                <tr>
                                                    <td>
                                                        <strong><?php echo date('F Y', strtotime($earning['month'] . '-01')); ?></strong>
                                                    </td>
                                                    <td class="text-right">
                                                        <strong>₹<?php echo number_format($earning['monthly_total']); ?></strong>
                                                    </td>
                                                    <td class="text-center">
                                                        <?php if ($index < count($monthly_earnings) - 1): ?>
                                                            <span class="<?php echo $growth_class; ?>">
                                                                <i class="<?php echo $growth_icon; ?>"></i>
                                                                <?php echo number_format(abs($growth), 1); ?>%
                                                            </span>
                                                        <?php else: ?>
                                                            <span class="text-muted">-</span>
                                                        <?php endif; ?>
                                                    </td>
                                                </tr>
                                            <?php 
                                                $previous_earning = $current_earning;
                                            endforeach; ?>
                                        <?php endif; ?>
                                    </tbody>
                                </table>
                            </div>
                        </div>
                        <div class="card-footer">
                            <div class="row">
                                <div class="col-sm-3 col-6">
                                    <div class="description-block border-right">
                                        <span class="description-percentage text-success"><i class="fas fa-caret-up"></i> 17%</span>
                                        <h5 class="description-header">₹<?php echo number_format($total_earnings); ?></h5>
                                        <span class="description-text">TOTAL REVENUE</span>
                                    </div>
                                </div>
                                <div class="col-sm-3 col-6">
                                    <div class="description-block border-right">
                                        <span class="description-percentage text-warning"><i class="fas fa-caret-left"></i> 0%</span>
                                        <h5 class="description-header">₹<?php echo number_format($monthly_earnings_current); ?></h5>
                                        <span class="description-text">THIS MONTH</span>
                                    </div>
                                </div>
                                <div class="col-sm-3 col-6">
                                    <div class="description-block border-right">
                                        <span class="description-percentage text-success"><i class="fas fa-caret-up"></i> 20%</span>
                                        <h5 class="description-header">₹<?php echo number_format($today_earnings); ?></h5>
                                        <span class="description-text">TODAY</span>
                                    </div>
                                </div>
                                <div class="col-sm-3 col-6">
                                    <div class="description-block">
                                        <span class="description-percentage text-info"><i class="fas fa-caret-up"></i> 18%</span>
                                        <h5 class="description-header"><?php echo number_format($total_members); ?></h5>
                                        <span class="description-text">TOTAL MEMBERS</span>
                                    </div>
                                </div>
                            </div>
                        </div>
                    </div>
                </div>

                <!-- Recent Activities -->
                <div class="col-lg-4">
                    <div class="card card-success">
                        <div class="card-header">
                            <h3 class="card-title"><i class="fas fa-clock"></i> Recent Activities</h3>
                            <div class="card-tools">
                                <button type="button" class="btn btn-tool" data-card-widget="collapse">
                                    <i class="fas fa-minus"></i>
                                </button>
                            </div>
                        </div>
                        <div class="card-body p-0">
                            <div class="table-responsive">
                                <?php if (empty($recent_activities)): ?>
                                    <div class="p-3 text-center">
                                        <div class="alert alert-info">
                                            <i class="fas fa-info-circle"></i>
                                            No recent activities found.
                                        </div>
                                    </div>
                                <?php else: ?>
                                    <?php foreach ($recent_activities as $activity): ?>
                                        <div class="activity-item">
                                            <div class="d-flex justify-content-between align-items-center">
                                                <div>
                                                    <h6 class="mb-1">
                                                        <i class="fas fa-user-plus text-success"></i>
                                                        <?php echo htmlspecialchars($activity['name']); ?>
                                                    </h6>
                                                    <p class="mb-1 text-muted">
                                                        <small>
                                                            Joined <?php echo htmlspecialchars($activity['plan']); ?> plan
                                                        </small>
                                                    </p>
                                                    <small class="text-muted">
                                                        <i class="fas fa-clock"></i>
                                                        <?php echo date('M d, Y g:i A', strtotime($activity['created_at'])); ?>
                                                    </small>
                                                </div>
                                                <div class="text-right">
                                                    <span class="badge badge-success">
                                                        ₹<?php echo number_format($activity['paid_fee']); ?>
                                                    </span>
                                                </div>
                                            </div>
                                        </div>
                                    <?php endforeach; ?>
                                <?php endif; ?>
                            </div>
                        </div>
                        <div class="card-footer text-center">
                            <a href="manage-members.php" class="btn btn-sm btn-success">
                                <i class="fas fa-users"></i> View All Members
                            </a>
                        </div>
                    </div>
                </div>
            </div>

            <!-- Quick Actions Row -->
            <div class="row">
                <div class="col-12">
                    <div class="card card-outline card-primary">
                        <div class="card-header">
                            <h3 class="card-title"><i class="fas fa-bolt"></i> Quick Actions</h3>
                        </div>
                        <div class="card-body">
                            <div class="row">
                                <div class="col-lg-2 col-md-4 col-sm-6 mb-3">
                                    <a href="add-member.php" class="btn btn-success btn-block">
                                        <i class="fas fa-user-plus"></i><br>
                                        Add New Member
                                    </a>
                                </div>
                                <div class="col-lg-2 col-md-4 col-sm-6 mb-3">
                                    <a href="manage-members.php" class="btn btn-primary btn-block">
                                        <i class="fas fa-users"></i><br>
                                        View Members
                                    </a>
                                </div>
                                <div class="col-lg-2 col-md-4 col-sm-6 mb-3">
                                    <a href="add-staff.php" class="btn btn-info btn-block">
                                        <i class="fas fa-user-tie"></i><br>
                                        Add Staff
                                    </a>
                                </div>
                                 <div class="col-lg-2 col-md-4 col-sm-6 mb-3">
                                    <a href="manage-staff.php" class="btn btn-primary btn-block">
                                        <i class="fas fa-users"></i><br>
                                        View Staff
                                    </a>
                                </div>
                                <!-- <div class="col-lg-2 col-md-4 col-sm-6 mb-3">
                                    <a href="payments.php" class="btn btn-warning btn-block">
                                        <i class="fas fa-credit-card"></i><br>
                                        Payments
                                    </a>
                                </div> -->
                                <div class="col-lg-2 col-md-4 col-sm-6 mb-3">
                                    <a href="reports.php" class="btn btn-secondary btn-block">
                                        <i class="fas fa-chart-bar"></i><br>
                                        Reports
                                    </a>
                                </div>
                                <!-- <div class="col-lg-2 col-md-4 col-sm-6 mb-3">
                                    <a href="settings.php" class="btn btn-dark btn-block">
                                        <i class="fas fa-cog"></i><br>
                                        Settings
                                    </a>
                                </div> -->
                            </div>
                        </div>
                    </div>
                </div>
            </div>

            <!-- Alerts and Notifications -->
            <div class="row">
                <div class="col-lg-6">
                    <div class="card card-warning">
                        <div class="card-header">
                            <h3 class="card-title"><i class="fas fa-exclamation-triangle"></i> Alerts & Notifications</h3>
                        </div>
                        <div class="card-body">
                            <?php if ($expired_members > 0): ?>
                                <div class="alert alert-warning">
                                    <h5><i class="icon fas fa-exclamation-triangle"></i> Membership Expiry Alert!</h5>
                                    <strong><?php echo $expired_members; ?></strong> member(s) have expired memberships.
                                    <a href="members.php?status=expired" class="btn btn-sm btn-warning ml-2">View Details</a>
                                </div>
                            <?php endif; ?>

                            <?php if ($inactive_members > 10): ?>
                                <div class="alert alert-info">
                                    <h5><i class="icon fas fa-info"></i> Inactive Members Notice</h5>
                                    You have <strong><?php echo $inactive_members; ?></strong> inactive members. 
                                    <a href="members.php?status=inactive" class="btn btn-sm btn-info ml-2">Review</a>
                                </div>
                            <?php endif; ?>

                            <?php if ($today_earnings == 0): ?>
                                <div class="alert alert-secondary">
                                    <h5><i class="icon fas fa-info-circle"></i> Daily Update</h5>
                                    No earnings recorded today. Start by adding new members!
                                    <a href="add-member.php" class="btn btn-sm btn-success ml-2">Add Member</a>
                                </div>
                            <?php endif; ?>

                            <?php if (empty($recent_activities)): ?>
                                <div class="alert alert-info">
                                    <h5><i class="icon fas fa-users"></i> Getting Started</h5>
                                    Welcome to your fitness center dashboard! Start by adding your first member.
                                    <a href="add-member.php" class="btn btn-sm btn-primary ml-2">Get Started</a>
                                </div>
                            <?php endif; ?>
                        </div>
                    </div>
                </div>

                <!-- System Status
                <div class="col-lg-6">
                    <div class="card card-info">
                        <div class="card-header">
                            <h3 class="card-title"><i class="fas fa-server"></i> System Status</h3>
                        </div>
                        <div class="card-body">
                            <div class="progress-group">
                                Database Status
                                <span class="float-right"><b>Online</b></span>
                                <div class="progress progress-sm">
                                    <div class="progress-bar bg-success" style="width: 100%"></div>
                                </div>
                            </div>
                            
                            <div class="progress-group">
                                Storage Usage
                                <span class="float-right"><b>23%</b></span>
                                <div class="progress progress-sm">
                                    <div class="progress-bar bg-primary" style="width: 23%"></div>
                                </div>
                            </div>
                            
                            <div class="progress-group">
                                Active Sessions
                                <span class="float-right"><b><?php echo $active_members; ?></b></span>
                                <div class="progress progress-sm">
                                    <div class="progress-bar bg-warning" style="width: 80%"></div>
                                </div>
                            </div>

                            <div class="mt-3">
                                <small class="text-muted">
                                    <i class="fas fa-clock"></i> Last updated: <?php echo date('M d, Y g:i A'); ?>
                                </small>
                            </div>
                        </div>
                    </div>
                </div>
            </div> -->
        </div>
    </section>
</div>

<!-- Include Footer -->
<?php include '../footer.php'; ?>

<!-- Additional JavaScript for enhanced functionality -->
<script>
$(document).ready(function() {
    // Initialize tooltips
    $('[title]').tooltip();
    
    // Auto-refresh dashboard every 5 minutes
    setTimeout(function(){
        location.reload();
    }, 300000); // 5 minutes
    
    // Animate counters on page load
    $('.small-box .inner h3').each(function() {
        var $this = $(this);
        var countTo = parseInt($this.text().replace(/,/g, ''));
        
        $({ countNum: 0 }).animate({
            countNum: countTo
        }, {
            duration: 2000,
            easing: 'linear',
            step: function() {
                $this.text(Math.floor(this.countNum).toLocaleString());
            },
            complete: function() {
                $this.text(countTo.toLocaleString());
            }
        });
    });
    
    // Search form enhancements
    $('input[name="query"]').on('focus', function() {
        $(this).parent().parent().parent().addClass('shadow-lg');
    }).on('blur', function() {
        $(this).parent().parent().parent().removeClass('shadow-lg');
    });
    
    // Add loading state to search button
    $('form').on('submit', function() {
        var btn = $(this).find('.btn-search');
        btn.html('<i class="fas fa-spinner fa-spin"></i> Searching...');
        btn.prop('disabled', true);
    });
});
</script>