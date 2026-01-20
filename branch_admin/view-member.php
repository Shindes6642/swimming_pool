<?php
// branch_admin/view-member.php
// Member profile & payment page — responsive version
// Keeps original functionality; adds role-aware layout includes and prevents double-including sidebars.

// Basic bootstrap: config and session
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}
require_once __DIR__ . '/../config.php';

// Include DB connection early (used by processing code below)
require_once __DIR__ . '/../includes/db.php';

// ROLE-AWARE HEADER + SIDEBAR (staff -> staff header/sidebar; branch_admin -> branch header/sidebar)
// --- Prevent double-including a sidebar when a header already included it by checking get_included_files() ---
$included = get_included_files();

if (!empty($_SESSION['role']) && $_SESSION['role'] === 'staff') {
    $staff_header  = __DIR__ . '/../staff/header.php';
    $staff_sidebar = __DIR__ . '/../staff/sidebar.php';

    if (file_exists($staff_header)) {
        include_once $staff_header;
        // refresh included list after include
        $included = get_included_files();
    } else {
        // fallback to branch header (defensive)
        if (file_exists(__DIR__ . '/header.php')) {
            include_once __DIR__ . '/header.php';
            $included = get_included_files();
        }
    }

    // Include staff sidebar only if it wasn't already included by the header
    if (file_exists($staff_sidebar) && !in_array($staff_sidebar, $included, true)) {
        include_once $staff_sidebar;
        $included = get_included_files();
    }
} else {
    // branch admin layout
    $branch_header = __DIR__ . '/header.php';
    $branch_sidebar = __DIR__ . '/sidebar.php';

    if (file_exists($branch_header)) {
        include_once $branch_header;
        $included = get_included_files();
    }

    // Include branch sidebar only if not already included by the header
    if (file_exists($branch_sidebar) && !in_array($branch_sidebar, $included, true)) {
        include_once $branch_sidebar;
        $included = get_included_files();
    }
}

// --- Page logic (unchanged functionality) ---

$pool_id = (int)($_SESSION['pool_id'] ?? 0);
$member_id_pk = isset($_GET['id']) ? (int)$_GET['id'] : 0;

// Redirect if no ID is provided
if ($member_id_pk === 0) {
    header("Location: manage-members.php");
    exit();
}

// Initialize variables for messages
$success_msg = "";
$errors = [];

/**
 * Helpers: create receipts table, alter members table columns if missing
 */
function createReceiptsTableIfNotExists($conn)
{
    $sql = "CREATE TABLE IF NOT EXISTS `receipts` (
      `id` int(11) NOT NULL AUTO_INCREMENT,
      `member_id` varchar(50) NOT NULL,
      `pool_id` int(11) NOT NULL,
      `receipt_no` varchar(50) NOT NULL,
      `type` varchar(50) NOT NULL,
      `paid_fee` int(11) NOT NULL,
      `plan` varchar(100) NOT NULL,
      `payment_method` varchar(50) DEFAULT 'cash',
      `paid_cash` int(11) DEFAULT 0,
      `paid_online` int(11) DEFAULT 0,
      `date` timestamp NOT NULL DEFAULT CURRENT_TIMESTAMP,
      PRIMARY KEY (`id`)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4";
    return $conn->query($sql);
}

function ensureMembersColumns($conn)
{
    $result = $conn->query("SHOW COLUMNS FROM members LIKE 'paid_cash'");
    $has_paid_cash = $result && $result->num_rows > 0;

    $result2 = $conn->query("SHOW COLUMNS FROM members LIKE 'paid_online'");
    $has_paid_online = $result2 && $result2->num_rows > 0;

    if (!$has_paid_cash) {
        $conn->query("ALTER TABLE `members` ADD COLUMN `paid_cash` int(11) DEFAULT 0");
    }
    if (!$has_paid_online) {
        $conn->query("ALTER TABLE `members` ADD COLUMN `paid_online` int(11) DEFAULT 0");
    }
}

// Create receipts table and ensure members columns
createReceiptsTableIfNotExists($conn);
ensureMembersColumns($conn);

// --- PROCESS PAY DUE FORM SUBMISSION ---
if ($_SERVER["REQUEST_METHOD"] == "POST" && isset($_POST['pay_due'])) {

    $payment_method = trim($_POST['payment_method'] ?? '');
    $paid_cash = filter_input(INPUT_POST, 'paid_cash', FILTER_VALIDATE_INT, ["options" => ["default" => 0]]);
    $paid_online = filter_input(INPUT_POST, 'paid_online', FILTER_VALIDATE_INT, ["options" => ["default" => 0]]);
    $paid_cash = $paid_cash ?? 0;
    $paid_online = $paid_online ?? 0;
    $total_paid_now = $paid_cash + $paid_online;

    if ($total_paid_now <= 0) {
        $errors[] = "Payment amount must be greater than 0.";
    }

    if (empty($errors)) {
        $conn->begin_transaction();
        try {
            // Get current member data
            $stmt_current = $conn->prepare("SELECT paid_fee, remaining_fee, paid_cash, paid_online, member_id FROM members WHERE id = ? AND pool_id = ?");
            if (!$stmt_current) throw new Exception("Database error: " . $conn->error);
            $stmt_current->bind_param("ii", $member_id_pk, $pool_id);
            $stmt_current->execute();
            $current_member = $stmt_current->get_result()->fetch_assoc();
            $stmt_current->close();

            if (!$current_member) throw new Exception("Member not found.");

            if ($total_paid_now > $current_member['remaining_fee']) {
                throw new Exception("Payment amount cannot exceed remaining fee.");
            }

            // Calculate new values
            $new_paid_fee = $current_member['paid_fee'] + $total_paid_now;
            $new_remaining_fee = $current_member['remaining_fee'] - $total_paid_now;
            $new_paid_cash = ($current_member['paid_cash'] ?? 0) + $paid_cash;
            $new_paid_online = ($current_member['paid_online'] ?? 0) + $paid_online;

            // Update member's payment record
            $stmt_update = $conn->prepare("UPDATE members SET paid_fee = ?, remaining_fee = ?, paid_cash = ?, paid_online = ? WHERE id = ? AND pool_id = ?");
            if (!$stmt_update) throw new Exception("Failed to prepare update statement: " . $conn->error);
            $stmt_update->bind_param("iiiiii", $new_paid_fee, $new_remaining_fee, $new_paid_cash, $new_paid_online, $member_id_pk, $pool_id);
            if (!$stmt_update->execute()) throw new Exception("Failed to execute update: " . $stmt_update->error);
            $stmt_update->close();

            // Receipt number - next id per pool
            $stmt_receipt = $conn->prepare("SELECT MAX(id) as max_id FROM receipts WHERE pool_id = ?");
            $next_receipt_id = 1;
            if ($stmt_receipt) {
                $stmt_receipt->bind_param("i", $pool_id);
                $stmt_receipt->execute();
                $receipt_result = $stmt_receipt->get_result();
                $next_receipt_id = ($receipt_result->fetch_assoc()['max_id'] ?? 0) + 1;
                $stmt_receipt->close();
            }

            $receipt_no = 'RCPT-' . $next_receipt_id;

            // Insert receipt
            $insert_receipt_sql = "INSERT INTO receipts (member_id, pool_id, receipt_no, type, paid_fee, plan, payment_method, paid_cash, paid_online) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)";
            $stmt_insert = $conn->prepare($insert_receipt_sql);
            if ($stmt_insert) {
                // types: s=string, i=int
                $type = 'due_payment';
                $plan = 'Due Payment';
                $stmt_insert->bind_param("sisisssii", $current_member['member_id'], $pool_id, $receipt_no, $type, $total_paid_now, $plan, $payment_method, $paid_cash, $paid_online);
                if (!$stmt_insert->execute()) throw new Exception("Failed to create receipt: " . $stmt_insert->error);
                $stmt_insert->close();
            } else {
                throw new Exception("Failed to prepare receipt statement: " . $conn->error);
            }

            // Insert into payment_history
            $ph_sql = "INSERT INTO payment_history (pool_id, member_pk_id, member_id, payment_type, amount_paid, payment_method, paid_cash, paid_online, description, receipt_no, payment_date) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, NOW())";
            $ph_stmt = $conn->prepare($ph_sql);
            if ($ph_stmt) {
                $payment_type_ph = 'Due Payment';
                $description_ph = 'Collected via due payment form';
                $member_id_str = $current_member['member_id'];
                $ph_stmt->bind_param("iissississ", $pool_id, $member_id_pk, $member_id_str, $payment_type_ph, $total_paid_now, $payment_method, $paid_cash, $paid_online, $description_ph, $receipt_no);
                if (!$ph_stmt->execute()) throw new Exception("Failed to insert into payment_history: " . $ph_stmt->error);
                $ph_stmt->close();
            } else {
                throw new Exception("Failed to prepare payment_history insert: " . $conn->error);
            }

            $conn->commit();
            $success_msg = "Payment of ₹" . number_format($total_paid_now) . " collected successfully! Receipt No: " . $receipt_no;

            // Flash and redirect back to view-member
            $_SESSION['success_flash'] = $success_msg;
            $location = 'view-member.php?id=' . urlencode($member_id_pk);
            if (!headers_sent()) {
                header('Location: ' . $location);
                exit();
            } else {
                $safe = htmlspecialchars($location, ENT_QUOTES, 'UTF-8');
                echo "<script>window.location.replace('$safe');</script>";
                echo "<noscript><meta http-equiv='refresh' content='0;url=$safe' /></noscript>";
                exit();
            }
        } catch (Exception $e) {
            $conn->rollback();
            $errors[] = "Payment failed: " . $e->getMessage();
        }
    }
}

// Pull flash message if present
if (isset($_SESSION['success_flash'])) {
    $success_msg = $_SESSION['success_flash'];
    unset($_SESSION['success_flash']);
}

// --- Fetching member data and histories ---

$member = null;
if ($stmt_fetch = $conn->prepare("SELECT * FROM members WHERE id = ? AND pool_id = ?")) {
    $stmt_fetch->bind_param("ii", $member_id_pk, $pool_id);
    $stmt_fetch->execute();
    $result = $stmt_fetch->get_result();
    if ($result && $result->num_rows === 1) {
        $member = $result->fetch_assoc();
    } else {
        $_SESSION['error_message'] = "Member not found or permission denied.";
        header("Location: manage-members.php");
        exit();
    }
    $stmt_fetch->close();
}

// Renewal history
$renewal_history = [];
if ($stmt_renewal = $conn->prepare("SELECT * FROM renewals WHERE member_id = ? AND pool_id = ? ORDER BY start_date DESC")) {
    $stmt_renewal->bind_param("ii", $member['id'], $pool_id);
    $stmt_renewal->execute();
    $renewal_result = $stmt_renewal->get_result();
    while ($row = $renewal_result->fetch_assoc()) $renewal_history[] = $row;
    $stmt_renewal->close();
}

// Due payments (receipts)
$due_payment_history = [];
if ($stmt_due_payments = $conn->prepare("SELECT * FROM receipts WHERE member_id = ? AND pool_id = ? AND (type = 'due_payment' OR type = 'due') ORDER BY date DESC")) {
    $stmt_due_payments->bind_param("si", $member['member_id'], $pool_id);
    $stmt_due_payments->execute();
    $due_payment_result = $stmt_due_payments->get_result();
    while ($row = $due_payment_result->fetch_assoc()) $due_payment_history[] = $row;
    $stmt_due_payments->close();
}

$conn->close();

// Photo path
$photo_display_path = '../dist/img/default-avatar.png';
if (!empty($member['photo']) && file_exists(__DIR__ . '/../uploads/members/' . $member['photo'])) {
    $photo_display_path = '../uploads/members/' . htmlspecialchars($member['photo']);
}

// UI helpers
$status_badge_class = ($member['status'] === 'active') ? 'badge-success' : 'badge-danger';
$is_expired = strtotime($member['end_date']) < time();
if ($is_expired) {
    $status_badge_class = 'badge-warning';
    $member['status'] = 'Expired';
}

$member['paid_cash'] = $member['paid_cash'] ?? 0;
$member['paid_online'] = $member['paid_online'] ?? 0;

?>
<!-- Content wrapper -->
<style>
    /* Responsive improvements & fixes to avoid horizontal overflow and ensure footer bottom */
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

        .main-sidebar {
            transform: translateX(-100%);
            transition: transform .25s ease;
            z-index: 1050;
            position: fixed;
            top: 56px;
            left: 0;
            height: calc(100% - 56px);
            background: #fff;
        }

        .main-sidebar.show {
            transform: translateX(0);
        }

        .profile-user-img {
            width: 100px;
            height: 100px;
        }

        .profile-card .card-body {
            padding: 1rem;
        }

        .pay-due-card .card-body {
            padding: 1rem;
        }

        .card .card-header h3 {
            font-size: 1rem;
        }
    }

    /* reuse and complete pay-due styles from your paste */
    .pay-due-card .form-control {
        border-radius: 12px;
        border: 2px solid rgba(255, 255, 255, 0.3);
        background: rgba(255, 255, 255, 0.95);
        color: #333;
        font-weight: 500;
        padding: 0.5rem 0.75rem;
        transition: all 0.2s ease;
    }

    .pay-due-card .form-control:focus {
        background: #ffffff;
        border-color: rgba(0, 0, 0, 0.12);
        box-shadow: 0 6px 18px rgba(102, 126, 234, 0.08), 0 0 0 0.2rem rgba(102, 126, 234, 0.06);
        outline: none;
    }

    .pay-due-card .form-text {
        color: rgba(0, 0, 0, 0.7);
        font-size: 0.9rem;
    }

    .pay-due-card .card-footer {
        background: transparent;
        border-top: none;
        padding: 1rem 1.5rem;
    }

    .pay-due-card .btn {
        min-width: 160px;
    }

    /* cards, stats, table tweaks */
    .card {
        border-radius: 12px;
        box-shadow: 0 8px 20px rgba(0, 0, 0, 0.06);
        border: none;
        margin-bottom: 18px;
    }

    .card-header {
        padding: 1rem 1.25rem;
    }

    .stat-box {
        border-radius: 12px;
        padding: 14px;
        color: #fff;
        margin-bottom: 14px;
        position: relative;
        overflow: hidden;
    }

    .stat-box .icon {
        font-size: 2.4rem;
        opacity: 0.12;
        position: absolute;
        right: 16px;
        top: 50%;
        transform: translateY(-50%);
    }

    .table-responsive {
        overflow-x: auto;
        -webkit-overflow-scrolling: touch;
    }

    /* small fixes to ensure page doesn't overflow horizontally */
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
                    <h1><i class="fas fa-user-circle mr-2"></i>Member Profile</h1>
                </div>
                <div class="col-sm-6">
                    <ol class="breadcrumb float-sm-right">
                        <li class="breadcrumb-item"><a href="dashboard.php">Home</a></li>
                        <li class="breadcrumb-item"><a href="manage-members.php">Manage Members</a></li>
                        <li class="breadcrumb-item active">Member Profile</li>
                    </ol>
                </div>
            </div>
        </div>
    </section>

    <section class="content">
        <div class="container-fluid">

            <!-- Flash messages -->
            <?php if (!empty($success_msg)): ?>
                <div class="alert alert-success alert-dismissible fade show" role="alert">
                    <i class="fas fa-check-circle mr-2"></i>
                    <strong>Success!</strong>
                    <div class="mt-2"><?php echo htmlspecialchars($success_msg); ?></div>
                    <button type="button" class="close" data-dismiss="alert" aria-label="Close">&times;</button>
                </div>
            <?php endif; ?>
            <?php if (!empty($errors)): ?>
                <div class="alert alert-danger alert-dismissible fade show" role="alert">
                    <i class="fas fa-exclamation-triangle mr-2"></i>
                    <strong>Payment Failed!</strong>
                    <div class="mt-2">Please fix the following issues:</div>
                    <ul class="mt-2"><?php foreach ($errors as $error) echo "<li>" . htmlspecialchars($error) . "</li>"; ?></ul>
                    <button type="button" class="close" data-dismiss="alert" aria-label="Close">&times;</button>
                </div>
            <?php endif; ?>

            <div class="row">
                <div class="col-lg-4 col-md-5">
                    <div class="card profile-card">
                        <div class="card-body box-profile text-center">
                            <img class="profile-user-img img-fluid" src="<?php echo $photo_display_path; ?>" alt="User profile picture">
                            <h3 class="profile-username"><?php echo htmlspecialchars($member['name']); ?></h3>
                            <p class="text-muted">
                                <i class="fas fa-id-badge mr-1"></i>
                                Member ID: <?php echo htmlspecialchars($member['member_id']); ?>
                            </p>
                            <div class="text-center mb-3">
                                <span class="badge <?php echo $status_badge_class; ?>" style="font-size: 1rem; padding: 8px 18px;">
                                    <?php echo ucfirst($member['status']); ?>
                                </span>
                            </div>

                            <ul class="list-group list-group-unbordered mb-3">
                                <li class="list-group-item">
                                    <b><i class="fas fa-phone mr-2"></i>Contact</b>
                                    <a class="float-right"><?php echo htmlspecialchars($member['contact']); ?></a>
                                </li>
                                <li class="list-group-item">
                                    <b><i class="fas fa-briefcase mr-2"></i>Profession</b>
                                    <a class="float-right"><?php echo htmlspecialchars($member['profession']); ?></a>
                                </li>
                            </ul>

                            <div class="d-flex justify-content-center flex-wrap">
                                <a href="renew-member.php?member_search_id=<?php echo $member['member_id']; ?>" class="btn btn-success m-1 flex-grow-1">
                                    <i class="fas fa-sync-alt mr-1"></i> Renew
                                </a>
                                <a href="edit-member.php?id=<?php echo $member['id']; ?>" class="btn btn-primary m-1 flex-grow-1">
                                    <i class="fas fa-edit mr-1"></i> Edit
                                </a>
                                <a href="generate-id-card.php?id=<?php echo $member['id']; ?>" class="btn btn-secondary m-1 flex-grow-1" target="_blank">
                                    <i class="fas fa-id-card mr-1"></i> ID Card
                                </a>
                            </div>
                        </div>
                    </div>
                </div>

                <div class="col-lg-8 col-md-7">
                    <div class="row">
                        <div class="col-md-4">
                            <div class="stat-box bg-info d-flex align-items-center">
                                <div class="flex-grow-1">
                                    <div class="stat-title">Current Plan</div>
                                    <div class="stat-value"><?php echo htmlspecialchars($member['plan']); ?></div>
                                </div>
                                <div class="icon"><i class="fas fa-swimming-pool"></i></div>
                            </div>
                        </div>
                        <div class="col-md-4">
                            <div class="stat-box bg-danger d-flex align-items-center">
                                <div class="flex-grow-1">
                                    <div class="stat-title">Expires On</div>
                                    <div class="stat-value"><?php echo date('d M, Y', strtotime($member['end_date'])); ?></div>
                                </div>
                                <div class="icon"><i class="fas fa-calendar-times"></i></div>
                            </div>
                        </div>
                        <div class="col-md-4">
                            <div class="stat-box bg-warning d-flex align-items-center">
                                <div class="flex-grow-1">
                                    <div class="stat-title">Remaining Due</div>
                                    <div class="stat-value">₹<?php echo number_format($member['remaining_fee']); ?></div>
                                </div>
                                <div class="icon"><i class="fas fa-wallet"></i></div>
                            </div>
                        </div>
                    </div>

                    <!-- Pay Due Card -->
                    <?php if ($member['remaining_fee'] > 0): ?>
                        <div class="card pay-due-card mb-4">
                            <div class="card-header">
                                <h3 class="card-title"><i class="fas fa-money-bill-wave mr-2"></i>Collect Due Payment</h3>
                            </div>
                            <form action="view-member.php?id=<?php echo $member_id_pk; ?>" method="post">
                                <div class="card-body">
                                    <div class="row">
                                        <div class="col-md-6 form-group">
                                            <label><i class="fas fa-credit-card mr-1"></i>Payment Method</label>
                                            <select id="payment_method_due" name="payment_method" class="form-control" required>
                                                <option value="cash">Cash</option>
                                                <option value="online">Online</option>
                                                <option value="cash+online">Cash + Online</option>
                                            </select>
                                        </div>
                                        <div class="col-md-6 form-group">
                                            <label><i class="fas fa-calculator mr-1"></i>Remaining Amount</label>
                                            <input type="text" class="form-control" value="₹<?php echo number_format($member['remaining_fee']); ?>" readonly>
                                        </div>
                                    </div>

                                    <div class="row">
                                        <div class="col-md-4 form-group" id="paid_cash_div_due">
                                            <label><i class="fas fa-money-bill mr-1"></i>Cash Amount (₹)</label>
                                            <input type="number" name="paid_cash" id="paid_cash_due" class="form-control payment-input-due" placeholder="Enter cash amount" min="0" max="<?php echo $member['remaining_fee']; ?>">
                                        </div>
                                        <div class="col-md-4 form-group" id="paid_online_div_due" style="display: none;">
                                            <label><i class="fas fa-credit-card mr-1"></i>Online Amount (₹)</label>
                                            <input type="number" name="paid_online" id="paid_online_due" class="form-control payment-input-due" placeholder="Enter online amount" min="0" max="<?php echo $member['remaining_fee']; ?>">
                                        </div>
                                        <div class="col-md-4 form-group d-flex align-items-end">
                                            <div class="w-100">
                                                <label><i class="fas fa-calculator mr-1"></i>Total Payment</label>
                                                <div id="total_paid_display_due">₹0</div>
                                            </div>
                                        </div>
                                    </div>
                                </div>
                                <div class="card-footer bg-transparent border-0 text-center">
                                    <button type="submit" name="pay_due" class="btn btn-light btn-lg">
                                        <i class="fas fa-check-circle mr-2"></i>Collect Payment
                                    </button>
                                </div>
                            </form>
                        </div>
                    <?php endif; ?>

                    <div class="card">
                        <div class="card-header">
                            <ul class="nav nav-pills" style="margin:0;">
                                <li class="nav-item">
                                    <a class="nav-link active" href="#details" data-toggle="tab"><i class="fas fa-user-circle mr-1"></i> Details</a>
                                </li>
                                <li class="nav-item">
                                    <a class="nav-link" href="#financials" data-toggle="tab"><i class="fas fa-money-bill-wave mr-1"></i> Financials</a>
                                </li>
                            </ul>
                        </div>
                        <div class="card-body">
                            <div class="tab-content">
                                <div class="active tab-pane" id="details">
                                    <dl class="row dl-horizontal">
                                        <dt class="col-sm-4"><i class="fas fa-venus-mars mr-2"></i>Gender</dt>
                                        <dd class="col-sm-8"><?php echo htmlspecialchars($member['gender']); ?></dd>
                                        <dt class="col-sm-4"><i class="fas fa-map-marker-alt mr-2"></i>Address</dt>
                                        <dd class="col-sm-8"><?php echo htmlspecialchars($member['address']); ?></dd>
                                        <dt class="col-sm-4"><i class="fas fa-calendar-plus mr-2"></i>Plan Start Date</dt>
                                        <dd class="col-sm-8"><?php echo date('d M, Y', strtotime($member['start_date'])); ?></dd>
                                        <dt class="col-sm-4"><i class="fas fa-swimming-pool mr-2"></i>Course Type</dt>
                                        <dd class="col-sm-8"><?php echo htmlspecialchars($member['course_type']); ?></dd>
                                    </dl>
                                </div>

                                <div class="tab-pane" id="financials">
                                    <h5><i class="fas fa-chart-line mr-2"></i>Current Plan Financials</h5>
                                    <dl class="row dl-horizontal">
                                        <dt class="col-sm-4">Total Fee</dt>
                                        <dd class="col-sm-8">₹<?php echo number_format($member['total_fee']); ?></dd>
                                        <dt class="col-sm-4">Discount Applied</dt>
                                        <dd class="col-sm-8 text-success">- ₹<?php echo number_format($member['discount_applied']); ?></dd>
                                        <dt class="col-sm-4">Payable Amount</dt>
                                        <dd class="col-sm-8">₹<?php echo number_format($member['total_fee'] - $member['discount_applied']); ?></dd>
                                        <hr class="col-12 my-2">
                                        <dt class="col-sm-4">Payment Method</dt>
                                        <dd class="col-sm-8"><strong><?php echo ucfirst(str_replace('+', ' + ', $member['payment_method'])); ?></strong></dd>
                                        <?php if ($member['payment_method'] != 'online' && $member['paid_cash'] > 0): ?>
                                            <dt class="col-sm-4 pl-5"><i class="fas fa-money-bill text-muted"></i> Via Cash</dt>
                                            <dd class="col-sm-8">₹<?php echo number_format($member['paid_cash']); ?></dd>
                                        <?php endif; ?>
                                        <?php if ($member['payment_method'] != 'cash' && $member['paid_online'] > 0): ?>
                                            <dt class="col-sm-4 pl-5"><i class="fas fa-credit-card text-muted"></i> Via Online</dt>
                                            <dd class="col-sm-8">₹<?php echo number_format($member['paid_online']); ?></dd>
                                        <?php endif; ?>
                                        <hr class="col-12 my-2">
                                        <dt class="col-sm-4">Total Paid</dt>
                                        <dd class="col-sm-8"><strong>₹<?php echo number_format($member['paid_fee']); ?></strong></dd>
                                    </dl>

                                    <h5 class="mt-4"><i class="fas fa-history mr-2"></i>Complete Payment History</h5>
                                    <div class="table-responsive">
                                        <table class="table table-hover table-striped">
                                            <thead>
                                                <tr>
                                                    <th>Date</th>
                                                    <th>Type</th>
                                                    <th>Plan/Description</th>
                                                    <th class="text-right">Amount Paid (₹)</th>
                                                    <th>Method</th>
                                                </tr>
                                            </thead>
                                            <tbody>
                                                <tr>
                                                    <td><?php echo date('d-m-Y', strtotime($member['created_at'])); ?></td>
                                                    <td><span class="badge badge-primary">Registration</span></td>
                                                    <td><?php echo htmlspecialchars($member['plan']); ?></td>
                                                    <td class="text-right"><?php echo htmlspecialchars(number_format($member['paid_fee'])); ?></td>
                                                    <td><?php echo ucfirst(str_replace('+', ' + ', $member['payment_method'])); ?></td>
                                                </tr>
                                                <?php foreach ($renewal_history as $renewal): ?>
                                                    <tr>
                                                        <td><?php echo date('d-m-Y', strtotime($renewal['date'])); ?></td>
                                                        <td><span class="badge badge-info">Renewal</span></td>
                                                        <td><?php echo htmlspecialchars($renewal['plan']); ?></td>
                                                        <td class="text-right"><?php echo htmlspecialchars(number_format($renewal['paid_fee'])); ?></td>
                                                        <td><?php echo ucfirst(str_replace('+', ' + ', $renewal['payment_method'] ?? 'N/A')); ?></td>
                                                    </tr>
                                                <?php endforeach; ?>
                                                <?php foreach ($due_payment_history as $due_payment): ?>
                                                    <tr>
                                                        <td><?php echo date('d-m-Y', strtotime($due_payment['date'])); ?></td>
                                                        <td><span class="badge badge-success">Due Payment</span></td>
                                                        <td><?php echo htmlspecialchars($due_payment['plan']); ?></td>
                                                        <td class="text-right"><?php echo htmlspecialchars(number_format($due_payment['paid_fee'])); ?></td>
                                                        <td><?php echo ucfirst(str_replace('+', ' + ', $due_payment['payment_method'] ?? 'N/A')); ?></td>
                                                    </tr>
                                                <?php endforeach; ?>
                                            </tbody>
                                        </table>
                                    </div>
                                </div> <!-- /.tab-pane -->
                            </div> <!-- /.tab-content -->
                        </div> <!-- /.card-body -->
                    </div> <!-- /.card -->
                </div> <!-- /.col -->
            </div> <!-- /.row -->

            <!-- Comprehensive Member Report -->
            <div class="card card-secondary">
                <div class="card-header">
                    <h3 class="card-title"><i class="fas fa-file-pdf mr-2"></i>Generate Comprehensive Member Report</h3>
                </div>
                <div class="card-body">
                    <div class="alert alert-info">
                        <i class="fas fa-info-circle mr-2"></i>
                        <strong>Report Period:</strong> Automatically covers entire membership duration from
                        <strong><?php echo date('d M Y', strtotime($member['start_date'])); ?></strong> to
                        <strong><?php echo date('d M Y'); ?></strong>
                    </div>
                    <form action="generate_member_specific_report.php" method="POST" target="_blank">
                        <input type="hidden" name="member_id" value="<?php echo $member['id']; ?>">
                        <input type="hidden" name="report_type" value="comprehensive_member_report">
                        <input type="hidden" name="start_date" value="<?php echo $member['start_date']; ?>">
                        <input type="hidden" name="end_date" value="<?php echo date('Y-m-d'); ?>">

                        <div class="row">
                            <div class="col-md-12">
                                <button type="submit" class="btn btn-primary btn-lg btn-block">
                                    <i class="fas fa-download mr-2"></i>Generate Comprehensive Report (Attendance + Payments)
                                </button>
                                <small class="form-text text-muted text-center mt-2">
                                    This report includes complete attendance history, payment history, statistics, and analytics
                                </small>
                            </div>
                        </div>
                    </form>
                </div>
            </div>

        </div> <!-- /.container-fluid -->
    </section>
</div> <!-- /.content-wrapper -->

<!-- JS behaviours (responsive + payment logic) -->
<script>
    function toggleSidebar() {
        const sidebar = document.querySelector('.main-sidebar');
        if (!sidebar) return;
        sidebar.classList.toggle('show');
    }

    // Payment interactions
    document.addEventListener('DOMContentLoaded', function() {
        const paymentMethodSelect = document.getElementById('payment_method_due');
        const paidCashDiv = document.getElementById('paid_cash_div_due');
        const paidOnlineDiv = document.getElementById('paid_online_div_due');
        const paidCashInput = document.getElementById('paid_cash_due');
        const paidOnlineInput = document.getElementById('paid_online_due');
        const totalPaidDisplay = document.getElementById('total_paid_display_due');
        const remainingAmount = <?php echo (int)$member['remaining_fee']; ?>;

        function updateTotalPaidDue() {
            const cash = parseInt(paidCashInput?.value || '0', 10) || 0;
            const online = parseInt(paidOnlineInput?.value || '0', 10) || 0;
            const total = cash + online;
            if (totalPaidDisplay) {
                totalPaidDisplay.textContent = '₹' + total.toLocaleString();
                if (total > remainingAmount) {
                    totalPaidDisplay.style.backgroundColor = 'rgba(220, 53, 69, 0.12)';
                    totalPaidDisplay.innerHTML = '₹' + total.toLocaleString() + ' <small>(Exceeds remaining)</small>';
                } else {
                    totalPaidDisplay.style.backgroundColor = '';
                }
            }
        }

        if (paymentMethodSelect) {
            paymentMethodSelect.addEventListener('change', function() {
                if (paidCashDiv && paidOnlineDiv) {
                    paidCashDiv.style.display = 'none';
                    paidOnlineDiv.style.display = 'none';
                }
                if (paidCashInput) paidCashInput.value = '';
                if (paidOnlineInput) paidOnlineInput.value = '';
                if (this.value === 'cash' && paidCashDiv) paidCashDiv.style.display = 'block';
                else if (this.value === 'online' && paidOnlineDiv) paidOnlineDiv.style.display = 'block';
                else if (this.value === 'cash+online' && paidCashDiv && paidOnlineDiv) {
                    paidCashDiv.style.display = 'block';
                    paidOnlineDiv.style.display = 'block';
                }
                updateTotalPaidDue();
            });
            if (paidCashInput) paidCashInput.addEventListener('input', updateTotalPaidDue);
            if (paidOnlineInput) paidOnlineInput.addEventListener('input', updateTotalPaidDue);
            paymentMethodSelect.dispatchEvent(new Event('change'));
        }

        // tabs
        document.querySelectorAll('[data-toggle="tab"]').forEach(function(tabLink) {
            tabLink.addEventListener('click', function(e) {
                e.preventDefault();
                document.querySelectorAll('.nav-link').forEach(l => l.classList.remove('active'));
                document.querySelectorAll('.tab-pane').forEach(p => p.classList.remove('active'));
                this.classList.add('active');
                const targetId = this.getAttribute('href').substring(1);
                const targetPane = document.getElementById(targetId);
                if (targetPane) targetPane.classList.add('active');
            });
        });

        // small accessibility: close mobile sidebar when clicking outside
        document.addEventListener('click', function(event) {
            const sidebar = document.querySelector('.main-sidebar');
            const toggle = document.querySelector('.mobile-nav-toggle') || document.getElementById('staff-menu-toggle');
            if (window.innerWidth <= 768 && sidebar && sidebar.classList.contains('show')) {
                if (!sidebar.contains(event.target) && toggle && !toggle.contains(event.target)) {
                    sidebar.classList.remove('show');
                }
            }
        });

    });
</script>

<!-- Include required libraries safely (load from local via BASE_URL if available in header/footer) -->
<script src="https://code.jquery.com/jquery-3.5.1.min.js"></script>
<script src="https://cdn.jsdelivr.net/npm/bootstrap@4.5.2/dist/js/bootstrap.bundle.min.js"></script>

<?php
// ROLE-AWARE FOOTER INCLUDE (staff -> staff/footer.php ; branch -> branch footer)
if (session_status() === PHP_SESSION_NONE) session_start();

$included = get_included_files();

if (!empty($_SESSION['role']) && $_SESSION['role'] === 'staff') {
    $staff_footer = __DIR__ . '/../staff/footer.php';
    if (file_exists($staff_footer) && !in_array($staff_footer, $included, true)) {
        include_once $staff_footer;
    } else {
        $branch_footer = __DIR__ . '/footer.php';
        if (file_exists($branch_footer) && !in_array($branch_footer, $included, true)) include_once $branch_footer;
    }
} else {
    $branch_footer = __DIR__ . '/footer.php';
    if (file_exists($branch_footer) && !in_array($branch_footer, $included, true)) include_once $branch_footer;
}
?>