<?php
session_start();
include("../includes/db.php");

if (!isset($_SESSION['username']) || $_SESSION['role'] != 'admin') {
    header("Location: ../index.php");
    exit();
}

if (!isset($_GET['id'])) {
    header("Location: add_pool.php");
    exit();
}

$pool_id = intval($_GET['id']);
$pool = mysqli_fetch_assoc(mysqli_query($conn, "SELECT * FROM swimming_pools WHERE id = $pool_id"));

if (!$pool) {
    echo "Invalid Pool ID.";
    exit();
}

// Update logic
if (isset($_POST['update'])) {
    $name = trim($_POST['name']);
    $address = trim($_POST['address']);
    $email = trim($_POST['email']);
    $password = trim($_POST['password']);

    mysqli_query($conn, "UPDATE swimming_pools SET name='$name', address='$address', email='$email', password='$password' WHERE id = $pool_id");
    mysqli_query($conn, "UPDATE branch_admins SET name='$name', username='$email', password='$password' WHERE pool_id = $pool_id");
    mysqli_query($conn, "UPDATE users SET username='$email', password='$password' WHERE username = '{$pool['email']}'");

    header("Location: add_pool.php");
    exit();
}
?>

<!DOCTYPE html>
<html lang="en">
<head>
  <meta charset="UTF-8">
  <title>Edit Swimming Pool</title>
  <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
</head>
<body class="container py-5">
  <h3 class="mb-4">Edit Swimming Pool - ID <?= $pool_id ?></h3>

  <form method="POST" class="row g-3">
    <div class="col-md-6">
      <label>Pool Name</label>
      <input type="text" name="name" class="form-control" value="<?= $pool['name'] ?>" required>
    </div>
    <div class="col-md-6">
      <label>Address</label>
      <input type="text" name="address" class="form-control" value="<?= $pool['address'] ?>" required>
    </div>
    <div class="col-md-6">
      <label>Admin Email</label>
      <input type="email" name="email" class="form-control" value="<?= $pool['email'] ?>" required>
    </div>
    <div class="col-md-6">
      <label>Password</label>
      <input type="text" name="password" class="form-control" value="<?= $pool['password'] ?>" required>
    </div>
    <div class="col-12">
      <button type="submit" name="update" class="btn btn-primary">Update</button>
      <a href="add_pool.php" class="btn btn-secondary">Cancel</a>
    </div>
  </form>
</body>
</html>
