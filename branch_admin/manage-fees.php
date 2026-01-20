<?php
// Use the new, standardized database connection first
require_once '../includes/db.php';

// The header file should start the session
include 'header.php';
include 'sidebar.php';

// --- INITIALIZATION ---
$errors = [];
$success_msg = "";
$edit_mode = false;
$fee_id = 0;
$plan = $course_type = $normal_fee = $renewal_fee = '';
$pool_id = $_SESSION['pool_id'];

// --- Handle DELETE request ---
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['delete_id'])) {
    $delete_id = (int)$_POST['delete_id'];
    $sql = "DELETE FROM course_fees WHERE id = ? AND pool_id = ?";
    if ($stmt = $conn->prepare($sql)) {
        $stmt->bind_param("ii", $delete_id, $pool_id);
        if ($stmt->execute()) {
            $_SESSION['success_message'] = "Fee structure deleted successfully.";
        } else {
            $_SESSION['error_message'] = "Error deleting fee structure.";
        }
        $stmt->close();
        header("Location: course_fees.php");
        exit();
    }
}

// --- Handle ADD or UPDATE request ---
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['submit_fee'])) {
    $fee_id = (int)$_POST['fee_id'];
    $plan = trim($_POST['plan']);
    $course_type = trim($_POST['course_type']);
    $normal_fee = filter_input(INPUT_POST, 'normal_fee', FILTER_VALIDATE_INT);
    $renewal_fee = filter_input(INPUT_POST, 'renewal_fee', FILTER_VALIDATE_INT);

    if (empty($plan) || empty($course_type) || !$normal_fee || !$renewal_fee) {
        $errors[] = "All fields are required and fees must be valid numbers.";
    }

    if (empty($errors)) {
        if ($fee_id > 0) { // Update
            $sql = "UPDATE course_fees SET plan = ?, course_type = ?, normal_fee = ?, renewal_fee = ? WHERE id = ? AND pool_id = ?";
            $stmt = $conn->prepare($sql);
            $stmt->bind_param("ssiiii", $plan, $course_type, $normal_fee, $renewal_fee, $fee_id, $pool_id);
            $success_msg = "Fee structure updated successfully.";
        } else { // Add
            $sql = "INSERT INTO course_fees (pool_id, plan, course_type, normal_fee, renewal_fee) VALUES (?, ?, ?, ?, ?)";
            $stmt = $conn->prepare($sql);
            $stmt->bind_param("issii", $pool_id, $plan, $course_type, $normal_fee, $renewal_fee);
            $success_msg = "New fee structure added successfully.";
        }

        if ($stmt->execute()) {
            $_SESSION['success_message'] = $success_msg;
            header("Location: course_fees.php");
            exit();
        } else {
            $errors[] = "Database operation failed: " . $stmt->error;
        }
        $stmt->close();
    }
}

// --- Handle EDIT request (Fetch data to pre-fill the form) ---
if (isset($_GET['edit_id'])) {
    $edit_id = (int)$_GET['edit_id'];
    $sql = "SELECT * FROM course_fees WHERE id = ? AND pool_id = ?";
    if ($stmt = $conn->prepare($sql)) {
        $stmt->bind_param("ii", $edit_id, $pool_id);
        $stmt->execute();
        $result = $stmt->get_result();
        if ($fee_data = $result->fetch_assoc()) {
            $edit_mode = true;
            extract($fee_data); // Extracts id, plan, course_type, etc. into variables
            $fee_id = $id;
        }
        $stmt->close();
    }
}

// --- Fetch all fees for display in the table ---
$fees = [];
$sql = "SELECT * FROM course_fees WHERE pool_id = ? ORDER BY course_type, plan";
if ($stmt = $conn->prepare($sql)) {
    $stmt->bind_param("i", $pool_id);
    $stmt->execute();
    $result = $stmt->get_result();
    $fees = $result->fetch_all(MYSQLI_ASSOC);
    $stmt->close();
}
$conn->close();
?>

<div class="content-wrapper">
    <section class="content-header">
        <div class="container-fluid">
            <h1>Manage Course Fees</h1>
        </div>
    </section>

    <section class="content">
        <div class="container-fluid">
            <div class="card card-primary">
                <div class="card-header">
                    <h3 class="card-title"><?php echo $edit_mode ? 'Edit Fee Structure' : 'Add New Fee Structure'; ?></h3>
                </div>
                <form action="course_fees.php" method="post">
                    <input type="hidden" name="fee_id" value="<?php echo htmlspecialchars($fee_id); ?>">
                    <div class="card-body">
                        <?php if (!empty($errors)): ?>
                            <div class="alert alert-danger">
                                <ul><?php foreach ($errors as $error) echo "<li>" . htmlspecialchars($error) . "</li>"; ?></ul>
                            </div>
                        <?php endif; ?>
                        <div class="row">
                            <div class="col-md-3 form-group">
                                <label>Plan</label>
                                <select name="plan" class="form-control" required>
                                    <option value="">Select Plan</option>
                                    <option value="1 Month" <?php if ($plan === '1 Month') echo 'selected'; ?>>1 Month</option>
                                    <option value="3 Month" <?php if ($plan === '3 Month') echo 'selected'; ?>>3 Months</option>
                                    <option value="6 Month" <?php if ($plan === '6 Month') echo 'selected'; ?>>6 Months</option>
                                    <option value="1 Year" <?php if ($plan === '1 Year') echo 'selected'; ?>>1 Year</option>
                                </select>
                            </div>
                            <div class="col-md-3 form-group">
                                <label>Course Type</label>
                                <select name="course_type" class="form-control" required>
                                    <option value="">Select Type</option>
                                    <option value="Swimmer" <?php if ($course_type === 'Swimmer') echo 'selected'; ?>>Swimmer</option>
                                    <option value="Non Swimmer" <?php if ($course_type === 'Non Swimmer') echo 'selected'; ?>>Non Swimmer</option>
                                </select>
                            </div>
                            <div class="col-md-3 form-group">
                                <label>Normal Fee (₹)</label>
                                <input type="number" name="normal_fee" class="form-control" value="<?php echo htmlspecialchars($normal_fee); ?>" required>
                            </div>
                            <div class="col-md-3 form-group">
                                <label>Renewal Fee (₹)</label>
                                <input type="number" name="renewal_fee" class="form-control" value="<?php echo htmlspecialchars($renewal_fee); ?>" required>
                            </div>
                        </div>
                    </div>
                    <div class="card-footer">
                        <button type="submit" name="submit_fee" class="btn btn-primary"><?php echo $edit_mode ? 'Update Fee' : 'Add Fee'; ?></button>
                        <?php if ($edit_mode): ?>
                            <a href="course_fees.php" class="btn btn-secondary">Cancel Edit</a>
                        <?php endif; ?>
                    </div>
                </form>
            </div>

            <div class="card">
                <div class="card-header">
                    <h3 class="card-title">Current Fee Structures</h3>
                </div>
                <div class="card-body">
                    <?php if (isset($_SESSION['success_message'])): ?>
                        <div class="alert alert-success"><?php echo $_SESSION['success_message'];
                                                            unset($_SESSION['success_message']); ?></div>
                    <?php endif; ?>
                    <table id="fees_table" class="table table-bordered table-striped">
                        <thead>
                            <tr>
                                <th>#</th>
                                <th>Plan</th>
                                <th>Course Type</th>
                                <th>Normal Fee</th>
                                <th>Renewal Fee</th>
                                <th>Action</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php if (empty($fees)): ?>
                                <tr>
                                    <td colspan="6" class="text-center">No fee structures found.</td>
                                </tr>
                            <?php else: ?>
                                <?php $count = 1;
                                foreach ($fees as $fee): ?>
                                    <tr>
                                        <td><?php echo $count++; ?></td>
                                        <td><?php echo htmlspecialchars($fee['plan']); ?></td>
                                        <td><?php echo htmlspecialchars($fee['course_type']); ?></td>
                                        <td>₹<?php echo htmlspecialchars(number_format($fee['normal_fee'])); ?></td>
                                        <td>₹<?php echo htmlspecialchars(number_format($fee['renewal_fee'])); ?></td>
                                        <td>
                                            <a href="course_fees.php?edit_id=<?php echo $fee['id']; ?>" class="btn btn-sm btn-info"><i class="fas fa-edit"></i> Edit</a>
                                            <form action="course_fees.php" method="post" class="d-inline" onsubmit="return confirm('Are you sure?');">
                                                <input type="hidden" name="delete_id" value="<?php echo $fee['id']; ?>">
                                                <button type="submit" class="btn btn-sm btn-danger"><i class="fas fa-trash"></i> Delete</button>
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
    </section>
</div>

<?php include '../footer.php'; ?>

<script>
    $(function() {
        $("#fees_table").DataTable({
            "responsive": true,
            "lengthChange": false,
            "autoWidth": false
        });
    });
</script>