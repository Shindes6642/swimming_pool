<?php
// branch_admin/manage-expenses.php
// Manage Expenses — responsive improvements (no functionality changed)

// Start session (ensure session active before reading $_SESSION)
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

// Standard includes for the admin panel
include 'header.php';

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

// --- Fetch Data for Display ---

// Fetch all expenses for the current pool, joining with the staff table to get the staff member's name
$expenses = [];
$sql = "SELECT e.*, s.name as staff_name FROM expenses e LEFT JOIN staff s ON e.staff_id = s.id WHERE e.pool_id = ? ORDER BY e.date DESC";
$stmt = $conn->prepare($sql);
if ($stmt) {
    $stmt->bind_param("i", $pool_id);
    $stmt->execute();
    $result = $stmt->get_result();
    while ($row = $result->fetch_assoc()) {
        $expenses[] = $row;
    }
    $stmt->close();
}

// Calculate total expenses for the current month for the summary card
$current_month_total = 0;
$current_month_sql = "SELECT SUM(amount) as total FROM expenses WHERE pool_id = ? AND MONTH(date) = MONTH(CURDATE()) AND YEAR(date) = YEAR(CURDATE())";
$stmt_month = $conn->prepare($current_month_sql);
if ($stmt_month) {
    $stmt_month->bind_param("i", $pool_id);
    $stmt_month->execute();
    $current_month_total = $stmt_month->get_result()->fetch_assoc()['total'] ?? 0;
    $stmt_month->close();
}

$conn->close();
?>

<!-- Responsive Styles for Manage Expenses -->
<style>
    /* Base container constraints */
    .content-wrapper {
        box-sizing: border-box;
        max-width: 1200px;
        margin: 0 auto;
        width: 100%;
        padding: 20px;
    }

    /* Summary card */
    .expense-header-card {
        background: linear-gradient(135deg, #17a2b8 0%, #28a745 100%);
        color: white;
        border-radius: 1rem;
        position: relative;
        overflow: hidden;
    }

    .expense-header-card .icon {
        font-size: 4.5rem;
        position: absolute;
        top: 50%;
        right: 18px;
        transform: translateY(-50%);
        opacity: 0.18;
        transition: transform 0.3s ease;
    }

    .expense-header-card:hover .icon {
        transform: translateY(-50%) scale(1.05);
    }

    .expense-title {
        font-weight: 600;
    }

    .expense-description {
        font-size: 0.9rem;
        color: #e6f7f1;
    }

    .expense-amount {
        font-size: 1.2rem;
        font-weight: 700;
    }

    /* Table tweaks */
    .table thead th {
        white-space: nowrap;
    }

    .table td,
    .table th {
        vertical-align: middle;
    }

    .table td .expense-title {
        font-weight: 600;
        color: #333;
    }

    .table td .expense-description {
        color: #6c757d;
        font-size: 0.9rem;
    }

    .table-responsive {
        overflow-x: auto;
        -webkit-overflow-scrolling: touch;
    }

    /* Action buttons grouping */
    .action-btn-group .btn {
        margin-right: 6px;
        margin-bottom: 4px;
    }

    .action-btn-group .btn i {
        margin-right: 6px;
    }

    /* Small screens: stack layout and make UI touch-friendly */
    @media (max-width: 768px) {
        .content-wrapper {
            padding: 12px;
        }

        .expense-header-card .icon {
            font-size: 3.2rem;
            right: 12px;
            opacity: 0.12;
        }

        /* Stack the card header elements */
        .expense-header-card .card-body {
            padding: 16px;
        }

        .expense-header-card h2 {
            font-size: 1.1rem;
            margin-bottom: 6px;
        }

        .expense-header-card .display-4 {
            font-size: 1.6rem;
            margin-bottom: 6px;
        }

        /* Table: allow horizontal scroll, reduce padding */
        .table td,
        .table th {
            padding: 10px 8px;
            font-size: 0.95rem;
        }

        .table thead th {
            font-size: 0.85rem;
        }

        /* Actions become full-width buttons for easier tapping */
        .action-btn-group {
            display: flex;
            flex-direction: column;
        }

        .action-btn-group .btn {
            width: 100%;
            margin-right: 0;
            margin-bottom: 8px;
        }

        /* Forms and inputs */
        .card .form-control {
            font-size: 0.95rem;
            padding: 0.5rem 0.6rem;
        }

        /* Breadcrumb smaller */
        .breadcrumb {
            font-size: 0.85rem;
        }

        /* Card-tools: move Add button to top of card in mobile */
        .card .card-tools {
            display: block;
            margin-top: 8px;
        }

        .card .card-tools .btn {
            width: 100%;
            box-sizing: border-box;
        }
    }

    /* Medium screens: comfortable spacing */
    @media (max-width: 992px) {
        .expense-header-card .icon {
            font-size: 3.8rem;
        }
    }

    /* Hover and interaction polish */
    .table-hover tbody tr:hover {
        background-color: #f6fbff;
    }

    .action-btn-group .btn:hover {
        transform: translateY(-2px);
        transition: transform 0.15s ease;
    }

    /* Keep wide layout safe (prevent overflow) */
    html,
    body {
        overflow-x: hidden;
    }
</style>

<div class="content-wrapper">
    <section class="content-header">
        <div class="container-fluid" style="max-width:1200px;">
            <div class="row mb-2">
                <div class="col-sm-6">
                    <h1><i class="fas fa-file-invoice-dollar"></i> Manage Expenses</h1>
                </div>
                <div class="col-sm-6">
                    <ol class="breadcrumb float-sm-right" style="background:transparent;border:none;padding:0;margin:0;">
                        <li class="breadcrumb-item"><a href="dashboard.php">Home</a></li>
                        <li class="breadcrumb-item active">Expenses</li>
                    </ol>
                </div>
            </div>
        </div>
    </section>

    <section class="content">
        <div class="container-fluid" style="max-width:1200px;">

            <!-- Display Session Messages for success/error after redirects -->
            <?php if (isset($_SESSION['success_msg'])): ?>
                <div class="alert alert-success alert-dismissible fade show" role="alert">
                    <?php echo htmlspecialchars($_SESSION['success_msg']);
                    unset($_SESSION['success_msg']); ?>
                    <button type="button" class="close" data-dismiss="alert" aria-label="Close"><span aria-hidden="true">&times;</span></button>
                </div>
            <?php endif; ?>
            <?php if (isset($_SESSION['error_msg'])): ?>
                <div class="alert alert-danger alert-dismissible fade show" role="alert">
                    <?php echo htmlspecialchars($_SESSION['error_msg']);
                    unset($_SESSION['error_msg']); ?>
                    <button type="button" class="close" data-dismiss="alert" aria-label="Close"><span aria-hidden="true">&times;</span></button>
                </div>
            <?php endif; ?>

            <!-- Summary Card -->
            <div class="row">
                <div class="col-12">
                    <div class="card expense-header-card p-3 mb-4">
                        <div class="card-body">
                            <h2 class="card-title">This Month's Expenses</h2>
                            <h1 class="display-4 font-weight-bold">₹<?php echo number_format($current_month_total, 2); ?></h1>
                            <p class="card-text">Total expenses recorded for <?php echo date('F, Y'); ?>.</p>
                            <i class="fas fa-tint icon" aria-hidden="true"></i>
                        </div>
                    </div>
                </div>
            </div>

            <!-- Expenses Table Card -->
            <div class="card">
                <div class="card-header d-flex flex-column flex-md-row align-items-start align-items-md-center justify-content-between">
                    <h3 class="card-title">Expense History</h3>
                    <div class="card-tools" style="margin-top:8px;">
                        <a href="add-expense.php" class="btn btn-primary">
                            <i class="fas fa-plus"></i> Add New Expense
                        </a>
                    </div>
                </div>

                <div class="card-body">
                    <div class="table-responsive">
                        <table id="expensesTable" class="table table-bordered table-hover" style="min-width:720px;">
                            <thead>
                                <tr>
                                    <th style="width:120px;">Date</th>
                                    <th>Title & Description</th>
                                    <th style="width:120px;text-align:right;">Amount (₹)</th>
                                    <th style="width:140px;">Logged By</th>
                                    <th style="width:160px;">Actions</th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php foreach ($expenses as $expense): ?>
                                    <tr>
                                        <td><?php echo date('d M, Y', strtotime($expense['date'])); ?></td>
                                        <td>
                                            <div class="expense-title"><?php echo htmlspecialchars($expense['title']); ?></div>
                                            <div class="expense-description"><?php echo htmlspecialchars($expense['description']); ?></div>
                                        </td>
                                        <td class="expense-amount text-right"><?php echo number_format($expense['amount'], 2); ?></td>
                                        <td><?php echo htmlspecialchars($expense['staff_name'] ?? 'N/A'); ?></td>
                                        <td class="action-btn-group">
                                            <a href="edit-expense.php?id=<?php echo $expense['id']; ?>" class="btn btn-info btn-sm">
                                                <i class="fas fa-pencil-alt"></i> Edit
                                            </a>
                                            <a href="delete-expense.php?id=<?php echo $expense['id']; ?>" class="btn btn-danger btn-sm" onclick="return confirm('Are you sure you want to delete this expense?');">
                                                <i class="fas fa-trash-alt"></i> Delete
                                            </a>
                                        </td>
                                    </tr>
                                <?php endforeach; ?>
                                <?php if (empty($expenses)): ?>
                                    <tr>
                                        <td colspan="5" class="text-center text-muted">No expenses recorded yet.</td>
                                    </tr>
                                <?php endif; ?>
                            </tbody>
                        </table>
                    </div>
                </div>
            </div>

            <!-- Report Generation Panel -->
            <div class="card card-secondary mt-3">
                <div class="card-header">
                    <h3 class="card-title"><i class="fas fa-file-pdf"></i> Generate Expense Report</h3>
                </div>
                <div class="card-body">
                    <form action="generate_expense_report.php" method="POST" target="_blank" class="row g-2">
                        <div class="col-12 col-md-5 form-group">
                            <label>Start Date</label>
                            <input type="date" name="start_date" class="form-control" required>
                        </div>
                        <div class="col-12 col-md-5 form-group">
                            <label>End Date</label>
                            <input type="date" name="end_date" class="form-control" required>
                        </div>
                        <div class="col-12 col-md-2 form-group d-flex align-items-end">
                            <button type="submit" class="btn btn-secondary btn-block"><i class="fas fa-cogs"></i> Generate</button>
                        </div>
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
?>

<!-- JavaScript for DataTables -->
<script>
    (function() {
        // Initialize DataTable once DOM is ready
        document.addEventListener('DOMContentLoaded', function() {
            if (typeof $ === 'undefined' || !$.fn.DataTable) {
                // If jQuery/DataTables not loaded yet, try again shortly (defensive)
                setTimeout(initTable, 200);
            } else {
                initTable();
            }
        });

        function initTable() {
            try {
                $('#expensesTable').DataTable({
                    "order": [
                        [0, "desc"]
                    ],
                    "pageLength": 10,
                    "lengthMenu": [10, 25, 50, 100],
                    // Keep responsive behaviour to allow horizontal scroll on small screens
                    "responsive": false,
                    "autoWidth": false
                });
            } catch (e) {
                console.warn('DataTables init failed', e);
            }
        }
    })();
</script>