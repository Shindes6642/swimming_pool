<?php
// Include header and sidebar, which handle session security and configuration
include __DIR__ . '/header.php';
include __DIR__ . '/sidebar.php';

// Re-establish a connection to the database
$conn = new mysqli(DB_SERVER, DB_USERNAME, DB_PASSWORD, DB_NAME);

// Check connection
if ($conn->connect_error) {
    die("Connection failed: " . $conn->connect_error);
}

// -- Initialize Variables --
$search_term = '';
$filter_branch = '';
$filter_status = '';
$filter_plan = '';
$sort_by = isset($_GET['sort']) ? $_GET['sort'] : 'member_id';
$sort_order = isset($_GET['order']) && $_GET['order'] == 'asc' ? 'ASC' : 'DESC';
$group_by_branch = isset($_GET['group_by_branch']) && $_GET['group_by_branch'] == '1';

$params = [];
$types = '';

// Base SQL query
$sql = "SELECT m.id, m.member_id, m.name, m.contact, m.plan, m.status, m.end_date, 
               m.course_type, m.created_at, p.name as branch_name, p.id as branch_id
        FROM members m
        JOIN swimming_pools p ON m.pool_id = p.id
        WHERE 1=1";

// -- Handle Filters --
if (isset($_GET['search']) && !empty(trim($_GET['search']))) {
    $search_term = trim($_GET['search']);
    $sql .= " AND (m.name LIKE ? OR m.contact LIKE ? OR m.member_id = ?)";
    $search_param = "%" . $search_term . "%";
    $params[] = $search_param;
    $params[] = $search_param;
    $params[] = $search_term;
    $types .= 'sss';
}

if (isset($_GET['branch']) && !empty($_GET['branch'])) {
    $filter_branch = $_GET['branch'];
    $sql .= " AND p.id = ?";
    $params[] = $filter_branch;
    $types .= 'i';
}

if (isset($_GET['status']) && !empty($_GET['status'])) {
    $filter_status = $_GET['status'];
    $sql .= " AND m.status = ?";
    $params[] = $filter_status;
    $types .= 's';
}

if (isset($_GET['plan']) && !empty($_GET['plan'])) {
    $filter_plan = $_GET['plan'];
    $sql .= " AND m.plan = ?";
    $params[] = $filter_plan;
    $types .= 's';
}

// Add sorting
$allowed_sort = ['member_id', 'name', 'contact', 'plan', 'status', 'end_date', 'created_at'];
$sort_column = in_array($sort_by, $allowed_sort) ? "m." . $sort_by : "m.member_id";

if ($group_by_branch) {
    $sql .= " ORDER BY p.name, " . $sort_column . " " . $sort_order;
} else {
    $sql .= " ORDER BY " . $sort_column . " " . $sort_order;
}

// -- Prepare and Execute Query --
$stmt = $conn->prepare($sql);
if ($stmt) {
    if (!empty($params)) {
        $bind_params = [$types];
        foreach ($params as $key => $value) {
            $bind_params[] = &$params[$key];
        }
        call_user_func_array([$stmt, 'bind_param'], $bind_params);
    }
    $stmt->execute();
    $result = $stmt->get_result();
} else {
    echo "Error preparing statement: " . $conn->error;
    $result = false;
}

// Get all branches for filter dropdown
$branches_query = "SELECT id, name FROM swimming_pools ORDER BY name";
$branches_result = $conn->query($branches_query);

// Get unique plans for filter
$plans_query = "SELECT DISTINCT plan FROM members ORDER BY plan";
$plans_result = $conn->query($plans_query);

// Function to generate sort URL
function getSortUrl($column, $current_sort, $current_order) {
    $new_order = ($current_sort == $column && $current_order == 'DESC') ? 'asc' : 'desc';
    $params = $_GET;
    $params['sort'] = $column;
    $params['order'] = $new_order;
    return '?' . http_build_query($params);
}

// Function to get sort icon
function getSortIcon($column, $current_sort, $current_order) {
    if ($current_sort != $column) {
        return '<i class="fas fa-sort text-muted"></i>';
    }
    return $current_order == 'DESC' ? '<i class="fas fa-sort-down"></i>' : '<i class="fas fa-sort-up"></i>';
}

// Calculate statistics
$total_members = 0;
$active_members = 0;
$inactive_members = 0;
$expiring_soon = 0;

if ($result) {
    $result->data_seek(0);
    while ($row = $result->fetch_assoc()) {
        $total_members++;
        if ($row['status'] == 'active') {
            $active_members++;
            $days_until_expiry = (strtotime($row['end_date']) - time()) / (60 * 60 * 24);
            if ($days_until_expiry <= 7 && $days_until_expiry >= 0) {
                $expiring_soon++;
            }
        } else {
            $inactive_members++;
        }
    }
    $result->data_seek(0);
}
?>

<div class="content-wrapper">
    <section class="content-header">
        <div class="container-fluid">
            <div class="row mb-2">
                <div class="col-sm-6">
                    <h1><i class="fas fa-users"></i> All Members (All Branches)</h1>
                </div>
                <div class="col-sm-6">
                    <ol class="breadcrumb float-sm-right">
                        <li class="breadcrumb-item"><a href="dashboard.php">Home</a></li>
                        <li class="breadcrumb-item active">All Members</li>
                    </ol>
                </div>
            </div>
        </div>
    </section>

    <section class="content">
        <div class="container-fluid">
            
            <!-- Statistics Cards -->
            <div class="row mb-3">
                <div class="col-lg-3 col-6">
                    <div class="small-box bg-info">
                        <div class="inner">
                            <h3><?php echo $total_members; ?></h3>
                            <p>Total Members</p>
                        </div>
                        <div class="icon">
                            <i class="fas fa-users"></i>
                        </div>
                    </div>
                </div>
                <div class="col-lg-3 col-6">
                    <div class="small-box bg-success">
                        <div class="inner">
                            <h3><?php echo $active_members; ?></h3>
                            <p>Active Members</p>
                        </div>
                        <div class="icon">
                            <i class="fas fa-user-check"></i>
                        </div>
                    </div>
                </div>
                <div class="col-lg-3 col-6">
                    <div class="small-box bg-danger">
                        <div class="inner">
                            <h3><?php echo $inactive_members; ?></h3>
                            <p>Inactive Members</p>
                        </div>
                        <div class="icon">
                            <i class="fas fa-user-times"></i>
                        </div>
                    </div>
                </div>
                <div class="col-lg-3 col-6">
                    <div class="small-box bg-warning">
                        <div class="inner">
                            <h3><?php echo $expiring_soon; ?></h3>
                            <p>Expiring Soon (7 days)</p>
                        </div>
                        <div class="icon">
                            <i class="fas fa-exclamation-triangle"></i>
                        </div>
                    </div>
                </div>
            </div>

            <div class="row">
                <div class="col-12">
                    <div class="card card-primary card-outline">
                        <div class="card-header">
                            <h3 class="card-title"><i class="fas fa-list"></i> Member Directory</h3>
                            <div class="card-tools">
                                <button type="button" class="btn btn-tool" data-card-widget="collapse">
                                    <i class="fas fa-minus"></i>
                                </button>
                            </div>
                        </div>
                        
                        <!-- Filters Section -->
                        <div class="card-body">
                            <form action="<?php echo htmlspecialchars($_SERVER["PHP_SELF"]); ?>" method="get" id="filterForm">
                                <div class="row">
                                    <!-- Search -->
                                    <div class="col-md-3 col-sm-6 mb-2">
                                        <div class="input-group input-group-sm">
                                            <input type="text" name="search" class="form-control" 
                                                   placeholder="Search name, contact, ID..." 
                                                   value="<?php echo htmlspecialchars($search_term); ?>">
                                            <div class="input-group-append">
                                                <button type="submit" class="btn btn-primary">
                                                    <i class="fas fa-search"></i>
                                                </button>
                                            </div>
                                        </div>
                                    </div>
                                    
                                    <!-- Branch Filter -->
                                    <div class="col-md-2 col-sm-6 mb-2">
                                        <select name="branch" class="form-control form-control-sm" onchange="this.form.submit()">
                                            <option value="">All Branches</option>
                                            <?php 
                                            if ($branches_result) {
                                                while ($branch = $branches_result->fetch_assoc()) {
                                                    $selected = ($filter_branch == $branch['id']) ? 'selected' : '';
                                                    echo "<option value='" . $branch['id'] . "' $selected>" . 
                                                         htmlspecialchars($branch['name']) . "</option>";
                                                }
                                            }
                                            ?>
                                        </select>
                                    </div>
                                    
                                    <!-- Status Filter -->
                                    <div class="col-md-2 col-sm-6 mb-2">
                                        <select name="status" class="form-control form-control-sm" onchange="this.form.submit()">
                                            <option value="">All Status</option>
                                            <option value="active" <?php echo ($filter_status == 'active') ? 'selected' : ''; ?>>Active</option>
                                            <option value="inactive" <?php echo ($filter_status == 'inactive') ? 'selected' : ''; ?>>Inactive</option>
                                        </select>
                                    </div>
                                    
                                    <!-- Plan Filter -->
                                    <div class="col-md-2 col-sm-6 mb-2">
                                        <select name="plan" class="form-control form-control-sm" onchange="this.form.submit()">
                                            <option value="">All Plans</option>
                                            <?php 
                                            if ($plans_result) {
                                                while ($plan = $plans_result->fetch_assoc()) {
                                                    $selected = ($filter_plan == $plan['plan']) ? 'selected' : '';
                                                    echo "<option value='" . $plan['plan'] . "' $selected>" . 
                                                         htmlspecialchars($plan['plan']) . "</option>";
                                                }
                                            }
                                            ?>
                                        </select>
                                    </div>
                                    
                                    <!-- Group by Branch Toggle -->
                                    <div class="col-md-2 col-sm-6 mb-2">
                                        <div class="custom-control custom-switch">
                                            <input type="checkbox" class="custom-control-input" id="groupByBranch" 
                                                   name="group_by_branch" value="1" 
                                                   <?php echo $group_by_branch ? 'checked' : ''; ?>
                                                   onchange="this.form.submit()">
                                            <label class="custom-control-label" for="groupByBranch">Group by Branch</label>
                                        </div>
                                    </div>
                                    
                                    <!-- Clear Filters -->
                                    <div class="col-md-1 col-sm-6 mb-2">
                                        <a href="<?php echo htmlspecialchars($_SERVER["PHP_SELF"]); ?>" 
                                           class="btn btn-sm btn-secondary btn-block" title="Clear Filters">
                                            <i class="fas fa-redo"></i>
                                        </a>
                                    </div>
                                </div>
                                
                                <!-- Hidden fields to preserve sorting -->
                                <input type="hidden" name="sort" value="<?php echo htmlspecialchars($sort_by); ?>">
                                <input type="hidden" name="order" value="<?php echo htmlspecialchars($sort_order); ?>">
                            </form>
                        </div>
                        
                        <!-- Members Table -->
                        <div class="card-body table-responsive p-0" style="max-height: 600px;">
                            <table class="table table-head-fixed table-hover text-nowrap">
                                <thead>
                                    <tr class="bg-light">
                                        <th>
                                            <a href="<?php echo getSortUrl('member_id', $sort_by, $sort_order); ?>" class="text-dark">
                                                Member ID <?php echo getSortIcon('member_id', $sort_by, $sort_order); ?>
                                            </a>
                                        </th>
                                        <th>
                                            <a href="<?php echo getSortUrl('name', $sort_by, $sort_order); ?>" class="text-dark">
                                                Name <?php echo getSortIcon('name', $sort_by, $sort_order); ?>
                                            </a>
                                        </th>
                                        <th>
                                            <a href="<?php echo getSortUrl('contact', $sort_by, $sort_order); ?>" class="text-dark">
                                                Contact <?php echo getSortIcon('contact', $sort_by, $sort_order); ?>
                                            </a>
                                        </th>
                                        <?php if (!$group_by_branch): ?>
                                        <th>Branch</th>
                                        <?php endif; ?>
                                        <th>Course Type</th>
                                        <th>
                                            <a href="<?php echo getSortUrl('plan', $sort_by, $sort_order); ?>" class="text-dark">
                                                Plan <?php echo getSortIcon('plan', $sort_by, $sort_order); ?>
                                            </a>
                                        </th>
                                        <th>
                                            <a href="<?php echo getSortUrl('end_date', $sort_by, $sort_order); ?>" class="text-dark">
                                                Expiry Date <?php echo getSortIcon('end_date', $sort_by, $sort_order); ?>
                                            </a>
                                        </th>
                                        <th>
                                            <a href="<?php echo getSortUrl('status', $sort_by, $sort_order); ?>" class="text-dark">
                                                Status <?php echo getSortIcon('status', $sort_by, $sort_order); ?>
                                            </a>
                                        </th>
                                    </tr>
                                </thead>
                                <tbody>
                                <?php
                                if ($result && $result->num_rows > 0) {
                                    $current_branch = '';
                                    $member_count = 0;
                                    
                                    while ($row = $result->fetch_assoc()) {
                                        // Group header if grouping is enabled
                                        if ($group_by_branch && $current_branch != $row['branch_name']) {
                                            if ($current_branch != '') {
                                                echo "<tr class='bg-light'><td colspan='8'><strong>Subtotal: $member_count members</strong></td></tr>";
                                            }
                                            $current_branch = $row['branch_name'];
                                            $member_count = 0;
                                            echo "<tr class='bg-primary'>";
                                            echo "<td colspan='8' class='text-white'><h5 class='mb-0'><i class='fas fa-swimming-pool'></i> " . 
                                                 htmlspecialchars($row['branch_name']) . "</h5></td>";
                                            echo "</tr>";
                                        }
                                        
                                        $member_count++;
                                        $status_class = $row['status'] == 'active' ? 'badge-success' : 'badge-danger';
                                        
                                        // Calculate days until expiry
                                        $days_until_expiry = (strtotime($row['end_date']) - time()) / (60 * 60 * 24);
                                        $expiry_class = '';
                                        if ($row['status'] == 'active' && $days_until_expiry <= 7 && $days_until_expiry >= 0) {
                                            $expiry_class = 'text-danger font-weight-bold';
                                        } elseif ($row['status'] == 'active' && $days_until_expiry <= 30) {
                                            $expiry_class = 'text-warning';
                                        }
                                        
                                        echo "<tr>";
                                        echo "<td><strong>" . htmlspecialchars($row['member_id']) . "</strong></td>";
                                        echo "<td>" . htmlspecialchars($row['name']) . "</td>";
                                        echo "<td><i class='fas fa-phone'></i> " . htmlspecialchars($row['contact']) . "</td>";
                                        
                                        if (!$group_by_branch) {
                                            echo "<td><span class='badge badge-info'>" . htmlspecialchars($row['branch_name']) . "</span></td>";
                                        }
                                        
                                        echo "<td><span class='badge badge-secondary'>" . htmlspecialchars($row['course_type']) . "</span></td>";
                                        echo "<td>" . htmlspecialchars($row['plan']) . "</td>";
                                        echo "<td class='$expiry_class'>" . date('d M Y', strtotime($row['end_date']));
                                        
                                        if ($row['status'] == 'active' && $days_until_expiry <= 7 && $days_until_expiry >= 0) {
                                            echo " <i class='fas fa-exclamation-circle' title='Expiring in " . round($days_until_expiry) . " days'></i>";
                                        }
                                        
                                        echo "</td>";
                                        echo "<td><span class='badge " . $status_class . "'>" . htmlspecialchars(ucfirst($row['status'])) . "</span></td>";
                                        echo "</tr>";
                                    }
                                    
                                    // Show final subtotal if grouping
                                    if ($group_by_branch && $member_count > 0) {
                                        echo "<tr class='bg-light'><td colspan='8'><strong>Subtotal: $member_count members</strong></td></tr>";
                                    }
                                } else {
                                    $colspan = $group_by_branch ? 7 : 8;
                                    echo "<tr><td colspan='$colspan' class='text-center text-muted'>";
                                    echo "<i class='fas fa-inbox fa-3x mb-3 mt-3'></i><br>";
                                    echo "<h5>No members found</h5>";
                                    echo "<p>Try adjusting your filters or search criteria</p>";
                                    echo "</td></tr>";
                                }
                                ?>
                                </tbody>
                            </table>
                        </div>
                        
                        <div class="card-footer">
                            <div class="row">
                                <div class="col-sm-6">
                                    <small class="text-muted">
                                        Showing <?php echo $result ? $result->num_rows : 0; ?> member(s)
                                    </small>
                                </div>
                                <div class="col-sm-6 text-right">
                                    <button onclick="window.print()" class="btn btn-sm btn-default">
                                        <i class="fas fa-print"></i> Print
                                    </button>
                                    <button onclick="exportToCSV()" class="btn btn-sm btn-success">
                                        <i class="fas fa-file-excel"></i> Export
                                    </button>
                                </div>
                            </div>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </section>
</div>

<style>
@media print {
    .content-wrapper {
        margin-left: 0 !important;
    }
    .card-tools, .card-footer, .btn {
        display: none !important;
    }
}

.table th a {
    text-decoration: none;
}

.table th a:hover {
    text-decoration: underline;
}

.small-box {
    border-radius: 0.25rem;
    box-shadow: 0 0 1px rgba(0,0,0,.125), 0 1px 3px rgba(0,0,0,.2);
}

.table-head-fixed thead tr {
    position: sticky;
    top: 0;
    z-index: 10;
}
</style>

<script>
function exportToCSV() {
    var table = document.querySelector('.table');
    var rows = table.querySelectorAll('tr');
    var csv = [];
    
    for (var i = 0; i < rows.length; i++) {
        var row = [], cols = rows[i].querySelectorAll('td, th');
        
        for (var j = 0; j < cols.length; j++) {
            var text = cols[j].innerText.replace(/"/g, '""');
            row.push('"' + text + '"');
        }
        
        csv.push(row.join(','));
    }
    
    var csvFile = new Blob([csv.join('\n')], {type: 'text/csv'});
    var downloadLink = document.createElement('a');
    downloadLink.download = 'members_' + new Date().getTime() + '.csv';
    downloadLink.href = window.URL.createObjectURL(csvFile);
    downloadLink.style.display = 'none';
    document.body.appendChild(downloadLink);
    downloadLink.click();
    document.body.removeChild(downloadLink);
}
</script>

<?php
if ($stmt) {
    $stmt->close();
}
$conn->close();
include __DIR__ . '/../footer.php';
?>