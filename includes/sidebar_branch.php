<!-- <div class="sidebar" style="width: 220px; height: 100vh; background-color: #198754; color: white; position: fixed; top: 0; left: 0; padding-top: 30px;">
    <h4 class="text-center">Branch Admin</h4>
    <a href="../branch_admin/dashboard.php" class="d-block p-2 text-white text-decoration-none">Dashboard</a>
    <a href="../branch_admin/course_fees.php" class="d-block p-2 text-white text-decoration-none">Course Fee Setup</a>
    <a href="../branch_admin/add_member.php" class="d-block p-2 text-white text-decoration-none">Add Member</a>
    <a href="../branch_admin/renew_member.php" class="d-block p-2 text-white text-decoration-none">Renew Member</a>
    <a href="../branch_admin/staff_management.php" class="d-block p-2 text-white text-decoration-none">Manage Staff</a>
    <a href="../branch_admin/expenses.php" class="d-block p-2 text-white text-decoration-none">Expense Management</a>
    <a href="../branch_admin/reports.php" class="d-block p-2 text-white text-decoration-none">Reports</a>
    <a href="../branch_admin/barcode_generator.php" class="d-block p-2 text-white text-decoration-none">Barcode Generator</a>
    <a href="../logout.php" class="d-block p-2 text-white text-decoration-none">Logout</a>
</div> -->

<!DOCTYPE html>
<html lang="en">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <!-- <title>Document</title> -->
    <style>
        body {
            margin: 0;
            padding: 0;
            font-family: Arial, sans-serif;
            background-color: #f8f9fa;
        }

        .sidebar {
            width: 220px;
            height: 100vh;
            background-color: #28a745;
            color: white;
            position: fixed;
            top: 0;
            left: 0;
            padding-top: 30px;
        }

        .sidebar h4 {
            text-align: center;
            margin-bottom: 30px;
            font-size: 20px;
        }

        .sidebar a {
            display: block;
            padding: 12px 20px;
            color: white;
            text-decoration: none;
            font-size: 16px;
        }

        .sidebar a:hover {
            background-color: #1e7e34;
        }

        .main-content {
            margin-left: 220px;
            padding: 20px;
        }

        .topbar {
            display: flex;
            justify-content: space-between;
            align-items: center;
            background-color: white;
            padding: 10px 20px;
            box-shadow: 0 2px 4px rgba(0, 0, 0, 0.1);
        }

        .topbar .email-label {
            font-weight: bold;
        }

        .topbar input[type="text"] {
            width: 250px;
            padding: 6px 12px;
            border: 1px solid #ced4da;
            border-radius: 4px;
        }
    </style>
</head>

<body>
    <div class="sidebar">
        <h4 class="text-center">Branch Admin</h4>
        <a href="../branch_admin/dashboard.php" class="d-block p-2 text-white text-decoration-none">Dashboard</a>
        <a href="../branch_admin/course_fees.php" class="d-block p-2 text-white text-decoration-none">Course Fee
            Setup</a>
        <a href="../branch_admin/add_member.php" class="d-block p-2 text-white text-decoration-none">Add Member</a>
        <a href="../branch_admin/renew_member.php" class="d-block p-2 text-white text-decoration-none">Renew Member</a>
        <a href="../branch_admin/staff_management.php" class="d-block p-2 text-white text-decoration-none">Manage
            Staff</a>
        <a href="../branch_admin/expenses.php" class="d-block p-2 text-white text-decoration-none">Expense
            Management</a>
        <a href="../branch_admin/reports.php" class="d-block p-2 text-white text-decoration-none">Reports</a>
        <a href="../branch_admin/barcode_generator.php" class="d-block p-2 text-white text-decoration-none">Barcode
            Generator</a>
        <a href="../logout.php" class="d-block p-2 text-white text-decoration-none">Logout</a>
    </div>
</body>

</html>