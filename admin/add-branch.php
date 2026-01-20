<?php
// Include header and sidebar
include 'header.php';
include 'sidebar.php';

// Define variables and initialize with empty values
$name = $address = $email = $password = "";
$name_err = $address_err = $email_err = $password_err = "";
$success_msg = "";
$logo_path = null;

// Processing form data when form is submitted
if ($_SERVER["REQUEST_METHOD"] == "POST") {

    // Validate name
    if (empty(trim($_POST["name"]))) {
        $name_err = "Please enter the branch name.";
    } else {
        $name = trim($_POST["name"]);
    }

    // Validate address
    if (empty(trim($_POST["address"]))) {
        $address_err = "Please enter the address.";
    } else {
        $address = trim($_POST["address"]);
    }

    // Validate email
    if (empty(trim($_POST["email"]))) {
        $email_err = "Please enter an email.";
    } else {
        // Prepare a select statement to check if email is unique
        $sql = "SELECT id FROM swimming_pools WHERE email = ?";
        if ($stmt = $conn->prepare($sql)) {
            $stmt->bind_param("s", $param_email);
            $param_email = trim($_POST["email"]);
            if ($stmt->execute()) {
                $stmt->store_result();
                if ($stmt->num_rows == 1) {
                    $email_err = "This email is already taken.";
                } else {
                    $email = trim($_POST["email"]);
                }
            } else {
                echo "Oops! Something went wrong. Please try again later.";
            }
            $stmt->close();
        }
    }

    // Validate password
    if (empty(trim($_POST["password"]))) {
        $password_err = "Please enter a password.";
    } elseif (strlen(trim($_POST["password"])) < 6) {
        $password_err = "Password must have at least 6 characters.";
    } else {
        $password = trim($_POST["password"]);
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
            $logo_path = "uploads/pool_logos/" . $new_filename; // store relative path
        } else {
            $logo_path = null;
        }
    }

    // Check input errors before inserting in database
    if (empty($name_err) && empty($address_err) && empty($email_err) && empty($password_err)) {

        // Use a transaction to ensure all queries succeed
        $conn->begin_transaction();

        try {
            // Prepare an insert statement for swimming_pools (added logo_path)
            $sql1 = "INSERT INTO swimming_pools (name, address, email, password, plain_password, logo_path) VALUES (?, ?, ?, ?, ?, ?)";
            if ($stmt1 = $conn->prepare($sql1)) {
                $stmt1->bind_param(
                    "ssssss",
                    $param_name,
                    $param_address,
                    $param_email,
                    $param_hashed_password,
                    $param_plain_password,
                    $param_logo_path
                );
                $param_name = $name;
                $param_address = $address;
                $param_email = $email;
                $param_hashed_password = password_hash($password, PASSWORD_DEFAULT); // hash
                $param_plain_password = $password; // plain
                $param_logo_path = $logo_path;

                $stmt1->execute();
                $pool_id = $conn->insert_id; // Get the ID of the new pool
                $stmt1->close();
            }

            // Prepare an insert statement for branch_admins
            $sql2 = "INSERT INTO branch_admins (pool_id, name, username, password) VALUES (?, ?, ?, ?)";
            if ($stmt2 = $conn->prepare($sql2)) {
                $stmt2->bind_param("isss", $pool_id, $param_name, $param_email, $param_hashed_password);
                $stmt2->execute();
                $stmt2->close();
            }

            // Prepare an insert statement for users table
            $sql3 = "INSERT INTO users (username, password, role) VALUES (?, ?, ?)";
            if ($stmt3 = $conn->prepare($sql3)) {
                $stmt3->bind_param("sss", $param_email, $param_hashed_password, $param_role);
                $param_role = 'branch_admin';
                $stmt3->execute();
                $stmt3->close();
            }

            // Commit the transaction
            $conn->commit();
            $success_msg = "Branch added successfully!";
            $name = $address = $email = $password = ""; // Clear the form

        } catch (mysqli_sql_exception $exception) {
            $conn->rollback();
            echo "Error: " . $exception->getMessage();
        }
    }
    $conn->close();
}
?>

<div class="content-wrapper">
    <section class="content-header">
        <div class="container-fluid">
            <div class="row mb-2">
                <div class="col-sm-6">
                    <h1>Add New Branch</h1>
                </div>
            </div>
        </div>
    </section>

    <section class="content">
        <div class="container-fluid">
            <div class="row">
                <div class="col-md-8">
                    <div class="card card-primary">
                        <div class="card-header">
                            <h3 class="card-title">Branch Details</h3>
                        </div>
                        <form action="<?php echo htmlspecialchars($_SERVER["PHP_SELF"]); ?>" method="post" enctype="multipart/form-data">
                            <div class="card-body">
                                <?php if (!empty($success_msg)): ?>
                                    <div class="alert alert-success"><?php echo $success_msg; ?></div>
                                <?php endif; ?>
                                <div class="form-group">
                                    <label>Branch Name</label>
                                    <input type="text" name="name" class="form-control <?php echo (!empty($name_err)) ? 'is-invalid' : ''; ?>" value="<?php echo $name; ?>">
                                    <span class="invalid-feedback"><?php echo $name_err; ?></span>
                                </div>
                                <div class="form-group">
                                    <label>Address</label>
                                    <input type="text" name="address" class="form-control <?php echo (!empty($address_err)) ? 'is-invalid' : ''; ?>" value="<?php echo $address; ?>">
                                    <span class="invalid-feedback"><?php echo $address_err; ?></span>
                                </div>
                                <div class="form-group">
                                    <label>Email (Username)</label>
                                    <input type="email" name="email" class="form-control <?php echo (!empty($email_err)) ? 'is-invalid' : ''; ?>" value="<?php echo $email; ?>">
                                    <span class="invalid-feedback"><?php echo $email_err; ?></span>
                                </div>
                                <div class="form-group">
                                    <label>Password</label>
                                    <input type="password" name="password" class="form-control <?php echo (!empty($password_err)) ? 'is-invalid' : ''; ?>" value="<?php echo $password; ?>">
                                    <span class="invalid-feedback"><?php echo $password_err; ?></span>
                                </div>
                                <div class="form-group">
                                    <label>Branch Logo</label>
                                    <input type="file" name="pool_logo" class="form-control" accept="image/*">
                                </div>
                            </div>
                            <div class="card-footer">
                                <button type="submit" class="btn btn-primary">Add Branch</button>
                            </div>
                        </form>
                    </div>
                </div>
            </div>
        </div>
    </section>
</div>
<?php include '../footer.php'; ?>