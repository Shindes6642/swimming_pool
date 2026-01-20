    <!-- Main Footer -->
    <footer class="main-footer">
      <strong>Copyright &copy; <?php echo date('Y'); ?> <a href="#">Swimming Pool Management</a>.</strong>
      All rights reserved.
      <div class="float-right d-none d-sm-inline-block">
        <b>Version</b> 1.0
      </div>
    </footer>

    </div>
    <!-- ./wrapper -->

    <!-- REQUIRED SCRIPTS -->
    <!-- jQuery -->
    <script src="../plugins/jquery/jquery.min.js"></script>
    <!-- Bootstrap 4 -->
    <script src="../plugins/bootstrap/js/bootstrap.bundle.min.js"></script>
    <!-- AdminLTE App -->
    <script src="../dist/js/adminlte.min.js"></script>

    <!-- DataTables & Plugins -->
    <script src="../plugins/datatables/jquery.dataTables.min.js"></script>
    <script src="../plugins/datatables-bs4/js/dataTables.bootstrap4.min.js"></script>
    <script src="../plugins/datatables-responsive/js/dataTables.responsive.min.js"></script>
    <script src="../plugins/datatables-responsive/js/responsive.bootstrap4.min.js"></script>

    <!-- Custom Script for DataTables Initialization -->
    <script>
      $(function() {
        // Initialize DataTable on tables with the ID "example1" or "expensesTable" etc.
        // This is a general initializer. Specific pages can have their own scripts.
        $("#example1, #expensesTable").DataTable({
          "responsive": true,
          "lengthChange": false,
          "autoWidth": false
        });
      });
    </script>

    <!-- =================================================================
  STICKY FOOTER CSS FIX (Compatible with AdminLTE layout-fixed)
================================================================== -->
    <style>
      /* This ensures the body takes up the full height */
      html,
      body {
        height: 100%;
      }

      /* The .wrapper is the main container for AdminLTE */
      .wrapper {
        display: flex;
        flex-direction: column;
        min-height: 100vh;
        /* Use viewport height to ensure it's at least as tall as the screen */
      }

      /* This is the key: the content-wrapper must also be a flex container
     to push its own content down. This is compatible with AdminLTE's layout-fixed class. */
      .content-wrapper {
        display: flex;
        flex-direction: column;
        flex: 1 0 auto;
      }

      /* Make the actual content area inside the content-wrapper grow */
      .content {
        flex: 1 0 auto;
      }

      /* A slightly more modern look for the footer */
      .main-footer {
        background-color: #f8f9fa;
        padding: 1rem;
        border-top: 1px solid #dee2e6;
        font-size: 0.9rem;
        color: #6c757d;
        flex-shrink: 0;
        /* Prevents the footer from shrinking */

        /* THE FIX: Override AdminLTE's dynamic margin to prevent horizontal sliding */
        margin-left: 0 !important;
      }
    </style>

    </body>

    </html>