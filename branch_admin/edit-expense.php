<?php
// Start output buffering
ob_start();

// Standard includes for the admin panel
include 'header.php';

// Ensure session is started before accessing $_SESSION
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

// --- FIX: role-aware sidebar include to avoid duplicate/overlapping sidebars ---
if (!empty($_SESSION['role']) && $_SESSION['role'] === 'staff') {
    $staffSidebar = __DIR__ . '/../staff/sidebar.php';
    if (file_exists($staffSidebar)) {
        include_once $staffSidebar;
    } else {
        include 'sidebar.php';
    }
} else {
    include 'sidebar.php';
}
// --- END FIX ---

require_once '../includes/db.php';

$pool_id = $_SESSION['pool_id'] ?? 0;
$errors = [];
$expense_id = isset($_GET['id']) ? (int)$_GET['id'] : 0;
$expense = null;

// Redirect if no valid ID is provided
if ($expense_id === 0) {
    $_SESSION['error_msg'] = "Invalid expense ID provided.";
    header("Location: manage-expenses.php");
    exit();
}

// --- Handle Form Submission ---
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $title = trim($_POST['title']);
    $description = trim($_POST['description']);
    $amount = filter_input(INPUT_POST, 'amount', FILTER_VALIDATE_FLOAT);
    $date = trim($_POST['date']);
    $staff_id = (int)$_POST['staff_id'];

    // --- Validation ---
    if (empty($title) || $amount === false || empty($date) || empty($staff_id)) {
        $errors[] = "Title, Amount, Date, and Staff Member are required.";
    }
    if ($amount <= 0) {
        $errors[] = "Amount must be a positive number.";
    }

    // --- Database Update ---
    if (empty($errors)) {
        $sql = "UPDATE expenses SET staff_id = ?, title = ?, description = ?, amount = ?, date = ? WHERE id = ? AND pool_id = ?";
        $stmt = $conn->prepare($sql);
        $stmt->bind_param("issdsii", $staff_id, $title, $description, $amount, $date, $expense_id, $pool_id);

        if ($stmt->execute()) {
            $_SESSION['success_msg'] = "Expense '" . htmlspecialchars($title) . "' was updated successfully!";
            header("Location: manage-expenses.php");
            exit();
        } else {
            $errors[] = "Database error: Failed to update expense.";
        }
        $stmt->close();
    }
}

// --- Fetch Existing Expense Data for Form ---
$sql_fetch = "SELECT * FROM expenses WHERE id = ? AND pool_id = ?";
$stmt_fetch = $conn->prepare($sql_fetch);
$stmt_fetch->bind_param("ii", $expense_id, $pool_id);
$stmt_fetch->execute();
$result = $stmt_fetch->get_result();
if ($result->num_rows === 1) {
    $expense = $result->fetch_assoc();
} else {
    // If expense not found or doesn't belong to the pool, redirect
    $_SESSION['error_msg'] = "Expense not found.";
    header("Location: manage-expenses.php");
    exit();
}
$stmt_fetch->close();

// --- Fetch Staff Members for Dropdown ---
$staff_members = [];
$sql_staff = "SELECT id, name FROM staff WHERE pool_id = ?";
$stmt_staff = $conn->prepare($sql_staff);
$stmt_staff->bind_param("i", $pool_id);
$stmt_staff->execute();
$result_staff = $stmt_staff->get_result();
while ($row = $result_staff->fetch_assoc()) {
    $staff_members[] = $row;
}
$stmt_staff->close();
$conn->close();
?>

<div class="content-wrapper">
    <section class="content-header">
        <div class="container-fluid">
            <div class="row mb-2">
                <div class="col-sm-6">
                    <h1><i class="fas fa-edit"></i> Edit Expense</h1>
                </div>
                <div class="col-sm-6">
                    <ol class="breadcrumb float-sm-right">
                        <li class="breadcrumb-item"><a href="dashboard.php">Home</a></li>
                        <li class="breadcrumb-item"><a href="manage-expenses.php">Expenses</a></li>
                        <li class="breadcrumb-item active">Edit Expense</li>
                    </ol>
                </div>
            </div>
        </div>
    </section>

    <section class="content">
        <div class="container-fluid">
            <div class="card card-primary">
                <div class="card-header">
                    <h3 class="card-title">Update Expense Details</h3>
                </div>
                <form action="edit-expense.php?id=<?php echo $expense_id; ?>" method="post">
                    <div class="card-body">

                        <!-- Display Error Messages -->
                        <?php if (!empty($errors)): ?>
                            <div class="alert alert-danger">
                                <strong>Error!</strong>
                                <ul><?php foreach ($errors as $error) echo "<li>" . htmlspecialchars($error) . "</li>"; ?></ul>
                            </div>
                        <?php endif; ?>

                        <div class="form-group">
                            <label for="title">Expense Title</label>
                            <input type="text" id="title" name="title" class="form-control" value="<?php echo htmlspecialchars($expense['title']); ?>" required>
                        </div>
                        <div class="form-group">
                            <label for="description">Description (Optional)</label>
                            <textarea id="description" name="description" class="form-control" rows="3"><?php echo htmlspecialchars($expense['description']); ?></textarea>
                        </div>
                        <div class="row">
                            <div class="col-md-6">
                                <div class="form-group">
                                    <label for="amount">Amount (₹)</label>
                                    <input type="number" id="amount" name="amount" class="form-control" step="0.01" value="<?php echo htmlspecialchars($expense['amount']); ?>" required>
                                </div>
                            </div>
                            <div class="col-md-6">
                                <div class="form-group">
                                    <label for="date">Date of Expense</label>
                                    <input type="date" id="date" name="date" class="form-control" value="<?php echo htmlspecialchars($expense['date']); ?>" required>
                                </div>
                            </div>
                        </div>
                        <div class="form-group">
                            <label for="staff_id">Logged By (Staff Member)</label>
                            <select id="staff_id" name="staff_id" class="form-control" required>
                                <option value="" disabled>-- Select Staff --</option>
                                <?php foreach ($staff_members as $staff): ?>
                                    <option value="<?php echo $staff['id']; ?>" <?php if ($staff['id'] == $expense['staff_id']) echo 'selected'; ?>>
                                        <?php echo htmlspecialchars($staff['name']); ?>
                                    </option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                    </div>
                    <div class="card-footer">
                        <button type="submit" class="btn btn-primary"><i class="fas fa-save"></i> Update Expense</button>
                        <a href="manage-expenses.php" class="btn btn-secondary">Cancel</a>
                    </div>
                </form>
            </div>
        </div>
    </section>
</div>

<?php
// === role-aware footer include (replace existing footer include) ===
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

if (!empty($_SESSION['role']) && $_SESSION['role'] === 'staff') {
    $staff_footer = __DIR__ . '/../staff/footer.php';
    if (file_exists($staff_footer)) {
        include_once $staff_footer;
    } else {
        // fallback to branch footer if staff footer is missing
        $branch_footer = __DIR__ . '/footer.php';
        if (file_exists($branch_footer)) include_once $branch_footer;
    }
} else {
    $branch_footer = __DIR__ . '/footer.php';
    if (file_exists($branch_footer)) include_once $branch_footer;
}
ob_end_flush();
?>
