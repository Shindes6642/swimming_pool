<?php
// branch_admin/header.php
// Conditional header: shows branch-admin UI for branch_admin role,
// but shows staff header + sidebar for staff role on the allowed pages.

// Start output buffering
if (ob_get_level() == 0) ob_start();

require_once '../config.php';

// Helper: redirect to central index safely
function redirect_to_index_with_msg($msg = '')
{
    if (!defined('BASE_URL')) {
        define('BASE_URL', '/swimming-pool');
    }
    $base = rtrim(BASE_URL, '/');
    $target = $base . '/index.php';
    if ($msg !== '') {
        $target .= '?msg=' . rawurlencode($msg);
    }
    header('Location: ' . $target);
    exit;
}

// Pages staff are allowed to access in branch_admin area
$allowed_for_staff = [
  'add-member.php',
  'manage-members.php',
  'member-attendance.php',
  'manage-expenses.php',
  'edit-member.php',
  'view-member.php',
  'view-expense.php',
  'edit-expense.php',
  'delete-expense.php',
  'generate-id-card.php',
  'renew-member.php',
  'member_attendance.php',
  'add-expense.php',
  'generate_member_specific_report.php',
  'generate_expense_report.php'
];

// Determine current script basename
$current_script = basename($_SERVER['PHP_SELF'] ?? '');

// Basic auth check: must be logged in and have pool_id
if (!isset($_SESSION)) {
    session_start();
}

if (
  !isset($_SESSION["loggedin"]) ||
  $_SESSION["loggedin"] !== true ||
  !isset($_SESSION["pool_id"])
) {
  // Not authenticated
  redirect_to_index_with_msg('Please+login');
}

// Role detection
$role = $_SESSION['role'] ?? '';

// If staff, allow only for the allowed pages and show staff UI
if ($role === 'staff') {

    if (!in_array($current_script, $allowed_for_staff, true)) {
        // Not allowed for staff
        redirect_to_index_with_msg('Access+denied');
    }

    // Staff is allowed on this page: prepare pool info (so staff header can show pool name if needed)
    include_once '../includes/db.php';
    $pool_id = $_SESSION['pool_id'];
    $pool_name = 'Branch Dashboard';
    if (isset($conn) && ($conn instanceof mysqli)) {
        $q = $conn->prepare("SELECT name FROM swimming_pools WHERE id = ?");
        if ($q) {
            $q->bind_param("i", $pool_id);
            $q->execute();
            $res = $q->get_result();
            $pool = $res ? $res->fetch_assoc() : null;
            $pool_name = $pool ? $pool['name'] : $pool_name;
            $q->close();
        }
    }

    // Make $page_title available to staff header if a page set it
    $page_title = isset($page_title) ? $page_title : 'Dashboard';

    // Include the staff header and sidebar (so staff sees staff UI)
    // These files should exist at ../staff/header.php and ../staff/sidebar.php
    // If your staff header outputs the opening <html>/<body> and the sidebar, the branch page
    // can continue to output its content inside that layout.
    $staffHeader = __DIR__ . '/../staff/header.php';
    $staffSidebar = __DIR__ . '/../staff/sidebar.php';
    if (file_exists($staffHeader)) {
        require_once $staffHeader;
    }
    if (file_exists($staffSidebar)) {
        include_once $staffSidebar;
    }

    // Important: return to let the branch page body render inside the staff layout.
    return;
}

// From here: branch_admin users (and other allowed roles) continue to see original branch admin UI.
// Include DB and fetch pool name as before.
include_once '../includes/db.php';

// Get the name of the current branch from the database
$pool_id = $_SESSION['pool_id'];
$query = $conn->prepare("SELECT name FROM swimming_pools WHERE id = ?");
if ($query) {
    $query->bind_param("i", $pool_id);
    $query->execute();
    $result = $query->get_result();
    $pool = $result->fetch_assoc();
    $pool_name = $pool ? $pool['name'] : 'Branch Dashboard';
    $query->close();
} else {
    $pool_name = 'Branch Dashboard';
}

// Set default page title
$page_title = isset($page_title) ? $page_title : 'Dashboard';
?>
<!DOCTYPE html>
<html lang="en">

<head>
  <meta charset="utf-8">
  <meta name="viewport" content="width=device-width, initial-scale=1">
  <title><?php echo htmlspecialchars($page_title); ?> | <?php echo htmlspecialchars($pool_name); ?></title>

  <link rel="stylesheet" href="https://fonts.googleapis.com/css?family=Source+Sans+Pro:300,400,400i,700&display=fallback">
  <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/5.15.4/css/all.min.css">
  <link rel="stylesheet" href="../dist/css/adminlte.min.css">
  <link rel="stylesheet" href="../plugins/datatables-bs4/css/dataTables.bootstrap4.min.css">

  <style>
    .main-header {
      background: #004466;
      border-bottom: 2px solid #006699;
    }

    .main-header .navbar-nav .nav-link {
      color: #f0f0f0;
      font-weight: 500;
      padding: 0.75rem 1rem;
      transition: background 0.3s;
    }

    .main-header .navbar-nav .nav-link:hover {
      background: rgba(255, 255, 255, 0.1);
      color: #fff;
      border-radius: 0.5rem;
    }

    .main-header .navbar-nav .nav-item .fas {
      margin-right: 0.25rem;
    }

    .main-header .navbar-white .navbar-nav .active>.nav-link {
      background: #006699;
      color: #fff;
      border-radius: 0.5rem;
    }

    .navbar-expand .navbar-nav {
      align-items: center;
    }

    .navbar-nav.ml-auto .nav-link {
      display: flex;
      align-items: center;
    }

    .navbar-nav.ml-auto .nav-link i {
      margin-right: 0.5rem;
    }
  </style>
</head>

<body class="hold-transition sidebar-mini">
  <div class="wrapper">

    <nav class="main-header navbar navbar-expand navbar-white navbar-light">
      <ul class="navbar-nav">
        <li class="nav-item">
          <a class="nav-link" data-widget="pushmenu" href="#" role="button"><i class="fas fa-bars"></i></a>
        </li>
        <li class="nav-item d-none d-sm-inline-block">
          <a href="dashboard.php" class="nav-link">Home</a>
        </li>
      </ul>

      <ul class="navbar-nav ml-auto">
        <li class="nav-item">
          <a class="nav-link" href="../logout.php" role="button">
            <i class="fas fa-sign-out-alt"></i>
            Logout
          </a>
        </li>
      </ul>
    </nav>
<?php
// End of branch_admin header; branch-admin pages continue after this include.
