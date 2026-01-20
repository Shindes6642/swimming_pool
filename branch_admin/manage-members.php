<?php
// Start output buffering to prevent header errors
ob_start();

// Include the new header (header.php is expected to start session and provide DB in $conn)
include 'header.php';

// Ensure session is started before accessing $_SESSION
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

// --- FIX: role-aware sidebar include to avoid duplicate/overlapping sidebars ---
if (!empty($_SESSION['role']) && $_SESSION['role'] === 'staff') {
    $staffSidebar = __DIR__ . '/../staff/sidebar.php';
    if (file_exists($staffSidebar)) {
        include_once $staffSidebar;
    } else {
        include 'sidebar.php';
    }
} else {
    include 'sidebar.php';
}
// --- END FIX ---

// The DB connection is already included in header.php, so it's available here.
$pool_id = $_SESSION['pool_id'] ?? 0;

// Handle delete request
if (isset($_POST['delete_member']) && isset($_POST['member_id'])) {
    $member_id_to_delete = $_POST['member_id'];
    $delete_sql = "DELETE FROM members WHERE id = ? AND pool_id = ?";
    $delete_stmt = $conn->prepare($delete_sql);
    $delete_stmt->bind_param("ii", $member_id_to_delete, $pool_id);
    if ($delete_stmt->execute()) {
        $_SESSION['success_message'] = "Member deleted successfully.";
    } else {
        $_SESSION['error_message'] = "Error deleting member.";
    }
    $delete_stmt->close();
    header("Location: manage-members.php"); // Redirect to clean the URL
    exit();
}

// -- Initialize Search, Filter, and Sorting variables --
$search_term   = isset($_GET['search'])  ? trim($_GET['search'])  : '';
$status_filter = isset($_GET['status'])  ? $_GET['status']        : '';

// --- Sorting Logic ---
$sort_by_options = ['member_id', 'name', 'plan', 'start_date', 'end_date', 'remaining_fee'];
$sort_by = isset($_GET['sort_by']) && in_array($_GET['sort_by'], $sort_by_options)
    ? $_GET['sort_by']
    : 'member_id';
$sort_dir = isset($_GET['sort_dir']) && in_array(strtoupper($_GET['sort_dir']), ['ASC', 'DESC'])
    ? strtoupper($_GET['sort_dir'])
    : 'DESC';

// map for display labels (uppercase "ID")
$sort_labels = [
    'member_id'    => 'Member ID',
    'name'         => 'Name',
    'plan'         => 'Plan',
    'start_date'   => 'Start Date',
    'end_date'     => 'End Date',
    'remaining_fee' => 'Due Fees',
];

// Base SQL query
$sql    = "SELECT id, member_id, name, contact, plan, start_date, end_date, remaining_fee, status
           FROM members
           WHERE pool_id = ?";
$params = [$pool_id];
$types  = 'i';

// -- Handle Search Request --
if (!empty($search_term)) {
    $sql .= " AND (name LIKE ? OR contact LIKE ? OR member_id LIKE ?)";
    $search_param = "%" . $search_term . "%";
    $params[] = $search_param;
    $params[] = $search_param;
    $params[] = $search_param;
    $types   .= 'sss';
}

// -- Handle Status Filter --
if (!empty($status_filter)) {
    if ($status_filter === 'active') {
        $sql .= " AND status = 'active' AND end_date >= CURDATE() AND remaining_fee <= 0";
    } elseif ($status_filter === 'expired') {
        $sql .= " AND end_date < CURDATE()";
    } elseif ($status_filter === 'dues_pending') {
        $sql .= " AND remaining_fee > 0";
    } elseif ($status_filter === 'inactive') {
        $sql .= " AND status = 'inactive'";
    }
}

// Append the sorting to the SQL query
$sql .= " ORDER BY $sort_by $sort_dir";

// -- Prepare and Execute the Query --
$stmt = $conn->prepare($sql);
if ($stmt) {
    if (count($params) > 1) {
        $stmt->bind_param($types, ...$params);
    } else {
        $stmt->bind_param($types, $pool_id);
    }
    $stmt->execute();
    $result = $stmt->get_result();
} else {
    echo "Error preparing statement: " . $conn->error;
    $result = false;
}

// Function to generate sorting links while preserving other filters
function get_sort_link($sort_by_value)
{
    $params = $_GET;
    $params['sort_by']  = $sort_by_value;
    // When changing sort column, default to ASC for a predictable user experience
    $params['sort_dir'] = 'ASC';
    return htmlspecialchars($_SERVER['PHP_SELF']) . '?' . http_build_query($params);
}

function get_direction_link()
{
    $params = $_GET;
    // Toggle the sort direction
    $params['sort_dir'] = (isset($_GET['sort_dir']) && strtoupper($_GET['sort_dir']) == 'ASC') ? 'DESC' : 'ASC';
    return htmlspecialchars($_SERVER['PHP_SELF']) . '?' . http_build_query($params);
}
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

        .card-tools {
            flex-direction: column !important;
            align-items: stretch !important;
            gap: 10px;
        }

        .btn-group {
            margin-right: 0 !important;
            margin-bottom: 10px;
        }

        .input-group {
            width: 100% !important;
        }

        .table-responsive {
            border-radius: 10px;
            box-shadow: 0 2px 10px rgba(0, 0, 0, 0.1);
        }

        /* Mobile card view for table */
        .mobile-card-view {
            display: block;
        }

        .desktop-table {
            display: none;
        }

        .member-card {
            background: white;
            border-radius: 15px;
            padding: 20px;
            margin-bottom: 15px;
            box-shadow: 0 4px 15px rgba(0, 0, 0, 0.1);
            border-left: 4px solid #667eea;
        }

        .member-card .member-id {
            font-size: 0.9rem;
            color: #667eea;
            font-weight: 600;
        }

        .member-card .member-name {
            font-size: 1.2rem;
            font-weight: 700;
            color: #333;
            margin: 5px 0;
        }

        .member-card .member-details {
            font-size: 0.9rem;
            color: #666;
            margin: 8px 0;
        }

        .member-card .member-actions {
            margin-top: 15px;
        }

        .member-card .member-actions .btn {
            font-size: 0.8rem;
            padding: 5px 10px;
        }
    }

    @media (min-width: 769px) {
        .mobile-card-view {
            display: none;
        }

        .desktop-table {
            display: block;
        }
    }

    /* Enhanced card styling */
    .members-card {
        border-radius: 15px;
        box-shadow: 0 8px 25px rgba(0, 0, 0, 0.1);
        border: none;
        overflow: hidden;
    }

    .members-card .card-header {
        background: linear-gradient(135deg, #667eea 0%, #764ba2 100%);
        color: white;
        border-radius: 15px 15px 0 0;
        padding: 20px;
    }

    .members-card .card-header h3 {
        margin: 0;
        font-weight: 600;
        font-size: 1.3rem;
    }

    /* Status filter buttons */
    .status-filters {
        margin-bottom: 20px;
        display: flex;
        flex-wrap: wrap;
        gap: 8px;
    }

    @media (max-width: 576px) {
        .status-filters {
            flex-direction: column;
        }

        .status-filters .btn {
            margin-bottom: 5px;
        }
    }

    /* Enhanced badges */
    .badge {
        font-size: 0.8rem;
        padding: 6px 12px;
        border-radius: 20px;
        font-weight: 600;
    }

    .badge-success {
        background: linear-gradient(135deg, #28a745, #20c997);
    }

    .badge-danger {
        background: linear-gradient(135deg, #dc3545, #e74c3c);
    }

    .badge-warning {
        background: linear-gradient(135deg, #ffc107, #ff8c00);
    }

    .badge-info {
        background: linear-gradient(135deg, #17a2b8, #3498db);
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

    /* Enhanced buttons */
    .btn {
        border-radius: 8px;
        font-weight: 500;
        transition: all 0.3s ease;
    }

    .btn:hover {
        transform: translateY(-2px);
    }

    .btn-primary {
        background: linear-gradient(135deg, #667eea 0%, #764ba2 100%);
        border: none;
    }

    .btn-success {
        background: linear-gradient(135deg, #28a745, #20c997);
        border: none;
    }

    .btn-info {
        background: linear-gradient(135deg, #17a2b8, #3498db);
        border: none;
    }

    .btn-warning {
        background: linear-gradient(135deg, #ffc107, #ff8c00);
        border: none;
    }

    .btn-danger {
        background: linear-gradient(135deg, #dc3545, #e74c3c);
        border: none;
    }

    /* Dropdown styling */
    .dropdown-toggle {
        border-radius: 8px;
    }

    .dropdown-menu {
        border-radius: 10px;
        border: none;
        box-shadow: 0 8px 25px rgba(0, 0, 0, 0.15);
    }

    .dropdown-item:hover {
        background: linear-gradient(135deg, #667eea 0%, #764ba2 100%);
        color: white;
    }

    /* Table styling */
    .table {
        border-radius: 10px;
        overflow: hidden;
    }

    .table th {
        background: linear-gradient(135deg, #f8f9fa, #e9ecef);
        border: none;
        font-weight: 600;
        color: #495057;
    }

    .table td {
        border: none;
        border-bottom: 1px solid #eee;
        vertical-align: middle;
    }

    .table tbody tr:hover {
        background-color: #f8f9ff;
        transform: translateY(-1px);
        transition: all 0.3s ease;
    }
</style>

<!-- Mobile navigation toggle -->
<button class="mobile-nav-toggle" onclick="toggleSidebar()">
    <i class="fas fa-bars"></i>
</button>

<div class="content-wrapper">
    <section class="content-header">
        <div class="container-fluid">
            <h1><i class="fas fa-users mr-2"></i>Manage Members</h1>
        </div>
    </section>

    <section class="content">
        <div class="container-fluid">
            <div class="card members-card">
                <div class="card-header">
                    <h3 class="card-title">
                        <i class="fas fa-list mr-2"></i>
                        All Members List
                    </h3>
                    <div class="card-tools d-flex align-items-center">
                        <!-- Sorting Controls -->
                        <div class="btn-group mr-2">
                            <button type="button"
                                class="btn btn-light dropdown-toggle"
                                id="sortDropdown"
                                data-bs-toggle="dropdown"
                                aria-haspopup="true"
                                aria-expanded="false">
                                <i class="fas fa-sort-amount-down-alt"></i>
                                Sort By: <?php echo $sort_labels[$sort_by]; ?>
                            </button>
                            <div class="dropdown-menu" aria-labelledby="sortDropdown">
                                <a class="dropdown-item" href="<?php echo get_sort_link('member_id'); ?>">
                                    <i class="fas fa-hashtag mr-2"></i>Member ID
                                </a>
                                <a class="dropdown-item" href="<?php echo get_sort_link('name'); ?>">
                                    <i class="fas fa-user mr-2"></i>Name
                                </a>
                                <a class="dropdown-item" href="<?php echo get_sort_link('plan'); ?>">
                                    <i class="fas fa-book mr-2"></i>Plan
                                </a>
                                <a class="dropdown-item" href="<?php echo get_sort_link('start_date'); ?>">
                                    <i class="fas fa-calendar-plus mr-2"></i>Start Date
                                </a>
                                <a class="dropdown-item" href="<?php echo get_sort_link('end_date'); ?>">
                                    <i class="fas fa-calendar-times mr-2"></i>End Date
                                </a>
                                <a class="dropdown-item" href="<?php echo get_sort_link('remaining_fee'); ?>">
                                    <i class="fas fa-rupee-sign mr-2"></i>Due Fees
                                </a>
                            </div>
                        </div>
                        <a href="<?php echo get_direction_link(); ?>" class="btn btn-light mr-2">
                            <?php if ($sort_dir === 'ASC'): ?>
                                <i class="fas fa-arrow-up"></i> Ascending
                            <?php else: ?>
                                <i class="fas fa-arrow-down"></i> Descending
                            <?php endif; ?>
                        </a>
                        <!-- Search Form -->
                        <form action="<?php echo htmlspecialchars($_SERVER["PHP_SELF"]); ?>" method="get"
                            class="input-group input-group-sm" style="width: 250px;">
                            <input type="text" name="search" class="form-control" placeholder="Search..."
                                value="<?php echo htmlspecialchars($search_term); ?>">
                            <!-- Hidden fields to preserve filters and sorting when searching -->
                            <?php if (!empty($status_filter)) echo '<input type="hidden" name="status" value="' . htmlspecialchars($status_filter) . '">'; ?>
                            <?php if (!empty($sort_by))      echo '<input type="hidden" name="sort_by" value="'   . htmlspecialchars($sort_by)   . '">'; ?>
                            <?php if (!empty($sort_dir))     echo '<input type="hidden" name="sort_dir" value="'  . htmlspecialchars($sort_dir)  . '">'; ?>
                            <div class="input-group-append">
                                <button type="submit" class="btn btn-light">
                                    <i class="fas fa-search"></i>
                                </button>
                            </div>
                        </form>
                    </div>
                </div>
                <div class="card-body">
                    <!-- Status Filter Buttons -->
                    <div class="status-filters mb-3">
                        <a href="<?php echo htmlspecialchars($_SERVER["PHP_SELF"]); ?>"
                            class="btn btn-sm <?php echo empty($status_filter) ? 'btn-primary' : 'btn-outline-primary'; ?>">
                            <i class="fas fa-list mr-1"></i>All
                        </a>
                        <a href="?status=active"
                            class="btn btn-sm <?php echo $status_filter === 'active' ? 'btn-success' : 'btn-outline-success'; ?>">
                            <i class="fas fa-check-circle mr-1"></i>Active
                        </a>
                        <a href="?status=dues_pending"
                            class="btn btn-sm <?php echo $status_filter === 'dues_pending' ? 'btn-info' : 'btn-outline-info'; ?>">
                            <i class="fas fa-clock mr-1"></i>Dues Pending
                        </a>
                        <a href="?status=expired"
                            class="btn btn-sm <?php echo $status_filter === 'expired' ? 'btn-warning' : 'btn-outline-warning'; ?>">
                            <i class="fas fa-calendar-times mr-1"></i>Expired
                        </a>
                        <a href="?status=inactive"
                            class="btn btn-sm <?php echo $status_filter === 'inactive' ? 'btn-danger' : 'btn-outline-danger'; ?>">
                            <i class="fas fa-ban mr-1"></i>Inactive
                        </a>
                    </div>

                    <!-- Desktop Table View -->
                    <div class="desktop-table">
                        <div class="table-responsive">
                            <table class="table table-striped">
                                <thead>
                                    <tr>
                                        <th><i class="fas fa-hashtag mr-1"></i>Member ID</th>
                                        <th><i class="fas fa-user mr-1"></i>Name</th>
                                        <th><i class="fas fa-phone mr-1"></i>Contact</th>
                                        <th><i class="fas fa-book mr-1"></i>Plan</th>
                                        <th><i class="fas fa-calendar-plus mr-1"></i>Start Date</th>
                                        <th><i class="fas fa-calendar-times mr-1"></i>End Date</th>
                                        <th><i class="fas fa-rupee-sign mr-1"></i>Due Fee</th>
                                        <th><i class="fas fa-info-circle mr-1"></i>Status</th>
                                        <th><i class="fas fa-cogs mr-1"></i>Action</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    <?php
                                    if ($result && $result->num_rows > 0) {
                                        while ($row = $result->fetch_assoc()) {
                                            $status_class = '';
                                            if ($row['status'] == 'inactive') {
                                                $display_status = 'Inactive';
                                                $status_class   = 'badge-danger';
                                            } elseif (strtotime($row['end_date']) < time()) {
                                                $display_status = 'Expired';
                                                $status_class   = 'badge-warning';
                                            } elseif ($row['remaining_fee'] > 0) {
                                                $display_status = 'Dues Pending';
                                                $status_class   = 'badge-info';
                                            } else {
                                                $display_status = 'Active';
                                                $status_class   = 'badge-success';
                                            }

                                            echo "<tr>";
                                            echo "<td><strong>" . htmlspecialchars($row['member_id']) . "</strong></td>";
                                            echo "<td>" . htmlspecialchars($row['name'])      . "</td>";
                                            echo "<td>" . htmlspecialchars($row['contact'])   . "</td>";
                                            echo "<td>" . htmlspecialchars($row['plan'])      . "</td>";
                                            echo "<td>" . date('d-m-Y', strtotime($row['start_date'])) . "</td>";
                                            echo "<td>" . date('d-m-Y', strtotime($row['end_date']))   . "</td>";
                                            echo "<td><span class='" . ($row['remaining_fee'] > 0 ? 'text-danger font-weight-bold' : 'text-success') . "'>₹" . htmlspecialchars(number_format($row['remaining_fee'])) . "</span></td>";
                                            echo "<td><span class='badge " . $status_class . "'>" . htmlspecialchars($display_status) . "</span></td>";
                                            echo "<td>
                                                <div class='btn-group' role='group'>
                                                    <a href='view-member.php?id=" . $row['id'] . "' class='btn btn-sm btn-info' title='View Details'>
                                                        <i class='fas fa-eye'></i>
                                                    </a>
                                                    <a href='edit-member.php?id=" . $row['id'] . "' class='btn btn-sm btn-primary' title='Edit Member'>
                                                        <i class='fas fa-edit'></i>
                                                    </a>
                                                </div>
                                              </td>";
                                            echo "</tr>";
                                        }
                                    } else {
                                        echo "<tr><td colspan='9' class='text-center py-4'>
                                                <i class='fas fa-users fa-3x text-muted mb-3'></i>
                                                <br><strong>No members found.</strong>
                                              </td></tr>";
                                    }
                                    ?>
                                </tbody>
                            </table>
                        </div>
                    </div>

                    <!-- Mobile Card View -->
                    <div class="mobile-card-view">
                        <?php
                        // Reset result for mobile view
                        if ($stmt) {
                            $stmt->execute();
                            $result = $stmt->get_result();
                        }

                        if ($result && $result->num_rows > 0) {
                            while ($row = $result->fetch_assoc()) {
                                $status_class = '';
                                $status_icon = '';
                                if ($row['status'] == 'inactive') {
                                    $display_status = 'Inactive';
                                    $status_class   = 'badge-danger';
                                    $status_icon = 'fas fa-ban';
                                } elseif (strtotime($row['end_date']) < time()) {
                                    $display_status = 'Expired';
                                    $status_class   = 'badge-warning';
                                    $status_icon = 'fas fa-calendar-times';
                                } elseif ($row['remaining_fee'] > 0) {
                                    $display_status = 'Dues Pending';
                                    $status_class   = 'badge-info';
                                    $status_icon = 'fas fa-clock';
                                } else {
                                    $display_status = 'Active';
                                    $status_class   = 'badge-success';
                                    $status_icon = 'fas fa-check-circle';
                                }

                                echo "<div class='member-card'>";
                                echo "<div class='d-flex justify-content-between align-items-start'>";
                                echo "<div>";
                                echo "<div class='member-id'>ID: " . htmlspecialchars($row['member_id']) . "</div>";
                                echo "<div class='member-name'>" . htmlspecialchars($row['name']) . "</div>";
                                echo "</div>";
                                echo "<span class='badge " . $status_class . "'><i class='" . $status_icon . " mr-1'></i>" . htmlspecialchars($display_status) . "</span>";
                                echo "</div>";

                                echo "<div class='member-details'>";
                                echo "<div class='row'>";
                                echo "<div class='col-6'><i class='fas fa-phone text-muted mr-1'></i>" . htmlspecialchars($row['contact']) . "</div>";
                                echo "<div class='col-6'><i class='fas fa-book text-muted mr-1'></i>" . htmlspecialchars($row['plan']) . "</div>";
                                echo "</div>";
                                echo "<div class='row mt-2'>";
                                echo "<div class='col-6'><i class='fas fa-calendar text-muted mr-1'></i>End: " . date('d-m-Y', strtotime($row['end_date'])) . "</div>";
                                echo "<div class='col-6'><i class='fas fa-rupee-sign text-muted mr-1'></i>Due: <span class='" . ($row['remaining_fee'] > 0 ? 'text-danger font-weight-bold' : 'text-success') . "'>₹" . htmlspecialchars(number_format($row['remaining_fee'])) . "</span></div>";
                                echo "</div>";
                                echo "</div>";

                                echo "<div class='member-actions d-flex justify-content-end'>";
                                echo "<a href='view-member.php?id=" . $row['id'] . "' class='btn btn-sm btn-info mr-2'>";
                                echo "<i class='fas fa-eye mr-1'></i>View";
                                echo "</a>";
                                echo "<a href='edit-member.php?id=" . $row['id'] . "' class='btn btn-sm btn-primary'>";
                                echo "<i class='fas fa-edit mr-1'></i>Edit";
                                echo "</a>";
                                echo "</div>";

                                echo "</div>";
                            }
                        } else {
                            echo "<div class='text-center py-5'>";
                            echo "<i class='fas fa-users fa-4x text-muted mb-3'></i>";
                            echo "<h4 class='text-muted'>No members found</h4>";
                            echo "<p class='text-muted'>Try adjusting your search or filter criteria</p>";
                            echo "</div>";
                        }
                        ?>
                    </div>
                </div>
            </div>
        </div>
    </section>
</div>

<script>
    function toggleSidebar() {
        const sidebar = document.querySelector('.main-sidebar');
        sidebar.classList.toggle('show');
    }

    // Close sidebar when clicking outside on mobile
    document.addEventListener('click', function(event) {
        const sidebar = document.querySelector('.main-sidebar');
        const toggle = document.querySelector('.mobile-nav-toggle');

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
            document.querySelector('.main-sidebar').classList.remove('show');
        }
    });

    // Initialize Bootstrap dropdowns
    document.addEventListener('DOMContentLoaded', function() {
        // Initialize Bootstrap 5 dropdowns if available
        if (typeof bootstrap !== 'undefined') {
            var dropdownElementList = [].slice.call(document.querySelectorAll('.dropdown-toggle'))
            var dropdownList = dropdownElementList.map(function(dropdownToggleEl) {
                return new bootstrap.Dropdown(dropdownToggleEl)
            })
        }
    });
</script>

<?php
if ($stmt) {
    $stmt->close();
}
$conn->close();

// Flush the output buffer
ob_end_flush();
?>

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