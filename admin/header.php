<?php
// This file should be included at the top of all admin pages.
// It starts the session (via config.php) and enforces security.

require_once __DIR__ . '/../config.php';

// --- STRICT SECURITY CHECK FOR ADMINS ---
// 1. Check if user is logged in.
// 2. Check if their role is specifically 'admin'.
// If either check fails, redirect them to the main login page.
if (!isset($_SESSION["loggedin"]) || $_SESSION["loggedin"] !== true || !isset($_SESSION["role"]) || $_SESSION["role"] !== 'admin') {
  header("location: ../login.php");
  exit;
}
?>
<!DOCTYPE html>
<html lang="en">

<head>
  <meta charset="utf-8">
  <meta name="viewport" content="width=device-width, initial-scale=1">
  <title>Admin Panel | Swimming Pool Mgt.</title>

  <!-- Fonts & Icons -->
  <link rel="stylesheet" href="https://fonts.googleapis.com/css2?family=Inter:wght@400;600&display=swap">
  <link rel="stylesheet" href="../plugins/fontawesome-free/css/all.min.css">
  <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
  <link rel="stylesheet" href="../dist/css/adminlte.min.css">

  <style>
    * {
      box-sizing: border-box;
      margin: 0;
      padding: 0;
      font-family: 'Inter', sans-serif;
    }

    body {
      background-color: #f4f7fa;
    }

    /* Header */
    header {
      background: linear-gradient(to right, #0f2027, #203a43, #2c5364);
      color: #fff;
      padding: 20px 40px;
      box-shadow: 0 4px 8px rgba(0, 0, 0, 0.2);
      display: flex;
      align-items: center;
      justify-content: space-between;
      animation: slideInTop 0.5s ease-out;
    }

    header h1 {
      font-size: 24px;
      font-weight: 600;
      letter-spacing: 1px;
    }

    .nav-links {
      display: flex;
      gap: 20px;
    }

    .nav-links a {
      color: #fff;
      text-decoration: none;
      font-weight: 500;
      position: relative;
      transition: color 0.3s ease;
    }

    .nav-links a::after {
      content: '';
      position: absolute;
      width: 0%;
      height: 2px;
      background-color: #fff;
      left: 0;
      bottom: -4px;
      transition: width 0.3s ease;
    }

    .nav-links a:hover {
      color: #ffd369;
    }

    .nav-links a:hover::after {
      width: 100%;
    }

    /* Sidebar */
    .main-sidebar {
      background: linear-gradient(to bottom, #1e3c72, #2a5298);
      animation: fadeInSidebar 0.8s ease-in;
    }

    .sidebar .user-panel .info a {
      color: #ffffff !important;
      font-size: 16px;
      font-weight: 600;
      transition: color 0.3s;
    }

    .sidebar .user-panel .info a:hover {
      color: #ffd369 !important;
    }

    .nav-sidebar .nav-link {
      transition: background-color 0.3s, transform 0.2s;
    }

    .nav-sidebar .nav-link:hover {
      background-color: rgba(255, 255, 255, 0.1);
      transform: translateX(5px);
    }

    .nav-sidebar .active-link {
      background-color: rgba(255, 255, 255, 0.15);
      font-weight: bold;
    }

    .nav-sidebar .nav-icon {
      color: #ffffff;
    }

    .brand-link {
      border-bottom: 1px solid rgba(255, 255, 255, 0.1);
    }

    @keyframes slideInTop {
      from {
        transform: translateY(-100%);
        opacity: 0;
      }

      to {
        transform: translateY(0);
        opacity: 1;
      }
    }

    @keyframes fadeInSidebar {
      from {
        opacity: 0;
        transform: translateX(-20px);
      }

      to {
        opacity: 1;
        transform: translateX(0);
      }
    }

    @media (max-width: 768px) {
      header {
        flex-direction: column;
        align-items: flex-start;
      }

      .nav-links {
        flex-direction: column;
        gap: 10px;
        margin-top: 10px;
      }
    }
  </style>
</head>

<body class="hold-transition sidebar-mini">
  <header>
    <h1><i class="fas fa-swimmer"></i> Pool Management System</h1>
    <nav class="nav-links">
      <a href="dashboard.php"><i class="fas fa-home"></i> Dashboard</a>

    </nav>
  </header>

  <div class="wrapper">
    <!-- Top Navbar -->
    <nav class="main-header navbar navbar-expand navbar-white navbar-light">

      <ul class="navbar-nav ml-auto">
        <li class="nav-item">
          <a class="nav-link" href="../logout.php">
            <i class="fas fa-sign-out-alt"></i> Logout
          </a>
        </li>
      </ul>
    </nav>