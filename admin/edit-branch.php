<?php
// Include header and sidebar, which handle session security and configuration
include __DIR__ . '/header.php';
include __DIR__ . '/sidebar.php';

// Re-establish a connection to the database
$conn = new mysqli(DB_SERVER, DB_USERNAME, DB_PASSWORD, DB_NAME);

// Check if branch ID is provided in the URL, otherwise redirect
if (!isset($_GET['id']) || empty($_GET['id'])) {
    header("location: manage-branch.php");
    exit;
}
$branch_id = (int)$_GET['id'];

// --- Fetch existing branch data to pre-fill the form ---
$sql_fetch = "SELECT * FROM swimming_pools WHERE id = ?";
$stmt_fetch = $conn->prepare($sql_fetch);
$stmt_fetch->bind_param("i", $branch_id);
$stmt_fetch->execute();
$result = $stmt_fetch->get_result();
if ($result->num_rows === 0) {
    // If no branch is found with that ID, redirect
    echo "<script>alert('Branch not found.'); window.location.href='manage-branch.php';</script>";
    exit;
}
$branch = $result->fetch_assoc();
$stmt_fetch->close();

// Define variables
$name = $branch['name'];
$address = $branch['address'];
$email = $branch['email'];
$password = $branch['plain_password'] ?? ''; // Get the plain password if available
$name_err = $address_err = $password_err = "";
$success_msg = "";
$logo_path = $branch['logo_path'] ?? null; // existing logo path

// --- Processing form data when form is submitted ---
if ($_SERVER["REQUEST_METHOD"] == "POST") {

    // Validate name
    $name = trim($_POST["name"]);
    if (empty($name)) {
        $name_err = "Please enter the branch name.";
    }

    // Validate address
    $address = trim($_POST["address"]);
    if (empty($address)) {
        $address_err = "Please enter the address.";
    }

    // Validate password (only if provided)
    $new_password = trim($_POST["password"]);
    if (!empty($new_password)) {
        if (strlen($new_password) < 6) {
            $password_err = "Password must have at least 6 characters.";
        } else {
            $password = $new_password;
        }
    }

    // Handle logo upload if provided
    if (!empty($_FILES['pool_logo']['name'])) {
        $target_dir = "../uploads/pool_logos/";
        if (!is_dir($target_dir)) {
            mkdir($target_dir, 0777, true);
        }
        $file_ext = pathinfo($_FILES['pool_logo']['name'], PATHINFO_EXTENSION);
        $safe_filename = preg_replace("/[^A-Za-z0-9_\-]/", "_", strtolower($name ?: 'pool'));
        $new_filename = $safe_filename . "_" . time() . "." . $file_ext;
        $target_file = $target_dir . $new_filename;

        if (move_uploaded_file($_FILES['pool_logo']['tmp_name'], $target_file)) {
            // delete old file if exists
            if (!empty($branch['logo_path']) && file_exists("../" . $branch['logo_path'])) {
                unlink("../" . $branch['logo_path']);
            }
            $logo_path = "uploads/pool_logos/" . $new_filename;
        }
    }

    // Check for input errors before updating the database
    if (empty($name_err) && empty($address_err) && empty($password_err)) {

        // Begin transaction for consistent updates
        $conn->begin_transaction();

        try {
            // Update swimming_pools table
            if (!empty($new_password)) {
                // Update with new password
                $hashed_password = password_hash($new_password, PASSWORD_DEFAULT);
                $sql_update = "UPDATE swimming_pools SET name = ?, address = ?, password = ?, plain_password = ?, logo_path = ? WHERE id = ?";
                if ($stmt_update = $conn->prepare($sql_update)) {
                    $stmt_update->bind_param("sssssi", $name, $address, $hashed_password, $new_password, $logo_path, $branch_id);
                    $stmt_update->execute();
                    $stmt_update->close();
                }

                // Update branch_admins table
                $sql_update_admin = "UPDATE branch_admins SET name = ?, password = ? WHERE pool_id = ?";
                if ($stmt_update_admin = $conn->prepare($sql_update_admin)) {
                    $stmt_update_admin->bind_param("ssi", $name, $hashed_password, $branch_id);
                    $stmt_update_admin->execute();
                    $stmt_update_admin->close();
                }

                // Update users table
                $sql_update_user = "UPDATE users SET password = ? WHERE username = ?";
                if ($stmt_update_user = $conn->prepare($sql_update_user)) {
                    $stmt_update_user->bind_param("ss", $hashed_password, $email);
                    $stmt_update_user->execute();
                    $stmt_update_user->close();
                }
            } else {
                // Update without changing password
                $sql_update = "UPDATE swimming_pools SET name = ?, address = ?, logo_path = ? WHERE id = ?";
                if ($stmt_update = $conn->prepare($sql_update)) {
                    $stmt_update->bind_param("sssi", $name, $address, $logo_path, $branch_id);
                    $stmt_update->execute();
                    $stmt_update->close();
                }

                // Update branch_admins table (name only)
                $sql_update_admin = "UPDATE branch_admins SET name = ? WHERE pool_id = ?";
                if ($stmt_update_admin = $conn->prepare($sql_update_admin)) {
                    $stmt_update_admin->bind_param("si", $name, $branch_id);
                    $stmt_update_admin->execute();
                    $stmt_update_admin->close();
                }
            }

            $conn->commit();
            echo "<script>alert('Branch details updated successfully.'); window.location.href='manage-branch.php';</script>";
            exit;
        } catch (Exception $e) {
            $conn->rollback();
            $success_msg = "Something went wrong. Please try again later. Error: " . $e->getMessage();
        }
    }
}
$conn->close();
?>

<div class="content-wrapper">
    <section class="content-header">
        <div class="container-fluid">
            <h1>Edit Branch</h1>
        </div>
    </section>

    <section class="content">
        <div class="container-fluid">
            <div class="row">
                <div class="col-md-8">
                    <div class="card card-primary">
                        <div class="card-header">
                            <h3 class="card-title">Editing Branch: <?php echo htmlspecialchars($branch['name']); ?></h3>
                        </div>
                        <form action="<?php echo htmlspecialchars($_SERVER['PHP_SELF']) . '?id=' . $branch_id; ?>" method="post" enctype="multipart/form-data">
                            <div class="card-body">
                                <?php if (!empty($success_msg)): ?>
                                    <div class="alert alert-danger"><?php echo $success_msg; ?></div>
                                <?php endif; ?>
                                <div class="form-group">
                                    <label>Branch Name</label>
                                    <input type="text" name="name" class="form-control <?php echo (!empty($name_err)) ? 'is-invalid' : ''; ?>" value="<?php echo htmlspecialchars($name); ?>">
                                    <span class="invalid-feedback"><?php echo $name_err; ?></span>
                                </div>
                                <div class="form-group">
                                    <label>Address</label>
                                    <input type="text" name="address" class="form-control <?php echo (!empty($address_err)) ? 'is-invalid' : ''; ?>" value="<?php echo htmlspecialchars($address); ?>">
                                    <span class="invalid-feedback"><?php echo $address_err; ?></span>
                                </div>
                                <div class="form-group">
                                    <label>Admin Email/Username</label>
                                    <input type="email" name="email" class="form-control" value="<?php echo htmlspecialchars($email); ?>" readonly>
                                    <small class="form-text text-muted">The admin email cannot be changed.</small>
                                </div>
                                <div class="form-group">
                                    <label>Password</label>
                                    <div class="input-group">
                                        <input type="password" name="password" id="password" class="form-control <?php echo (!empty($password_err)) ? 'is-invalid' : ''; ?>" value="<?php echo htmlspecialchars($password); ?>" placeholder="Leave blank to keep current password">
                                        <div class="input-group-append">
                                            <button type="button" class="btn btn-outline-secondary" onclick="togglePassword()" title="Show/Hide Password">
                                                <i class="fas fa-eye" id="password-icon"></i>
                                            </button>
                                        </div>
                                    </div>
                                    <span class="invalid-feedback"><?php echo $password_err; ?></span>
                                    <small class="form-text text-muted">Leave blank to keep the current password. Minimum 6 characters if changing.</small>
                                </div>
                                <div class="form-group">
                                    <label>Current Password (Read-only)</label>
                                    <div class="input-group">
                                        <input type="password" id="current-password" class="form-control" value="<?php echo htmlspecialchars($password); ?>" readonly>
                                        <div class="input-group-append">
                                            <button type="button" class="btn btn-outline-info" onclick="toggleCurrentPassword()" title="Show/Hide Current Password">
                                                <i class="fas fa-eye" id="current-password-icon"></i>
                                            </button>
                                        </div>
                                    </div>
                                    <small class="form-text text-muted">This shows the current password for reference.</small>
                                </div>
                                <div class="form-group">
                                    <label>Branch Logo</label><br>
                                    <?php if (!empty($branch['logo_path']) && file_exists("../" . $branch['logo_path'])): ?>
                                        <img src="../<?php echo $branch['logo_path']; ?>" alt="Branch Logo" style="max-height:80px;"><br><br>
                                    <?php endif; ?>
                                    <input type="file" name="pool_logo" class="form-control" accept="image/*">
                                    <small class="form-text text-muted">Leave blank to keep the current logo.</small>
                                </div>
                            </div>
                            <div class="card-footer">
                                <button type="submit" class="btn btn-primary">Update Branch</button>
                                <a href="manage-branch.php" class="btn btn-secondary">Cancel</a>
                            </div>
                        </form>
                    </div>
                </div>
            </div>
        </div>
    </section>
</div>

<script>
    function togglePassword() {
        var passwordField = document.getElementById('password');
        var passwordIcon = document.getElementById('password-icon');

        if (passwordField.type === 'password') {
            passwordField.type = 'text';
            passwordIcon.classList.remove('fa-eye');
            passwordIcon.classList.add('fa-eye-slash');
        } else {
            passwordField.type = 'password';
            passwordIcon.classList.remove('fa-eye-slash');
            passwordIcon.classList.add('fa-eye');
        }
    }

    function toggleCurrentPassword() {
        var currentPasswordField = document.getElementById('current-password');
        var currentPasswordIcon = document.getElementById('current-password-icon');

        if (currentPasswordField.type === 'password') {
            currentPasswordField.type = 'text';
            currentPasswordIcon.classList.remove('fa-eye');
            currentPasswordIcon.classList.add('fa-eye-slash');
        } else {
            currentPasswordField.type = 'password';
            currentPasswordIcon.classList.remove('fa-eye-slash');
            currentPasswordIcon.classList.add('fa-eye');
        }
    }
</script>

<?php include __DIR__ . '/../footer.php'; ?>