<?php
// Ensure the session is started at the very beginning of the script
if (session_status() == PHP_SESSION_NONE) {
    session_start();
}

// Include the database connection
include '../includes/db.php';

// FIXED: Check if a branch admin is logged in using correct session variables
// The login system sets $_SESSION['id'], $_SESSION['username'], $_SESSION['role'], and $_SESSION['pool_id']
if (!isset($_SESSION['id']) || !isset($_SESSION['role']) || $_SESSION['role'] !== 'branch_admin' || !isset($_SESSION['pool_id'])) {
    die("Access Denied. You must be a branch admin to view this page. Please log in properly.");
}

// Include the header and sidebar after security check
include 'header.php';
include 'sidebar.php';

$pool_id = $_SESSION['pool_id'];

// Fetch all members for the current branch to display in the table
$query = "SELECT id, member_id, name, photo, plan, end_date, status, access_enabled FROM members WHERE pool_id = ? ORDER BY name ASC";
$stmt = $conn->prepare($query);

// Check if statement preparation was successful
if ($stmt === false) {
    die("Error preparing the SQL statement: " . $conn->error);
}

$stmt->bind_param("i", $pool_id);
$stmt->execute();
$result = $stmt->get_result();
$members = $result->fetch_all(MYSQLI_ASSOC);
$stmt->close();

// Handle AJAX toggle request
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['ajax_toggle'])) {
    header('Content-Type: application/json');

    if (!isset($_POST['member_id']) || !isset($_POST['access_status'])) {
        echo json_encode(['status' => 'error', 'message' => 'Invalid data']);
        exit();
    }

    $member_id = (int)$_POST['member_id'];
    $access_status = (int)$_POST['access_status']; // 1 for enabled, 0 for disabled

    // Ensure the access status is either 0 or 1
    if ($access_status !== 0 && $access_status !== 1) {
        echo json_encode(['status' => 'error', 'message' => 'Invalid access status value.']);
        exit();
    }

    // Determine the new status based on the access toggle.
    // If access is disabled (0), status becomes 'inactive'.
    // If access is enabled (1), status becomes 'active'.
    $new_status = $access_status === 1 ? 'active' : 'inactive';

    // Prepare and execute the update query to modify both columns
    // We also check pool_id to make sure a branch admin can't modify a member from another branch
    $update_stmt = $conn->prepare("UPDATE members SET access_enabled = ?, status = ? WHERE id = ? AND pool_id = ?");
    $update_stmt->bind_param("isii", $access_status, $new_status, $member_id, $pool_id);

    if ($update_stmt->execute()) {
        // Check if any row was actually affected to confirm the update
        if ($update_stmt->affected_rows > 0) {
            echo json_encode(['status' => 'success', 'message' => 'Access and status updated successfully.']);
        } else {
            // This can happen if the member is not in the branch or if the data was already the same
            echo json_encode(['status' => 'error', 'message' => 'Member not found in this branch or no change was made.']);
        }
    } else {
        echo json_encode(['status' => 'error', 'message' => 'Database update failed.']);
    }

    $update_stmt->close();
    exit();
}
?>

<div class="content-wrapper">
    <section class="content-header">
        <div class="container-fluid">
            <h1><i class="fas fa-user-shield"></i> Member Access Control</h1>
            <p class="text-muted">Manually enable or disable a member's pool access. Disabling access will set the member's status to inactive.</p>
        </div>
    </section>

    <section class="content">
        <div class="container-fluid">
            <!-- Success/Error Messages -->
            <div id="alertContainer" style="display: none;">
                <div id="alertMessage" class="alert" role="alert"></div>
            </div>

            <div class="card card-primary card-outline">
                <div class="card-header">
                    <h3 class="card-title"><i class="fas fa-user-shield"></i> Access Control Panel</h3>
                    <div class="card-tools">
                        <span class="badge badge-info">Total Members: <?php echo count($members); ?></span>
                    </div>
                </div>
                <div class="card-body">
                    <div class="alert alert-info">
                        <i class="fas fa-info-circle"></i>
                        <strong>Important:</strong> Use the toggle switch to override automated checks. Disabling access here will set the member's status to <strong>inactive</strong> and prevent them from checking in, regardless of their plan status.
                    </div>

                    <?php if (empty($members)): ?>
                        <div class="alert alert-warning text-center">
                            <i class="fas fa-exclamation-triangle"></i>
                            No members found for this branch. <a href="add-member.php">Add your first member</a>.
                        </div>
                    <?php else: ?>
                        <div class="table-responsive">
                            <table id="membersTable" class="table table-bordered table-striped table-hover">
                                <thead class="table-dark">
                                    <tr>
                                        <th width="80">Photo</th>
                                        <th width="100">Member ID</th>
                                        <th>Name</th>
                                        <th>Plan Status</th>
                                        <th width="120" class="text-center">Access Control</th>
                                        <th width="80" class="text-center">Action</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    <?php foreach ($members as $member): ?>
                                        <?php
                                        $plan_status = '';
                                        $status_class = '';
                                        $status_icon = '';

                                        // Logic to determine the initial display status
                                        if ($member['status'] !== 'active') {
                                            $plan_status = 'Inactive';
                                            $status_class = 'text-warning';
                                            $status_icon = 'fas fa-pause-circle';
                                        } elseif (strtotime($member['end_date']) < time()) {
                                            $plan_status = 'Expired on ' . date('d M Y', strtotime($member['end_date']));
                                            $status_class = 'text-danger';
                                            $status_icon = 'fas fa-times-circle';
                                        } else {
                                            $plan_status = 'Active until ' . date('d M Y', strtotime($member['end_date']));
                                            $status_class = 'text-success';
                                            $status_icon = 'fas fa-check-circle';
                                        }
                                        ?>
                                        <tr data-member-id="<?php echo $member['id']; ?>" data-end-date="<?php echo htmlspecialchars($member['end_date']); ?>">
                                            <td class="text-center">
                                                <img src="../uploads/members/<?php echo htmlspecialchars($member['photo'] ? $member['photo'] : 'default.png'); ?>"
                                                    alt="<?php echo htmlspecialchars($member['name']); ?>"
                                                    class="member-photo img-circle elevation-2"
                                                    onerror="this.src='../uploads/members/default.png'">
                                            </td>
                                            <td><strong><?php echo htmlspecialchars($member['member_id']); ?></strong></td>
                                            <td>
                                                <strong><?php echo htmlspecialchars($member['name']); ?></strong>
                                            </td>
                                            <td class="<?php echo $status_class; ?>" id="status-<?php echo $member['id']; ?>">
                                                <i class="<?php echo $status_icon; ?> mr-1"></i>
                                                <strong><?php echo htmlspecialchars($member['plan']); ?></strong><br>
                                                <small class="status-text"><?php echo $plan_status; ?></small>
                                            </td>
                                            <td class="text-center">
                                                <label class="switch" title="Toggle member access">
                                                    <input type="checkbox"
                                                        class="access-toggle"
                                                        data-member-id="<?php echo $member['id']; ?>"
                                                        <?php echo $member['access_enabled'] ? 'checked' : ''; ?>
                                                        data-member-name="<?php echo htmlspecialchars($member['name']); ?>">
                                                    <span class="slider"></span>
                                                </label>
                                                <br>
                                                <small class="text-muted toggle-status">
                                                    <?php echo $member['access_enabled'] ? 'Enabled' : 'Disabled'; ?>
                                                </small>
                                            </td>
                                            <td class="text-center">
                                                <a href="view-member.php?id=<?php echo $member['id']; ?>"
                                                    class="btn btn-sm btn-info"
                                                    title="View member details">
                                                    <i class="fas fa-eye"></i>
                                                </a>
                                            </td>
                                        </tr>
                                    <?php endforeach; ?>
                                </tbody>
                            </table>
                        </div>
                    <?php endif; ?>
                </div>
                <div class="card-footer">
                    <div class="row">
                        <div class="col-sm-6">
                            <small class="text-muted">
                                <i class="fas fa-lightbulb"></i>
                                <strong>Tip:</strong> Members with disabled access cannot check in regardless of their plan status.
                            </small>
                        </div>
                        <div class="col-sm-6 text-right">
                            <?php
                            $active_count = count(array_filter($members, function ($m) {
                                return $m['access_enabled'] == 1;
                            }));
                            $inactive_count = count($members) - $active_count;
                            ?>
                            <small class="text-muted">
                                <span class="badge badge-success"><?php echo $active_count; ?> Enabled</span>
                                <span class="badge badge-secondary"><?php echo $inactive_count; ?> Disabled</span>
                            </small>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </section>
</div>

<?php include '../footer.php'; ?>

<style>
    .member-photo {
        width: 50px;
        height: 50px;
        object-fit: cover;
        border: 2px solid #dee2e6;
    }

    .switch {
        position: relative;
        display: inline-block;
        width: 60px;
        height: 34px;
    }

    .switch input {
        opacity: 0;
        width: 0;
        height: 0;
    }

    .slider {
        position: absolute;
        cursor: pointer;
        top: 0;
        left: 0;
        right: 0;
        bottom: 0;
        background-color: #ccc;
        transition: .4s;
        border-radius: 34px;
    }

    .slider:before {
        position: absolute;
        content: "";
        height: 26px;
        width: 26px;
        left: 4px;
        bottom: 4px;
        background-color: white;
        transition: .4s;
        border-radius: 50%;
        box-shadow: 0 2px 4px rgba(0, 0, 0, 0.2);
    }

    input:checked+.slider {
        background-color: #28a745;
    }

    input:focus+.slider {
        box-shadow: 0 0 1px #28a745;
    }

    input:checked+.slider:before {
        transform: translateX(26px);
    }

    .slider:hover {
        opacity: 0.8;
    }

    .table-hover tbody tr:hover {
        background-color: rgba(0, 0, 0, .05);
    }

    .toggle-status {
        font-size: 0.75rem;
        margin-top: 2px;
        display: block;
    }

    .card-primary.card-outline {
        border-top: 3px solid #007bff;
    }

    #alertContainer {
        position: fixed;
        top: 20px;
        right: 20px;
        z-index: 1050;
        min-width: 300px;
    }
</style>

<!-- Include jQuery and Bootstrap JS -->
<script src="https://code.jquery.com/jquery-3.6.0.min.js"></script>
<script src="https://cdn.jsdelivr.net/npm/bootstrap@4.6.0/dist/js/bootstrap.bundle.min.js"></script>

<script>
    $(document).ready(function() {

        // Function to show alert messages
        function showAlert(message, type = 'info') {
            const alertContainer = $('#alertContainer');
            const alertMessage = $('#alertMessage');

            alertMessage.removeClass('alert-success alert-danger alert-warning alert-info')
                .addClass('alert-' + type)
                .html('<i class="fas fa-' + (type === 'success' ? 'check' : type === 'danger' ? 'times' : 'info') + '-circle"></i> ' + message);

            alertContainer.fadeIn();

            // Auto-hide after 5 seconds
            setTimeout(function() {
                alertContainer.fadeOut();
            }, 5000);
        }

        // Initialize DataTable for better UI (if DataTables is available)
        if ($.fn.DataTable) {
            $('#membersTable').DataTable({
                "responsive": true,
                "lengthChange": false,
                "searching": true,
                "ordering": true,
                "info": true,
                "autoWidth": false,
                "pageLength": 25,
                "order": [
                    [1, "asc"]
                ], // Sort by Member ID by default
                "columnDefs": [{
                        "orderable": false,
                        "targets": [0, 4, 5]
                    } // Disable sorting for photo, toggle, and action columns
                ]
            });
        }

        // Handle the access toggle switch change event
        $('.access-toggle').on('change', function() {
            var memberId = $(this).data('member-id');
            var memberName = $(this).data('member-name');
            var isEnabled = $(this).is(':checked') ? 1 : 0;
            var toggle = $(this);
            var statusCell = $('#status-' + memberId);
            var statusTextElement = statusCell.find('.status-text');
            var statusIcon = statusCell.find('i');
            var toggleStatus = toggle.closest('td').find('.toggle-status');
            var endDateStr = toggle.closest('tr').data('end-date');
            var endDate = new Date(endDateStr);
            var today = new Date();
            today.setHours(0, 0, 0, 0);

            // Show loading state
            toggle.prop('disabled', true);
            toggleStatus.text('Updating...');

            // Send the update to the server via AJAX
            $.ajax({
                url: window.location.href, // Post to the same page
                type: 'POST',
                data: {
                    ajax_toggle: true,
                    member_id: memberId,
                    access_status: isEnabled
                },
                dataType: 'json',
                timeout: 10000, // 10 second timeout
                success: function(response) {
                    if (response.status === 'success') {
                        // Update UI only if the database was successfully updated
                        if (isEnabled) {
                            toggleStatus.text('Enabled');
                            // When re-enabling access, check if plan is expired or not
                            if (endDate < today) {
                                statusTextElement.text('Expired on ' + endDate.toLocaleDateString('en-GB', {
                                    day: 'numeric',
                                    month: 'short',
                                    year: 'numeric'
                                }));
                                statusCell.removeClass('text-warning text-success').addClass('text-danger');
                                statusIcon.removeClass('fas fa-pause-circle fas fa-check-circle').addClass('fas fa-times-circle');
                            } else {
                                statusTextElement.text('Active until ' + endDate.toLocaleDateString('en-GB', {
                                    day: 'numeric',
                                    month: 'short',
                                    year: 'numeric'
                                }));
                                statusCell.removeClass('text-warning text-danger').addClass('text-success');
                                statusIcon.removeClass('fas fa-pause-circle fas fa-times-circle').addClass('fas fa-check-circle');
                            }
                        } else {
                            toggleStatus.text('Disabled');
                            // When disabling access, the status is always Inactive
                            statusTextElement.text('Inactive');
                            statusCell.removeClass('text-success text-danger').addClass('text-warning');
                            statusIcon.removeClass('fas fa-check-circle fas fa-times-circle').addClass('fas fa-pause-circle');
                        }

                        // Show success message
                        showAlert('Access for ' + memberName + ' has been ' + (isEnabled ? 'enabled' : 'disabled') + ' successfully.', 'success');

                    } else {
                        showAlert('Error: ' + response.message, 'danger');
                        // Revert toggle state
                        toggle.prop('checked', !isEnabled);
                        toggleStatus.text(!isEnabled ? 'Enabled' : 'Disabled');
                    }
                },
                error: function(xhr, status, error) {
                    let errorMessage = 'An error occurred while communicating with the server.';
                    if (status === 'timeout') {
                        errorMessage = 'Request timed out. Please try again.';
                    } else if (xhr.responseJSON && xhr.responseJSON.message) {
                        errorMessage = xhr.responseJSON.message;
                    }

                    showAlert(errorMessage, 'danger');
                    // Revert toggle state
                    toggle.prop('checked', !isEnabled);
                    toggleStatus.text(!isEnabled ? 'Enabled' : 'Disabled');
                },
                complete: function() {
                    // Re-enable the toggle
                    toggle.prop('disabled', false);
                }
            });
        });

        // Close alert manually
        $(document).on('click', '#alertContainer', function() {
            $(this).fadeOut();
        });
    });
</script>