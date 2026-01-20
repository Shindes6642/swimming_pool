<?php
// branch_admin/manage-staff.php
include 'header.php';

$pool_id = $_SESSION['pool_id'];
$success_message = "";
$error_message = "";

// Handle staff deletion
if (isset($_GET['delete_id']) && is_numeric($_GET['delete_id'])) {
    $delete_id = (int)$_GET['delete_id'];

    // Start transaction
    $conn->begin_transaction();

    try {
        // First, check if staff exists and belongs to this pool
        $check_sql = "SELECT id, name, photo FROM staff WHERE id = ? AND pool_id = ?";
        $check_stmt = $conn->prepare($check_sql);
        $check_stmt->bind_param("ii", $delete_id, $pool_id);
        $check_stmt->execute();
        $check_result = $check_stmt->get_result();

        if ($check_result->num_rows === 0) {
            throw new Exception("Staff member not found or access denied.");
        }

        $staff_data = $check_result->fetch_assoc();
        $check_stmt->close();

        // Delete related records in proper order

        // 1. Delete staff attendance records
        $att_sql = "DELETE FROM staff_attendance WHERE staff_id = ? AND pool_id = ?";
        $att_stmt = $conn->prepare($att_sql);
        $att_stmt->bind_param("ii", $delete_id, $pool_id);
        $att_stmt->execute();
        $att_stmt->close();

        // 2. Delete expense records
        $exp_sql = "DELETE FROM expenses WHERE staff_id = ? AND pool_id = ?";
        $exp_stmt = $conn->prepare($exp_sql);
        $exp_stmt->bind_param("ii", $delete_id, $pool_id);
        $exp_stmt->execute();
        $exp_stmt->close();

        // 3. Delete from users table if staff has login access
        $user_sql = "DELETE FROM users WHERE username = (SELECT username FROM staff WHERE id = ? AND pool_id = ?) AND role = 'staff'";
        $user_stmt = $conn->prepare($user_sql);
        $user_stmt->bind_param("ii", $delete_id, $pool_id);
        $user_stmt->execute();
        $user_stmt->close();

        // 4. Delete staff photo if exists
        if (!empty($staff_data['photo'])) {
            $photo_path = __DIR__ . '/../uploads/staff/' . $staff_data['photo'];
            if (file_exists($photo_path)) {
                unlink($photo_path);
            }
        }

        // 5. Finally delete the staff record
        $delete_sql = "DELETE FROM staff WHERE id = ? AND pool_id = ?";
        $delete_stmt = $conn->prepare($delete_sql);
        $delete_stmt->bind_param("ii", $delete_id, $pool_id);

        if ($delete_stmt->execute()) {
            $conn->commit();
            $success_message = "Staff member '" . htmlspecialchars($staff_data['name']) . "' has been successfully deleted along with all related records.";
        } else {
            throw new Exception("Failed to delete staff member.");
        }
        $delete_stmt->close();
    } catch (Exception $e) {
        $conn->rollback();
        $error_message = "Error deleting staff member: " . $e->getMessage();
    }
}

// Fetch all staff members with their details
$staff_sql = "SELECT 
                s.id, s.name, s.role, s.salary, s.mobile_number, s.gender, 
                s.username, s.created_at, s.barcode,
                bt1_in.batch_name as shift1_in_name, bt1_in.time as shift1_in_time,
                bt1_out.batch_name as shift1_out_name, bt1_out.time as shift1_out_time,
                bt2_in.batch_name as shift2_in_name, bt2_in.time as shift2_in_time,
                bt2_out.batch_name as shift2_out_name, bt2_out.time as shift2_out_time
              FROM staff s
              LEFT JOIN batch_timings bt1_in ON s.shift1_in_id = bt1_in.id
              LEFT JOIN batch_timings bt1_out ON s.shift1_out_id = bt1_out.id
              LEFT JOIN batch_timings bt2_in ON s.shift2_in_id = bt2_in.id
              LEFT JOIN batch_timings bt2_out ON s.shift2_out_id = bt2_out.id
              WHERE s.pool_id = ?
              ORDER BY s.created_at DESC";

$staff_stmt = $conn->prepare($staff_sql);
$staff_stmt->bind_param("i", $pool_id);
$staff_stmt->execute();
$staff_result = $staff_stmt->get_result();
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

        .table-responsive {
            font-size: 0.85rem;
        }

        .btn-group .btn {
            padding: 0.25rem 0.5rem;
            font-size: 0.75rem;
        }
    }

    .card {
        border-radius: 15px;
        box-shadow: 0 8px 25px rgba(0, 0, 0, 0.1);
        border: none;
        margin-bottom: 20px;
    }

    .card-header {
        border-radius: 15px 15px 0 0 !important;
        border-bottom: none;
        padding: 1.5rem;
    }

    .table {
        margin-bottom: 0;
    }

    .table thead th {
        border-top: none;
        border-bottom: 2px solid #e9ecef;
        font-weight: 600;
        color: #495057;
        font-size: 0.85rem;
        text-transform: uppercase;
        letter-spacing: 0.5px;
        padding: 1rem 0.75rem;
    }

    .table tbody td {
        padding: 1rem 0.75rem;
        vertical-align: middle;
        border-top: 1px solid #f1f3f4;
    }

    .table tbody tr:hover {
        background-color: #f8f9fa;
    }

    .badge {
        font-size: 0.75rem;
        padding: 0.5em 0.75em;
        font-weight: 500;
    }

    .btn-sm {
        padding: 0.25rem 0.5rem;
        font-size: 0.75rem;
        border-radius: 0.375rem;
    }

    .staff-photo {
        width: 40px;
        height: 40px;
        border-radius: 50%;
        object-fit: cover;
        border: 2px solid #e9ecef;
    }

    .shift-info {
        font-size: 0.75rem;
        color: #6c757d;
    }

    .stats-card {
        background: linear-gradient(135deg, #667eea 0%, #764ba2 100%);
        color: white;
        border-radius: 15px;
        padding: 1.5rem;
        margin-bottom: 1.5rem;
    }

    .stats-grid {
        display: grid;
        grid-template-columns: repeat(auto-fit, minmax(200px, 1fr));
        gap: 1rem;
        margin-bottom: 2rem;
    }

    .stat-item {
        background: white;
        border-radius: 10px;
        padding: 1rem;
        text-align: center;
        box-shadow: 0 4px 15px rgba(0, 0, 0, 0.1);
    }

    .stat-number {
        font-size: 2rem;
        font-weight: bold;
        color: #667eea;
        display: block;
    }

    .stat-label {
        color: #6c757d;
        font-size: 0.85rem;
        margin-top: 0.5rem;
    }

    .search-box {
        max-width: 300px;
        margin-left: auto;
    }

    .no-data {
        text-align: center;
        padding: 3rem;
        color: #6c757d;
    }

    .no-data i {
        font-size: 3rem;
        margin-bottom: 1rem;
        opacity: 0.5;
    }

    .actions-cell {
        width: 120px;
        text-align: center;
    }
</style>

<div class="content-wrapper">
    <section class="content-header">
        <div class="container-fluid" style="max-width:1200px;">
            <div class="row mb-2">
                <div class="col-sm-6">
                    <h1><i class="fas fa-users-cog mr-2"></i>Manage Staff</h1>
                </div>
                <div class="col-sm-6">
                    <ol class="breadcrumb float-sm-right">
                        <li class="breadcrumb-item"><a href="dashboard.php">Home</a></li>
                        <li class="breadcrumb-item active">Manage Staff</li>
                    </ol>
                </div>
            </div>
        </div>
    </section>

    <section class="content">
        <div class="container-fluid">

            <!-- Flash Messages -->
            <?php if ($success_message): ?>
                <div class="alert alert-success alert-dismissible fade show" role="alert">
                    <i class="fas fa-check-circle mr-2"></i>
                    <strong>Success!</strong> <?php echo $success_message; ?>
                    <button type="button" class="close" data-dismiss="alert" aria-label="Close">
                        <span aria-hidden="true">&times;</span>
                    </button>
                </div>
            <?php endif; ?>

            <?php if ($error_message): ?>
                <div class="alert alert-danger alert-dismissible fade show" role="alert">
                    <i class="fas fa-exclamation-triangle mr-2"></i>
                    <strong>Error!</strong> <?php echo $error_message; ?>
                    <button type="button" class="close" data-dismiss="alert" aria-label="Close">
                        <span aria-hidden="true">&times;</span>
                    </button>
                </div>
            <?php endif; ?>

            <!-- Statistics Cards -->
            <div class="stats-grid">
                <div class="stat-item">
                    <span class="stat-number"><?php echo $staff_result->num_rows; ?></span>
                    <div class="stat-label">Total Staff</div>
                </div>
                <div class="stat-item">
                    <span class="stat-number">
                        <?php
                        $active_count = 0;
                        $staff_result->data_seek(0);
                        while ($row = $staff_result->fetch_assoc()) {
                            if (!empty($row['username'])) $active_count++;
                        }
                        echo $active_count;
                        $staff_result->data_seek(0);
                        ?>
                    </span>
                    <div class="stat-label">Active Accounts</div>
                </div>
                <div class="stat-item">
                    <span class="stat-number">
                        <?php
                        $manager_count = 0;
                        $staff_result->data_seek(0);
                        while ($row = $staff_result->fetch_assoc()) {
                            if ($row['role'] === 'Manager') $manager_count++;
                        }
                        echo $manager_count;
                        $staff_result->data_seek(0);
                        ?>
                    </span>
                    <div class="stat-label">Managers</div>
                </div>
                <div class="stat-item">
                    <span class="stat-number">
                        <?php
                        $coach_count = 0;
                        $staff_result->data_seek(0);
                        while ($row = $staff_result->fetch_assoc()) {
                            if ($row['role'] === 'Coach') $coach_count++;
                        }
                        echo $coach_count;
                        $staff_result->data_seek(0);
                        ?>
                    </span>
                    <div class="stat-label">Coaches</div>
                </div>
            </div>

            <!-- Action Buttons -->
            <div class="row mb-3">
                <div class="col-md-6">
                    <a href="add-staff.php" class="btn btn-primary">
                        <i class="fas fa-plus mr-2"></i>Add New Staff
                    </a>
                </div>
                <div class="col-md-6">
                    <div class="search-box">
                        <input type="text" class="form-control" id="staffSearch" placeholder="Search staff...">
                    </div>
                </div>
            </div>

            <!-- Staff Table -->
            <div class="card">
                <div class="card-header bg-primary text-white">
                    <h3 class="card-title mb-0">
                        <i class="fas fa-list mr-2"></i>Staff Members
                    </h3>
                </div>
                <div class="card-body p-0">
                    <?php if ($staff_result->num_rows > 0): ?>
                        <div class="table-responsive">
                            <table class="table table-hover" id="staffTable">
                                <thead>
                                    <tr>
                                        <th>Staff</th>
                                        <th>Role</th>
                                        <th>Contact</th>
                                        <th>Salary</th>
                                        <th>Shifts</th>
                                        <th>Access</th>
                                        <th>Joined</th>
                                        <th class="actions-cell">Actions</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    <?php while ($staff = $staff_result->fetch_assoc()): ?>
                                        <tr data-staff-id="<?php echo $staff['id']; ?>">
                                            <td>
                                                <div class="d-flex align-items-center">
                                                    <div class="staff-avatar mr-3">
                                                        <i class="fas fa-user-circle fa-2x text-muted"></i>
                                                    </div>
                                                    <div>
                                                        <strong><?php echo htmlspecialchars($staff['name']); ?></strong>
                                                        <br>
                                                        <small class="text-muted">ID: <?php echo $staff['id']; ?></small>
                                                    </div>
                                                </div>
                                            </td>
                                            <td>
                                                <span class="badge badge-<?php echo $staff['role'] === 'Manager' ? 'success' : 'info'; ?>">
                                                    <?php echo htmlspecialchars($staff['role']); ?>
                                                </span>
                                            </td>
                                            <td>
                                                <div>
                                                    <i class="fas fa-phone mr-1"></i><?php echo htmlspecialchars($staff['mobile_number']); ?>
                                                    <br>
                                                    <small class="text-muted">
                                                        <i class="fas fa-venus-mars mr-1"></i><?php echo htmlspecialchars($staff['gender']); ?>
                                                    </small>
                                                </div>
                                            </td>
                                            <td>
                                                <strong>₹<?php echo number_format($staff['salary']); ?></strong>
                                                <small class="text-muted">/month</small>
                                            </td>
                                            <td>
                                                <div class="shift-info">
                                                    <?php if (!empty($staff['shift1_in_time'])): ?>
                                                        <div>
                                                            <i class="fas fa-sun mr-1 text-warning"></i>
                                                            <?php echo date('g:i A', strtotime($staff['shift1_in_time'])); ?> -
                                                            <?php echo date('g:i A', strtotime($staff['shift1_out_time'])); ?>
                                                        </div>
                                                    <?php endif; ?>
                                                    <?php if (!empty($staff['shift2_in_time'])): ?>
                                                        <div>
                                                            <i class="fas fa-moon mr-1 text-info"></i>
                                                            <?php echo date('g:i A', strtotime($staff['shift2_in_time'])); ?> -
                                                            <?php echo date('g:i A', strtotime($staff['shift2_out_time'])); ?>
                                                        </div>
                                                    <?php endif; ?>
                                                    <?php if (empty($staff['shift1_in_time']) && empty($staff['shift2_in_time'])): ?>
                                                        <span class="text-muted">No shifts assigned</span>
                                                    <?php endif; ?>
                                                </div>
                                            </td>
                                            <td>
                                                <?php if (!empty($staff['username'])): ?>
                                                    <span class="badge badge-success">Active</span>
                                                    <br>
                                                    <small class="text-muted"><?php echo htmlspecialchars($staff['username']); ?></small>
                                                <?php else: ?>
                                                    <span class="badge badge-secondary">No Access</span>
                                                <?php endif; ?>
                                            </td>
                                            <td>
                                                <div>
                                                    <?php echo date('d M Y', strtotime($staff['created_at'])); ?>
                                                    <br>
                                                    <small class="text-muted">
                                                        <?php
                                                        $days_ago = floor((time() - strtotime($staff['created_at'])) / (60 * 60 * 24));
                                                        echo $days_ago . ' days ago';
                                                        ?>
                                                    </small>
                                                </div>
                                            </td>
                                            <td class="actions-cell">
                                                <div class="btn-group" role="group">
                                                    <a href="view_staff.php?id=<?php echo $staff['id']; ?>"
                                                        class="btn btn-info btn-sm" title="View Details">
                                                        <i class="fas fa-eye"></i>
                                                    </a>
                                                    <a href="edit-staff.php?id=<?php echo $staff['id']; ?>"
                                                        class="btn btn-warning btn-sm" title="Edit">
                                                        <i class="fas fa-edit"></i>
                                                    </a>
                                                    <a href="?delete_id=<?php echo $staff['id']; ?>"
                                                        class="btn btn-danger btn-sm"
                                                        title="Delete"
                                                        onclick="return confirm('Are you sure you want to delete <?php echo htmlspecialchars($staff['name']); ?>? This action cannot be undone and will remove all related records.')">
                                                        <i class="fas fa-trash"></i>
                                                    </a>
                                                </div>
                                            </td>
                                        </tr>
                                    <?php endwhile; ?>
                                </tbody>
                            </table>
                        </div>
                    <?php else: ?>
                        <div class="no-data">
                            <i class="fas fa-users-slash"></i>
                            <h4>No Staff Members Found</h4>
                            <p>You haven't added any staff members yet.</p>
                            <a href="add-staff.php" class="btn btn-primary">
                                <i class="fas fa-plus mr-2"></i>Add First Staff Member
                            </a>
                        </div>
                    <?php endif; ?>
                </div>
            </div>
        </div>
    </section>
</div>

<script>
    // Search functionality
    document.getElementById('staffSearch').addEventListener('keyup', function() {
        const searchTerm = this.value.toLowerCase();
        const rows = document.querySelectorAll('#staffTable tbody tr');

        rows.forEach(row => {
            const text = row.textContent.toLowerCase();
            row.style.display = text.includes(searchTerm) ? '' : 'none';
        });
    });

    // Auto-dismiss alerts after 5 seconds
    document.addEventListener('DOMContentLoaded', function() {
        const alerts = document.querySelectorAll('.alert');
        alerts.forEach(alert => {
            setTimeout(() => {
                const closeBtn = alert.querySelector('.close');
                if (closeBtn) {
                    closeBtn.click();
                }
            }, 5000);
        });
    });
</script>

<?php include 'sidebar.php'; ?>
<?php include '../footer.php'; ?>