<?php
// login.php compatibility redirect to the real index (single-login entry)
if (file_exists(__DIR__ . '/config.php')) {
    require_once __DIR__ . '/config.php';
}
if (!defined('BASE_URL')) {
    define('BASE_URL', '/swimming-pool');
}
header('Location: ' . rtrim(BASE_URL, '/') . '/index.php');
exit;
