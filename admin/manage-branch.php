<?php
// Include header and sidebar
include 'header.php';
include 'sidebar.php';

// Re-establish database connection
$conn = new mysqli(DB_SERVER, DB_USERNAME, DB_PASSWORD, DB_NAME);

// Handle enable/disable operation
if (isset($_POST['toggle_status']) && !empty($_POST['branch_id'])) {
    $branch_id = (int)$_POST['branch_id'];
    $new_status = $_POST['new_status'] === '1' ? 1 : 0;
    
    $sql_update = "UPDATE swimming_pools SET status = ? WHERE id = ?";
    $stmt_update = $conn->prepare($sql_update);
    $stmt_update->bind_param("ii", $new_status, $branch_id);
    
    if ($stmt_update->execute()) {
        $status_text = $new_status ? 'enabled' : 'disabled';
        echo "<script>
            Swal.fire({
                icon: 'success',
                title: 'Success!',
                text: 'Branch has been " . $status_text . " successfully.',
                confirmButtonColor: '#28a745'
            }).then(() => {
                window.location.href='manage-branch.php';
            });
        </script>";
    } else {
        echo "<script>
            Swal.fire({
                icon: 'error',
                title: 'Error!',
                text: 'Failed to update branch status.',
                confirmButtonColor: '#dc3545'
            });
        </script>";
    }
    $stmt_update->close();
}

// Handle delete operation
if (isset($_GET['delete_id']) && !empty($_GET['delete_id'])) {
    $delete_id = (int)$_GET['delete_id'];

    // Begin transaction for safe deletion
    $conn->begin_transaction();

    try {
        // Delete from users table
        $sql_delete_user = "DELETE FROM users WHERE username = (SELECT email FROM swimming_pools WHERE id = ?)";
        $stmt_delete_user = $conn->prepare($sql_delete_user);
        $stmt_delete_user->bind_param("i", $delete_id);
        $stmt_delete_user->execute();
        $stmt_delete_user->close();

        // Delete from branch_admins table
        $sql_delete_admin = "DELETE FROM branch_admins WHERE pool_id = ?";
        $stmt_delete_admin = $conn->prepare($sql_delete_admin);
        $stmt_delete_admin->bind_param("i", $delete_id);
        $stmt_delete_admin->execute();
        $stmt_delete_admin->close();

        // Delete from swimming_pools table
        $sql_delete_pool = "DELETE FROM swimming_pools WHERE id = ?";
        $stmt_delete_pool = $conn->prepare($sql_delete_pool);
        $stmt_delete_pool->bind_param("i", $delete_id);
        $stmt_delete_pool->execute();
        $stmt_delete_pool->close();

        $conn->commit();
        echo "<script>
            Swal.fire({
                icon: 'success',
                title: 'Deleted!',
                text: 'Branch deleted successfully.',
                confirmButtonColor: '#28a745'
            }).then(() => {
                window.location.href='manage-branch.php';
            });
        </script>";
        exit;
    } catch (Exception $e) {
        $conn->rollback();
        echo "<script>
            Swal.fire({
                icon: 'error',
                title: 'Error!',
                text: 'Error deleting branch: " . addslashes($e->getMessage()) . "',
                confirmButtonColor: '#dc3545'
            });
        </script>";
    }
}

// Fetch all branches with their details
$sql = "SELECT sp.id, sp.name, sp.address, sp.email, sp.password, sp.plain_password, sp.created_at, sp.status,
        (SELECT COUNT(*) FROM members WHERE pool_id = sp.id AND status = 'active') as active_members,
        (SELECT COUNT(*) FROM staff WHERE pool_id = sp.id) as total_staff,
        ba.name as admin_name, ba.contact as admin_contact
        FROM swimming_pools sp 
        LEFT JOIN branch_admins ba ON sp.id = ba.pool_id
        ORDER BY sp.created_at DESC";
$result = $conn->query($sql);
?>

<!-- Include SweetAlert2 -->
<script src="https://cdn.jsdelivr.net/npm/sweetalert2@11"></script>

<div class="content-wrapper">
    <section class="content-header">
        <div class="container-fluid">
            <div class="row mb-2">
                <div class="col-sm-6">
                    <h1><i class="fas fa-swimming-pool mr-2"></i>Manage Branches</h1>
                </div>
                <div class="col-sm-6">
                    <ol class="breadcrumb float-sm-right">
                        <li class="breadcrumb-item"><a href="dashboard.php"><i class="fas fa-home"></i> Home</a></li>
                        <li class="breadcrumb-item active">Manage Branches</li>
                    </ol>
                </div>
            </div>
        </div>
    </section>

    <section class="content">
        <div class="container-fluid">
            <!-- Statistics Cards -->
            <div class="row mb-4">
                <div class="col-lg-3 col-6">
                    <div class="small-box bg-info">
                        <div class="inner">
                            <h3><?php echo $result->num_rows; ?></h3>
                            <p>Total Branches</p>
                        </div>
                        <div class="icon">
                            <i class="fas fa-building"></i>
                        </div>
                    </div>
                </div>
                <div class="col-lg-3 col-6">
                    <div class="small-box bg-success">
                        <div class="inner">
                            <h3><?php 
                                $active_count = 0;
                                $result_temp = $conn->query("SELECT COUNT(*) as count FROM swimming_pools WHERE status = 1");
                                if($row_temp = $result_temp->fetch_assoc()) {
                                    $active_count = $row_temp['count'];
                                }
                                echo $active_count;
                            ?></h3>
                            <p>Active Branches</p>
                        </div>
                        <div class="icon">
                            <i class="fas fa-check-circle"></i>
                        </div>
                    </div>
                </div>
                <div class="col-lg-3 col-6">
                    <div class="small-box bg-warning">
                        <div class="inner">
                            <h3><?php 
                                $inactive_count = 0;
                                $result_temp2 = $conn->query("SELECT COUNT(*) as count FROM swimming_pools WHERE status = 0");
                                if($row_temp2 = $result_temp2->fetch_assoc()) {
                                    $inactive_count = $row_temp2['count'];
                                }
                                echo $inactive_count;
                            ?></h3>
                            <p>Disabled Branches</p>
                        </div>
                        <div class="icon">
                            <i class="fas fa-ban"></i>
                        </div>
                    </div>
                </div>
                <div class="col-lg-3 col-6">
                    <div class="small-box bg-danger">
                        <div class="inner">
                            <h3><?php 
                                $total_members = 0;
                                $result_temp3 = $conn->query("SELECT COUNT(*) as count FROM members WHERE status = 'active'");
                                if($row_temp3 = $result_temp3->fetch_assoc()) {
                                    $total_members = $row_temp3['count'];
                                }
                                echo $total_members;
                            ?></h3>
                            <p>Total Members</p>
                        </div>
                        <div class="icon">
                            <i class="fas fa-users"></i>
                        </div>
                    </div>
                </div>
            </div>

            <div class="row">
                <div class="col-12">
                    <div class="card card-primary card-outline">
                        <div class="card-header">
                            <h3 class="card-title"><i class="fas fa-list mr-2"></i>All Swimming Pool Branches</h3>
                            <div class="card-tools">
                                <a href="add-branch.php" class="btn btn-primary btn-sm">
                                    <i class="fas fa-plus-circle"></i> Add New Branch
                                </a>
                            </div>
                        </div>
                        <div class="card-body">
                            <?php if ($result->num_rows > 0): 
                                // Reset result pointer
                                $result->data_seek(0);
                            ?>
                                <div class="table-responsive">
                                    <table class="table table-bordered table-striped table-hover" id="branchTable">
                                        <thead class="thead-dark">
                                            <tr>
                                                <th width="5%">ID</th>
                                                <th width="15%">Branch Name</th>
                                                <th width="12%">Address</th>
                                                <th width="12%">Admin Details</th>
                                                <th width="10%">Login Email</th>
                                                <th width="10%">Password</th>
                                                <th width="8%">Statistics</th>
                                                <th width="8%">Status</th>
                                                <th width="10%">Created Date</th>
                                                <th width="10%">Actions</th>
                                            </tr>
                                        </thead>
                                        <tbody>
                                            <?php while ($row = $result->fetch_assoc()): 
                                                $status_class = $row['status'] == 1 ? 'success' : 'danger';
                                                $status_text = $row['status'] == 1 ? 'Active' : 'Disabled';
                                                $status_icon = $row['status'] == 1 ? 'fa-check-circle' : 'fa-times-circle';
                                            ?>
                                                <tr class="<?php echo $row['status'] == 0 ? 'table-secondary' : ''; ?>">
                                                    <td><strong><?php echo $row['id']; ?></strong></td>
                                                    <td>
                                                        <div class="d-flex align-items-center">
                                                            <i class="fas fa-swimming-pool text-primary mr-2"></i>
                                                            <span class="font-weight-bold"><?php echo htmlspecialchars($row['name']); ?></span>
                                                        </div>
                                                    </td>
                                                    <td>
                                                        <i class="fas fa-map-marker-alt text-danger mr-1"></i>
                                                        <?php echo htmlspecialchars($row['address']); ?>
                                                    </td>
                                                    <td>
                                                        <?php if ($row['admin_name']): ?>
                                                            <div class="mb-1">
                                                                <i class="fas fa-user-tie text-info mr-1"></i>
                                                                <strong><?php echo htmlspecialchars($row['admin_name']); ?></strong>
                                                            </div>
                                                            <?php if ($row['admin_contact']): ?>
                                                                <div>
                                                                    <i class="fas fa-phone text-success mr-1"></i>
                                                                    <small><?php echo htmlspecialchars($row['admin_contact']); ?></small>
                                                                </div>
                                                            <?php endif; ?>
                                                        <?php else: ?>
                                                            <span class="text-muted"><i>No admin assigned</i></span>
                                                        <?php endif; ?>
                                                    </td>
                                                    <td>
                                                        <i class="fas fa-envelope text-info mr-1"></i>
                                                        <small><?php echo htmlspecialchars($row['email']); ?></small>
                                                    </td>
                                                    <td>
                                                        <div class="password-container">
                                                            <span class="password-field" id="password-<?php echo $row['id']; ?>" style="display: none;">
                                                                <span class="badge badge-secondary">
                                                                    <?php echo htmlspecialchars($row['plain_password'] ?? 'N/A'); ?>
                                                                </span>
                                                            </span>
                                                            <span class="password-masked" id="masked-<?php echo $row['id']; ?>">
                                                                <span class="badge badge-dark">••••••••</span>
                                                            </span>
                                                            <button type="button" class="btn btn-sm btn-outline-info ml-1 toggle-password"
                                                                data-target="<?php echo $row['id']; ?>" title="Show/Hide Password">
                                                                <i class="fas fa-eye" id="icon-<?php echo $row['id']; ?>"></i>
                                                            </button>
                                                        </div>
                                                    </td>
                                                    <td>
                                                        <div class="stats-info">
                                                            <div class="mb-1">
                                                                <i class="fas fa-users text-success mr-1"></i>
                                                                <span class="badge badge-success"><?php echo $row['active_members']; ?></span>
                                                                <small class="text-muted">Members</small>
                                                            </div>
                                                            <div>
                                                                <i class="fas fa-user-friends text-info mr-1"></i>
                                                                <span class="badge badge-info"><?php echo $row['total_staff']; ?></span>
                                                                <small class="text-muted">Staff</small>
                                                            </div>
                                                        </div>
                                                    </td>
                                                    <td class="text-center">
                                                        <form method="POST" class="status-form" data-branch-id="<?php echo $row['id']; ?>">
                                                            <input type="hidden" name="toggle_status" value="1">
                                                            <input type="hidden" name="branch_id" value="<?php echo $row['id']; ?>">
                                                            <input type="hidden" name="new_status" value="<?php echo $row['status'] == 1 ? '0' : '1'; ?>">
                                                            <div class="custom-control custom-switch custom-switch-lg">
                                                                <input type="checkbox" 
                                                                       class="custom-control-input status-toggle" 
                                                                       id="status-<?php echo $row['id']; ?>"
                                                                       data-branch-id="<?php echo $row['id']; ?>"
                                                                       data-branch-name="<?php echo htmlspecialchars($row['name']); ?>"
                                                                       <?php echo $row['status'] == 1 ? 'checked' : ''; ?>>
                                                                <label class="custom-control-label" for="status-<?php echo $row['id']; ?>">
                                                                    <span class="badge badge-<?php echo $status_class; ?>">
                                                                        <i class="fas <?php echo $status_icon; ?>"></i> <?php echo $status_text; ?>
                                                                    </span>
                                                                </label>
                                                            </div>
                                                        </form>
                                                    </td>
                                                    <td>
                                                        <i class="fas fa-calendar-alt text-primary mr-1"></i>
                                                        <small><?php echo date('d M Y', strtotime($row['created_at'])); ?></small>
                                                        <br>
                                                        <i class="fas fa-clock text-secondary mr-1"></i>
                                                        <small class="text-muted"><?php echo date('h:i A', strtotime($row['created_at'])); ?></small>
                                                    </td>
                                                    <td>
                                                        <div class="btn-group btn-group-sm" role="group">
                                                            <a href="edit-branch.php?id=<?php echo $row['id']; ?>" 
                                                               class="btn btn-info" 
                                                               title="Edit Branch">
                                                                <i class="fas fa-edit"></i>
                                                            </a>
                                                            <button type="button"
                                                                    class="btn btn-danger delete-branch" 
                                                                    data-id="<?php echo $row['id']; ?>"
                                                                    data-name="<?php echo htmlspecialchars($row['name']); ?>"
                                                                    title="Delete Branch">
                                                                <i class="fas fa-trash"></i>
                                                            </button>
                                                        </div>
                                                    </td>
                                                </tr>
                                            <?php endwhile; ?>
                                        </tbody>
                                    </table>
                                </div>
                            <?php else: ?>
                                <div class="alert alert-info alert-dismissible">
                                    <button type="button" class="close" data-dismiss="alert">&times;</button>
                                    <h5><i class="icon fas fa-info-circle"></i> No branches found!</h5>
                                    No branches have been added yet. <a href="add-branch.php" class="alert-link">Add the first branch</a>.
                                </div>
                            <?php endif; ?>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </section>
</div>

<!-- Include DataTables -->
<link rel="stylesheet" type="text/css" href="https://cdn.datatables.net/1.10.24/css/dataTables.bootstrap4.min.css">
<link rel="stylesheet" type="text/css" href="https://cdn.datatables.net/buttons/1.7.1/css/buttons.bootstrap4.min.css">
<script src="https://code.jquery.com/jquery-3.6.0.min.js"></script>
<script src="https://cdn.datatables.net/1.10.24/js/jquery.dataTables.min.js"></script>
<script src="https://cdn.datatables.net/1.10.24/js/dataTables.bootstrap4.min.js"></script>
<script src="https://cdn.datatables.net/buttons/1.7.1/js/dataTables.buttons.min.js"></script>
<script src="https://cdn.datatables.net/buttons/1.7.1/js/buttons.bootstrap4.min.js"></script>
<script src="https://cdnjs.cloudflare.com/ajax/libs/jszip/3.1.3/jszip.min.js"></script>
<script src="https://cdn.datatables.net/buttons/1.7.1/js/buttons.html5.min.js"></script>
<script src="https://cdn.datatables.net/buttons/1.7.1/js/buttons.print.min.js"></script>

<script>
    $(document).ready(function() {
        // Initialize DataTable with export buttons
        $('#branchTable').DataTable({
            "responsive": true,
            "autoWidth": false,
            "order": [[8, "desc"]], // Sort by created date descending
            "columnDefs": [
                { "orderable": false, "targets": [5, 7, 9] } // Disable sorting for password, status and actions columns
            ],
            "pageLength": 25,
            "dom": 'Bfrtip',
            "buttons": [
                {
                    extend: 'excel',
                    text: '<i class="fas fa-file-excel"></i> Export Excel',
                    className: 'btn btn-success btn-sm',
                    exportOptions: {
                        columns: [0, 1, 2, 3, 4, 6, 7, 8]
                    }
                },
                {
                    extend: 'print',
                    text: '<i class="fas fa-print"></i> Print',
                    className: 'btn btn-info btn-sm',
                    exportOptions: {
                        columns: [0, 1, 2, 3, 4, 6, 7, 8]
                    }
                }
            ]
        });

        // Toggle password visibility
        $('.toggle-password').click(function() {
            var targetId = $(this).data('target');
            var passwordField = $('#password-' + targetId);
            var maskedField = $('#masked-' + targetId);
            var icon = $('#icon-' + targetId);

            if (passwordField.is(':visible')) {
                passwordField.hide();
                maskedField.show();
                icon.removeClass('fa-eye-slash').addClass('fa-eye');
                $(this).attr('title', 'Show Password');
            } else {
                passwordField.show();
                maskedField.hide();
                icon.removeClass('fa-eye').addClass('fa-eye-slash');
                $(this).attr('title', 'Hide Password');
            }
        });

        // Handle status toggle with confirmation
        $('.status-toggle').change(function(e) {
            e.preventDefault();
            var checkbox = $(this);
            var branchId = checkbox.data('branch-id');
            var branchName = checkbox.data('branch-name');
            var form = checkbox.closest('.status-form');
            var isEnabled = checkbox.is(':checked');
            var action = isEnabled ? 'enable' : 'disable';
            var actionText = isEnabled ? 'enabled' : 'disabled';

            Swal.fire({
                title: 'Are you sure?',
                html: `You are about to <strong>${action}</strong> the branch:<br><strong>${branchName}</strong><br><br>` +
                      (isEnabled ? '<span class="text-success">This will allow the branch to login and perform all operations.</span>' : 
                       '<span class="text-danger">This will prevent the branch from logging in and performing any operations.</span>'),
                icon: 'warning',
                showCancelButton: true,
                confirmButtonColor: isEnabled ? '#28a745' : '#dc3545',
                cancelButtonColor: '#6c757d',
                confirmButtonText: `Yes, ${action} it!`,
                cancelButtonText: 'Cancel'
            }).then((result) => {
                if (result.isConfirmed) {
                    form.submit();
                } else {
                    // Revert checkbox state
                    checkbox.prop('checked', !isEnabled);
                }
            });
        });

        // Handle delete with confirmation
        $('.delete-branch').click(function() {
            var branchId = $(this).data('id');
            var branchName = $(this).data('name');

            Swal.fire({
                title: 'Delete Branch?',
                html: `Are you sure you want to delete:<br><strong>${branchName}</strong><br><br>` +
                      '<span class="text-danger"><i class="fas fa-exclamation-triangle"></i> This action cannot be undone!</span><br>' +
                      '<small class="text-muted">All associated data (members, staff, attendance) will be permanently deleted.</small>',
                icon: 'warning',
                showCancelButton: true,
                confirmButtonColor: '#dc3545',
                cancelButtonColor: '#6c757d',
                confirmButtonText: '<i class="fas fa-trash"></i> Yes, delete it!',
                cancelButtonText: 'Cancel'
            }).then((result) => {
                if (result.isConfirmed) {
                    window.location.href = 'manage-branch.php?delete_id=' + branchId;
                }
            });
        });
    });
</script>

<style>
    .password-container {
        display: flex;
        align-items: center;
        min-width: 120px;
    }

    .password-field,
    .password-masked {
        font-family: monospace;
        font-size: 14px;
    }

    .toggle-password {
        border: 1px solid #17a2b8;
        background-color: #f8f9fa;
        transition: all 0.3s ease;
    }

    .toggle-password:hover {
        background-color: #17a2b8;
        color: white;
    }

    .btn-group .btn {
        margin-right: 2px;
    }

    .btn-group .btn:last-child {
        margin-right: 0;
    }

    .custom-switch-lg .custom-control-label::before {
        height: 1.5rem;
        width: 2.75rem;
        border-radius: 3rem;
    }

    .custom-switch-lg .custom-control-label::after {
        width: calc(1.5rem - 4px);
        height: calc(1.5rem - 4px);
        border-radius: calc(2rem - (1.5rem / 2));
    }

    .custom-switch-lg .custom-control-input:checked ~ .custom-control-label::after {
        transform: translateX(calc(1.25rem - 0.25rem));
    }

    .stats-info {
        font-size: 0.9rem;
    }

    .table-secondary {
        opacity: 0.7;
    }

    .card-primary.card-outline {
        border-top: 3px solid #007bff;
    }

    .small-box {
        border-radius: 0.5rem;
        transition: transform 0.3s ease;
    }

    .small-box:hover {
        transform: translateY(-5px);
        box-shadow: 0 0.5rem 1rem rgba(0,0,0,0.15);
    }

    .thead-dark th {
        background-color: #343a40;
        color: white;
        font-weight: 600;
        text-transform: uppercase;
        font-size: 0.85rem;
        letter-spacing: 0.5px;
    }

    .table-hover tbody tr:hover {
        background-color: rgba(0, 123, 255, 0.05);
    }

    .dt-buttons {
        margin-bottom: 1rem;
    }

    @media (max-width: 768px) {
        .password-container {
            flex-direction: column;
            align-items: flex-start;
        }
        
        .toggle-password {
            margin-top: 5px;
            margin-left: 0 !important;
        }
    }
</style>

<?php
$conn->close();
include '../footer.php';
?>