<?php
// Start output buffering at the very beginning of the script
ob_start();

// Use the new, standardized database connection first
require_once '../includes/db.php';

// The header file should start the session
include 'header.php';

// --- FIX: role-aware sidebar include to avoid duplicate/overlapping sidebars ---
// Ensure session is active before checking role
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

if (!empty($_SESSION['role']) && $_SESSION['role'] === 'staff') {
    // If a staff user is viewing this branch_admin page, include the staff sidebar
    $staffSidebar = __DIR__ . '/../staff/sidebar.php';
    if (file_exists($staffSidebar)) {
        include_once $staffSidebar;
    } else {
        // fallback to branch admin sidebar if staff sidebar missing
        include 'sidebar.php';
    }
} else {
    // Normal branch admin user: include branch-admin sidebar
    include 'sidebar.php';
}
// --- END FIX ---

// --- INITIALIZATION ---
$errors = [];
$success_msg = "";
// Ensure session is started and pool_id is set
if (session_status() == PHP_SESSION_NONE) {
    session_start();
}
$pool_id = $_SESSION['pool_id'] ?? 0; // Get the logged-in admin's pool ID, default to 0 if not set

// --- FETCH DATA FOR THE FORM ---

// 1. Get the next available Member ID for display
$next_member_id_display = 1;
if ($pool_id > 0) {
    $max_id_sql = "SELECT MAX(member_id) as max_id FROM members WHERE pool_id = ?";
    if ($stmt = $conn->prepare($max_id_sql)) {
        $stmt->bind_param("i", $pool_id);
        $stmt->execute();
        $result = $stmt->get_result();
        if ($row = $result->fetch_assoc()) {
            $next_member_id_display = ($row['max_id'] ?? 0) + 1;
        }
        $stmt->close();
    }
}

// 2. Fetch course fees to populate the dropdowns dynamically
$fee_sql = "SELECT plan, course_type, normal_fee FROM course_fees WHERE pool_id = ?";
$fee_options = [];
if ($pool_id > 0 && $stmt = $conn->prepare($fee_sql)) {
    $stmt->bind_param("i", $pool_id);
    $stmt->execute();
    $result = $stmt->get_result();
    while ($row = $result->fetch_assoc()) {
        $fee_options[] = $row;
    }
    $stmt->close();
}

// 3. Fetch member batch timings for the dropdowns
$batch_sql = "SELECT id, batch_name, time FROM member_batch_timings WHERE pool_id = ? ORDER BY time";
$batch_options = [];
if ($pool_id > 0 && $stmt = $conn->prepare($batch_sql)) {
    $stmt->bind_param("i", $pool_id);
    $stmt->execute();
    $result = $stmt->get_result();
    while ($row = $result->fetch_assoc()) {
        $batch_options[] = $row;
    }
    $stmt->close();
}

// --- PROCESS FORM SUBMISSION ---
if ($_SERVER["REQUEST_METHOD"] == "POST") {

    // --- 1. Sanitize and Validate Form Data ---
    $name = trim($_POST['name']);
    $contact = trim($_POST['contact']);
    $gender = trim($_POST['gender']);
    $profession = trim($_POST['profession']);
    $address = trim($_POST['address']);
    $course_type = trim($_POST['course_type']);
    $plan = trim($_POST['plan']);
    $start_date = trim($_POST['start_date']);

    // Payment details
    $payment_method = trim($_POST['payment_method']);
    $paid_cash = filter_input(INPUT_POST, 'paid_cash', FILTER_VALIDATE_INT, ["options" => ["default" => 0]]);
    $paid_online = filter_input(INPUT_POST, 'paid_online', FILTER_VALIDATE_INT, ["options" => ["default" => 0]]);
    $paid_fee = $paid_cash + $paid_online; // Total paid fee

    $discount_applied = filter_input(INPUT_POST, 'discount_applied', FILTER_VALIDATE_INT, ["options" => ["default" => 0]]);
    $discount_details = trim($_POST['discount_details'] ?? '');
    $shift_type = trim($_POST['shift_type']);

    // Get the selected batch IDs (optional)
    $batch_time1_id = !empty($_POST['batch_time1_id']) ? (int)$_POST['batch_time1_id'] : null;
    $batch_time2_id = ($shift_type === '2 Batches' && !empty($_POST['batch_time2_id'])) ? (int)$_POST['batch_time2_id'] : null;

    // --- NEW & IMPROVED VALIDATION LOGIC ---
    if (empty($name)) {
        $errors[] = "Full Name is required.";
    } elseif (!preg_match("/^[a-zA-Z\s.'-]+$/", $name)) {
        $errors[] = "Invalid characters in name.";
    }

    if (empty($contact)) {
        $errors[] = "Contact Number is required.";
    } elseif (!preg_match("/^[6789]\d{9}$/", $contact)) {
        $errors[] = "Please enter a valid 10-digit Indian mobile number.";
    }

    if (empty($gender)) {
        $errors[] = "Gender is required.";
    }
    if (empty($profession)) {
        $errors[] = "Profession is required.";
    }
    if (empty($address)) {
        $errors[] = "Address is required.";
    }
    if (empty($course_type)) {
        $errors[] = "Course Type is required.";
    }
    if (empty($plan)) {
        $errors[] = "Plan is required.";
    }
    if (empty($start_date)) {
        $errors[] = "Start Date is required.";
    }
    if ($paid_fee < 0) {
        $errors[] = "Paid Fee cannot be negative.";
    }
    
    // Validate that payment amount is greater than 0 if payment method is selected
    if ($payment_method && $paid_fee <= 0) {
        $errors[] = "Payment amount must be greater than 0.";
    }

    // --- 2. Handle Live Photo Data (Functionality unchanged) ---
    $photo_path = "";
    if (isset($_POST['photo_data']) && !empty($_POST['photo_data'])) {
        $img_data = str_replace('data:image/png;base64,', '', $_POST['photo_data']);
        $decoded_data = base64_decode(str_replace(' ', '+', $img_data));

        $target_dir = "../uploads/members/";
        if (!file_exists($target_dir)) mkdir($target_dir, 0777, true);

        $unique_filename = "member_" . $pool_id . "_" . time() . ".png";
        $photo_path = $unique_filename;
        $target_file = $target_dir . $unique_filename;

        if (!file_put_contents($target_file, $decoded_data)) {
            $errors[] = "Error: Could not save the captured photo.";
        }
    }

    // --- 3. UPDATED: More Accurate Server-Side Fee and Date Calculation ---
    $total_fee = 0;
    $end_date = '';
    if (!empty($plan) && !empty($course_type)) {
        foreach ($fee_options as $option) {
            if ($option['plan'] === $plan && $option['course_type'] === $course_type) {
                $total_fee = (int)$option['normal_fee'];
                break;
            }
        }
    }

    if ($total_fee === 0) {
        $errors[] = "Invalid Plan or Course Type selected. Please check fees configuration.";
    } else {
        try {
            $start_date_obj = new DateTime($start_date);
            // Extract months from plan
            $interval_string = str_replace([' Month', 's'], ['M', ''], $plan);
            $months_to_add = (int)$interval_string;

            // UPDATED: More accurate calculation for 2 batches - exactly half duration
            if ($shift_type === '2 Batches') {
                // Calculate total days in the original plan
                $original_end_date = clone $start_date_obj;
                $original_end_date->add(new DateInterval("P{$months_to_add}M"));

                // Calculate the difference in days
                $interval = $start_date_obj->diff($original_end_date);
                $total_days = $interval->days;

                // Add exactly half the days
                $half_days = floor($total_days / 2);
                $start_date_obj->add(new DateInterval("P{$half_days}D"));
                $end_date = $start_date_obj->format('Y-m-d');
            } else {
                // Normal calculation for 1 batch
                $start_date_obj->add(new DateInterval("P{$months_to_add}M"));
                $end_date = $start_date_obj->format('Y-m-d');
            }
        } catch (Exception $e) {
            $errors[] = "Invalid Start Date format.";
        }
    }

    $payable_amount = $total_fee - $discount_applied;
    $remaining_fee = $payable_amount - $paid_fee;
    if ($remaining_fee < 0) {
        $errors[] = "Paid fee cannot be more than the payable amount.";
    }

    // --- 4. Insert into Database (only if there are no errors) ---
    if (empty($errors)) {
        $conn->begin_transaction();
        try {
            $conn->query("LOCK TABLES members WRITE");

            $max_id_result = $conn->query("SELECT MAX(member_id) as max_id FROM members WHERE pool_id = $pool_id");
            $next_member_id = ($max_id_result->fetch_assoc()['max_id'] ?? 0) + 1;

            $barcode = 'MEMBER-' . $pool_id . '-' . $next_member_id;

            // Check if discount_details column exists
            $column_check = $conn->query("SHOW COLUMNS FROM members LIKE 'discount_details'");
            $has_discount_details = $column_check->num_rows > 0;

            if ($has_discount_details) {
                $sql = "INSERT INTO members (pool_id, member_id, name, contact, gender, profession, address, course_type, plan, start_date, end_date, total_fee, paid_fee, remaining_fee, photo, shift_type, batch_time1_id, batch_time2_id, discount_applied, discount_details, barcode, payment_method, paid_cash, paid_online) 
                        VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)";
                $stmt = $conn->prepare($sql);
                $stmt->bind_param(
                    "iisssssssssiiisisssissii",
                    $pool_id, $next_member_id, $name, $contact, $gender, $profession, $address, $course_type, $plan,
                    $start_date, $end_date, $total_fee, $paid_fee, $remaining_fee, $photo_path, $shift_type,
                    $batch_time1_id, $batch_time2_id, $discount_applied, $discount_details, $barcode, $payment_method, $paid_cash, $paid_online
                );
            } else {
                $sql = "INSERT INTO members (pool_id, member_id, name, contact, gender, profession, address, course_type, plan, start_date, end_date, total_fee, paid_fee, remaining_fee, photo, shift_type, batch_time1_id, batch_time2_id, discount_applied, barcode, payment_method, paid_cash, paid_online) 
                        VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)";
                $stmt = $conn->prepare($sql);
                $stmt->bind_param(
                    "iisssssssssiiisssisssii",
                    $pool_id, $next_member_id, $name, $contact, $gender, $profession, $address, $course_type, $plan,
                    $start_date, $end_date, $total_fee, $paid_fee, $remaining_fee, $photo_path, $shift_type,
                    $batch_time1_id, $batch_time2_id, $discount_applied, $barcode, $payment_method, $paid_cash, $paid_online
                );
            }

            $stmt->execute();

            // --- Payment history logging for registration ---
            $new_member_pk = $conn->insert_id;
            $reg_paid = (int)($paid_fee ?? 0);
            if ($reg_paid > 0) {
                $ph_sql = "INSERT INTO payment_history (pool_id, member_pk_id, member_id, payment_type, amount_paid, payment_method, paid_cash, paid_online, description, receipt_no, payment_date) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, NOW())";
                if ($ph_stmt = $conn->prepare($ph_sql)) {
                    $reg_member_id_str = (string)$next_member_id;
                    $payment_type = 'Registration';
                    $ph_description = 'Registration';
                    $ph_receipt_no = 'REG-' . $next_member_id;
                    $ph_stmt->bind_param("iissisiiss", $pool_id, $new_member_pk, $reg_member_id_str, $payment_type, $reg_paid, $payment_method, $paid_cash, $paid_online, $ph_description, $ph_receipt_no);
                    if (!$ph_stmt->execute()) {
                        // If payment history logging fails, rollback to maintain consistency
                        $conn->rollback();
                        throw new Exception('Failed to insert into payment_history: ' . $ph_stmt->error);
                    }
                    $ph_stmt->close();
                }
            }

            $stmt->close();

            $conn->commit();
            $conn->query("UNLOCK TABLES");

            $success_msg = "Member '$name' added successfully! New Member ID: $next_member_id. Barcode: $barcode";
            // Use a session flash message for redirection to avoid form resubmission issues
            $_SESSION['success_flash'] = $success_msg;
            header("Location: add-member.php");
            exit();
        } catch (Exception $e) {
            $conn->rollback();
            $conn->query("UNLOCK TABLES");
            $errors[] = "Database operation failed: " . $e->getMessage();
        }
    }
}

// Check for flash messages from session
if (isset($_SESSION['success_flash'])) {
    $success_msg = $_SESSION['success_flash'];
    unset($_SESSION['success_flash']);
}

?>
<!-- Custom Styles for a modern look -->
<style>
    :root {
        --primary-color: #007bff;
        --secondary-color: #6c757d;
        --success-color: #28a745;
        --danger-color: #dc3545;
        --light-color: #f8f9fa;
        --dark-color: #343a40;
        --font-family: 'Poppins', sans-serif;
    }

    .content-wrapper {
        background-color: var(--light-color);
        font-family: var(--font-family);
    }

    .card {
        border: none;
        border-radius: 15px;
        box-shadow: 0 4px 25px rgba(0, 0, 0, 0.1);
        overflow: hidden;
        margin-bottom: 2rem;
    }

    .card-header {
        background: linear-gradient(45deg, var(--primary-color), #0056b3);
        color: white;
        border-bottom: none;
        padding: 1.5rem;
    }

    .card-title {
        font-weight: 600;
        font-size: 1.5rem;
    }

    .card-body {
        padding: 2rem;
    }

    .form-section-title {
        font-size: 1.25rem;
        font-weight: 600;
        color: var(--primary-color);
        margin-top: 1.5rem;
        margin-bottom: 1.5rem;
        padding-bottom: 0.5rem;
        border-bottom: 2px solid var(--primary-color);
    }

    .form-group label {
        font-weight: 500;
        margin-bottom: 0.5rem;
    }

    .form-control,
    .form-control:focus {
        border-radius: 8px;
        border: 1px solid #ced4da;
        padding: 0.50rem 1rem;
        transition: all 0.3s ease;
        box-shadow: none;
    }

    .form-control:focus {
        border-color: var(--primary-color);
        box-shadow: 0 0 0 0.2rem rgba(0, 123, 255, 0.25);
    }

    .form-control[readonly] {
        background-color: #e9ecef;
        font-weight: bold;
    }

    .btn-primary {
        background-color: var(--primary-color);
        border: none;
        border-radius: 8px;
        padding: 0.75rem 1.5rem;
        font-weight: 600;
        transition: all 0.3s ease;
    }

    .btn-primary:hover {
        transform: translateY(-2px);
        box-shadow: 0 4px 15px rgba(0, 123, 255, 0.3);
    }

    #webcam,
    #snapshot {
        border-radius: 12px;
        border: 2px dashed #ccc;
        background: #f0f0f0;
        object-fit: cover;
    }

    .camera-controls .btn {
        width: 100%;
        margin-bottom: 0.5rem;
    }

    #total_paid_display {
        font-weight: bold;
        font-size: 1.1rem;
        color: var(--success-color);
    }

    /* Duration Alert Popup Styles */
    .duration-alert {
        background-color: #fff3cd;
        border: 1px solid #ffeaa7;
        color: #856404;
        padding: 0.75rem 1rem;
        border-radius: 8px;
        margin-top: 0.5rem;
        font-size: 0.875rem;
        display: none;
        animation: fadeIn 0.3s ease-in;
    }

    .duration-alert.show {
        display: block;
    }

    .duration-alert i {
        color: #f39c12;
        margin-right: 0.5rem;
    }

    @keyframes fadeIn {
        from {
            opacity: 0;
            transform: translateY(-10px);
        }

        to {
            opacity: 1;
            transform: translateY(0);
        }
    }

    /* Responsive adjustments */
    @media (max-width: 768px) {
        .camera-section {
            flex-direction: column;
        }

        .camera-feed,
        .camera-snapshot,
        .camera-controls {
            width: 100%;
            margin-bottom: 1rem;
        }
    }
</style>

<div class="content-wrapper">
    <section class="content-header">
        <div class="container-fluid">
            <h1>Add New Member</h1>
        </div>
    </section>

    <section class="content">
        <div class="container-fluid">
            <!-- Main Form Card -->
            <div class="card">
                <div class="card-header">
                    <h3 class="card-title"><i class="fas fa-user-plus mr-2"></i>Member Registration Form</h3>
                </div>
                <!-- The 'novalidate' attribute prevents browser default validation, allowing our custom JS/PHP validation to take precedence if needed. However, we will add 'required' and 'pattern' for instant feedback. -->
                <form action="add-member.php" method="post" enctype="multipart/form-data">
                    <div class="card-body">

                        <!-- Success and Error Messages -->
                        <?php if (!empty($success_msg)): ?>
                            <div class="alert alert-success alert-dismissible fade show" role="alert">
                                <?php echo htmlspecialchars($success_msg); ?>
                                <button type="button" class="close" data-dismiss="alert" aria-label="Close"><span aria-hidden="true">&times;</span></button>
                            </div>
                        <?php endif; ?>
                        <?php if (!empty($errors)): ?>
                            <div class="alert alert-danger alert-dismissible fade show" role="alert">
                                <strong>Oh snap!</strong> Please fix the following issues:
                                <ul><?php foreach ($errors as $error) echo "<li>" . htmlspecialchars($error) . "</li>"; ?></ul>
                                <button type="button" class="close" data-dismiss="alert" aria-label="Close"><span aria-hidden="true">&times;</span></button>
                            </div>
                        <?php endif; ?>

                        <!-- Section 1: Personal Details -->
                        <h5 class="form-section-title">Personal Details</h5>
                        <div class="row">
                            <div class="col-md-4 form-group">
                                <label for="member_id">New Member ID</label>
                                <input type="text" id="member_id" class="form-control" value="<?php echo $next_member_id_display; ?>" readonly>
                            </div>
                            <div class="col-md-4 form-group">
                                <label for="name">Full Name</label>
                                <input type="text" id="name" name="name" class="form-control" placeholder="e.g., Rohan Kumar" required pattern="[a-zA-Z\s.'-]+" title="Only letters, spaces, and basic punctuation are allowed.">
                            </div>
                            <div class="col-md-4 form-group">
                                <label for="contact">Contact Number</label>
                                <input type="tel" id="contact" name="contact" class="form-control" placeholder="10-digit mobile number" required pattern="[6789]\d{9}" title="Please enter a valid 10-digit Indian mobile number.">
                            </div>
                        </div>
                        <div class="row">
                            <div class="col-md-4 form-group">
                                <label for="gender">Gender</label>
                                <select id="gender" name="gender" class="form-control" required>
                                    <option value="" disabled selected>Select Gender</option>
                                    <option value="Male">Male</option>
                                    <option value="Female">Female</option>
                                    <option value="Other">Other</option>
                                </select>
                            </div>
                            <div class="col-md-4 form-group">
                                <label for="profession">Profession</label>
                                <input type="text" id="profession" name="profession" class="form-control" placeholder="e.g., Student, Engineer" required>
                            </div>
                            <div class="col-md-4 form-group">
                                <label for="address">Address</label>
                                <input type="text" id="address" name="address" class="form-control" placeholder="e.g., 123 Main St, Anytown" required>
                            </div>
                        </div>

                        <!-- Section 2: Live Photo Capture -->
                        <h5 class="form-section-title">Live Photo Capture (Optional)</h5>
                        <div class="row align-items-center camera-section">
                            <div class="col-md-4 text-center camera-feed">
                                <label>Camera Feed</label>
                                <video id="webcam" autoplay playsinline width="240" height="180"></video>
                                <canvas id="canvas" class="d-none"></canvas>
                                <input type="hidden" name="photo_data" id="photo_data">
                            </div>
                            <div class="col-md-4 text-center camera-snapshot">
                                <label>Captured Photo</label>
                                <img id="snapshot" src="../uploads/members/default.png" alt="Member snapshot" width="240" height="180">
                            </div>
                            <div class="col-md-4 camera-controls">
                                <input type="file" id="file-input" accept="image/*" style="display: none;">
                                <button type="button" id="start-camera" class="btn btn-info btn-block mb-2"><i class="fas fa-camera"></i> Start Camera</button>
                                <button type="button" id="capture-photo" class="btn btn-success btn-block mb-2" disabled><i class="fas fa-camera-retro"></i> Capture Photo</button>
                                <button type="button" id="choose-file" class="btn btn-warning btn-block"><i class="fas fa-image"></i> Choose from Gallery</button>
                            </div>
                        </div>

                        <!-- Section 3: Course & Fee Details -->
                        <h5 class="form-section-title">Course & Fee Details</h5>
                        <div class="row">
                            <div class="col-md-4 form-group">
                                <label for="course_type">Course Type</label>
                                <select id="course_type" name="course_type" class="form-control" required>
                                    <option value="" disabled selected>Select Type</option>
                                </select>
                            </div>
                            <div class="col-md-4 form-group">
                                <label for="plan">Plan</label>
                                <select id="plan" name="plan" class="form-control" required>
                                    <option value="" disabled selected>Select Plan</option>
                                </select>
                            </div>
                            <div class="col-md-4 form-group">
                                <label for="start_date">Start Date</label>
                                <input type="date" id="start_date" name="start_date" class="form-control" value="<?php echo date('Y-m-d'); ?>" required>
                            </div>
                        </div>
                        <div class="row">
                            <div class="col-md-4 form-group">
                                <label for="end_date">End Date</label>
                                <input type="date" id="end_date" name="end_date" class="form-control" readonly>
                            </div>
                            <div class="col-md-4 form-group">
                                <label for="total_fee">Total Fee (₹)</label>
                                <input type="text" id="total_fee" name="total_fee" class="form-control" readonly>
                            </div>
                            <div class="col-md-4 form-group">
                                <label for="discount_applied">Discount (₹) (Optional)</label>
                                <input type="number" id="discount_applied" name="discount_applied" class="form-control" placeholder="0" min="0">
                            </div>
                        </div>
                        <div class="row">
                            <div class="col-md-12 form-group">
                                <label for="discount_details">Discount Details (Optional)</label>
                                <input type="text" id="discount_details" name="discount_details" class="form-control" placeholder="e.g., Student discount, Early bird offer, etc.">
                            </div>
                        </div>

                        <!-- Section 4: Payment Details -->
                        <h5 class="form-section-title">Payment Details</h5>
                        <div class="row">
                            <div class="col-md-3 form-group">
                                <label for="payable_amount">Payable Amount (₹)</label>
                                <input type="text" id="payable_amount" class="form-control" readonly>
                            </div>
                            <div class="col-md-3 form-group">
                                <label for="payment_method">Payment Method</label>
                                <select id="payment_method" name="payment_method" class="form-control" required>
                                    <option value="cash">Cash</option>
                                    <option value="online">Online</option>
                                    <option value="cash+online">Cash + Online</option>
                                </select>
                            </div>
                            <div class="col-md-3 form-group" id="paid_cash_div">
                                <label for="paid_cash">Paid by Cash (₹)</label>
                                <input type="number" name="paid_cash" id="paid_cash" class="form-control payment-input" placeholder="Enter cash amount" min="0">
                            </div>
                            <div class="col-md-3 form-group" id="paid_online_div" style="display: none;">
                                <label for="paid_online">Paid by Online (₹)</label>
                                <input type="number" name="paid_online" id="paid_online" class="form-control payment-input" placeholder="Enter online amount" min="0">
                            </div>
                        </div>
                        <div class="row">
                            <div class="col-md-4 form-group">
                                <label>Total Paid Amount</label>
                                <p id="total_paid_display">₹0</p>
                            </div>
                        </div>

                        <!-- Section 5: Batch Details -->
                        <h5 class="form-section-title">Batch Details (Optional)</h5>
                        <div class="row">
                            <div class="col-md-4 form-group">
                                <label for="shift_type">Number of Batches</label>
                                <select id="shift_type" name="shift_type" class="form-control">
                                    <option value="1 Batch">1 Batch</option>
                                    <option value="2 Batches">2 Batches</option>
                                </select>
                                <!-- Duration Alert Popup -->
                                <div id="duration-alert" class="duration-alert">
                                    <i class="fas fa-info-circle"></i>
                                    <span id="duration-message">Plan duration has been adjusted due to 2 batches selection.</span>
                                </div>
                            </div>
                            <div class="col-md-4 form-group">
                                <label for="batch_time1_id">Batch Time 1</label>
                                <select id="batch_time1_id" name="batch_time1_id" class="form-control">
                                    <option value="">Select Batch 1</option>
                                    <?php foreach ($batch_options as $batch): ?>
                                        <option value="<?php echo $batch['id']; ?>"><?php echo htmlspecialchars($batch['batch_name']) . " (" . date('h:i A', strtotime($batch['time'])) . ")"; ?></option>
                                    <?php endforeach; ?>
                                </select>
                            </div>
                            <div class="col-md-4 form-group" id="batch_time_2_div" style="display: none;">
                                <label for="batch_time2_id">Batch Time 2</label>
                                <select id="batch_time2_id" name="batch_time2_id" class="form-control">
                                    <option value="">Select Batch 2</option>
                                    <?php foreach ($batch_options as $batch): ?>
                                        <option value="<?php echo $batch['id']; ?>"><?php echo htmlspecialchars($batch['batch_name']) . " (" . date('h:i A', strtotime($batch['time'])) . ")"; ?></option>
                                    <?php endforeach; ?>
                                </select>
                            </div>
                        </div>
                    </div>
                    <div class="card-footer text-center">
                        <button type="submit" class="btn btn-primary btn-lg"><i class="fas fa-check-circle mr-2"></i>Add Member</button>
                    </div>
                </form>
            </div>
        </div>
    </section>
</div>

<!-- Add Poppins font from Google Fonts -->
<link rel="stylesheet" href="https://fonts.googleapis.com/css2?family=Poppins:wght@300;400;500;600&display=swap">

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


<script>
    document.addEventListener('DOMContentLoaded', function() {
        // --- Webcam Logic (Unchanged) ---
        const webcamElement = document.getElementById('webcam');
        const canvasElement = document.getElementById('canvas');
        const snapshotImageElement = document.getElementById('snapshot');
        const photoDataInput = document.getElementById('photo_data');
        const startCameraButton = document.getElementById('start-camera');
        const capturePhotoButton = document.getElementById('capture-photo');
        let cameraStream = null;

        startCameraButton.addEventListener('click', async () => {
            if (cameraStream) {
                cameraStream.getTracks().forEach(track => track.stop());
            }
            try {
                cameraStream = await navigator.mediaDevices.getUserMedia({
                    video: true
                });
                webcamElement.srcObject = cameraStream;
                capturePhotoButton.disabled = false;
            } catch (error) {
                console.error("Camera access error:", error);
                alert("Camera access denied. Please grant permission in your browser settings and refresh the page.");
            }
        });

        capturePhotoButton.addEventListener('click', () => {
            if (!cameraStream) return;
            canvasElement.width = webcamElement.videoWidth;
            canvasElement.height = webcamElement.videoHeight;
            canvasElement.getContext('2d').drawImage(webcamElement, 0, 0, canvasElement.width, canvasElement.height);
            const imageDataURL = canvasElement.toDataURL('image/png');
            snapshotImageElement.src = imageDataURL;
            photoDataInput.value = imageDataURL;
        });

        // Gallery Upload
        document.getElementById('choose-file').addEventListener('click', () => {
            document.getElementById('file-input').click();
        });
        document.getElementById('file-input').addEventListener('change', (e) => {
            const file = e.target.files[0];
            if (file) {
                const reader = new FileReader();
                reader.onload = (event) => {
                    const img = new Image();
                    img.onload = () => {
                        canvasElement.width = img.width;
                        canvasElement.height = img.height;
                        canvasElement.getContext('2d').drawImage(img, 0, 0);
                        snapshotImageElement.src = canvasElement.toDataURL('image/png');
                        photoDataInput.value = canvasElement.toDataURL('image/png');
                    };
                    img.src = event.target.result;
                };
                reader.readAsDataURL(file);
            }
        });

        // --- Dynamic Fees and Date Calculation Logic ---
        const feeData = <?php echo json_encode($fee_options); ?>;
        const courseTypeSelect = document.getElementById('course_type');
        const planSelect = document.getElementById('plan');
        const startDateInput = document.getElementById('start_date');
        const endDateInput = document.getElementById('end_date');
        const totalFeeInput = document.getElementById('total_fee');
        const discountInput = document.getElementById('discount_applied');
        const payableAmountInput = document.getElementById('payable_amount');
        const shiftTypeSelect = document.getElementById('shift_type');
        const durationAlert = document.getElementById('duration-alert');
        const durationMessage = document.getElementById('duration-message');

        // Populate dropdowns
        const courseTypes = [...new Set(feeData.map(item => item.course_type))];
        courseTypes.forEach(type => courseTypeSelect.add(new Option(type, type)));

        const plans = [...new Set(feeData.map(item => item.plan))];
        plans.forEach(plan => planSelect.add(new Option(plan, plan)));

        // UPDATED: More accurate end date calculation - exactly half duration for 2 batches
        function calculateEndDate() {
            if (!startDateInput.value || !planSelect.value) {
                endDateInput.value = '';
                hideDurationAlert();
                return;
            }

            const startDate = new Date(startDateInput.value + 'T00:00:00');
            let endDate;

            // Extract months from plan (e.g., "3 Months" -> 3)
            const intervalMatch = planSelect.value.match(/(\d+)\s*Month/i);
            if (intervalMatch) {
                const originalMonths = parseInt(intervalMatch[1]);

                if (shiftTypeSelect.value === '2 Batches') {
                    // Calculate the exact end date for original plan
                    const originalEndDate = new Date(startDate);
                    originalEndDate.setMonth(originalEndDate.getMonth() + originalMonths);

                    // Calculate total days in the original plan
                    const timeDiff = originalEndDate.getTime() - startDate.getTime();
                    const totalDays = Math.ceil(timeDiff / (1000 * 3600 * 24));

                    // Add exactly half the days for 2 batches
                    const halfDays = Math.floor(totalDays / 2);
                    endDate = new Date(startDate.getTime() + (halfDays * 24 * 60 * 60 * 1000));

                    // Show duration alert with specific message
                    showDurationAlert(originalMonths, halfDays);
                } else {
                    // Normal calculation for 1 batch
                    endDate = new Date(startDate);
                    endDate.setMonth(endDate.getMonth() + originalMonths);
                    endDate.setDate(endDate.getDate() - 1);
                    hideDurationAlert();
                }
            }

            endDateInput.value = endDate.toISOString().split('T')[0];
        }

        // Show duration alert popup with specific message
        function showDurationAlert(originalMonths, halfDays) {
            let message = '';

            if (originalMonths === 1) {
                message = `Plan duration reduced from 1 month to ${halfDays} days due to 2 batches selection.`;
            } else if (originalMonths === 3) {
                const months = Math.floor(halfDays / 30);
                const days = halfDays % 30;
                if (months > 0 && days > 0) {
                    message = `Plan duration reduced from 3 months to ${months} month and ${days} days due to 2 batches selection.`;
                } else if (months > 0) {
                    message = `Plan duration reduced from 3 months to ${months} month due to 2 batches selection.`;
                } else {
                    message = `Plan duration reduced from 3 months to ${days} days due to 2 batches selection.`;
                }
            } else if (originalMonths === 6) {
                const months = Math.floor(halfDays / 30);
                message = `Plan duration reduced from 6 months to ${months} months due to 2 batches selection.`;
            } else {
                const months = Math.floor(halfDays / 30);
                const days = halfDays % 30;
                if (months > 0 && days > 0) {
                    message = `Plan duration reduced from ${originalMonths} months to ${months} months and ${days} days due to 2 batches selection.`;
                } else if (months > 0) {
                    message = `Plan duration reduced from ${originalMonths} months to ${months} months due to 2 batches selection.`;
                } else {
                    message = `Plan duration reduced from ${originalMonths} months to ${days} days due to 2 batches selection.`;
                }
            }

            durationMessage.textContent = message;
            durationAlert.classList.add('show');
        }

        // Hide duration alert popup
        function hideDurationAlert() {
            durationAlert.classList.remove('show');
        }

        function updatePayableAmount() {
            const foundFee = feeData.find(item => item.plan === planSelect.value && item.course_type === courseTypeSelect.value);
            const totalFee = foundFee ? parseInt(foundFee.normal_fee, 10) : 0;
            const discount = parseInt(discountInput.value, 10) || 0;

            totalFeeInput.value = totalFee;
            payableAmountInput.value = totalFee - discount;
            calculateEndDate(); // Also update end date when fee details change
        }

        // Event listeners for course and fee calculation
        courseTypeSelect.addEventListener('change', updatePayableAmount);
        planSelect.addEventListener('change', updatePayableAmount);
        startDateInput.addEventListener('change', calculateEndDate);
        discountInput.addEventListener('input', updatePayableAmount);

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
            totalPaidDisplay.textContent = '₹' + (cash + online);
        }

        paymentMethodSelect.addEventListener('change', function() {
            paidCashDiv.style.display = 'none';
            paidOnlineDiv.style.display = 'none';
            paidCashInput.value = '0';
            paidOnlineInput.value = '0';

            if (this.value === 'cash') {
                paidCashDiv.style.display = 'block';
                paidCashInput.value = '';
            } else if (this.value === 'online') {
                paidOnlineDiv.style.display = 'block';
                paidOnlineInput.value = '';
            } else if (this.value === 'cash+online') {
                paidCashDiv.style.display = 'block';
                paidOnlineDiv.style.display = 'block';
                paidCashInput.value = '';
                paidOnlineInput.value = '';
            }
            updateTotalPaid();
        });

        paidCashInput.addEventListener('input', updateTotalPaid);
        paidOnlineInput.addEventListener('input', updateTotalPaid);

        // --- UPDATED: Batch Time Logic with Duration Alert ---
        const batchTime2Div = document.getElementById('batch_time_2_div');

        shiftTypeSelect.addEventListener('change', function() {
            batchTime2Div.style.display = (this.value === '2 Batches') ? 'block' : 'none';
            if (this.value !== '2 Batches') {
                document.getElementById('batch_time2_id').value = ''; // Clear selection if hidden
            }

            // Recalculate end date and show/hide duration alert
            calculateEndDate();
        });

        // Initialize calculations on page load if values are pre-filled
        if (courseTypeSelect.value && planSelect.value) {
            updatePayableAmount();
        }
        // Trigger change to set initial state
        paymentMethodSelect.dispatchEvent(new Event('change'));
    });
</script>
<?php
// Send the buffered output to the browser
ob_end_flush();
?>