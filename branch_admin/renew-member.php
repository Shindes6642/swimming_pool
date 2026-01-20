<?php
// 1. Start output buffering immediately.
ob_start();

// Ensure session is started before using $_SESSION
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

// 2. Include DB connection but DO NOT include header/sidebar HTML yet.
//    We'll include header/sidebar in a role-aware, non-duplicating way below.
require_once '../includes/db.php';

// --- INITIALIZATION ---
$errors = [];
$member_details = null;
$pool_id = $_SESSION['pool_id'] ?? 0;
$search_id = isset($_GET['member_search_id']) ? trim($_GET['member_search_id']) : '';

// --- FETCH DATA FOR THE FORM ---

// Fetch all course fees for the branch to use in JavaScript
$fee_options = [];
$fee_sql = "SELECT plan, course_type, renewal_fee FROM course_fees WHERE pool_id = ?";
if ($fee_stmt = $conn->prepare($fee_sql)) {
    $fee_stmt->bind_param("i", $pool_id);
    $fee_stmt->execute();
    $fee_result = $fee_stmt->get_result();
    while ($row = $fee_result->fetch_assoc()) {
        $fee_options[] = $row;
    }
    $fee_stmt->close();
}


// --- Step 1: Find the member if an ID is provided via GET ---
if (!empty($search_id)) {
    $sql = "SELECT id, member_id, name, plan, end_date, course_type FROM members WHERE member_id = ? AND pool_id = ?";
    if ($stmt = $conn->prepare($sql)) {
        // member_id is stored as integer-like in DB; keep original behavior
        $stmt->bind_param("ii", $search_id, $pool_id);
        $stmt->execute();
        $result = $stmt->get_result();
        if ($result->num_rows === 1) {
            $member_details = $result->fetch_assoc();
        } else {
            $_SESSION['error_msg'] = "Member ID '$search_id' not found in this branch.";
        }
        $stmt->close();
    }
}

// --- Step 2: Process the renewal form submission via POST ---
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['submit_renewal'])) {
    $member_pk_id = (int)$_POST['member_id_pk'];
    $new_plan = trim($_POST['new_plan']);
    $course_type = trim($_POST['course_type']);
    $current_end_date = trim($_POST['current_end_date']);

    // New payment details
    $payment_method = trim($_POST['payment_method']);
    $paid_cash = filter_input(INPUT_POST, 'paid_cash', FILTER_VALIDATE_INT, ["options" => ["default" => 0]]);
    $paid_online = filter_input(INPUT_POST, 'paid_online', FILTER_VALIDATE_INT, ["options" => ["default" => 0]]);
    $paid_fee = $paid_cash + $paid_online; // Total paid fee

    // Validate inputs
    if (empty($new_plan)) {
        $errors[] = "Please select a new plan.";
    }
    if ($paid_fee < 0) {
        $errors[] = "Paid amount cannot be negative.";
    }

    // Fetch the required renewal fee from the database
    $total_fee = 0; // Initialize with default value
    if (empty($errors)) {
        $fee_sql = "SELECT renewal_fee FROM course_fees WHERE plan = ? AND course_type = ? AND pool_id = ?";
        $fee_stmt = $conn->prepare($fee_sql);
        $fee_stmt->bind_param("ssi", $new_plan, $course_type, $pool_id);
        $fee_stmt->execute();
        $fee_result = $fee_stmt->get_result();
        if ($fee_row = $fee_result->fetch_assoc()) {
            // Store the value in a proper variable to ensure it can be passed by reference
            $total_fee = (int)$fee_row['renewal_fee'];
        } else {
            $errors[] = "Fee structure for '$new_plan' ($course_type) not found. Please configure it in 'Manage Fees'.";
        }
        $fee_stmt->close();
    }

    // If no errors, proceed with the database transaction
    if (empty($errors)) {
        $conn->begin_transaction();
        try {
            // Determine the new start date (day after the old plan ends)
            $start_date_obj = new DateTime($current_end_date);
            $start_date_obj->modify('+1 day');
            $new_start_date = $start_date_obj->format('Y-m-d');

            // Calculate the new end date based on the new plan
            $end_date_obj = new DateTime($new_start_date);
            preg_match('/(\d+)/', $new_plan, $matches); // Extract number from plan string
            $months_to_add = $matches[1] ?? 0;

            if ($months_to_add > 0) {
                $end_date_obj->add(new DateInterval("P{$months_to_add}M"));
                $new_end_date = $end_date_obj->format('Y-m-d');
            } else {
                // This is a safeguard in case the plan name is invalid
                throw new Exception("Invalid plan duration format: " . htmlspecialchars($new_plan));
            }

            // Calculate remaining fee - store in a proper variable
            $remaining_fee = $total_fee - $paid_fee;
            $receipt_no = 'REN-' . $pool_id . '-' . time();

            // 1. Insert into the 'renewals' table with new payment details
            $renew_sql = "INSERT INTO renewals (member_id, pool_id, plan, start_date, end_date, paid_fee, receipt_no, payment_method, paid_cash, paid_online) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?)";
            $renew_stmt = $conn->prepare($renew_sql);
            $renew_stmt->bind_param("iisssisssi", $member_pk_id, $pool_id, $new_plan, $new_start_date, $new_end_date, $paid_fee, $receipt_no, $payment_method, $paid_cash, $paid_online);
            $renew_stmt->execute();
            $renew_stmt->close();

            // 2. Update the main 'members' table with the new plan and payment details
            $update_sql = "UPDATE members SET plan = ?, course_type = ?, start_date = ?, end_date = ?, total_fee = ?, paid_fee = ?, remaining_fee = ?, status = 'active', payment_method = ?, paid_cash = ?, paid_online = ? WHERE id = ?";
            $update_stmt = $conn->prepare($update_sql);
            // --- FIXED: Now all variables are properly declared and can be passed by reference ---
            $update_stmt->bind_param("ssssiiisiii", $new_plan, $course_type, $new_start_date, $new_end_date, $total_fee, $paid_fee, $remaining_fee, $payment_method, $paid_cash, $paid_online, $member_pk_id);
            $update_stmt->execute();
            $update_stmt->close();

            // --- Insert into payment_history for this renewal ---
            $ph_sql = "INSERT INTO payment_history (pool_id, member_pk_id, member_id, payment_type, amount_paid, payment_method, paid_cash, paid_online, description, receipt_no, payment_date) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, NOW())";
            $ph_stmt = $conn->prepare($ph_sql);
            if ($ph_stmt) {
                $ph_member_id_str = isset($member_details['member_id']) ? $member_details['member_id'] : '';
                $ph_description = 'Renewal - ' . $new_plan;
                $payment_type = 'Renewal'; // Store in a variable for reference passing
                $ph_stmt->bind_param("iissisiiss", $pool_id, $member_pk_id, $ph_member_id_str, $payment_type, $paid_fee, $payment_method, $paid_cash, $paid_online, $ph_description, $receipt_no);
                if (!$ph_stmt->execute()) {
                    throw new Exception("Failed to insert into payment_history: " . $ph_stmt->error);
                }
                $ph_stmt->close();
            } else {
                throw new Exception("Failed to prepare payment_history insert: " . $conn->error);
            }

            $conn->commit();

            // Set a success message in the session and redirect
            $_SESSION['success_msg'] = "Membership renewed successfully! Receipt No: " . $receipt_no;
            header("Location: view-member.php?id=" . $member_pk_id);
            exit;
        } catch (Exception $exception) {
            $conn->rollback();
            $errors[] = "Transaction failed: " . $exception->getMessage();
        }
    }

    if (!empty($errors)) {
        $sql = "SELECT id, member_id, name, plan, end_date, course_type FROM members WHERE id = ? AND pool_id = ?";
        if ($stmt = $conn->prepare($sql)) {
            $stmt->bind_param("ii", $member_pk_id, $pool_id);
            $stmt->execute();
            $member_details = $stmt->get_result()->fetch_assoc();
            $stmt->close();
        }
    }
}

// --- ROLE-AWARE HEADER + SIDEBAR (include only after logic to avoid header duplicate output) ---
// Defensive include: some header files may already include a sidebar, so avoid double-inclusion.
$included_files = get_included_files();

if (!empty($_SESSION['role']) && $_SESSION['role'] === 'staff') {
    $staff_header  = __DIR__ . '/../staff/header.php';
    $staff_sidebar = __DIR__ . '/../staff/sidebar.php';

    if (file_exists($staff_header) && !in_array($staff_header, $included_files, true)) {
        include_once $staff_header;
        $included_files = get_included_files();
    } elseif (file_exists(__DIR__ . '/header.php') && !in_array(__DIR__ . '/header.php', $included_files, true)) {
        include_once __DIR__ . '/header.php';
        $included_files = get_included_files();
    }

    // Include sidebar only if not already included by header
    if (file_exists($staff_sidebar) && !in_array($staff_sidebar, $included_files, true)) {
        include_once $staff_sidebar;
        $included_files = get_included_files();
    } elseif (file_exists(__DIR__ . '/sidebar.php') && !in_array(__DIR__ . '/sidebar.php', $included_files, true)) {
        include_once __DIR__ . '/sidebar.php';
        $included_files = get_included_files();
    }
} else {
    $branch_header  = __DIR__ . '/header.php';
    $branch_sidebar = __DIR__ . '/sidebar.php';

    if (file_exists($branch_header) && !in_array($branch_header, $included_files, true)) {
        include_once $branch_header;
        $included_files = get_included_files();
    }
    if (file_exists($branch_sidebar) && !in_array($branch_sidebar, $included_files, true)) {
        include_once $branch_sidebar;
        $included_files = get_included_files();
    }
}
// --- END ROLE-AWARE HEADER + SIDEBAR ---

?>

<!-- Mobile-first responsive styles -->
<style>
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

        .row {
            margin: 0 -10px;
        }

        .col-md-6,
        .col-md-4 {
            padding: 0 10px;
            margin-bottom: 15px;
        }

        .btn {
            font-size: 0.9rem;
            padding: 10px 15px;
        }

        .form-control {
            font-size: 16px;
            /* Prevents zoom on iOS */
            padding: 12px;
        }

        .card-header h3 {
            font-size: 1.1rem !important;
        }

        .form-group label {
            font-size: 0.95rem;
        }
    }

    /* Enhanced card styling */
    .renewal-card {
        border-radius: 15px;
        box-shadow: 0 8px 25px rgba(0, 0, 0, 0.1);
        border: none;
        overflow: hidden;
        margin-bottom: 20px;
    }

    .search-card {
        background: linear-gradient(135deg, #667eea 0%, #764ba2 100%);
        color: white;
    }

    .search-card .card-header {
        background: rgba(255, 255, 255, 0.1);
        border-bottom: 1px solid rgba(255, 255, 255, 0.2);
    }

    .search-card .form-control {
        background: rgba(255, 255, 255, 0.9);
        border: none;
        color: #333;
    }

    .search-card .form-control::placeholder {
        color: #666;
    }

    .search-card .btn-primary {
        background: rgba(255, 255, 255, 0.2);
        border: 1px solid rgba(255, 255, 255, 0.3);
        color: white;
    }

    .search-card .btn-primary:hover {
        background: rgba(255, 255, 255, 0.3);
        border: 1px solid rgba(255, 255, 255, 0.4);
    }

    .renewal-form-card {
        background: linear-gradient(135deg, #28a745 0%, #20c997 100%);
        color: white;
    }

    .renewal-form-card .card-header {
        background: rgba(255, 255, 255, 0.1);
        border-bottom: 1px solid rgba(255, 255, 255, 0.2);
    }

    .renewal-form-card .form-control {
        background: rgba(255, 255, 255, 0.9);
        border: none;
        color: #333;
    }

    .renewal-form-card .form-control:focus {
        background: white;
        box-shadow: 0 0 0 0.2rem rgba(255, 255, 255, 0.3);
    }

    .renewal-form-card select.form-control {
        background: rgba(255, 255, 255, 0.95);
    }

    .renewal-form-card .btn-success {
        background: rgba(255, 255, 255, 0.2);
        border: 1px solid rgba(255, 255, 255, 0.3);
        color: white;
        font-weight: 600;
    }

    .renewal-form-card .btn-success:hover {
        background: rgba(255, 255, 255, 0.3);
        border: 1px solid rgba(255, 255, 255, 0.4);
        transform: translateY(-2px);
    }

    .member-info-box {
        background: rgba(255, 255, 255, 0.15);
        border-radius: 10px;
        padding: 15px;
        margin-bottom: 20px;
        border-left: 4px solid rgba(255, 255, 255, 0.5);
    }

    .member-info-box p {
        margin: 5px 0;
        color: rgba(255, 255, 255, 0.9);
    }

    .member-info-box strong {
        color: white;
    }

    .text-danger {
        color: #ffebee !important;
        font-weight: bold;
    }

    /* Mobile navigation toggle */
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

    /* Enhanced alert styling */
    .alert {
        border-radius: 12px;
        border: none;
        font-weight: 500;
        margin: 15px 0;
    }

    .alert-danger {
        background: linear-gradient(135deg, #ff6b6b, #ee5a52);
        color: white;
    }

    .alert-danger ul {
        margin-bottom: 0;
        padding-left: 20px;
    }

    .alert-dismissible .close {
        color: white;
        opacity: 0.8;
    }

    .alert-dismissible .close:hover {
        opacity: 1;
    }

    /* Form styling improvements */
    .form-group label {
        font-weight: 600;
        margin-bottom: 8px;
        display: block;
    }

    .form-control {
        border-radius: 8px;
        transition: all 0.3s ease;
    }

    #total_paid_display {
        background: rgba(255, 255, 255, 0.2);
        border-radius: 8px;
        padding: 10px;
        text-align: center;
        font-weight: bold;
        font-size: 1.1rem;
    }

    /* Responsive spacing */
    @media (max-width: 576px) {
        .card-body {
            padding: 20px 15px;
        }

        .member-info-box {
            padding: 12px;
        }

        .d-flex.align-items-end {
            align-items: stretch !important;
        }

        .d-flex.align-items-end>div {
            display: flex;
            flex-direction: column;
            justify-content: center;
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
            <h1><i class="fas fa-sync-alt mr-2"></i>Renew Membership</h1>
        </div>
    </section>

    <section class="content">
        <div class="container-fluid">

            <!-- Display Session Messages -->
            <?php if (isset($_SESSION['error_msg'])): ?>
                <div class="alert alert-danger alert-dismissible fade show" role="alert">
                    <div class="d-flex align-items-center">
                        <i class="fas fa-exclamation-triangle mr-2"></i>
                        <strong>Error!</strong>
                    </div>
                    <div class="mt-2">
                        <?php echo $_SESSION['error_msg'];
                        unset($_SESSION['error_msg']); ?>
                    </div>
                    <button type="button" class="close" data-dismiss="alert" aria-label="Close">
                        <span aria-hidden="true">&times;</span>
                    </button>
                </div>
            <?php endif; ?>

            <!-- Step 1: Search Member Card -->
            <div class="card renewal-card search-card">
                <div class="card-header">
                    <h3 class="card-title">
                        <i class="fas fa-search mr-2"></i>
                        Step 1: Find Member by ID
                    </h3>
                </div>
                <form action="renew-member.php" method="get">
                    <div class="card-body">
                        <div class="form-group">
                            <label for="member_search_id">
                                <i class="fas fa-user-tag mr-1"></i>
                                Enter Member's Unique ID
                            </label>
                            <input type="number" id="member_search_id" name="member_search_id"
                                class="form-control" placeholder="e.g., 101"
                                value="<?php echo htmlspecialchars($search_id); ?>" required>
                        </div>
                    </div>
                    <div class="card-footer bg-transparent">
                        <button type="submit" class="btn btn-primary btn-lg btn-block">
                            <i class="fas fa-search mr-2"></i>Find Member
                        </button>
                    </div>
                </form>
            </div>

            <!-- Display validation errors from POST submission -->
            <?php if (!empty($errors)): ?>
                <div class="alert alert-danger alert-dismissible fade show">
                    <div class="d-flex align-items-center">
                        <i class="fas fa-exclamation-triangle mr-2"></i>
                        <strong>Please fix the following errors:</strong>
                    </div>
                    <ul class="mt-2">
                        <?php foreach ($errors as $error) echo "<li>" . htmlspecialchars($error) . "</li>"; ?>
                    </ul>
                    <button type="button" class="close" data-dismiss="alert" aria-label="Close">
                        <span aria-hidden="true">&times;</span>
                    </button>
                </div>
            <?php endif; ?>

            <!-- Step 2: Renewal Form (only show if member found) -->
            <?php if ($member_details): ?>
                <div class="card renewal-card renewal-form-card">
                    <div class="card-header">
                        <h3 class="card-title">
                            <i class="fas fa-user-check mr-2"></i>
                            Step 2: Renew Plan for <?php echo htmlspecialchars($member_details['name']); ?>
                        </h3>
                    </div>
                    <form action="renew-member.php" method="post">
                        <input type="hidden" name="member_id_pk" value="<?php echo $member_details['id']; ?>">
                        <input type="hidden" name="current_end_date" value="<?php echo $member_details['end_date']; ?>">
                        <div class="card-body">
                            <!-- Member Current Info -->
                            <div class="member-info-box">
                                <div class="row">
                                    <div class="col-sm-6">
                                        <p><strong>Current Plan:</strong> <?php echo htmlspecialchars($member_details['plan']); ?> (<?php echo htmlspecialchars($member_details['course_type']); ?>)</p>
                                    </div>
                                    <div class="col-sm-6">
                                        <p class="text-danger"><strong>Plan Ends On:</strong> <?php echo date('d M, Y', strtotime($member_details['end_date'])); ?></p>
                                    </div>
                                </div>
                            </div>

                            <div class="row">
                                <div class="col-md-6 form-group">
                                    <label for="course_type">
                                        <i class="fas fa-swimming-pool mr-1"></i>
                                        Course Type
                                    </label>
                                    <select id="course_type" name="course_type" class="form-control" required>
                                        <option value="Swimmer" <?php if ($member_details['course_type'] == 'Swimmer') echo 'selected'; ?>>Swimmer</option>
                                        <option value="Non Swimmer" <?php if ($member_details['course_type'] == 'Non Swimmer') echo 'selected'; ?>>Non Swimmer</option>
                                    </select>
                                </div>
                                <div class="col-md-6 form-group">
                                    <label for="new_plan">
                                        <i class="fas fa-calendar-check mr-1"></i>
                                        Select New Plan
                                    </label>
                                    <select id="new_plan" name="new_plan" class="form-control" required>
                                        <option value="">-- Select a Plan --</option>
                                        <?php
                                        // Use a prepared statement for security
                                        $plans_stmt = $conn->prepare("SELECT DISTINCT plan FROM course_fees WHERE pool_id = ?");
                                        $plans_stmt->bind_param("i", $pool_id);
                                        $plans_stmt->execute();
                                        $plans_result = $plans_stmt->get_result();
                                        while ($plan = $plans_result->fetch_assoc()) {
                                            echo "<option value='" . htmlspecialchars($plan['plan']) . "'>" . htmlspecialchars($plan['plan']) . "</option>";
                                        }
                                        $plans_stmt->close();
                                        ?>
                                    </select>
                                </div>
                            </div>

                            <div class="row">
                                <div class="col-md-4 form-group">
                                    <label for="renewal_fee">
                                        <i class="fas fa-rupee-sign mr-1"></i>
                                        Renewal Fee (₹)
                                    </label>
                                    <input type="number" id="renewal_fee" class="form-control"
                                        placeholder="Select plan to see fee" readonly>
                                </div>
                                <div class="col-md-4 form-group">
                                    <label for="payment_method">
                                        <i class="fas fa-credit-card mr-1"></i>
                                        Payment Method
                                    </label>
                                    <select id="payment_method" name="payment_method" class="form-control" required>
                                        <option value="cash">Cash</option>
                                        <option value="online">Online</option>
                                        <option value="cash+online">Cash + Online</option>
                                    </select>
                                </div>
                            </div>

                            <div class="row">
                                <div class="col-md-4 form-group" id="paid_cash_div">
                                    <label for="paid_cash">
                                        <i class="fas fa-money-bill mr-1"></i>
                                        Paid by Cash (₹)
                                    </label>
                                    <input type="number" name="paid_cash" id="paid_cash"
                                        class="form-control payment-input" placeholder="Enter cash amount"
                                        min="0" value="0">
                                </div>
                                <div class="col-md-4 form-group" id="paid_online_div" style="display: none;">
                                    <label for="paid_online">
                                        <i class="fas fa-credit-card mr-1"></i>
                                        Paid by Online (₹)
                                    </label>
                                    <input type="number" name="paid_online" id="paid_online"
                                        class="form-control payment-input" placeholder="Enter online amount"
                                        min="0" value="0">
                                </div>
                                <div class="col-md-4 form-group d-flex align-items-end">
                                    <div class="w-100">
                                        <label>
                                            <i class="fas fa-calculator mr-1"></i>
                                            Total Paid Amount
                                        </label>
                                        <div id="total_paid_display">₹0</div>
                                    </div>
                                </div>
                            </div>
                        </div>
                        <div class="card-footer bg-transparent">
                            <button type="submit" name="submit_renewal" class="btn btn-success btn-lg btn-block">
                                <i class="fas fa-check-circle mr-2"></i>Complete Renewal
                            </button>
                        </div>
                    </form>
                </div>
            <?php endif; ?>
        </div>
    </section>
</div>

<script>
    function toggleSidebar() {
        const sidebar = document.querySelector('.main-sidebar');
        if (sidebar) sidebar.classList.toggle('show');
    }

    // Close sidebar when clicking outside on mobile
    document.addEventListener('click', function(event) {
        const sidebar = document.querySelector('.main-sidebar');
        const toggle = document.querySelector('.mobile-nav-toggle');
        if (!sidebar || !toggle) return;

        if (window.innerWidth <= 768 &&
            !sidebar.contains(event.target) &&
            !toggle.contains(event.target) &&
            sidebar.classList.contains('show')) {
            sidebar.classList.remove('show');
        }
    });

    // Close sidebar on window resize to desktop
    window.addEventListener('resize', function() {
        if (window.innerWidth > 768) {
            const s = document.querySelector('.main-sidebar');
            if (s && s.classList.contains('show')) s.classList.remove('show');
        }
    });

    document.addEventListener('DOMContentLoaded', function() {
        // Embed the fee data directly into the script for instant access
        const feeData = <?php echo json_encode($fee_options); ?>;

        const courseTypeSelect = document.getElementById('course_type');
        const planSelect = document.getElementById('new_plan');
        const feeInput = document.getElementById('renewal_fee');

        // Function to find and set the renewal fee from the local JS data
        function setRenewalFee() {
            const plan = planSelect.value;
            const courseType = courseTypeSelect.value;
            let fee = ''; // Default to empty

            if (plan && courseType) {
                const foundFee = feeData.find(item => item.plan === plan && item.course_type === courseType);
                if (foundFee) {
                    fee = foundFee.renewal_fee;
                }
            }
            feeInput.value = fee;
        }

        // --- Payment Method Logic ---
        const paymentMethodSelect = document.getElementById('payment_method');
        const paidCashDiv = document.getElementById('paid_cash_div');
        const paidOnlineDiv = document.getElementById('paid_online_div');
        const paidCashInput = document.getElementById('paid_cash');
        const paidOnlineInput = document.getElementById('paid_online');
        const totalPaidDisplay = document.getElementById('total_paid_display');

        function updateTotalPaid() {
            const cash = parseInt(paidCashInput.value, 10) || 0;
            const online = parseInt(paidOnlineInput.value, 10) || 0;
            totalPaidDisplay.textContent = '₹' + (cash + online).toLocaleString();
        }

        if (paymentMethodSelect) {
            paymentMethodSelect.addEventListener('change', function() {
                // Hide both by default
                paidCashDiv.style.display = 'none';
                paidOnlineDiv.style.display = 'none';

                // Reset values to 0 to avoid carrying over amounts
                paidCashInput.value = '0';
                paidOnlineInput.value = '0';

                // Show relevant inputs based on selection
                if (this.value === 'cash') {
                    paidCashDiv.style.display = 'block';
                } else if (this.value === 'online') {
                    paidOnlineDiv.style.display = 'block';
                } else if (this.value === 'cash+online') {
                    paidCashDiv.style.display = 'block';
                    paidOnlineDiv.style.display = 'block';
                }
                updateTotalPaid(); // Recalculate total
            });

            // Add event listeners to update total whenever an amount is typed
            paidCashInput.addEventListener('input', updateTotalPaid);
            paidOnlineInput.addEventListener('input', updateTotalPaid);

            // Add event listeners to update the fee when dropdowns change
            planSelect.addEventListener('change', setRenewalFee);
            courseTypeSelect.addEventListener('change', setRenewalFee);

            // Initial trigger for payment method visibility on page load
            paymentMethodSelect.dispatchEvent(new Event('change'));
        }
    });
</script>

<?php
// === role-aware footer include (replace existing footer include) ===
$included_files = get_included_files();

if (!empty($_SESSION['role']) && $_SESSION['role'] === 'staff') {
    $staff_footer = __DIR__ . '/../staff/footer.php';
    if (file_exists($staff_footer) && !in_array($staff_footer, $included_files, true)) {
        include_once $staff_footer;
    } else {
        $branch_footer = __DIR__ . '/footer.php';
        if (file_exists($branch_footer) && !in_array($branch_footer, $included_files, true)) include_once $branch_footer;
    }
} else {
    $branch_footer = __DIR__ . '/footer.php';
    if (file_exists($branch_footer) && !in_array($branch_footer, $included_files, true)) include_once $branch_footer;
}

$conn->close();
// Flush the output buffer
ob_end_flush();
?>