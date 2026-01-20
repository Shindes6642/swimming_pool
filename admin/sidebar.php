<?php
// Sidebar include file
if (session_status() === PHP_SESSION_NONE) session_start();
?>
<aside class="main-sidebar sidebar-dark-primary elevation-4">
    <!-- Brand Logo -->
    <a href="dashboard.php" class="brand-link">
        <img src="..\dist\admin.png" alt="Logo" class="brand-image img-circle elevation-8" style="opacity: .8">
        <span class="brand-text font-weight-light">Admin Panel</span>
    </a>

    <!-- Sidebar -->
    <div class="sidebar">
        <!-- User Panel -->
        <div class="user-panel mt-3 pb-3 mb-3 d-flex">
           
            <div class="info">
                <a href="#" class="d-block"><?php echo htmlspecialchars($_SESSION['username'], ENT_QUOTES, 'UTF-8'); ?></a>
            </div>
        </div>

        <!-- Sidebar Menu -->
        <nav class="mt-2">
            <ul class="nav nav-pills nav-sidebar flex-column" data-widget="treeview" role="menu" data-accordion="false">

                <!-- Dashboard -->
                <li class="nav-item">
                    <a href="dashboard.php" class="nav-link<?php echo basename($_SERVER['PHP_SELF']) == 'dashboard.php' ? ' active' : ''; ?>">
                        <i class="nav-icon fas fa-tachometer-alt"></i>
                        <p>Dashboard</p>
                    </a>
                </li>

                <!-- Branch Management -->
                <li class="nav-header">BRANCH MANAGEMENT</li>
                <!-- <li class="nav-item">
                    <a href="add-branch.php" class="nav-link<?php echo basename($_SERVER['PHP_SELF']) == 'add-branch.php' ? ' active' : ''; ?>">
                        <i class="nav-icon fas fa-plus-circle"></i>
                        <p>Add Branch</p>
                    </a>
                </li> -->
                <li class="nav-item">
                    <a href="manage-branch.php" class="nav-link<?php echo basename($_SERVER['PHP_SELF']) == 'manage-branch.php' ? ' active' : ''; ?>">
                        <i class="nav-icon fas fa-cogs"></i>
                        <p>Manage Branches</p>
                    </a>
                </li>
                            <!-- Members -->
                <li class="nav-header">MEMBERS</li>
                <li class="nav-item">
                    <a href="view-all-members.php" class="nav-link<?php echo basename($_SERVER['PHP_SELF']) == 'view-all-members.php' ? ' active' : ''; ?>">
                        <i class="nav-icon fas fa-users"></i>
                        <p>All Members</p>
                    </a>
                </li>

                <!-- Reports -->
                <li class="nav-header">REPORTS</li>
                <li class="nav-item">
                    <a href="reports.php" class="nav-link<?php echo basename($_SERVER['PHP_SELF']) == 'reports.php' ? ' active' : ''; ?>">
                        <i class="nav-icon fas fa-file-alt"></i>
                        <p>Generate Reports</p>
                    </a>
                </li>

                <!-- Logout -->
                <li class="nav-item mt-3">
                    <a href="../logout.php" class="nav-link text-danger">
                        <i class="nav-icon fas fa-sign-out-alt"></i>
                        <p>Logout</p>
                    </a>
                </li>

            </ul>
        </nav>
        <!-- /.sidebar-menu -->
    </div>
    <!-- /.sidebar -->
</aside>