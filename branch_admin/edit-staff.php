<?php
// Start output buffering to prevent header errors
ob_start();

// Use the new, standardized database connection first
require_once '../includes/db.php';

// The header file should start the session
include 'header.php';
include 'sidebar.php';

$pool_id = $_SESSION['pool_id'];
$staff_id = isset($_GET['id']) ? (int)$_GET['id'] : 0;
$errors = [];

// Redirect if no staff ID is provided
if ($staff_id === 0) {
    ob_end_clean(); // Clear output buffer before redirect
    header("Location: manage-staff.php");
    exit();
}

// --- Fetch Batch Timings for this Branch ---
$batch_options = [];
$batch_sql = "SELECT id, batch_name, time FROM batch_timings WHERE pool_id = ? ORDER BY time";
if ($batch_stmt = $conn->prepare($batch_sql)) {
    $batch_stmt->bind_param("i", $pool_id);
    $batch_stmt->execute();
    $batch_result = $batch_stmt->get_result();
    while ($row = $batch_result->fetch_assoc()) {
        $batch_options[] = $row;
    }
    $batch_stmt->close();
}

// --- Fetch Current Staff Data for the Form ---
$staff_data = null;
$sql_fetch = "SELECT * FROM staff WHERE id = ? AND pool_id = ?";
if ($stmt_fetch = $conn->prepare($sql_fetch)) {
    $stmt_fetch->bind_param("ii", $staff_id, $pool_id);
    $stmt_fetch->execute();
    $result = $stmt_fetch->get_result();
    if ($result->num_rows === 1) {
        $staff_data = $result->fetch_assoc();
    } else {
        ob_end_clean(); // Clear output buffer before redirect
        $_SESSION['error_message'] = "Staff member not found.";
        header("Location: manage-staff.php");
        exit();
    }
    $stmt_fetch->close();
}

// --- Handle Form Update ---
if ($_SERVER["REQUEST_METHOD"] == "POST") {
    // Sanitize and validate form data
    $name = trim($_POST['name']);
    $mobile_number = trim($_POST['mobile_number']);
    $gender = trim($_POST['gender']);
    $address = trim($_POST['address']);
    $role = trim($_POST['role']);
    $username = trim($_POST['username']);
    $password = trim($_POST['password']);
    $salary = filter_input(INPUT_POST, 'salary', FILTER_VALIDATE_INT);
    $shift_count = $_POST['shift_count'];

    $shift1_in_id = !empty($_POST['shift1_in_id']) ? (int)$_POST['shift1_in_id'] : null;
    $shift1_out_id = !empty($_POST['shift1_out_id']) ? (int)$_POST['shift1_out_id'] : null;
    $shift2_in_id = ($shift_count == '2' && !empty($_POST['shift2_in_id'])) ? (int)$_POST['shift2_in_id'] : null;
    $shift2_out_id = ($shift_count == '2' && !empty($_POST['shift2_out_id'])) ? (int)$_POST['shift2_out_id'] : null;

    if (empty($name) || empty($mobile_number) || empty($role) || $salary === false || $salary <= 0) {
        $errors[] = "Please fill all required fields with valid data.";
    }

    if ($shift_count == '2' && ($shift1_in_id === $shift2_in_id || $shift1_out_id === $shift2_out_id)) {
        $errors[] = "Shift 1 and Shift 2 cannot use the same timings.";
    }

    // Validate username and password
    if (!empty($username) && empty($password)) {
        $errors[] = "Password is required when username is provided.";
    }
    if (!empty($password) && empty($username)) {
        $errors[] = "Username is required when password is provided.";
    }

    // Check if username already exists (excluding current staff member)
    if (!empty($username) && $username !== $staff_data['username']) {
        $check_username_sql = "SELECT id FROM staff WHERE username = ? AND pool_id = ? AND id != ?";
        if ($check_stmt = $conn->prepare($check_username_sql)) {
            $check_stmt->bind_param("sii", $username, $pool_id, $staff_id);
            $check_stmt->execute();
            $check_result = $check_stmt->get_result();
            if ($check_result->num_rows > 0) {
                $errors[] = "Username already exists. Please choose a different username.";
            }
            $check_stmt->close();
        }
    }

    // --- Handle Live Photo Data ---
    $photo_path = $staff_data['photo']; // Keep old photo by default
    if (isset($_POST['photo_data']) && !empty($_POST['photo_data'])) {
        $img_data = str_replace('data:image/png;base64,', '', $_POST['photo_data']);
        $decoded_data = base64_decode(str_replace(' ', '+', $img_data));

        $target_dir = "../uploads/staff/";
        if (!file_exists($target_dir)) mkdir($target_dir, 0777, true);

        $unique_filename = "staff_" . $staff_id . "_" . time() . ".png";

        if (file_put_contents($target_dir . $unique_filename, $decoded_data)) {
            // If new photo saves, delete the old one (if it's not the default placeholder)
            if (!empty($photo_path) && file_exists($target_dir . $photo_path)) {
                unlink($target_dir . $photo_path);
            }
            $photo_path = $unique_filename;
        } else {
            $errors[] = "Error: Could not save the captured photo.";
        }
    }

    if (empty($errors)) {
        // Prepare password handling
        $hashed_password = null;
        $password_update = "";
        
        // If password is provided, hash it
        if (!empty($password)) {
            $hashed_password = password_hash($password, PASSWORD_DEFAULT);
            $password_update = ", password=?";
        }
        
        // If username is empty, set it to NULL
        $username = !empty($username) ? $username : null;

        // Build the SQL query conditionally
        if (!empty($password)) {
            $sql = "UPDATE staff SET name=?, mobile_number=?, gender=?, address=?, role=?, salary=?, shift1_in_id=?, shift1_out_id=?, shift2_in_id=?, shift2_out_id=?, photo=?, username=?, password=? WHERE id=? AND pool_id=?";
        } else {
            $sql = "UPDATE staff SET name=?, mobile_number=?, gender=?, address=?, role=?, salary=?, shift1_in_id=?, shift1_out_id=?, shift2_in_id=?, shift2_out_id=?, photo=?, username=? WHERE id=? AND pool_id=?";
        }

        if ($stmt = $conn->prepare($sql)) {
            if (!empty($password)) {
                // 15 parameters: name, mobile, gender, address, role, salary, shift1_in, shift1_out, shift2_in, shift2_out, photo, username, password, staff_id, pool_id
                $stmt->bind_param("sssssiiiiisssii", $name, $mobile_number, $gender, $address, $role, $salary, $shift1_in_id, $shift1_out_id, $shift2_in_id, $shift2_out_id, $photo_path, $username, $hashed_password, $staff_id, $pool_id);
            } else {
                // 14 parameters: name, mobile, gender, address, role, salary, shift1_in, shift1_out, shift2_in, shift2_out, photo, username, staff_id, pool_id
                $stmt->bind_param("sssssiiiiissii", $name, $mobile_number, $gender, $address, $role, $salary, $shift1_in_id, $shift1_out_id, $shift2_in_id, $shift2_out_id, $photo_path, $username, $staff_id, $pool_id);
            }

            if ($stmt->execute()) {
                ob_end_clean(); // Clear output buffer before redirect
                $_SESSION['success_message'] = "Staff member details updated successfully!";
                header("Location: manage-staff.php");
                exit();
            } else {
                $errors[] = "Database Error: " . $stmt->error;
            }
            $stmt->close();
        } else {
            $errors[] = "Database Error: " . $conn->error;
        }
    }
}

// Determine number of shifts for the dropdown
$shift_count = (!empty($staff_data['shift2_in_id']) || !empty($staff_data['shift2_out_id'])) ? '2' : '1';

// End output buffering and flush content
ob_end_flush();
?>

<div class="content-wrapper">
    <section class="content-header">
        <div class="container-fluid">
            <h1>Edit Staff Member</h1>
        </div>
    </section>

    <section class="content">
        <div class="container-fluid">
            <form action="edit-staff.php?id=<?php echo $staff_id; ?>" method="post">
                <div class="row">
                    <div class="col-md-8">
                        <div class="card card-primary">
                            <div class="card-header">
                                <h3 class="card-title">Editing Details for <?php echo htmlspecialchars($staff_data['name']); ?></h3>
                            </div>
                            <div class="card-body">
                                <?php if (!empty($errors)): ?>
                                    <div class="alert alert-danger">
                                        <ul><?php foreach ($errors as $error) echo "<li>" . htmlspecialchars($error) . "</li>"; ?></ul>
                                    </div>
                                <?php endif; ?>

                                <div class="row">
                                    <div class="col-md-6 form-group">
                                        <label>Staff Full Name</label>
                                        <input type="text" name="name" class="form-control" value="<?php echo htmlspecialchars($staff_data['name']); ?>" required>
                                    </div>
                                    <div class="col-md-6 form-group">
                                        <label>Mobile Number</label>
                                        <input type="tel" name="mobile_number" class="form-control" value="<?php echo htmlspecialchars($staff_data['mobile_number']); ?>" required>
                                    </div>
                                </div>
                                <div class="row">
                                    <div class="col-md-6 form-group">
                                        <label>Gender</label>
                                        <select name="gender" class="form-control" required>
                                            <option value="Male" <?php if ($staff_data['gender'] === 'Male') echo 'selected'; ?>>Male</option>
                                            <option value="Female" <?php if ($staff_data['gender'] === 'Female') echo 'selected'; ?>>Female</option>
                                            <option value="Other" <?php if ($staff_data['gender'] === 'Other') echo 'selected'; ?>>Other</option>
                                        </select>
                                    </div>
                                    <div class="col-md-6 form-group">
                                        <label>Role / Position</label>
                                        <input type="text" name="role" class="form-control" value="<?php echo htmlspecialchars($staff_data['role']); ?>" required>
                                    </div>
                                </div>
                                <div class="form-group">
                                    <label>Address</label>
                                    <textarea name="address" class="form-control"><?php echo htmlspecialchars($staff_data['address']); ?></textarea>
                                </div>

                                <hr>
                                <h5 class="mt-4 mb-3 text-info">Login Credentials</h5>
                                <div class="row">
                                    <div class="col-md-6 form-group">
                                        <label>Username</label>
                                        <input type="text" name="username" class="form-control" value="<?php echo htmlspecialchars($staff_data['username']); ?>" placeholder="Enter username for system login">
                                        <small class="form-text text-muted">Leave empty to remove system access</small>
                                    </div>
                                    <div class="col-md-6 form-group">
                                        <label>New Password</label>
                                        <input type="password" name="password" class="form-control" placeholder="Leave empty to keep current password">
                                        <small class="form-text text-muted">
                                            <?php if (!empty($staff_data['username'])): ?>
                                                Current: Password is set. Leave empty to keep unchanged.
                                            <?php else: ?>
                                                Required only if username is provided
                                            <?php endif; ?>
                                        </small>
                                    </div>
                                </div>

                                <hr>
                                <h5 class="mt-4 mb-3 text-primary">Shift Timings</h5>
                                <div class="form-group">
                                    <label>Number of Shifts</label>
                                    <select id="shift_count" name="shift_count" class="form-control">
                                        <option value="1" <?php if ($shift_count === '1') echo 'selected'; ?>>1 Shift</option>
                                        <option value="2" <?php if ($shift_count === '2') echo 'selected'; ?>>2 Shifts</option>
                                    </select>
                                </div>
                                <div class="row">
                                    <div class="col-md-6 form-group">
                                        <label>Shift 1 In-Time</label>
                                        <select name="shift1_in_id" class="form-control" required>
                                            <option value="">-- Select Time --</option>
                                            <?php foreach ($batch_options as $b): ?>
                                                <option value="<?php echo $b['id']; ?>" <?php echo ($staff_data['shift1_in_id'] == $b['id']) ? 'selected' : ''; ?>>
                                                    <?php echo $b['batch_name']; ?> (<?php echo date('h:i A', strtotime($b['time'])); ?>)
                                                </option>
                                            <?php endforeach; ?>
                                        </select>
                                    </div>
                                    <div class="col-md-6 form-group">
                                        <label>Shift 1 Out-Time</label>
                                        <select name="shift1_out_id" class="form-control" required>
                                            <option value="">-- Select Time --</option>
                                            <?php foreach ($batch_options as $b): ?>
                                                <option value="<?php echo $b['id']; ?>" <?php echo ($staff_data['shift1_out_id'] == $b['id']) ? 'selected' : ''; ?>>
                                                    <?php echo $b['batch_name']; ?> (<?php echo date('h:i A', strtotime($b['time'])); ?>)
                                                </option>
                                            <?php endforeach; ?>
                                        </select>
                                    </div>
                                </div>
                                <div class="row" id="shift_2_div" style="display: <?php echo ($shift_count === '2') ? 'flex' : 'none'; ?>;">
                                    <div class="col-md-6 form-group">
                                        <label>Shift 2 In-Time</label>
                                        <select name="shift2_in_id" class="form-control">
                                            <option value="">-- Select Time --</option>
                                            <?php foreach ($batch_options as $b): ?>
                                                <option value="<?php echo $b['id']; ?>" <?php echo ($staff_data['shift2_in_id'] == $b['id']) ? 'selected' : ''; ?>>
                                                    <?php echo $b['batch_name']; ?> (<?php echo date('h:i A', strtotime($b['time'])); ?>)
                                                </option>
                                            <?php endforeach; ?>
                                        </select>
                                    </div>
                                    <div class="col-md-6 form-group">
                                        <label>Shift 2 Out-Time</label>
                                        <select name="shift2_out_id" class="form-control">
                                            <option value="">-- Select Time --</option>
                                            <?php foreach ($batch_options as $b): ?>
                                                <option value="<?php echo $b['id']; ?>" <?php echo ($staff_data['shift2_out_id'] == $b['id']) ? 'selected' : ''; ?>>
                                                    <?php echo $b['batch_name']; ?> (<?php echo date('h:i A', strtotime($b['time'])); ?>)
                                                </option>
                                            <?php endforeach; ?>
                                        </select>
                                    </div>
                                </div>
                                <hr>
                                <div class="form-group">
                                    <label>Salary (per month)</label>
                                    <div class="input-group">
                                        <div class="input-group-prepend">
                                            <span class="input-group-text">₹</span>
                                        </div>
                                        <input type="number" name="salary" class="form-control" value="<?php echo htmlspecialchars($staff_data['salary']); ?>" required>
                                    </div>
                                </div>
                            </div>
                            <div class="card-footer">
                                <button type="submit" class="btn btn-primary">Update Details</button>
                                <a href="manage-staff.php" class="btn btn-secondary">Cancel</a>
                            </div>
                        </div>
                    </div>
                    <div class="col-md-4">
                        <div class="card card-info">
                            <div class="card-header">
                                <h3 class="card-title">Update Live Photo</h3>
                            </div>
                            <div class="card-body text-center">
                                <label>Current Photo</label>
                                <img id="snapshot" src="../uploads/staff/<?php echo !empty($staff_data['photo']) ? htmlspecialchars($staff_data['photo']) : 'default.png'; ?>" class="img-fluid rounded mb-3" style="width: 100%; height: 200px; object-fit: cover;">
                                <hr>
                                <label>New Photo Preview</label>
                                <video id="webcam" autoplay playsinline width="100%" height="auto" class="rounded bg-light"></video>
                                <canvas id="canvas" class="d-none"></canvas>
                                <input type="hidden" name="photo_data" id="photo_data">
                                <input type="hidden" name="existing_photo" value="<?php echo htmlspecialchars($staff_data['photo']); ?>">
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

<?php include '../footer.php'; ?>

<script>
    document.addEventListener('DOMContentLoaded', function() {
        // Shift visibility logic
        const shiftCountSelect = document.getElementById('shift_count');
        const shift2Div = document.getElementById('shift_2_div');
        shiftCountSelect.addEventListener('change', function() {
            shift2Div.style.display = (this.value === '2') ? 'flex' : 'none';
        });
        shiftCountSelect.dispatchEvent(new Event('change'));

        // Webcam logic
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
                alert("Camera access denied. Please grant permission in your browser.");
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
    });
</script>