<?php
// Use the new, standardized database connection first
require_once '../includes/db.php';

// The header file should start the session. It must NOT output any HTML before the session check.
include 'header.php';

// --- INITIALIZATION ---
$pool_id = $_SESSION['pool_id'];
$errors = [];

// --- STEP 1: ALL FORM PROCESSING LOGIC HAPPENS HERE, BEFORE ANY HTML ---
if ($_SERVER["REQUEST_METHOD"] == "POST") {
    // --- Deletion ---
    if (isset($_POST['delete_id'])) {
        $delete_id = (int)$_POST['delete_id'];
        $sql = "DELETE FROM batch_timings WHERE id = ? AND pool_id = ?";
        $stmt = $conn->prepare($sql);
        $stmt->bind_param("ii", $delete_id, $pool_id);
        if ($stmt->execute()) {
            $_SESSION['success_message'] = "Batch timing deleted successfully.";
        } else {
            if ($conn->errno == 1451) {
                $_SESSION['error_message'] = "Error: This batch timing cannot be deleted because it is currently assigned to one or more staff members.";
            } else {
                $_SESSION['error_message'] = "Error deleting batch timing.";
            }
        }
        $stmt->close();
        header("Location: manage_staff_bach_timings.php");
        exit();
    }

    // --- Add or Edit ---
    if (isset($_POST['batch_name'])) {
        $batch_name = trim($_POST['batch_name']);
        $batch_time = trim($_POST['batch_time']);
        $edit_id = isset($_POST['edit_id']) ? (int)$_POST['edit_id'] : 0;

        if (empty($batch_name) || empty($batch_time)) {
            $errors[] = "Batch Name and Time are required.";
        }

        if (empty($errors)) {
            if ($edit_id > 0) {
                $sql = "UPDATE batch_timings SET batch_name=?, time=? WHERE id=? AND pool_id=?";
                $stmt = $conn->prepare($sql);
                $stmt->bind_param("ssii", $batch_name, $batch_time, $edit_id, $pool_id);
            } else {
                $sql = "INSERT INTO batch_timings (pool_id, batch_name, time) VALUES (?, ?, ?)";
                $stmt = $conn->prepare($sql);
                $stmt->bind_param("iss", $pool_id, $batch_name, $batch_time);
            }

            if ($stmt->execute()) {
                $_SESSION['success_message'] = "Batch timing saved successfully.";
            } else {
                $_SESSION['error_message'] = "Error saving batch timing. A batch with this name or time may already exist.";
            }
            $stmt->close();
            header("Location: manage_staff_bach_timings.php");
            exit();
        }
    }
}

// --- STEP 2: PREPARE DATA FOR DISPLAYING THE PAGE ---
// --- Fetch all batches for display ---
$batches = [];
$sql_fetch = "SELECT * FROM batch_timings WHERE pool_id = ? ORDER BY time";
if ($stmt_fetch = $conn->prepare($sql_fetch)) {
    $stmt_fetch->bind_param("i", $pool_id);
    $stmt_fetch->execute();
    $result = $stmt_fetch->get_result();
    $batches = $result->fetch_all(MYSQLI_ASSOC);
    $stmt_fetch->close();
}

// --- STEP 3: NOW WE CAN START SENDING HTML ---
include 'sidebar.php';
?>

<div class="content-wrapper">
    <section class="content-header">
        <div class="container-fluid">
            <h1>Manage Staff Batch Timings</h1>
        </div>
    </section>
    <section class="content">
        <div class="container-fluid">
            <div class="row">
                <div class="col-md-4">
                    <div class="card card-primary">
                        <div class="card-header">
                            <h3 class="card-title" id="form-title">Add New Batch</h3>
                        </div>
                        <form action="manage_staff_bach_timings.php" method="post" id="batch-form">
                            <input type="hidden" name="edit_id" id="edit_id" value="0">
                            <div class="card-body">
                                <div class="form-group">
                                    <label>Batch Name</label>
                                    <input type="text" id="batch_name" name="batch_name" class="form-control" placeholder="e.g., Morning Opening" required>
                                </div>
                                <div class="form-group">
                                    <label>Time</label>
                                    <input type="time" id="batch_time" name="batch_time" class="form-control" required>
                                </div>
                            </div>
                            <div class="card-footer">
                                <button type="submit" class="btn btn-primary" id="form-button">Add Batch</button>
                                <button type="button" class="btn btn-secondary" id="cancel-edit" style="display: none;">Cancel</button>
                            </div>
                        </form>
                    </div>
                </div>
                <div class="col-md-8">
                    <div class="card">
                        <div class="card-header">
                            <h3 class="card-title">Existing Batches</h3>
                        </div>
                        <div class="card-body">
                            <?php if (isset($_SESSION['success_message'])): ?>
                                <div class="alert alert-success alert-dismissible fade show" role="alert">
                                    <?php echo $_SESSION['success_message'];
                                    unset($_SESSION['success_message']); ?>
                                    <button type="button" class="close" data-dismiss="alert" aria-label="Close"><span aria-hidden="true">&times;</span></button>
                                </div>
                            <?php endif; ?>
                            <?php if (isset($_SESSION['error_message'])): ?>
                                <div class="alert alert-danger alert-dismissible fade show" role="alert">
                                    <?php echo $_SESSION['error_message'];
                                    unset($_SESSION['error_message']); ?>
                                    <button type="button" class="close" data-dismiss="alert" aria-label="Close"><span aria-hidden="true">&times;</span></button>
                                </div>
                            <?php endif; ?>
                            <table class="table table-bordered table-striped">
                                <thead>
                                    <tr>
                                        <th>Batch Name</th>
                                        <th>Time</th>
                                        <th>Actions</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    <?php if (empty($batches)): ?>
                                        <tr>
                                            <td colspan="3" class="text-center">No batch timings found. Add one to get started.</td>
                                        </tr>
                                    <?php else: ?>
                                        <?php foreach ($batches as $batch): ?>
                                            <tr>
                                                <td><?php echo htmlspecialchars($batch['batch_name']); ?></td>
                                                <td><?php echo date('h:i A', strtotime($batch['time'])); ?></td>
                                                <td>
                                                    <button class="btn btn-xs btn-warning edit-btn"
                                                        data-id="<?php echo $batch['id']; ?>"
                                                        data-name="<?php echo htmlspecialchars($batch['batch_name']); ?>"
                                                        data-time="<?php echo $batch['time']; ?>">
                                                        <i class="fas fa-edit"></i> Edit
                                                    </button>
                                                    <form action="manage_staff_bach_timings.php" method="post" class="d-inline" onsubmit="return confirm('Are you sure? This cannot be undone.');">
                                                        <input type="hidden" name="delete_id" value="<?php echo $batch['id']; ?>">
                                                        <button type="submit" class="btn btn-xs btn-danger">
                                                            <i class="fas fa-trash"></i> Delete
                                                        </button>
                                                    </form>
                                                </td>
                                            </tr>
                                        <?php endforeach; ?>
                                    <?php endif; ?>
                                </tbody>
                            </table>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </section>
</div>

<?php include '../footer.php'; ?>

<script>
    document.addEventListener('DOMContentLoaded', function() {
        const editButtons = document.querySelectorAll('.edit-btn');
        const form = document.getElementById('batch-form');
        const formTitle = document.getElementById('form-title');
        const formButton = document.getElementById('form-button');
        const cancelBtn = document.getElementById('cancel-edit');
        const editIdInput = document.getElementById('edit_id');

        editButtons.forEach(btn => {
            btn.addEventListener('click', function() {
                editIdInput.value = this.dataset.id;
                document.getElementById('batch_name').value = this.dataset.name;
                document.getElementById('batch_time').value = this.dataset.time;

                formTitle.textContent = 'Edit Batch Timing';
                formButton.textContent = 'Update Batch';
                cancelBtn.style.display = 'inline-block';
                window.scrollTo(0, 0);
            });
        });

        cancelBtn.addEventListener('click', function() {
            form.reset();
            editIdInput.value = '0';
            formTitle.textContent = 'Add New Batch';
            formButton.textContent = 'Add Batch';
            this.style.display = 'none';
        });
    });
</script>