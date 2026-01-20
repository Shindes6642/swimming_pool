<?php
// start output buffering to prevent "headers already sent" errors
ob_start();

// Ensure session is started before accessing $_SESSION
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

// Use the standardized database connection
require_once '../includes/db.php';

// --- ROLE-AWARE HEADER + SIDEBAR ---
// Prevent double-including a sidebar if a header already included it.
$included = get_included_files();

if (!empty($_SESSION['role']) && $_SESSION['role'] === 'staff') {
    $staff_header  = __DIR__ . '/../staff/header.php';
    $staff_sidebar = __DIR__ . '/../staff/sidebar.php';

    if (file_exists($staff_header)) {
        include_once $staff_header;
        $included = get_included_files();
    } else {
        // fallback to branch header (defensive)
        if (file_exists(__DIR__ . '/header.php')) {
            include_once __DIR__ . '/header.php';
            $included = get_included_files();
        }
    }

    if (file_exists($staff_sidebar) && !in_array($staff_sidebar, $included, true)) {
        include_once $staff_sidebar;
        $included = get_included_files();
    } elseif (file_exists(__DIR__ . '/sidebar.php') && !in_array(__DIR__ . '/sidebar.php', $included, true)) {
        // fallback to branch sidebar if staff sidebar missing
        include_once __DIR__ . '/sidebar.php';
        $included = get_included_files();
    }
} else {
    $branch_header  = __DIR__ . '/header.php';
    $branch_sidebar = __DIR__ . '/sidebar.php';

    if (file_exists($branch_header)) {
        include_once $branch_header;
        $included = get_included_files();
    }

    if (file_exists($branch_sidebar) && !in_array($branch_sidebar, $included, true)) {
        include_once $branch_sidebar;
        $included = get_included_files();
    }
}
// --- END ROLE-AWARE HEADER + SIDEBAR ---

$pool_id      = $_SESSION['pool_id'] ?? 0;
$member_id_pk = isset($_GET['id']) ? (int)$_GET['id'] : 0;
$errors       = [];

// Redirect if no member ID is provided
if ($member_id_pk === 0) {
    header("Location: manage-members.php");
    exit();
}

// --- Fetch existing member data ---
$member = null;
$sql_fetch = "SELECT * FROM members WHERE id = ? AND pool_id = ?";
if ($stmt_fetch = $conn->prepare($sql_fetch)) {
    $stmt_fetch->bind_param("ii", $member_id_pk, $pool_id);
    $stmt_fetch->execute();
    $result = $stmt_fetch->get_result();
    if ($result->num_rows === 1) {
        $member = $result->fetch_assoc();
    } else {
        $_SESSION['error_message'] = "Member not found.";
        header("Location: manage-members.php");
        exit();
    }
    $stmt_fetch->close();
}

// --- Fetch course fees for dynamic dropdowns ---
$fee_options = [];
$fee_sql     = "SELECT plan, course_type, normal_fee FROM course_fees WHERE pool_id = ?";
if ($fee_stmt = $conn->prepare($fee_sql)) {
    $fee_stmt->bind_param("i", $pool_id);
    $fee_stmt->execute();
    $fee_result = $fee_stmt->get_result();
    while ($row = $fee_result->fetch_assoc()) {
        $fee_options[] = $row;
    }
    $fee_stmt->close();
}

// --- Fetch member batch timings ---
$batch_options = [];
$batch_sql     = "SELECT id, batch_name, time FROM member_batch_timings WHERE pool_id = ? ORDER BY time";
if ($batch_stmt = $conn->prepare($batch_sql)) {
    $batch_stmt->bind_param("i", $pool_id);
    $batch_stmt->execute();
    $batch_result = $batch_stmt->get_result();
    while ($row = $batch_result->fetch_assoc()) {
        $batch_options[] = $row;
    }
    $batch_stmt->close();
}

// Default status to the current one until POST overrides it
$current_status = $member['status'] ?? 'active';

// --- Process form on POST ---
if ($_SERVER["REQUEST_METHOD"] == "POST") {
    // Sanitize inputs
    $name             = trim($_POST['name']);
    $contact          = trim($_POST['contact']);
    $gender           = trim($_POST['gender']);
    $profession       = trim($_POST['profession']);
    $address          = trim($_POST['address']);
    $course_type      = trim($_POST['course_type']);
    $plan             = trim($_POST['plan']);
    $start_date       = trim($_POST['start_date']);
    $end_date         = trim($_POST['end_date']);
    $total_fee        = filter_input(INPUT_POST, 'total_fee', FILTER_VALIDATE_INT, ["options" => ["default" => 0]]);

    // Keep existing payment details and status (don't allow changes)
    $payment_method   = $member['payment_method'];
    $paid_cash        = $member['paid_cash'];
    $paid_online      = $member['paid_online'];
    $paid_fee         = $member['paid_fee'];
    $discount_applied = $member['discount_applied'];
    $status           = $member['status']; // Keep existing status
    $shift_type       = trim($_POST['shift_type']);

    // Batch IDs (nullable)
    $batch_time1_id = !empty($_POST['batch_time1_id']) ? (int)$_POST['batch_time1_id'] : null;
    $batch_time2_id = ($shift_type === '2 Batches' && !empty($_POST['batch_time2_id']))
        ? (int)$_POST['batch_time2_id']
        : null;

    if (empty($name)) {
        $errors[] = "Name is required.";
    }

    // Recalculate remaining fee based on existing payment data
    $payable_amount = $total_fee - $discount_applied;
    $remaining_fee  = $payable_amount - $paid_fee;

    // Handle live-photo (webcam)
    $photo_path = $member['photo'];
    if (!empty($_POST['photo_data'])) {
        $img_data   = str_replace('data:image/png;base64,', '', $_POST['photo_data']);
        $decoded    = base64_decode(str_replace(' ', '+', $img_data));
        $target_dir = "../uploads/members/";
        if (!file_exists($target_dir)) mkdir($target_dir, 0777, true);

        $unique_filename = "member_{$member_id_pk}_" . time() . ".png";
        $target_file     = $target_dir . $unique_filename;

        if (file_put_contents($target_file, $decoded)) {
            // Delete old if not default
            if (
                !empty($photo_path)
                && $photo_path !== 'default.png'
                && file_exists($target_dir . $photo_path)
            ) {
                @unlink($target_dir . $photo_path);
            }
            $photo_path = $unique_filename;
        } else {
            $errors[] = "Error saving the new photo.";
        }
    }

    // --- Update DB if no errors ---
    if (empty($errors)) {
        $sql_update = "UPDATE members SET
                        name = ?, contact = ?, gender = ?, profession = ?,
                        address = ?, course_type = ?, plan = ?, start_date = ?,
                        end_date = ?, total_fee = ?, remaining_fee = ?,
                        photo = ?, shift_type = ?, batch_time1_id = ?,
                        batch_time2_id = ?
                       WHERE id = ? AND pool_id = ?";

        if ($stmt_update = $conn->prepare($sql_update)) {
            // Updated bind_param to match the new query (removed payment and status fields)
            $stmt_update->bind_param(
                "sssssssssisisiii",
                $name,
                $contact,
                $gender,
                $profession,
                $address,
                $course_type,
                $plan,
                $start_date,
                $end_date,
                $total_fee,
                $remaining_fee,
                $photo_path,
                $shift_type,
                $batch_time1_id,
                $batch_time2_id,
                $member_id_pk,
                $pool_id
            );

            if ($stmt_update->execute()) {
                $_SESSION['success_message'] = "Member details updated successfully!";
                header("Location: view-member.php?id=$member_id_pk");
                exit;
            } else {
                $errors[] = "Database update failed: " . $stmt_update->error;
            }
            $stmt_update->close();
        }
    }
}

$conn->close();

// Determine initial batch-count dropdown state
$shift_count = ($member['shift_type'] === '2 Batches') ? '2' : '1';
?>

<div class="content-wrapper">
    <section class="content-header">
        <div class="container-fluid">
            <h1>Edit Member Details</h1>
        </div>
    </section>

    <section class="content">
        <div class="container-fluid">
            <form action="edit-member.php?id=<?php echo $member_id_pk; ?>" method="post">
                <div class="row">
                    <!-- Left column: form fields -->
                    <div class="col-md-8">
                        <div class="card card-primary">
                            <div class="card-header">
                                <h3 class="card-title">
                                    Editing Member ID: <?php echo htmlspecialchars($member['member_id']); ?>
                                </h3>
                            </div>
                            <div class="card-body">
                                <?php if (!empty($errors)): ?>
                                    <div class="alert alert-danger">
                                        <ul><?php foreach ($errors as $e) echo "<li>$e</li>"; ?></ul>
                                    </div>
                                <?php endif; ?>

                                <!-- Personal Details -->
                                <h5 class="text-primary mt-3">Personal Details</h5>
                                <div class="row">
                                    <div class="col-md-4 form-group">
                                        <label>Full Name</label>
                                        <input type="text" name="name" class="form-control"
                                            value="<?php echo htmlspecialchars($member['name']); ?>" required>
                                    </div>
                                    <div class="col-md-4 form-group">
                                        <label>Contact</label>
                                        <input type="text" name="contact" class="form-control"
                                            value="<?php echo htmlspecialchars($member['contact']); ?>" required>
                                    </div>
                                    <div class="col-md-4 form-group">
                                        <label>Gender</label>
                                        <select name="gender" class="form-control" required>
                                            <?php foreach (['Male', 'Female', 'Other'] as $g): ?>
                                                <option value="<?php echo $g; ?>"
                                                    <?php if ($member['gender'] == $g) echo 'selected'; ?>>
                                                    <?php echo $g; ?>
                                                </option>
                                            <?php endforeach; ?>
                                        </select>
                                    </div>
                                </div>

                                <div class="row">
                                    <div class="col-md-4 form-group">
                                        <label>Profession</label>
                                        <input type="text" name="profession" class="form-control"
                                            value="<?php echo htmlspecialchars($member['profession']); ?>">
                                    </div>
                                    <div class="col-md-8 form-group">
                                        <label>Address</label>
                                        <input type="text" name="address" class="form-control"
                                            value="<?php echo htmlspecialchars($member['address']); ?>">
                                    </div>
                                </div>

                                <!-- Course & Payment -->
                                <h5 class="text-primary mt-4">Course & Fee Details</h5>
                                <div class="row">
                                    <div class="col-md-4 form-group">
                                        <label>Course Type</label>
                                        <select id="course_type" name="course_type" class="form-control" required></select>
                                    </div>
                                    <div class="col-md-4 form-group">
                                        <label>Plan</label>
                                        <select id="plan" name="plan" class="form-control" required></select>
                                    </div>
                                    <div class="col-md-4 form-group">
                                        <label>Start Date</label>
                                        <input type="date" id="start_date" name="start_date" class="form-control"
                                            value="<?php echo htmlspecialchars($member['start_date']); ?>" required>
                                    </div>
                                </div>

                                <div class="row">
                                    <div class="col-md-4 form-group">
                                        <label>End Date</label>
                                        <input type="date" id="end_date" name="end_date" class="form-control"
                                            value="<?php echo htmlspecialchars($member['end_date']); ?>" required>
                                    </div>
                                    <div class="col-md-4 form-group">
                                        <label>Total Fee</label>
                                        <input type="number" id="total_fee" name="total_fee" class="form-control"
                                            value="<?php echo htmlspecialchars($member['total_fee']); ?>" required>
                                    </div>
                                </div>

                                <!-- Payment Details Section - DISABLED/READ-ONLY -->
                                <h5 class="text-primary mt-4">Payment Details <span class="badge badge-secondary">Read Only</span></h5>
                                <div class="row">
                                    <div class="col-md-4 form-group">
                                        <label for="payment_method">Payment Method</label>
                                        <input type="text" class="form-control" value="<?php echo ucfirst(str_replace('+', ' + ', $member['payment_method'])); ?>" readonly style="background-color: #f8f9fa;">
                                    </div>
                                    <div class="col-md-4 form-group">
                                        <label>Discount Applied (₹)</label>
                                        <input type="text" class="form-control" value="₹<?php echo htmlspecialchars($member['discount_applied']); ?>" readonly style="background-color: #f8f9fa;">
                                    </div>
                                    <div class="col-md-4 form-group">
                                        <label>Total Paid Amount</label>
                                        <input type="text" class="form-control" value="₹<?php echo htmlspecialchars($member['paid_fee']); ?>" readonly style="background-color: #f8f9fa;">
                                    </div>
                                </div>
                                <div class="row">
                                    <div class="col-md-4 form-group">
                                        <label>Paid by Cash</label>
                                        <input type="text" class="form-control" value="₹<?php echo htmlspecialchars($member['paid_cash']); ?>" readonly style="background-color: #f8f9fa;">
                                    </div>
                                    <div class="col-md-4 form-group">
                                        <label>Paid by Online</label>
                                        <input type="text" class="form-control" value="₹<?php echo htmlspecialchars($member['paid_online']); ?>" readonly style="background-color: #f8f9fa;">
                                    </div>
                                    <div class="col-md-4 form-group">
                                        <label>Remaining Fee</label>
                                        <input type="text" class="form-control" value="₹<?php echo htmlspecialchars($member['remaining_fee']); ?>" readonly style="background-color: #f8f9fa;">
                                    </div>
                                </div>

                                <!-- Status - DISABLED/READ-ONLY -->
                                <div class="row">
                                    <div class="col-md-4 form-group">
                                        <label>Status <span class="badge badge-secondary">Read Only</span></label>
                                        <input type="text" class="form-control" value="<?php echo ucfirst($member['status']); ?>" readonly style="background-color: #f8f9fa;">
                                    </div>
                                </div>

                                <!-- Batch Details -->
                                <h5 class="text-primary mt-4">Batch Details</h5>
                                <div class="row">
                                    <div class="col-md-4 form-group">
                                        <label>Number of Batches</label>
                                        <select id="shift_type" name="shift_type" class="form-control" required>
                                            <option value="1 Batch" <?php echo ($shift_count == '1') ? 'selected' : ''; ?>>1 Batch</option>
                                            <option value="2 Batches" <?php echo ($shift_count == '2') ? 'selected' : ''; ?>>2 Batches</option>
                                        </select>
                                    </div>
                                    <div class="col-md-4 form-group">
                                        <label>Batch Time 1</label>
                                        <select name="batch_time1_id" class="form-control">
                                            <option value="">Select Batch 1</option>
                                            <?php foreach ($batch_options as $b): ?>
                                                <option value="<?php echo $b['id']; ?>"
                                                    <?php echo ($member['batch_time1_id'] == $b['id']) ? 'selected' : ''; ?>>
                                                    <?php echo htmlspecialchars($b['batch_name']) . " (" . date('h:i A', strtotime($b['time'])) . ")"; ?>
                                                </option>
                                            <?php endforeach; ?>
                                        </select>
                                    </div>
                                    <div class="col-md-4 form-group" id="batch_time_2_div"
                                        style="display:<?php echo ($shift_count == '2') ? 'block' : 'none'; ?>;">
                                        <label>Batch Time 2</label>
                                        <select name="batch_time2_id" class="form-control">
                                            <option value="">Select Batch 2</option>
                                            <?php foreach ($batch_options as $b): ?>
                                                <option value="<?php echo $b['id']; ?>"
                                                    <?php echo ($member['batch_time2_id'] == $b['id']) ? 'selected' : ''; ?>>
                                                    <?php echo htmlspecialchars($b['batch_name']) . " (" . date('h:i A', strtotime($b['time'])) . ")"; ?>
                                                </option>
                                            <?php endforeach; ?>
                                        </select>
                                    </div>
                                </div>

                            </div><!-- /.card-body -->
                            <div class="card-footer">
                                <button type="submit" class="btn btn-primary">Update Member Details</button>
                                <a href="view-member.php?id=<?php echo $member_id_pk; ?>" class="btn btn-secondary">Cancel</a>
                            </div>
                        </div>
                    </div>

                    <!-- Right column: live photo -->
                    <div class="col-md-4">
                        <div class="card card-info">
                            <div class="card-header">
                                <h3 class="card-title">Update Live Photo</h3>
                            </div>
                            <div class="card-body text-center">
                                <label>Current Photo</label>
                                <img id="snapshot" src="../uploads/members/<?php echo $member['photo'] ?: 'default.png'; ?>"
                                    class="img-fluid rounded mb-3" style="width:100%;">
                                <hr>
                                <label>New Photo Preview</label>
                                <video id="webcam" autoplay playsinline width="100%" class="rounded bg-light"></video>
                                <canvas id="canvas" class="d-none"></canvas>
                                <input type="hidden" name="photo_data" id="photo_data">
                                <button type="button" id="start-camera" class="btn btn-info btn-block mt-3">
                                    <i class="fas fa-camera"></i> Start Camera
                                </button>
                                <button type="button" id="capture-photo" class="btn btn-success btn-block" disabled>
                                    <i class="fas fa-camera-retro"></i> Capture New Photo
                                </button>
                            </div>
                        </div>
                    </div>

                </div>
            </form>
        </div>
    </section>
</div>
<?php
// === role-aware footer include (replace existing footer include) ===
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

$included = get_included_files();

if (!empty($_SESSION['role']) && $_SESSION['role'] === 'staff') {
    $staff_footer = __DIR__ . '/../staff/footer.php';
    if (file_exists($staff_footer) && !in_array($staff_footer, $included, true)) {
        include_once $staff_footer;
    } else {
        // fallback to branch footer if staff footer is missing
        $branch_footer = __DIR__ . '/footer.php';
        if (file_exists($branch_footer) && !in_array($branch_footer, $included, true)) include_once $branch_footer;
    }
} else {
    $branch_footer = __DIR__ . '/footer.php';
    if (file_exists($branch_footer) && !in_array($branch_footer, $included, true)) include_once $branch_footer;
}
?>

<script>
    document.addEventListener('DOMContentLoaded', function() {
        // Webcam setup
        const webcam = document.getElementById('webcam'),
            canvas = document.getElementById('canvas'),
            snapshotImg = document.getElementById('snapshot'),
            photoInput = document.getElementById('photo_data'),
            startBtn = document.getElementById('start-camera'),
            capBtn = document.getElementById('capture-photo');
        let stream = null;

        startBtn.addEventListener('click', async () => {
            if (stream) stream.getTracks().forEach(t => t.stop());
            try {
                stream = await navigator.mediaDevices.getUserMedia({
                    video: true
                });
                webcam.srcObject = stream;
                capBtn.disabled = false;
            } catch {
                alert("Camera access denied.");
            }
        });

        capBtn.addEventListener('click', () => {
            if (!stream) return;
            canvas.width = webcam.videoWidth;
            canvas.height = webcam.videoHeight;
            canvas.getContext('2d').drawImage(webcam, 0, 0);
            const dataURL = canvas.toDataURL('image/png');
            snapshotImg.src = dataURL;
            photoInput.value = dataURL;
        });

        // Dynamic fees
        const feeData = <?php echo json_encode($fee_options); ?>,
            ctSel = document.getElementById('course_type'),
            planSel = document.getElementById('plan'),
            tfInput = document.getElementById('total_fee'),
            startDateInput = document.getElementById('start_date'),
            endDateInput = document.getElementById('end_date');

        [...new Set(feeData.map(f => f.course_type))].forEach(type => {
            const o = new Option(type, type);
            if (type === '<?php echo $member['course_type']; ?>') o.selected = true;
            ctSel.add(o);
        });
        [...new Set(feeData.map(f => f.plan))].forEach(pl => {
            const o = new Option(pl, pl);
            if (pl === '<?php echo $member['plan']; ?>') o.selected = true;
            planSel.add(o);
        });

        function calculateEndDate() {
            if (!startDateInput.value || !planSel.value) {
                endDateInput.value = '';
                return;
            }
            const startDateObj = new Date(startDateInput.value);
            let endDateObj = new Date(startDateObj);

            const intervalMatch = planSel.value.match(/(\d+)\s*Month/);
            if (intervalMatch) {
                endDateObj.setMonth(startDateObj.getMonth() + parseInt(intervalMatch[1]));
            }
            endDateInput.value = endDateObj.toISOString().split('T')[0];
        }

        function updateFees() {
            const found = feeData.find(f => f.plan === planSel.value && f.course_type === ctSel.value);
            tfInput.value = found ? found.normal_fee : 0;
            calculateEndDate();
        }

        ctSel.addEventListener('change', updateFees);
        planSel.addEventListener('change', updateFees);
        startDateInput.addEventListener('change', calculateEndDate);
        updateFees();

        // Show/hide second batch
        const shiftSel = document.getElementById('shift_type'),
            div2 = document.getElementById('batch_time_2_div');
        shiftSel.addEventListener('change', () => {
            div2.style.display = (shiftSel.value === '2 Batches') ? 'block' : 'none';
        });
    });
</script>

<?php
// flush the buffer and send output
ob_end_flush();
?>