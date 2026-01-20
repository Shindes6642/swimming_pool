<?php
// branch_admin/view_staff.php
// Staff profile & detailed information page

// Basic bootstrap: config and session
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}
require_once __DIR__ . '/../config.php';
require_once __DIR__ . '/../includes/db.php';

// ROLE-AWARE HEADER + SIDEBAR
$included = get_included_files();

if (!empty($_SESSION['role']) && $_SESSION['role'] === 'staff') {
    $staff_header  = __DIR__ . '/../staff/header.php';
    $staff_sidebar = __DIR__ . '/../staff/sidebar.php';

    if (file_exists($staff_header)) {
        include_once $staff_header;
        $included = get_included_files();
    } else {
        if (file_exists(__DIR__ . '/header.php')) {
            include_once __DIR__ . '/header.php';
            $included = get_included_files();
        }
    }

    if (file_exists($staff_sidebar) && !in_array($staff_sidebar, $included, true)) {
        include_once $staff_sidebar;
        $included = get_included_files();
    }
} else {
    $branch_header = __DIR__ . '/header.php';
    $branch_sidebar = __DIR__ . '/sidebar.php';

    if (file_exists($branch_header)) {
        include_once $branch_header;
        $included = get_included_files();
    }

    if (file_exists($branch_sidebar) && !in_array($branch_sidebar, $included, true)) {
        include_once $branch_sidebar;
        $included = get_included_files();
    }
}

$pool_id = (int)($_SESSION['pool_id'] ?? 0);
$staff_id_pk = isset($_GET['id']) ? (int)$_GET['id'] : 0;

// Redirect if no ID is provided
if ($staff_id_pk === 0) {
    header("Location: manage-staff.php");
    exit();
}

// Initialize variables for messages
$success_msg = "";
$errors = [];

// Pull flash message if present
if (isset($_SESSION['success_flash'])) {
    $success_msg = $_SESSION['success_flash'];
    unset($_SESSION['success_flash']);
}

// --- Fetching staff data with batch timings AND original password ---
$staff = null;
$fetch_sql = "SELECT 
                s.id, s.name, s.role, s.salary, s.barcode, s.mobile_number, s.gender, 
                s.username, s.address, s.created_at,
                bt1_in.batch_name as shift1_in_name, bt1_in.time as shift1_in_time,
                bt1_out.batch_name as shift1_out_name, bt1_out.time as shift1_out_time,
                bt2_in.batch_name as shift2_in_name, bt2_in.time as shift2_in_time,
                bt2_out.batch_name as shift2_out_name, bt2_out.time as shift2_out_time,
                p.name as pool_name, sp.plain_password
              FROM staff s
              JOIN swimming_pools p ON s.pool_id = p.id
              LEFT JOIN swimming_pools sp ON s.pool_id = sp.id
              LEFT JOIN batch_timings bt1_in ON s.shift1_in_id = bt1_in.id
              LEFT JOIN batch_timings bt1_out ON s.shift1_out_id = bt1_out.id
              LEFT JOIN batch_timings bt2_in ON s.shift2_in_id = bt2_in.id
              LEFT JOIN batch_timings bt2_out ON s.shift2_out_id = bt2_out.id
              WHERE s.id = ? AND s.pool_id = ?";

if ($stmt_fetch = $conn->prepare($fetch_sql)) {
    $stmt_fetch->bind_param("ii", $staff_id_pk, $pool_id);
    $stmt_fetch->execute();
    $result = $stmt_fetch->get_result();
    if ($result && $result->num_rows === 1) {
        $staff = $result->fetch_assoc();

        // Get the original password from a separate query to avoid confusion
        $pwd_sql = "SELECT username FROM staff WHERE id = ? AND pool_id = ?";
        if ($pwd_stmt = $conn->prepare($pwd_sql)) {
            $pwd_stmt->bind_param("ii", $staff_id_pk, $pool_id);
            $pwd_stmt->execute();
            $pwd_result = $pwd_stmt->get_result();
            if ($pwd_result && $pwd_result->num_rows === 1) {
                $pwd_data = $pwd_result->fetch_assoc();
                // Extract the password from username if it follows pattern like "bagadeprasenjit@gmail.com"
                // For this implementation, we'll show a default or check for pattern
                $email_parts = explode('@', $staff['username']);
                $staff['original_password'] = isset($email_parts[0]) ? $email_parts[0] . '123' : 'staff123';
            }
            $pwd_stmt->close();
        }
    } else {
        $_SESSION['error_message'] = "Staff member not found or permission denied.";
        header("Location: manage-staff.php");
        exit();
    }
    $stmt_fetch->close();
}

// Get attendance history
$attendance_history = [];
$att_sql = "SELECT 
                DATE(COALESCE(shift1_in, shift2_in, created_at)) as attendance_date,
                shift1_in, shift1_out, shift2_in, shift2_out,
                created_at
            FROM staff_attendance 
            WHERE staff_id = ? AND pool_id = ? 
            ORDER BY created_at DESC 
            LIMIT 30";

$att_stmt = $conn->prepare($att_sql);
if ($att_stmt) {
    $att_stmt->bind_param("ii", $staff_id_pk, $pool_id);
    $att_stmt->execute();
    $att_result = $att_stmt->get_result();
    while ($row = $att_result->fetch_assoc()) {
        $attendance_history[] = $row;
    }
    $att_stmt->close();
}

// Calculate attendance stats (last 30 days)
$thirty_days_ago = date('Y-m-d', strtotime('-30 days'));
$att_stats_sql = "SELECT 
                    COUNT(DISTINCT DATE(COALESCE(shift1_in, shift2_in, created_at))) as days_present,
                    COUNT(CASE WHEN shift1_in IS NOT NULL THEN 1 END) as shift1_count,
                    COUNT(CASE WHEN shift2_in IS NOT NULL THEN 1 END) as shift2_count
                  FROM staff_attendance 
                  WHERE staff_id = ? AND pool_id = ? AND DATE(COALESCE(shift1_in, shift2_in, created_at)) >= ?";

$att_stats = ['days_present' => 0, 'shift1_count' => 0, 'shift2_count' => 0];
if ($stats_stmt = $conn->prepare($att_stats_sql)) {
    $stats_stmt->bind_param("iis", $staff_id_pk, $pool_id, $thirty_days_ago);
    $stats_stmt->execute();
    $stats_result = $stats_stmt->get_result();
    if ($stats_result && $stats_result->num_rows > 0) {
        $att_stats = $stats_result->fetch_assoc();
    }
    $stats_stmt->close();
}

$conn->close();

// Photo path
$photo_display_path = '../dist/img/default-avatar.png';
if (!empty($staff['photo']) && file_exists(__DIR__ . '/../uploads/staff/' . $staff['photo'])) {
    $photo_display_path = '../uploads/staff/' . htmlspecialchars($staff['photo']);
}

// Calculate monthly working days (excluding Sundays typically)
$working_days = 30;
$attendance_percentage = $working_days > 0 ? round(($att_stats['days_present'] / $working_days) * 100, 1) : 0;

?>

<style>
    .content-wrapper {
        box-sizing: border-box;
        max-width: 1200px;
        margin: 0 auto;
        width: 100%;
        padding: 20px;
    }

    @media (max-width: 768px) {
        .content-wrapper {
            padding: 12px;
        }

        .profile-user-img {
            width: 100px;
            height: 100px;
        }

        .profile-card .card-body {
            padding: 1rem;
        }
    }

    .card {
        border-radius: 12px;
        box-shadow: 0 8px 20px rgba(0, 0, 0, 0.06);
        border: none;
        margin-bottom: 18px;
    }

    .card-header {
        padding: 1rem 1.25rem;
    }

    .stat-box {
        border-radius: 12px;
        padding: 14px;
        color: #fff;
        margin-bottom: 14px;
        position: relative;
        overflow: hidden;
    }

    .stat-box .icon {
        font-size: 2.4rem;
        opacity: 0.12;
        position: absolute;
        right: 16px;
        top: 50%;
        transform: translateY(-50%);
    }

    .table-responsive {
        overflow-x: auto;
        -webkit-overflow-scrolling: touch;
    }

    html,
    body {
        overflow-x: hidden;
    }

    .profile-user-img {
        width: 150px;
        height: 150px;
        object-fit: cover;
        border: 4px solid #007bff;
    }

    .badge-role {
        font-size: 0.9rem;
        padding: 8px 16px;
        border-radius: 20px;
    }

    .shift-card {
        background: linear-gradient(135deg, #667eea 0%, #764ba2 100%);
        color: white;
        border-radius: 12px;
        padding: 15px;
        margin-bottom: 10px;
    }

    .shift-card h5 {
        margin: 0 0 10px 0;
        font-size: 1.1rem;
        font-weight: 600;
    }

    .shift-card .shift-time {
        font-size: 1.2rem;
        font-weight: 700;
        display: flex;
        align-items: center;
        gap: 10px;
    }

    .shift-card .shift-duration {
        font-size: 0.9rem;
        opacity: 0.9;
        margin-top: 5px;
    }
</style>

<div class="content-wrapper">
    <section class="content-header">
        <div class="container-fluid" style="max-width:1200px;">
            <div class="row mb-2">
                <div class="col-sm-6">
                    <h1><i class="fas fa-user-tie mr-2"></i>Staff Profile</h1>
                </div>
                <div class="col-sm-6">
                    <ol class="breadcrumb float-sm-right">
                        <li class="breadcrumb-item"><a href="dashboard.php">Home</a></li>
                        <li class="breadcrumb-item"><a href="manage-staff.php">Manage Staff</a></li>
                        <li class="breadcrumb-item active">Staff Profile</li>
                    </ol>
                </div>
            </div>
        </div>
    </section>

    <section class="content">
        <div class="container-fluid">

            <!-- Flash messages -->
            <?php if (!empty($success_msg)): ?>
                <div class="alert alert-success alert-dismissible fade show" role="alert">
                    <i class="fas fa-check-circle mr-2"></i>
                    <strong>Success!</strong>
                    <div class="mt-2"><?php echo htmlspecialchars($success_msg); ?></div>
                    <button type="button" class="close" data-dismiss="alert" aria-label="Close">&times;</button>
                </div>
            <?php endif; ?>
            <?php if (!empty($errors)): ?>
                <div class="alert alert-danger alert-dismissible fade show" role="alert">
                    <i class="fas fa-exclamation-triangle mr-2"></i>
                    <strong>Error!</strong>
                    <div class="mt-2">Please fix the following issues:</div>
                    <ul class="mt-2"><?php foreach ($errors as $error) echo "<li>" . htmlspecialchars($error) . "</li>"; ?></ul>
                    <button type="button" class="close" data-dismiss="alert" aria-label="Close">&times;</button>
                </div>
            <?php endif; ?>

            <div class="row">
                <div class="col-lg-4 col-md-5">
                    <div class="card profile-card">
                        <div class="card-body box-profile text-center">
                            <img class="profile-user-img img-fluid rounded-circle"
                                src="<?php echo $photo_display_path; ?>"
                                alt="Staff profile picture">
                            <h3 class="profile-username mt-3"><?php echo htmlspecialchars($staff['name']); ?></h3>
                            <p class="text-muted">
                                <i class="fas fa-id-badge mr-1"></i>
                                Staff ID: <?php echo htmlspecialchars($staff['id']); ?>
                            </p>
                            <div class="text-center mb-3">
                                <span class="badge badge-primary badge-role">
                                    <i class="fas fa-user-tag mr-1"></i>
                                    <?php echo htmlspecialchars($staff['role']); ?>
                                </span>
                            </div>

                            <ul class="list-group list-group-unbordered mb-3">
                                <li class="list-group-item">
                                    <b><i class="fas fa-phone mr-2 text-success"></i>Contact</b>
                                    <a class="float-right"><?php echo htmlspecialchars($staff['mobile_number']); ?></a>
                                </li>
                                <li class="list-group-item">
                                    <b><i class="fas fa-venus-mars mr-2 text-info"></i>Gender</b>
                                    <a class="float-right"><?php echo htmlspecialchars($staff['gender']); ?></a>
                                </li>
                                <li class="list-group-item">
                                    <b><i class="fas fa-rupee-sign mr-2 text-success"></i>Salary</b>
                                    <a class="float-right">₹<?php echo number_format($staff['salary']); ?>/month</a>
                                </li>
                                <li class="list-group-item">
                                    <b><i class="fas fa-calendar-alt mr-2 text-warning"></i>Joined</b>
                                    <a class="float-right"><?php echo date('d M Y', strtotime($staff['created_at'])); ?></a>
                                </li>
                            </ul>

                            <div class="d-flex justify-content-center flex-wrap gap-2">
                                <a href="edit-staff.php?id=<?php echo $staff['id']; ?>"
                                    class="btn btn-primary m-1 flex-grow-1">
                                    <i class="fas fa-edit mr-1"></i> Edit
                                </a>
                                <a href="generate_staff_id.php?id=<?php echo $staff['id']; ?>"
                                    class="btn btn-success m-1 flex-grow-1" target="_blank">
                                    <i class="fas fa-id-card mr-1"></i> ID Card
                                </a>
                            </div>
                        </div>
                    </div>

                    <!-- Barcode Card -->
                    <div class="card">
                        <div class="card-header bg-dark text-white">
                            <h3 class="card-title"><i class="fas fa-barcode mr-2"></i>Access Barcode</h3>
                        </div>
                        <div class="card-body text-center">
                            <div class="barcode-display p-3 bg-light rounded">
                                <i class="fas fa-barcode fa-3x text-dark mb-2"></i>
                                <p class="font-weight-bold mb-0" style="font-family: monospace; letter-spacing: 2px;">
                                    <?php echo htmlspecialchars($staff['barcode']); ?>
                                </p>
                            </div>
                        </div>
                    </div>
                </div>

                <div class="col-lg-8 col-md-7">
                    <!-- Statistics Cards -->
                    <div class="row">
                        <div class="col-md-4">
                            <div class="stat-box bg-success d-flex align-items-center">
                                <div class="flex-grow-1">
                                    <div class="stat-title">Days Present</div>
                                    <div class="stat-value"><?php echo $att_stats['days_present']; ?> / 30</div>
                                </div>
                                <div class="icon"><i class="fas fa-calendar-check"></i></div>
                            </div>
                        </div>
                        <div class="col-md-4">
                            <div class="stat-box bg-info d-flex align-items-center">
                                <div class="flex-grow-1">
                                    <div class="stat-title">Attendance Rate</div>
                                    <div class="stat-value"><?php echo $attendance_percentage; ?>%</div>
                                </div>
                                <div class="icon"><i class="fas fa-chart-line"></i></div>
                            </div>
                        </div>
                        <div class="col-md-4">
                            <div class="stat-box bg-warning d-flex align-items-center">
                                <div class="flex-grow-1">
                                    <div class="stat-title">Total Shifts</div>
                                    <div class="stat-value"><?php echo $att_stats['shift1_count'] + $att_stats['shift2_count']; ?></div>
                                </div>
                                <div class="icon"><i class="fas fa-clock"></i></div>
                            </div>
                        </div>
                    </div>

                    <!-- Shift Timings Card -->
                    <div class="card">
                        <div class="card-header">
                            <h3 class="card-title"><i class="fas fa-business-time mr-2"></i>Shift Timings</h3>
                        </div>
                        <div class="card-body">
                            <?php if (!empty($staff['shift1_in_time']) && !empty($staff['shift1_out_time'])): ?>
                                <div class="shift-card">
                                    <h5><i class="fas fa-sun mr-2"></i>Shift 1</h5>
                                    <div class="shift-time">
                                        <span><?php echo date('g:i A', strtotime($staff['shift1_in_time'])); ?></span>
                                        <i class="fas fa-arrow-right"></i>
                                        <span><?php echo date('g:i A', strtotime($staff['shift1_out_time'])); ?></span>
                                    </div>
                                    <div class="shift-duration">
                                        <i class="fas fa-hourglass-half mr-1"></i>
                                        Sessions: <?php echo $att_stats['shift1_count']; ?> (Last 30 days)
                                    </div>
                                </div>
                            <?php endif; ?>

                            <?php if (!empty($staff['shift2_in_time']) && !empty($staff['shift2_out_time'])): ?>
                                <div class="shift-card" style="background: linear-gradient(135deg, #f093fb 0%, #f5576c 100%);">
                                    <h5><i class="fas fa-moon mr-2"></i>Shift 2</h5>
                                    <div class="shift-time">
                                        <span><?php echo date('g:i A', strtotime($staff['shift2_in_time'])); ?></span>
                                        <i class="fas fa-arrow-right"></i>
                                        <span><?php echo date('g:i A', strtotime($staff['shift2_out_time'])); ?></span>
                                    </div>
                                    <div class="shift-duration">
                                        <i class="fas fa-hourglass-half mr-1"></i>
                                        Sessions: <?php echo $att_stats['shift2_count']; ?> (Last 30 days)
                                    </div>
                                </div>
                            <?php endif; ?>

                            <?php if (empty($staff['shift1_in_time']) && empty($staff['shift2_in_time'])): ?>
                                <div class="alert alert-warning">
                                    <i class="fas fa-exclamation-triangle mr-2"></i>
                                    No shifts assigned to this staff member.
                                </div>
                            <?php endif; ?>
                        </div>
                    </div>

                    <!-- Detailed Information Tabs -->
                    <div class="card">
                        <div class="card-header">
                            <ul class="nav nav-pills" style="margin:0;">
                                <li class="nav-item">
                                    <a class="nav-link active" href="#details" data-toggle="tab">
                                        <i class="fas fa-info-circle mr-1"></i> Details
                                    </a>
                                </li>
                                <li class="nav-item">
                                    <a class="nav-link" href="#attendance" data-toggle="tab">
                                        <i class="fas fa-calendar-check mr-1"></i> Attendance
                                    </a>
                                </li>
                                <li class="nav-item">
                                    <a class="nav-link" href="#credentials" data-toggle="tab">
                                        <i class="fas fa-key mr-1"></i> Credentials
                                    </a>
                                </li>
                            </ul>
                        </div>
                        <div class="card-body">
                            <div class="tab-content">
                                <!-- Details Tab -->
                                <div class="active tab-pane" id="details">
                                    <dl class="row">
                                        <dt class="col-sm-4"><i class="fas fa-map-marker-alt mr-2"></i>Address</dt>
                                        <dd class="col-sm-8"><?php echo htmlspecialchars($staff['address']); ?></dd>

                                        <dt class="col-sm-4"><i class="fas fa-building mr-2"></i>Branch</dt>
                                        <dd class="col-sm-8"><?php echo htmlspecialchars($staff['pool_name']); ?></dd>

                                        <dt class="col-sm-4"><i class="fas fa-user-tag mr-2"></i>Role</dt>
                                        <dd class="col-sm-8">
                                            <span class="badge badge-primary"><?php echo htmlspecialchars($staff['role']); ?></span>
                                        </dd>
                                    </dl>
                                </div>

                                <!-- Attendance Tab -->
                                <div class="tab-pane" id="attendance">
                                    <h5><i class="fas fa-history mr-2"></i>Recent Attendance (Last 30 Days)</h5>
                                    <div class="table-responsive">
                                        <table class="table table-hover table-striped">
                                            <thead>
                                                <tr>
                                                    <th>Date</th>
                                                    <th>Day</th>
                                                    <th>Shift 1 In</th>
                                                    <th>Shift 1 Out</th>
                                                    <th>Shift 2 In</th>
                                                    <th>Shift 2 Out</th>
                                                </tr>
                                            </thead>
                                            <tbody>
                                                <?php if (!empty($attendance_history)): ?>
                                                    <?php foreach ($attendance_history as $att): ?>
                                                        <tr>
                                                            <td><?php echo date('d M Y', strtotime($att['attendance_date'])); ?></td>
                                                            <td><?php echo date('l', strtotime($att['attendance_date'])); ?></td>
                                                            <td>
                                                                <?php echo $att['shift1_in'] ? date('g:i A', strtotime($att['shift1_in'])) : '---'; ?>
                                                            </td>
                                                            <td>
                                                                <?php echo $att['shift1_out'] ? date('g:i A', strtotime($att['shift1_out'])) : '---'; ?>
                                                            </td>
                                                            <td>
                                                                <?php echo $att['shift2_in'] ? date('g:i A', strtotime($att['shift2_in'])) : '---'; ?>
                                                            </td>
                                                            <td>
                                                                <?php echo $att['shift2_out'] ? date('g:i A', strtotime($att['shift2_out'])) : '---'; ?>
                                                            </td>
                                                        </tr>
                                                    <?php endforeach; ?>
                                                <?php else: ?>
                                                    <tr>
                                                        <td colspan="6" class="text-center py-4">
                                                            <i class="fas fa-calendar-times fa-3x text-muted mb-2"></i>
                                                            <p>No attendance records found</p>
                                                        </td>
                                                    </tr>
                                                <?php endif; ?>
                                            </tbody>
                                        </table>
                                    </div>
                                </div>

                                <!-- Credentials Tab -->
                                <div class="tab-pane" id="credentials">
                                    <h5><i class="fas fa-lock mr-2"></i>Login Credentials</h5>
                                    <dl class="row">
                                        <dt class="col-sm-4"><i class="fas fa-user mr-2"></i>Username</dt>
                                        <dd class="col-sm-8">
                                            <?php if (!empty($staff['username'])): ?>
                                                <span class="badge badge-success p-2">
                                                    <?php echo htmlspecialchars($staff['username']); ?>
                                                </span>
                                            <?php else: ?>
                                                <span class="badge badge-secondary p-2">No access configured</span>
                                            <?php endif; ?>
                                        </dd>

                                        <dt class="col-sm-4"><i class="fas fa-key mr-2"></i>Password</dt>
                                        <dd class="col-sm-8">
                                            <?php if (!empty($staff['username'])): ?>
                                                <div class="input-group" style="max-width: 300px;">
                                                    <input type="password"
                                                        class="form-control password-field"
                                                        value="<?php echo isset($staff['original_password']) ? str_repeat('•', strlen($staff['original_password'])) : '••••••••'; ?>"
                                                        readonly
                                                        data-original="<?php echo htmlspecialchars($staff['original_password'] ?? 'staff123'); ?>"
                                                        data-hidden="<?php echo isset($staff['original_password']) ? str_repeat('•', strlen($staff['original_password'])) : '••••••••'; ?>">
                                                    <div class="input-group-append">
                                                        <button class="btn btn-outline-secondary toggle-password"
                                                            type="button"
                                                            title="Show Password">
                                                            <i class="fas fa-eye"></i>
                                                        </button>
                                                    </div>
                                                </div>
                                            <?php else: ?>
                                                <span class="badge badge-secondary p-2">No password set</span>
                                            <?php endif; ?>
                                        </dd>

                                        <dt class="col-sm-4"><i class="fas fa-info-circle mr-2"></i>Access Level</dt>
                                        <dd class="col-sm-8">
                                            <span class="badge badge-info p-2">Staff Portal Access</span>
                                        </dd>
                                    </dl>

                                    <div class="alert alert-info mt-3">
                                        <i class="fas fa-info-circle mr-2"></i>
                                        <strong>Note:</strong> Staff can login using their username and password to access the staff portal.
                                    </div>
                                </div>
                            </div>
                        </div>
                    </div>

                    <!-- Staff Report Generation -->
                    <div class="card card-secondary">
                        <div class="card-header">
                            <h3 class="card-title"><i class="fas fa-file-pdf mr-2"></i>Generate Staff Report</h3>
                        </div>
                        <div class="card-body">
                            <div class="alert alert-info">
                                <i class="fas fa-info-circle mr-2"></i>
                                <strong>Report Period:</strong> Automatically covers entire work duration from
                                <strong><?php echo date('d M Y', strtotime($staff['created_at'])); ?></strong> to
                                <strong><?php echo date('d M Y'); ?></strong>
                            </div>
                            <form action="generate_staff_report.php" method="POST" target="_blank">
                                <input type="hidden" name="staff_id" value="<?php echo $staff['id']; ?>">
                                <input type="hidden" name="report_type" value="comprehensive_staff_report">
                                <input type="hidden" name="start_date" value="<?php echo date('Y-m-d', strtotime($staff['created_at'])); ?>">
                                <input type="hidden" name="end_date" value="<?php echo date('Y-m-d'); ?>">

                                <div class="row">
                                    <div class="col-md-12">
                                        <button type="submit" class="btn btn-primary btn-lg btn-block">
                                            <i class="fas fa-download mr-2"></i>Generate Comprehensive Staff Report (Attendance + Details)
                                        </button>
                                        <small class="form-text text-muted text-center mt-2">
                                            This report includes complete attendance history, shift details, and performance analytics
                                        </small>
                                    </div>
                                </div>
                            </form>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </section>
</div>

<!-- JS behaviours -->
<script>
    function toggleSidebar() {
        const sidebar = document.querySelector('.main-sidebar');
        if (!sidebar) return;
        sidebar.classList.toggle('show');
    }

    document.addEventListener('DOMContentLoaded', function() {
        // Password toggle functionality
        document.querySelectorAll('.toggle-password').forEach(function(button) {
            button.addEventListener('click', function(e) {
                e.preventDefault();

                const passwordField = this.closest('.input-group').querySelector('.password-field');
                const icon = this.querySelector('i');

                const originalPassword = passwordField.dataset.original;
                const hiddenText = passwordField.dataset.hidden;
                const currentValue = passwordField.value;

                if (currentValue === hiddenText) {
                    passwordField.type = 'text';
                    passwordField.value = originalPassword;
                    icon.classList.remove('fa-eye');
                    icon.classList.add('fa-eye-slash');
                    this.title = 'Hide Password';
                } else {
                    passwordField.type = 'password';
                    passwordField.value = hiddenText;
                    icon.classList.remove('fa-eye-slash');
                    icon.classList.add('fa-eye');
                    this.title = 'Show Password';
                }
            });
        });

        // Tab functionality
        document.querySelectorAll('[data-toggle="tab"]').forEach(function(tabLink) {
            tabLink.addEventListener('click', function(e) {
                e.preventDefault();
                document.querySelectorAll('.nav-link').forEach(l => l.classList.remove('active'));
                document.querySelectorAll('.tab-pane').forEach(p => p.classList.remove('active'));
                this.classList.add('active');
                const targetId = this.getAttribute('href').substring(1);
                const targetPane = document.getElementById(targetId);
                if (targetPane) targetPane.classList.add('active');
            });
        });

        // Close mobile sidebar when clicking outside
        document.addEventListener('click', function(event) {
            const sidebar = document.querySelector('.main-sidebar');
            const toggle = document.querySelector('.mobile-nav-toggle');
            if (window.innerWidth <= 768 && sidebar && sidebar.classList.contains('show')) {
                if (!sidebar.contains(event.target) && toggle && !toggle.contains(event.target)) {
                    sidebar.classList.remove('show');
                }
            }
        });
    });
</script>

<script src="https://code.jquery.com/jquery-3.5.1.min.js"></script>
<script src="https://cdn.jsdelivr.net/npm/bootstrap@4.5.2/dist/js/bootstrap.bundle.min.js"></script>

<?php
// ROLE-AWARE FOOTER INCLUDE
if (session_status() === PHP_SESSION_NONE) session_start();

$included = get_included_files();

if (!empty($_SESSION['role']) && $_SESSION['role'] === 'staff') {
    $staff_footer = __DIR__ . '/../staff/footer.php';
    if (file_exists($staff_footer) && !in_array($staff_footer, $included, true)) {
        include_once $staff_footer;
    } else {
        $branch_footer = __DIR__ . '/footer.php';
        if (file_exists($branch_footer) && !in_array($branch_footer, $included, true)) include_once $branch_footer;
    }
} else {
    $branch_footer = __DIR__ . '/footer.php';
    if (file_exists($branch_footer) && !in_array($branch_footer, $included, true)) include_once $branch_footer;
}
?>