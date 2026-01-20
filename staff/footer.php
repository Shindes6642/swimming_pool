<?php
// staff/footer.php
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}
if (!defined('BASE_URL')) {
    $cfg = __DIR__ . '/../config.php';
    if (file_exists($cfg)) {
        require_once $cfg;
    } else {
        define('BASE_URL', '/swimming-pool');
    }
}
if (!function_exists('asset_url')) {
    function asset_url($path = '')
    {
        return rtrim(BASE_URL, '/') . '/' . ltrim($path, '/');
    }
}
?>

</div> <!-- /.staff-body -->

<!-- Footer pinned to bottom via flex layout -->
<footer style="background:#fff;border-top:1px solid #eee;padding:14px 20px;flex-shrink:0;text-align:center;">
    <div style="color:#666;font-size:13px;">
        &copy; <?php echo date('Y'); ?> <?php echo htmlspecialchars($pool_name ?? 'Swimming Pool'); ?> — All rights reserved.
    </div>
</footer>

</div> <!-- /.staff-wrapper -->

<!-- Scripts -->
<script src="<?php echo asset_url('plugins/jquery/jquery.min.js'); ?>"></script>
<script src="<?php echo asset_url('plugins/bootstrap/js/bootstrap.bundle.min.js'); ?>"></script>
<script src="<?php echo asset_url('dist/js/adminlte.min.js'); ?>"></script>
<script src="<?php echo asset_url('plugins/datatables/jquery.dataTables.min.js'); ?>"></script>
<script src="<?php echo asset_url('plugins/datatables-bs4/js/dataTables.bootstrap4.min.js'); ?>"></script>

<script>
    // Mobile sidebar toggle
    document.addEventListener('DOMContentLoaded', function() {
        var btn = document.getElementById('staff-menu-toggle');
        if (btn) {
            btn.addEventListener('click', function() {
                var sb = document.querySelector('aside');
                if (sb) sb.classList.toggle('active');
            });
        }
        // Defensive DataTables init (only if tables present)
        try {
            document.querySelectorAll('.datatable').forEach(function(el) {
                try {
                    $(el).DataTable();
                } catch (e) {}
            });
        } catch (e) {}
    });
</script>
</body>

</html>