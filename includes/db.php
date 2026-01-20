<?php
// includes/db.php
// Idempotent DB include for projects that already have config.php.
// It will:
//  - reuse existing DB constants if defined
//  - reuse existing $conn if present
//  - only define db_prepare() if not already defined
//  - create $conn only when necessary

// Prevent double include
if (defined('INCLUDES_DB_PHP_INCLUDED')) {
    return;
}
define('INCLUDES_DB_PHP_INCLUDED', true);

// Define DB constants only if not already defined (config.php usually defines them)
if (!defined('DB_SERVER')) {
    define('DB_SERVER', 'localhost');
}
if (!defined('DB_USERNAME')) {
    define('DB_USERNAME', 'root');
}
if (!defined('DB_PASSWORD')) {
    define('DB_PASSWORD', '');
}
if (!defined('DB_NAME')) {
    define('DB_NAME', 'swimming_pool');
}
if (!defined('DB_PORT')) {
    define('DB_PORT', 3306);
}

// Turn off mysqli warnings (to avoid noisy reconnect errors)
mysqli_report(MYSQLI_REPORT_OFF);

// If a global $conn exists and is a mysqli instance, reuse it.
// Otherwise, create a new mysqli connection and assign it to $conn.
if (isset($conn) && ($conn instanceof mysqli)) {
    // Try to ensure the connection is alive; if not, attempt reconnect
    if (!$conn->ping()) {
        @$conn->close();
        $conn = @new mysqli(DB_SERVER, DB_USERNAME, DB_PASSWORD, DB_NAME, DB_PORT);
    }
} else {
    // Create connection (only if not already created by config.php)
    $conn = @new mysqli(DB_SERVER, DB_USERNAME, DB_PASSWORD, DB_NAME, DB_PORT);
}

// Check connection
if (!$conn || $conn->connect_errno) {
    // Fail safe: log error but also stop execution
    error_log("DATABASE CONNECTION FAILED: " . ($conn ? $conn->connect_error : 'Unknown error'));
    die("DATABASE CONNECTION FAILED");
}

// Ensure charset is set
$conn->set_charset("utf8mb4");

// Provide a db_prepare wrapper only if not already defined.
if (!function_exists('db_prepare')) {
    /**
     * db_prepare - convenience helper to prepare statements using the project's $conn.
     * Returns mysqli_stmt on success or false on failure.
     */
    function db_prepare($query)
    {
        global $conn;
        if (!isset($conn) || !($conn instanceof mysqli)) {
            error_log("db_prepare(): global \$conn is not available");
            return false;
        }
        $stmt = $conn->prepare($query);
        if (!$stmt) {
            error_log("DB Prepare failed: " . $conn->error . " | SQL: " . $query);
            return false;
        }
        return $stmt;
    }
}

// End of includes/db.php
