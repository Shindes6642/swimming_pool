<?php
if (ob_get_level() == 0) ob_start();
// sidebar.php — nested, collapsible tree structure
// Must be included after session_start()

// Fetch current branch's logo if available
$logo_path = null;

if (isset($_SESSION['pool_id'])) {
    // Use existing $conn if already defined, otherwise create one
    if (!isset($conn) || !($conn instanceof mysqli)) {
        $conn = new mysqli(DB_SERVER, DB_USERNAME, DB_PASSWORD, DB_NAME);
        if ($conn->connect_error) {
            die("Connection failed: " . $conn->connect_error);
        }
        $temp_conn_used = true;
    } else {
        $temp_conn_used = false;
    }

    $sql_logo = "SELECT logo_path FROM swimming_pools WHERE id = ?";
    if ($stmt_logo = $conn->prepare($sql_logo)) {
        $stmt_logo->bind_param("i", $_SESSION['pool_id']);
        $stmt_logo->execute();
        $stmt_logo->bind_result($db_logo_path);
        if ($stmt_logo->fetch()) {
            if (!empty($db_logo_path) && file_exists(__DIR__ . '/../' . $db_logo_path)) {
                $logo_path = '../' . $db_logo_path;
            }
        }
        $stmt_logo->close();
    }

    // Only close if we created a temporary connection
    if (!empty($temp_conn_used)) {
        $conn->close();
    }
}
?>
<!-- Bootstrap CSS (ensure you have Bootstrap 5 loaded globally; if not, include this) -->
<link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.2/dist/css/bootstrap.min.css" rel="stylesheet">

<style>
    .main-sidebar {
        width: 250px;
        background: #004466;
        min-height: 100vh;
        position: fixed;
    }

    .brand-link {
        display: block;
        background: linear-gradient(90deg, #00334d, #004466);
        padding: 1rem;
        text-align: center;
        font-size: 1.3rem;
        font-weight: bold;
        color: #fff !important;
    }

    .brand-logo-img {
        max-height: 60px;
        max-width: 100%;
        display: block;
        margin: 0 auto 0.5rem;
    }

    .sidebar {
        padding: .5rem 0;
        overflow-y: auto;
        height: calc(100vh - 64px);
    }

    .user-panel {
        padding: .5rem 1rem;
        color: #e0f7ff;
        border-bottom: 1px solid rgba(255, 255, 255, 0.1);
    }

    .user-panel .info a {
        color: #fff;
        font-weight: 600;
        text-decoration: none;
    }

    .user-panel .info .role {
        font-size: .85rem;
        color: #b0e0ff;
    }

    .nav-header {
        padding: .75rem 1rem .25rem;
        font-size: .8rem;
        color: #c0c0c0;
        text-transform: uppercase;
        letter-spacing: .05em;
    }

    .nav-link {
        display: flex;
        align-items: center;
        color: #d0e4f0;
        padding: .5rem 1rem;
        transition: background .2s;
        text-decoration: none;
    }

    .nav-link:hover,
    .nav-link.active {
        background: rgba(255, 255, 255, 0.1);
        color: #fff;
    }

    .nav-icon {
        width: 1.25rem;
        text-align: center;
        margin-right: .5rem;
    }

    .collapse-inner .nav-link {
        padding-left: 2.5rem;
        font-size: .95rem;
    }
</style>

<aside class="main-sidebar sidebar-dark">
    <!-- Brand -->
    <a href="dashboard.php" class="brand-link">
        <?php if (!empty($logo_path)): ?>
            <img src="<?php echo htmlspecialchars($logo_path); ?>" alt="Pool Logo" class="brand-logo-img">
        <?php endif; ?>
        Pool Management
    </a>

    <!-- User Info -->
    <div class="user-panel d-flex flex-column">
        <div class="info">
            <a href="#"><?= htmlspecialchars($_SESSION['username']) ?></a>
            <div class="role">Branch Admin</div>
        </div>
    </div>

    <!-- Menu -->
    <nav class="sidebar">
        <ul class="nav nav-pills flex-column">

            <!-- Dashboard (single link) -->
            <li class="nav-item">
                <a href="dashboard.php" class="nav-link <?= basename($_SERVER['PHP_SELF']) === 'dashboard.php' ? 'active' : '' ?>">
                    <i class="nav-icon fas fa-tachometer-alt"></i>
                    <p>Dashboard</p>
                </a>
            </li>

            <!-- Members Section -->
            <li class="nav-header">Members</li>
            <li class="nav-item">
                <a class="nav-link" data-bs-toggle="collapse" href="#collapseMembers" role="button" aria-expanded="false" aria-controls="collapseMembers">
                    <i class="nav-icon fas fa-users"></i>
                    <p>Members <i class="fas fa-angle-down ms-auto"></i></p>
                </a>
                <div class="collapse collapse-inner" id="collapseMembers">
                    <ul class="nav flex-column">
                        <li class="nav-item">
                            <a href="add-member.php" class="nav-link <?= basename($_SERVER['PHP_SELF']) === 'add-member.php' ? 'active' : '' ?>">
                                <i class="nav-icon fas fa-user-plus"></i>
                                <p>Add Member</p>
                            </a>
                        </li>
                        <li class="nav-item">
                            <a href="renew-member.php" class="nav-link <?= basename($_SERVER['PHP_SELF']) === 'renew-member.php' ? 'active' : '' ?>">
                                <i class="nav-icon fas fa-history"></i>
                                <p>Renew Membership</p>
                            </a>
                        </li>
                        <li class="nav-item">
                            <a href="manage-members.php" class="nav-link <?= basename($_SERVER['PHP_SELF']) === 'manage-members.php' ? 'active' : '' ?>">
                                <i class="nav-icon fas fa-user-friends"></i>
                                <p>Manage Members</p>
                            </a>
                        </li>
                        <li class="nav-item">
                            <a href="manage_access.php" class="nav-link <?= basename($_SERVER['PHP_SELF']) === 'manage_access.php' ? 'active' : '' ?>">
                                <i class="nav-icon fas fa-user-shield"></i>
                                <p>Access Control</p>
                            </a>
                        </li>
                        <li class="nav-item">
                            <a href="manage_member_bach_time.php" class="nav-link <?= basename($_SERVER['PHP_SELF']) === 'manage_member_bach_time.php' ? 'active' : '' ?>">
                                <i class="nav-icon fas fa-clock"></i>
                                <p>Batch Timings</p>
                            </a>
                        </li>
                    </ul>
                </div>
            </li>

            <!-- Attendance Section -->
            <li class="nav-header">Attendance</li>
            <li class="nav-item">
                <a class="nav-link" data-bs-toggle="collapse" href="#collapseAttendance" role="button" aria-expanded="false" aria-controls="collapseAttendance">
                    <i class="nav-icon fas fa-calendar-check"></i>
                    <p>Attendance <i class="fas fa-angle-down ms-auto"></i></p>
                </a>
                <div class="collapse collapse-inner" id="collapseAttendance">
                    <ul class="nav flex-column">
                        <li class="nav-item">
                            <a href="member_attendance.php" class="nav-link <?= basename($_SERVER['PHP_SELF']) === 'member_attendance.php' ? 'active' : '' ?>">
                                <i class="nav-icon fas fa-id-card"></i>
                                <p>Member Attendance</p>
                            </a>
                        </li>
                        <li class="nav-item">
                            <a href="staff_attendance.php" class="nav-link <?= basename($_SERVER['PHP_SELF']) === 'staff_attendance.php' ? 'active' : '' ?>">
                                <i class="nav-icon fas fa-user-clock"></i>
                                <p>Staff Attendance</p>
                            </a>
                        </li>
                    </ul>
                </div>
            </li>

            <!-- Staff & Fees -->
            <li class="nav-header">Staff &amp; Fees</li>
            <li class="nav-item">
                <a class="nav-link" data-bs-toggle="collapse" href="#collapseStaff" role="button" aria-expanded="false" aria-controls="collapseStaff">
                    <i class="nav-icon fas fa-users-cog"></i>
                    <p>Staff &amp; Fees <i class="fas fa-angle-down ms-auto"></i></p>
                </a>
                <div class="collapse collapse-inner" id="collapseStaff">
                    <ul class="nav flex-column">
                        <li class="nav-item">
                            <a href="add-staff.php" class="nav-link <?= basename($_SERVER['PHP_SELF']) === 'add-staff.php' ? 'active' : '' ?>">
                                <i class="nav-icon fas fa-user-tie"></i>
                                <p>Add Staff</p>
                            </a>
                        </li>
                        <li class="nav-item">
                            <a href="manage-staff.php" class="nav-link <?= basename($_SERVER['PHP_SELF']) === 'manage-staff.php' ? 'active' : '' ?>">
                                <i class="nav-icon fas fa-user-cog"></i>
                                <p>Manage Staff</p>
                            </a>
                        </li>
                        <li class="nav-item">
                            <a href="manage_staff_bach_timings.php" class="nav-link <?= basename($_SERVER['PHP_SELF']) === 'manage_staff_bach_timings.php' ? 'active' : '' ?>">
                                <i class="nav-icon fas fa-clock"></i>
                                <p>Batch Timings</p>
                            </a>
                        </li>
                        <li class="nav-item">
                            <a href="course_fees.php" class="nav-link <?= basename($_SERVER['PHP_SELF']) === 'course_fees.php' ? 'active' : '' ?>">
                                <i class="nav-icon fas fa-money-bill-wave"></i>
                                <p>Manage Fees</p>
                            </a>
                        </li>
                    </ul>
                </div>
            </li>

            <!-- Expenses & Payments -->
            <li class="nav-header">Expenses &amp; Payments</li>
            <li class="nav-item">
                <a class="nav-link" data-bs-toggle="collapse" href="#collapseExpenses" role="button" aria-expanded="false" aria-controls="collapseExpenses">
                    <i class="nav-icon fas fa-wallet"></i>
                    <p>Expenses <i class="fas fa-angle-down ms-auto"></i></p>
                </a>
                <div class="collapse collapse-inner" id="collapseExpenses">
                    <ul class="nav flex-column">
                        <li class="nav-item">
                            <a href="manage-expenses.php" class="nav-link <?= basename($_SERVER['PHP_SELF']) === 'manage-expenses.php' ? 'active' : '' ?>">
                                <i class="nav-icon fas fa-receipt"></i>
                                <p>Manage Expenses</p>
                            </a>
                        </li>
                    </ul>
                </div>
            </li>

            <!-- Reports -->
            <li class="nav-header">Reports</li>
            <li class="nav-item">
                <a href="reports.php" class="nav-link <?= basename($_SERVER['PHP_SELF']) === 'reports.php' ? 'active' : '' ?>">
                    <i class="nav-icon fas fa-file-alt"></i>
                    <p>Reports Center</p>
                </a>
            </li>

        </ul>
    </nav>
</aside>

<!-- Bootstrap JS (ensure these are loaded once in your layout) -->
<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.2/dist/js/bootstrap.bundle.min.js"></script>