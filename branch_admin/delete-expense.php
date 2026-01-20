<?php
// Start output buffering
ob_start();

// Standard includes for the admin panel
include 'header.php';
include 'sidebar.php';
require_once '../includes/db.php';

$pool_id = $_SESSION['pool_id'];
$expense_id = isset($_GET['id']) ? (int)$_GET['id'] : 0;
$expense = null;

// Redirect if no valid ID is provided
if ($expense_id === 0) {
    $_SESSION['error_msg'] = "Invalid expense ID provided.";
    header("Location: manage-expenses.php");
    exit();
}

// --- Handle Form Submission for Deletion ---
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['confirm_delete'])) {
    $sql = "DELETE FROM expenses WHERE id = ? AND pool_id = ?";
    $stmt = $conn->prepare($sql);
    $stmt->bind_param("ii", $expense_id, $pool_id);

    if ($stmt->execute()) {
        $_SESSION['success_msg'] = "Expense record was deleted successfully!";
    } else {
        $_SESSION['error_msg'] = "Database error: Failed to delete expense.";
    }
    $stmt->close();
    header("Location: manage-expenses.php");
    exit();
}

// --- Fetch Expense Data to Display for Confirmation ---
$sql_fetch = "SELECT title, amount, date FROM expenses WHERE id = ? AND pool_id = ?";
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
$conn->close();
?>

<div class="content-wrapper">
    <section class="content-header">
        <div class="container-fluid">
            <div class="row mb-2">
                <div class="col-sm-6">
                    <h1><i class="fas fa-trash-alt"></i> Delete Expense</h1>
                </div>
                <div class="col-sm-6">
                    <ol class="breadcrumb float-sm-right">
                        <li class="breadcrumb-item"><a href="dashboard.php">Home</a></li>
                        <li class="breadcrumb-item"><a href="manage-expenses.php">Expenses</a></li>
                        <li class="breadcrumb-item active">Delete Expense</li>
                    </ol>
                </div>
            </div>
        </div>
    </section>

    <section class="content">
        <div class="container-fluid">
            <div class="card card-danger">
                <div class="card-header">
                    <h3 class="card-title">Confirm Deletion</h3>
                </div>
                <div class="card-body">
                    <h4 class="text-center">Are you sure you want to permanently delete this expense?</h4>
                    <p class="text-center text-muted">This action cannot be undone.</p>

                    <div class="text-center my-4">
                        <p><strong>Title:</strong> <?php echo htmlspecialchars($expense['title']); ?></p>
                        <p><strong>Amount:</strong> ₹<?php echo number_format($expense['amount'], 2); ?></p>
                        <p><strong>Date:</strong> <?php echo date('d F, Y', strtotime($expense['date'])); ?></p>
                    </div>

                    <form action="delete-expense.php?id=<?php echo $expense_id; ?>" method="post" class="text-center">
                        <a href="manage-expenses.php" class="btn btn-secondary btn-lg mr-2">Cancel</a>
                        <button type="submit" name="confirm_delete" class="btn btn-danger btn-lg"><i class="fas fa-trash-alt"></i> Yes, Delete</button>
                    </form>
                </div>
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