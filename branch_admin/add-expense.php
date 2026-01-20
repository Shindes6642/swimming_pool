<?php
// add-expense.php
// Start output buffering at the very beginning of the script. This is a safeguard.
ob_start();

// Ensure session is started before using $_SESSION
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

require_once '../includes/db.php';

$pool_id = $_SESSION['pool_id'] ?? 0;
$role    = $_SESSION['role'] ?? '';
$errors  = [];

// --- Fetch Staff Context (for form + validation) ---
$staff_members = [];
$current_staff = null; // when role=staff

if ($role === 'staff') {
    // Staff: fetch ONLY the logged-in staff to (1) show name and (2) validate pool ownership
    $sid = $_SESSION['staff_id'] ?? 0;
    if (!$sid) {
        $errors[] = "Missing staff session. Please re-login.";
    } else {
        $sql_me = "SELECT id, name FROM staff WHERE id = ? AND pool_id = ?";
        $stmt_me = $conn->prepare($sql_me);
        $stmt_me->bind_param("ii", $sid, $pool_id);
        $stmt_me->execute();
        $res_me = $stmt_me->get_result();
        $current_staff = $res_me->fetch_assoc();
        $stmt_me->close();

        if (!$current_staff) {
            $errors[] = "Your staff profile was not found for this branch.";
        }
    }
} else {
    // Branch admin: fetch all staff for pool dropdown
    $sql_staff = "SELECT id, name FROM staff WHERE pool_id = ? ORDER BY name ASC";
    $stmt_staff = $conn->prepare($sql_staff);
    $stmt_staff->bind_param("i", $pool_id);
    $stmt_staff->execute();
    $result_staff = $stmt_staff->get_result();
    while ($row = $result_staff->fetch_assoc()) {
        $staff_members[] = $row;
    }
    $stmt_staff->close();
}

// --- Handle Form Submission ---
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $title       = trim($_POST['title'] ?? '');
    $description = trim($_POST['description'] ?? '');
    $amount      = filter_input(INPUT_POST, 'amount', FILTER_VALIDATE_FLOAT);
    $date        = trim($_POST['date'] ?? '');

    // Determine effective staff_id:
    if ($role === 'staff') {
        // ENFORCE: always use logged in staff id
        $effective_staff_id = (int)($_SESSION['staff_id'] ?? 0);
    } else {
        // Branch admin path: take posted value
        $effective_staff_id = (int)($_POST['staff_id'] ?? 0);
    }

    // --- Validation ---
    if ($title === '' || $amount === false || $date === '' || $effective_staff_id <= 0) {
        $errors[] = "Title, Amount, Date, and Staff Member are required.";
    }
    if ($amount !== false && $amount <= 0) {
        $errors[] = "Amount must be a positive number.";
    }

    // Validate staff belongs to this pool
    if ($effective_staff_id > 0) {
        $sql_chk = "SELECT id FROM staff WHERE id = ? AND pool_id = ?";
        $stmt_chk = $conn->prepare($sql_chk);
        $stmt_chk->bind_param("ii", $effective_staff_id, $pool_id);
        $stmt_chk->execute();
        $res_chk = $stmt_chk->get_result();
        $ok_staff = (bool) $res_chk->fetch_assoc();
        $stmt_chk->close();

        if (!$ok_staff) {
            $errors[] = "Selected staff member is invalid for this branch.";
        }
    }

    // --- Database Insertion ---
    if (empty($errors)) {
        $sql = "INSERT INTO expenses (pool_id, staff_id, title, description, amount, date) VALUES (?, ?, ?, ?, ?, ?)";
        $stmt = $conn->prepare($sql);
        $stmt->bind_param("iissds", $pool_id, $effective_staff_id, $title, $description, $amount, $date);

        if ($stmt->execute()) {
            $_SESSION['success_msg'] = "Expense '" . htmlspecialchars($title) . "' was added successfully!";
            $stmt->close();
            $conn->close();
            header("Location: manage-expenses.php");
            exit();
        } else {
            $errors[] = "Database error: Failed to add expense. Please try again.";
        }
        $stmt->close();
    }
}

// === Role-aware header + sidebar include ===
$included_files = get_included_files();
if ($role === 'staff') {
    $staff_header  = __DIR__ . '/../staff/header.php';
    $staff_sidebar = __DIR__ . '/../staff/sidebar.php';

    if (file_exists($staff_header) && !in_array($staff_header, $included_files, true)) include_once $staff_header;
    elseif (file_exists(__DIR__ . '/header.php') && !in_array(__DIR__ . '/header.php', $included_files, true)) include_once __DIR__ . '/header.php';

    if (file_exists($staff_sidebar) && !in_array($staff_sidebar, $included_files, true)) include_once $staff_sidebar;
    elseif (file_exists(__DIR__ . '/sidebar.php') && !in_array(__DIR__ . '/sidebar.php', $included_files, true)) include_once __DIR__ . '/sidebar.php';
} else {
    $branch_header  = __DIR__ . '/header.php';
    $branch_sidebar = __DIR__ . '/sidebar.php';
    if (file_exists($branch_header) && !in_array($branch_header, $included_files, true)) include_once $branch_header;
    if (file_exists($branch_sidebar) && !in_array($branch_sidebar, $included_files, true)) include_once $branch_sidebar;
}
?>

<!-- Mobile-first responsive styles -->
<style>
    /* (CSS unchanged — keeping from your original) */
    /* Mobile-first responsive design */
    @media (max-width: 768px) {
        .content-wrapper {
            margin-left: 0 !important;
            padding: 10px;
        }

        .main-sidebar {
            transform: translateX(-100%);
            transition: transform 0.3s ease;
            z-index: 1050;
        }

        .main-sidebar.show {
            transform: translateX(0);
        }

        .breadcrumb {
            flex-wrap: wrap;
            font-size: 0.875rem;
        }

        .breadcrumb-item {
            margin-bottom: 5px;
        }

        .card-title {
            font-size: 1.1rem;
        }

        .btn {
            padding: 8px 12px;
            font-size: 0.9rem;
        }

        .form-control {
            font-size: 16px;
        }

        .alert {
            margin: 10px 0;
            padding: 10px;
        }

        .col-md-6 {
            margin-bottom: 15px;
        }
    }

    .expense-card {
        border-radius: 15px;
        box-shadow: 0 8px 25px rgba(0, 0, 0, 0.1);
        border: none;
        overflow: hidden;
    }

    .expense-card .card-header {
        background: linear-gradient(135deg, #667eea 0%, #764ba2 100%);
        color: white;
        border-radius: 15px 15px 0 0;
        padding: 20px;
    }

    .expense-card .card-header h3 {
        margin: 0;
        font-weight: 600;
        font-size: 1.3rem;
    }

    .form-group label {
        font-weight: 600;
        color: #495057;
        margin-bottom: 8px;
    }

    .form-control {
        border-radius: 10px;
        border: 2px solid #e9ecef;
        transition: all 0.3s ease;
        padding: 12px 15px;
    }

    .form-control:focus {
        border-color: #667eea;
        box-shadow: 0 0 0 0.2rem rgba(102, 126, 234, 0.25);
        transform: translateY(-2px);
    }

    .btn-primary {
        background: linear-gradient(135deg, #667eea 0%, #764ba2 100%);
        border: none;
        border-radius: 10px;
        padding: 12px 30px;
        font-weight: 600;
        transition: all 0.3s ease;
    }

    .btn-primary:hover {
        transform: translateY(-2px);
        box-shadow: 0 5px 15px rgba(102, 126, 234, 0.4);
    }

    .btn-secondary {
        border-radius: 10px;
        padding: 12px 30px;
        font-weight: 600;
        transition: all 0.3s ease;
    }

    .btn-secondary:hover {
        transform: translateY(-2px);
    }

    .mobile-nav-toggle {
        display: none;
        position: fixed;
        top: 20px;
        left: 20px;
        z-index: 1060;
        background: #667eea;
        color: white;
        border: none;
        border-radius: 10px;
        padding: 10px 12px;
        font-size: 1.2rem;
    }

    @media (max-width: 768px) {
        .mobile-nav-toggle {
            display: block;
        }

        .content-header {
            margin-top: 60px;
        }
    }

    .alert {
        border-radius: 12px;
        border: none;
        font-weight: 500;
    }

    .alert-danger {
        background: linear-gradient(135deg, #ff6b6b, #ee5a52);
        color: white;
    }

    .alert-danger ul {
        margin-bottom: 0;
        padding-left: 20px;
    }

    @media (max-width: 576px) {
        .card-body {
            padding: 20px 15px;
        }

        .row {
            margin: 0 -10px;
        }

        .col-md-6 {
            padding: 0 10px;
        }
    }
</style>

<!-- Mobile navigation toggle -->
<button class="mobile-nav-toggle" onclick="toggleSidebar()">
    <i class="fas fa-bars"></i>
</button>

<div class="content-wrapper">
    <section class="content-header">
        <div class="container-fluid">
            <div class="row mb-2">
                <div class="col-sm-6">
                    <h1><i class="fas fa-plus-circle"></i> Add New Expense</h1>
                </div>
                <div class="col-sm-6">
                    <ol class="breadcrumb float-sm-right">
                        <li class="breadcrumb-item"><a href="dashboard.php">Home</a></li>
                        <li class="breadcrumb-item"><a href="manage-expenses.php">Expenses</a></li>
                        <li class="breadcrumb-item active">Add Expense</li>
                    </ol>
                </div>
            </div>
        </div>
    </section>

    <section class="content">
        <div class="container-fluid">
            <div class="card expense-card">
                <div class="card-header">
                    <h3 class="card-title"><i class="fas fa-receipt mr-2"></i> Expense Details</h3>
                </div>
                <form action="add-expense.php" method="post">
                    <div class="card-body">

                        <!-- Error Messages -->
                        <?php if (!empty($errors)): ?>
                            <div class="alert alert-danger">
                                <div class="d-flex align-items-center">
                                    <i class="fas fa-exclamation-triangle mr-2"></i>
                                    <strong>Error!</strong>
                                </div>
                                <ul class="mt-2">
                                    <?php foreach ($errors as $error): ?>
                                        <li><?php echo htmlspecialchars($error); ?></li>
                                    <?php endforeach; ?>
                                </ul>
                            </div>
                        <?php endif; ?>

                        <div class="form-group">
                            <label for="title"><i class="fas fa-tag text-primary mr-1"></i> Expense Title</label>
                            <input type="text" id="title" name="title" class="form-control"
                                placeholder="e.g., Chlorine Supply, Pool Pump Repair" required>
                        </div>

                        <div class="form-group">
                            <label for="description"><i class="fas fa-align-left text-primary mr-1"></i> Description (Optional)</label>
                            <textarea id="description" name="description" class="form-control" rows="3"
                                placeholder="Add any extra details, like vendor name or invoice number."></textarea>
                        </div>

                        <div class="row">
                            <div class="col-md-6">
                                <div class="form-group">
                                    <label for="amount"><i class="fas fa-rupee-sign text-primary mr-1"></i> Amount (₹)</label>
                                    <input type="number" id="amount" name="amount" class="form-control"
                                        step="0.01" placeholder="0.00" required>
                                </div>
                            </div>
                            <div class="col-md-6">
                                <div class="form-group">
                                    <label for="date"><i class="fas fa-calendar text-primary mr-1"></i> Date of Expense</label>
                                    <input type="date" id="date" name="date" class="form-control"
                                        value="<?php echo date('Y-m-d'); ?>" required>
                                </div>
                            </div>
                        </div>

                        <div class="form-group">
                            <label for="staff_id"><i class="fas fa-user-tie text-primary mr-1"></i> Logged By (Staff Member)</label>

                            <?php if ($role === 'staff'): ?>
                                <select id="staff_id_display" class="form-control" disabled>
                                    <option value="<?php echo (int)($current_staff['id'] ?? 0); ?>" selected>
                                        <?php echo htmlspecialchars($current_staff['name'] ?? 'Unknown Staff'); ?>
                                    </option>
                                </select>
                                <input type="hidden" name="staff_id" value="<?php echo (int)($current_staff['id'] ?? 0); ?>">
                            <?php else: ?>
                                <select id="staff_id" name="staff_id" class="form-control" required>
                                    <option value="" disabled selected>-- Select Staff --</option>
                                    <?php foreach ($staff_members as $staff): ?>
                                        <option value="<?php echo (int)$staff['id']; ?>">
                                            <?php echo htmlspecialchars($staff['name']); ?>
                                        </option>
                                    <?php endforeach; ?>
                                </select>
                            <?php endif; ?>
                        </div>
                    </div>

                    <div class="card-footer bg-light">
                        <div class="d-flex flex-column flex-sm-row justify-content-between align-items-center">
                            <button type="submit" class="btn btn-primary mb-2 mb-sm-0"><i class="fas fa-save mr-1"></i> Save Expense</button>
                            <a href="manage-expenses.php" class="btn btn-secondary"><i class="fas fa-times mr-1"></i> Cancel</a>
                        </div>
                    </div>
                </form>
            </div>
        </div>
    </section>
</div>

<script>
    function toggleSidebar() {
        const sidebar = document.querySelector('.main-sidebar');
        sidebar.classList.toggle('show');
    }
    document.addEventListener('click', function(event) {
        const sidebar = document.querySelector('.main-sidebar');
        const toggle = document.querySelector('.mobile-nav-toggle');
        if (window.innerWidth <= 768 &&
            !sidebar.contains(event.target) &&
            !toggle.contains(event.target) &&
            sidebar.classList.contains('show')) {
            sidebar.classList.remove('show');
        }
    });
    window.addEventListener('resize', function() {
        if (window.innerWidth > 768) {
            document.querySelector('.main-sidebar').classList.remove('show');
        }
    });
</script>

<?php
// Close DB connection
if (isset($conn) && $conn instanceof mysqli && !$conn->connect_error) {
    $conn->close();
}
ob_end_flush();

// === Role-aware footer include ===
if ($role === 'staff') {
    $staff_footer = __DIR__ . '/../staff/footer.php';
    if (file_exists($staff_footer)) include_once $staff_footer;
    else {
        $branch_footer = __DIR__ . '/footer.php';
        if (file_exists($branch_footer)) include_once $branch_footer;
    }
} else {
    $branch_footer = __DIR__ . '/footer.php';
    if (file_exists($branch_footer)) include_once $branch_footer;
}
?>