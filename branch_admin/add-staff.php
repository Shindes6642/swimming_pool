<?php
// Use the new, standardized database connection first
require_once '../includes/db.php';

// The header file should start the session
include 'header.php';
include 'sidebar.php';

// --- INITIALIZATION ---
$name = $mobile_number = $gender = $address = $role = $username = $password = "";
$salary = 0;
$errors = [];
$success_msg = "";
$pool_id = $_SESSION['pool_id'];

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

// --- PROCESS FORM SUBMISSION ---
if ($_SERVER["REQUEST_METHOD"] == "POST") {

    // --- 1. Sanitize and Validate Form Data ---
    $name = trim($_POST['name']);
    $mobile_number = trim($_POST['mobile_number']);
    $gender = trim($_POST['gender']);
    $address = trim($_POST['address']);
    $role = trim($_POST['role']);
    $username = trim($_POST['username']);
    $password = trim($_POST['password']);
    $salary = filter_input(INPUT_POST, 'salary', FILTER_VALIDATE_INT);
    $shift_count = $_POST['shift_count'];

    // Get selected Shift IDs from the form
    $shift1_in_id = !empty($_POST['shift1_in_id']) ? (int)$_POST['shift1_in_id'] : null;
    $shift1_out_id = !empty($_POST['shift1_out_id']) ? (int)$_POST['shift1_out_id'] : null;
    $shift2_in_id = ($shift_count == '2' && !empty($_POST['shift2_in_id'])) ? (int)$_POST['shift2_in_id'] : null;
    $shift2_out_id = ($shift_count == '2' && !empty($_POST['shift2_out_id'])) ? (int)$_POST['shift2_out_id'] : null;

    if (empty($name) || empty($mobile_number) || empty($role) || empty($shift1_in_id) || empty($shift1_out_id)) {
        $errors[] = "Name, Mobile, Role, and a full Shift 1 (In and Out) are required.";
    }
    if ($salary === false || $salary <= 0) {
        $errors[] = "A valid, positive salary is required.";
    }
    if ($shift_count == '2' && ($shift1_in_id === $shift2_in_id || $shift1_out_id === $shift2_out_id)) {
        $errors[] = "Shift 1 and Shift 2 cannot use the same timings.";
    }

    // Validate username and password if provided
    if (!empty($username) && empty($password)) {
        $errors[] = "Password is required when username is provided.";
    }
    if (!empty($password) && empty($username)) {
        $errors[] = "Username is required when password is provided.";
    }

    // Check if username already exists (if provided)
    if (!empty($username)) {
        $check_username_sql = "SELECT id FROM staff WHERE username = ? AND pool_id = ?";
        if ($check_stmt = $conn->prepare($check_username_sql)) {
            $check_stmt->bind_param("si", $username, $pool_id);
            $check_stmt->execute();
            $check_result = $check_stmt->get_result();
            if ($check_result->num_rows > 0) {
                $errors[] = "Username already exists. Please choose a different username.";
            }
            $check_stmt->close();
        }
    }

    // --- 2. Handle Live Photo Data ---
    $photo_path = ""; // Default to empty
    if (isset($_POST['photo_data']) && !empty($_POST['photo_data'])) {
        $img_data = str_replace('data:image/png;base64,', '', $_POST['photo_data']);
        $decoded_data = base64_decode(str_replace(' ', '+', $img_data));

        $target_dir = "../uploads/staff/"; // Use a dedicated staff folder
        if (!file_exists($target_dir)) mkdir($target_dir, 0777, true);

        $unique_filename = "staff_" . $pool_id . "_" . time() . ".png";
        $photo_path = $unique_filename;
        $target_file = $target_dir . $unique_filename;

        if (!file_put_contents($target_file, $decoded_data)) {
            $errors[] = "Error: Could not save the captured photo.";
        }
    }

    // --- 3. Insert into Database (only if there are no errors) ---
    if (empty($errors)) {
        $barcode = 'STAFF-' . $pool_id . '-' . time();

        // Hash password if provided
        $hashed_password = !empty($password) ? password_hash($password, PASSWORD_DEFAULT) : null;

        $sql = "INSERT INTO staff (pool_id, name, mobile_number, gender, address, role, salary, shift1_in_id, shift1_out_id, shift2_in_id, shift2_out_id, barcode, photo, username, password) 
                VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)";

        if ($stmt = $conn->prepare($sql)) {
            // The type string now has 15 characters to match the 15 variables.
            $stmt->bind_param(
                "isssssiiiiissss",
                $pool_id,
                $name,
                $mobile_number,
                $gender,
                $address,
                $role,
                $salary,
                $shift1_in_id,
                $shift1_out_id,
                $shift2_in_id,
                $shift2_out_id,
                $barcode,
                $photo_path,
                $username,
                $hashed_password
            );

            if ($stmt->execute()) {
                $success_msg = "Staff member '" . htmlspecialchars($name) . "' added successfully!";
                // Clear form for next entry
                $name = $mobile_number = $gender = $address = $role = $username = $password = "";
                $salary = 0;
            } else {
                $errors[] = "Database Error: " . $stmt->error;
            }
            $stmt->close();
        } else {
            $errors[] = "Database Error: " . $conn->error;
        }
    }
}
?>

<div class="content-wrapper">
    <section class="content-header">
        <div class="container-fluid">
            <h1>Add New Staff Member</h1>
        </div>
    </section>

    <section class="content">
        <div class="container-fluid">
            <form action="add-staff.php" method="post">
                <div class="row">
                    <div class="col-md-8">
                        <div class="card card-primary">
                            <div class="card-header">
                                <h3 class="card-title">Staff Details</h3>
                            </div>
                            <div class="card-body">
                                <?php if (!empty($success_msg)): ?>
                                    <div class="alert alert-success"><?php echo htmlspecialchars($success_msg); ?></div>
                                <?php endif; ?>
                                <?php if (!empty($errors)): ?>
                                    <div class="alert alert-danger">
                                        <ul><?php foreach ($errors as $error) echo "<li>" . htmlspecialchars($error) . "</li>"; ?></ul>
                                    </div>
                                <?php endif; ?>

                                <div class="row">
                                    <div class="col-md-6 form-group">
                                        <label>Staff Full Name</label>
                                        <input type="text" name="name" class="form-control" value="<?php echo htmlspecialchars($name); ?>" required>
                                    </div>
                                    <div class="col-md-6 form-group">
                                        <label>Mobile Number</label>
                                        <input type="tel" name="mobile_number" class="form-control" value="<?php echo htmlspecialchars($mobile_number); ?>" required>
                                    </div>
                                </div>
                                <div class="row">
                                    <div class="col-md-6 form-group">
                                        <label>Gender</label>
                                        <select name="gender" class="form-control" required>
                                            <option value="">-- Select Gender --</option>
                                            <option value="Male" <?php echo ($gender == 'Male') ? 'selected' : ''; ?>>Male</option>
                                            <option value="Female" <?php echo ($gender == 'Female') ? 'selected' : ''; ?>>Female</option>
                                            <option value="Other" <?php echo ($gender == 'Other') ? 'selected' : ''; ?>>Other</option>
                                        </select>
                                    </div>
                                    <div class="col-md-6 form-group">
                                        <label>Role / Position</label>
                                        <input type="text" name="role" class="form-control" value="<?php echo htmlspecialchars($role); ?>" placeholder="e.g., Coach, Manager" required>
                                    </div>
                                </div>
                                <div class="form-group">
                                    <label>Address</label>
                                    <textarea name="address" class="form-control"><?php echo htmlspecialchars($address); ?></textarea>
                                </div>

                                <hr>
                                <h5 class="mt-4 mb-3 text-info">Login Credentials (Optional)</h5>
                                <div class="row">
                                    <div class="col-md-6 form-group">
                                        <label>Username</label>
                                        <input type="text" name="username" class="form-control" value="<?php echo htmlspecialchars($username); ?>" placeholder="Enter username for system login">
                                        <small class="form-text text-muted">Leave empty if staff doesn't need system access</small>
                                    </div>
                                    <div class="col-md-6 form-group">
                                        <label>Password</label>
                                        <input type="password" name="password" class="form-control" value="<?php echo htmlspecialchars($password); ?>" placeholder="Enter password">
                                        <small class="form-text text-muted">Required only if username is provided</small>
                                    </div>
                                </div>

                                <hr>
                                <h5 class="mt-4 mb-3 text-primary">Shift Timings</h5>
                                <div class="form-group">
                                    <label>Number of Shifts</label>
                                    <select id="shift_count" name="shift_count" class="form-control">
                                        <option value="1">1 Shift</option>
                                        <option value="2">2 Shifts</option>
                                    </select>
                                </div>
                                <div class="row">
                                    <div class="col-md-6 form-group">
                                        <label>Shift 1 In-Time</label>
                                        <select name="shift1_in_id" class="form-control" required>
                                            <option value="">-- Select Time --</option>
                                            <?php foreach ($batch_options as $b): ?>
                                                <option value="<?php echo $b['id']; ?>">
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
                                                <option value="<?php echo $b['id']; ?>">
                                                    <?php echo $b['batch_name']; ?> (<?php echo date('h:i A', strtotime($b['time'])); ?>)
                                                </option>
                                            <?php endforeach; ?>
                                        </select>
                                    </div>
                                </div>
                                <div class="row" id="shift_2_div" style="display: none;">
                                    <div class="col-md-6 form-group">
                                        <label>Shift 2 In-Time</label>
                                        <select name="shift2_in_id" class="form-control">
                                            <option value="">-- Select Time --</option>
                                            <?php foreach ($batch_options as $b): ?>
                                                <option value="<?php echo $b['id']; ?>">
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
                                                <option value="<?php echo $b['id']; ?>">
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
                                        <input type="number" name="salary" class="form-control" value="<?php echo htmlspecialchars($salary); ?>" required>
                                    </div>
                                </div>
                            </div>
                            <div class="card-footer">
                                <button type="submit" class="btn btn-primary">Add Staff Member</button>
                            </div>
                        </div>
                    </div>
                    <div class="col-md-4">
                        <div class="card card-info">
                            <div class="card-header">
                                <h3 class="card-title">Live Photo Capture</h3>
                            </div>
                            <div class="card-body text-center">
                                <video id="webcam" autoplay playsinline width="100%" height="auto" class="rounded bg-light mb-2"></video>
                                <canvas id="canvas" class="d-none"></canvas>
                                <input type="hidden" name="photo_data" id="photo_data">
                                <input type="file" id="file-input" accept="image/*" style="display: none;">
                                <label>Captured Photo Preview</label>
                                <img id="snapshot" src="../uploads/members/default.png" class="img-fluid rounded" style="height: 180px; object-fit: cover;">
                                <button type="button" id="start-camera" class="btn btn-info btn-block mt-3">
                                    <i class="fas fa-camera"></i> Start Camera
                                </button>
                                <button type="button" id="capture-photo" class="btn btn-success btn-block" disabled>
                                    <i class="fas fa-camera-retro"></i> Capture Photo
                                </button>
                                <button type="button" id="choose-file" class="btn btn-warning btn-block">
                                    <i class="fas fa-image"></i> Choose from Gallery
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
    });
</script>