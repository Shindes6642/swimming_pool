<?php
// File Structure Checker and Path Fixer
echo '<h2>Swimming Pool Project - File Structure Checker</h2>';
echo '<div class="alert alert-info">Current Directory: <strong>' . __DIR__ . '</strong></div>';

// Define expected project structure
$expected_structure = [
    // Root files
    '/' => ['config.php', 'index.php', 'login.php'],
    
    // Admin directory files
    '/admin' => ['dashboard.php', 'header.php', 'sidebar.php', 'add-branch.php', 'edit-branch.php', 'manage-branch.php'],
    
    // Branch admin directory files  
    '/branch_admin' => ['dashboard.php', 'header.php', 'sidebar.php'],
    
    // Shared files (could be in root or includes)
    '/includes' => ['footer.php', 'header.php'],
    
    // Alternative locations
    '/' => ['footer.php'] // footer might be in root
];

// Function to check if file exists and show path
function checkFile($path, $description = '') {
    $full_path = __DIR__ . $path;
    $exists = file_exists($full_path);
    $color = $exists ? 'success' : 'danger';
    $status = $exists ? '✓ EXISTS' : '✗ MISSING';
    
    echo '<tr>';
    echo '<td>' . htmlspecialchars($path) . '</td>';
    echo '<td>' . ($description ?: basename($path)) . '</td>';
    echo '<td><span class="badge badge-' . $color . '">' . $status . '</span></td>';
    echo '<td><small>' . $full_path . '</small></td>';
    echo '</tr>';
    
    return $exists;
}

echo '<h3>File Structure Analysis</h3>';
echo '<table class="table table-striped">';
echo '<thead><tr><th>Path</th><th>Description</th><th>Status</th><th>Full Path</th></tr></thead>';
echo '<tbody>';

// Check for footer.php in different locations
$footer_locations = [
    '/../footer.php' => 'Footer in parent directory (current include path)',
    '/footer.php' => 'Footer in same directory as this script',
    '/includes/footer.php' => 'Footer in includes directory',
    '/../includes/footer.php' => 'Footer in parent includes directory'
];

echo '<tr><td colspan="4"><strong>Footer.php Location Check:</strong></td></tr>';
$footer_found = false;
$correct_footer_path = '';

foreach ($footer_locations as $path => $desc) {
    $exists = checkFile($path, $desc);
    if ($exists && !$footer_found) {
        $footer_found = true;
        $correct_footer_path = $path;
    }
}

// Check other important files
echo '<tr><td colspan="4"><strong>Other Important Files:</strong></td></tr>';
checkFile('/../config.php', 'Main configuration file');
checkFile('/header.php', 'Admin header file');
checkFile('/sidebar.php', 'Admin sidebar file');
checkFile('/../index.php', 'Main index file');
checkFile('/../login.php', 'Login file');

echo '</tbody></table>';

if ($footer_found) {
    echo '<div class="alert alert-success">✓ Footer.php found at: <strong>' . htmlspecialchars($correct_footer_path) . '</strong></div>';
} else {
    echo '<div class="alert alert-danger">✗ Footer.php not found in any expected location!</div>';
}

echo '<hr>';
echo '<h3>Current Directory Contents</h3>';
echo '<div class="row">';

// Show current directory contents
$current_dir = __DIR__;
if (is_dir($current_dir)) {
    $files = scandir($current_dir);
    echo '<div class="col-md-6">';
    echo '<h5>Files in: ' . $current_dir . '</h5>';
    echo '<ul class="list-group">';
    foreach ($files as $file) {
        if ($file != '.' && $file != '..') {
            $is_dir = is_dir($current_dir . '/' . $file);
            $icon = $is_dir ? '📁' : '📄';
            echo '<li class="list-group-item">' . $icon . ' ' . htmlspecialchars($file) . '</li>';
        }
    }
    echo '</ul></div>';
}

// Show parent directory contents
$parent_dir = dirname($current_dir);
if (is_dir($parent_dir)) {
    $files = scandir($parent_dir);
    echo '<div class="col-md-6">';
    echo '<h5>Files in parent: ' . $parent_dir . '</h5>';
    echo '<ul class="list-group">';
    foreach ($files as $file) {
        if ($file != '.' && $file != '..') {
            $is_dir = is_dir($parent_dir . '/' . $file);
            $icon = $is_dir ? '📁' : '📄';
            echo '<li class="list-group-item">' . $icon . ' ' . htmlspecialchars($file) . '</li>';
        }
    }
    echo '</ul></div>';
}

echo '</div>';

echo '<hr>';
echo '<h3>Automatic Fix</h3>';

if (isset($_POST['create_footer'])) {
    $footer_path = __DIR__ . '/../footer.php';
    $footer_content = '<?php
// Footer file for Swimming Pool Management System
?>
</div>
<!-- /.content-wrapper -->

<!-- Control Sidebar -->
<aside class="control-sidebar control-sidebar-dark">
    <!-- Control sidebar content goes here -->
</aside>
<!-- /.control-sidebar -->

<!-- Main Footer -->
<footer class="main-footer">
    <div class="float-right d-none d-sm-block">
        <b>Version</b> 1.0.0
    </div>
    <strong>Swimming Pool Management System &copy; 2025</strong>
    All rights reserved.
</footer>
</div>
<!-- ./wrapper -->

<!-- jQuery -->
<script src="https://code.jquery.com/jquery-3.6.0.min.js"></script>
<!-- Bootstrap 4 -->
<script src="https://stackpath.bootstrapcdn.com/bootstrap/4.5.2/js/bootstrap.bundle.min.js"></script>
<!-- AdminLTE App -->
<script src="https://cdn.jsdelivr.net/npm/admin-lte@3.2/dist/js/adminlte.min.js"></script>

</body>
</html>';
    
    if (file_put_contents($footer_path, $footer_content)) {
        echo '<div class="alert alert-success">✓ Footer.php created successfully at: ' . htmlspecialchars($footer_path) . '</div>';
    } else {
        echo '<div class="alert alert-danger">✗ Failed to create footer.php</div>';
    }
}

if (isset($_POST['fix_includes'])) {
    $files_to_fix = ['add-branch.php', 'edit-branch.php', 'manage-branch.php'];
    $fixes_applied = 0;
    
    foreach ($files_to_fix as $filename) {
        $file_path = __DIR__ . '/' . $filename;
        if (file_exists($file_path)) {
            $content = file_get_contents($file_path);
            
            // Fix the footer include path
            if ($footer_found) {
                $old_include = "include __DIR__ . '/../footer.php';";
                $new_include = "include __DIR__ . '" . $correct_footer_path . "';";
                
                if (strpos($content, $old_include) !== false) {
                    $content = str_replace($old_include, $new_include, $content);
                    file_put_contents($file_path, $content);
                    $fixes_applied++;
                    echo '<div class="alert alert-info">Fixed include path in: ' . $filename . '</div>';
                }
            }
        }
    }
    
    echo '<div class="alert alert-success">Applied ' . $fixes_applied . ' fixes!</div>';
}

?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <title>File Structure Checker</title>
    <link rel="stylesheet" href="https://stackpath.bootstrapcdn.com/bootstrap/4.5.2/css/bootstrap.min.css">
</head>
<body>
    <div class="container mt-4">
        
        <div class="row mt-4">
            <div class="col-md-6">
                <div class="card">
                    <div class="card-header bg-success text-white">
                        <h5>Create Missing Footer</h5>
                    </div>
                    <div class="card-body">
                        <p>If footer.php is missing, click below to create a basic footer file:</p>
                        <form method="post">
                            <button type="submit" name="create_footer" class="btn btn-success">Create Footer.php</button>
                        </form>
                    </div>
                </div>
            </div>
            
            <div class="col-md-6">
                <div class="card">
                    <div class="card-header bg-primary text-white">
                        <h5>Fix Include Paths</h5>
                    </div>
                    <div class="card-body">
                        <p>Automatically fix include paths in admin files:</p>
                        <form method="post">
                            <button type="submit" name="fix_includes" class="btn btn-primary" 
                                <?php echo !$footer_found ? 'disabled title="Create footer.php first"' : ''; ?>>
                                Fix Include Paths
                            </button>
                        </form>
                    </div>
                </div>
            </div>
        </div>
        
        <div class="alert alert-warning mt-4">
            <h5>Manual Fix Instructions:</h5>
            <p><strong>Option 1:</strong> Create footer.php in the parent directory (recommended)</p>
            <p><strong>Option 2:</strong> Change the include path in add-branch.php from:</p>
            <code>include __DIR__ . '/../footer.php';</code>
            <p>to:</p>
            <code>include __DIR__ . '/footer.php';</code> (if footer is in same directory)<br>
            <code>include __DIR__ . '/includes/footer.php';</code> (if footer is in includes directory)
        </div>
        
    </div>
</body>
</html>