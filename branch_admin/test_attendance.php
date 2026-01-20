<?php
// test_attendance.php - Debug file to test attendance system
session_start();

// Display all errors for debugging
error_reporting(E_ALL);
ini_set('display_errors', 1);

?>
<!DOCTYPE html>
<html>

<head>
    <title>Attendance System Test</title>
    <style>
        body {
            font-family: Arial, sans-serif;
            margin: 20px;
        }

        .test-section {
            border: 1px solid #ccc;
            padding: 15px;
            margin: 15px 0;
            border-radius: 5px;
        }

        .success {
            color: green;
        }

        .error {
            color: red;
        }

        .info {
            color: blue;
        }

        pre {
            background: #f4f4f4;
            padding: 10px;
            overflow-x: auto;
        }

        input[type="text"] {
            padding: 8px;
            width: 200px;
        }

        button {
            padding: 8px 15px;
            margin: 5px;
            cursor: pointer;
        }
    </style>
</head>

<body>
    <h1>Attendance System Test & Debug</h1>

    <!-- Session Check -->
    <div class="test-section">
        <h2>1. Session Status</h2>
        <?php
        if (isset($_SESSION['loggedin']) && $_SESSION['loggedin'] === true) {
            echo '<p class="success">✓ Logged in</p>';
            echo '<p>Pool ID: ' . ($_SESSION['pool_id'] ?? 'Not set') . '</p>';
            echo '<p>Username: ' . ($_SESSION['username'] ?? 'Not set') . '</p>';
        } else {
            echo '<p class="error">✗ Not logged in</p>';
            echo '<p>Setting test session...</p>';
            $_SESSION['loggedin'] = true;
            $_SESSION['pool_id'] = 1;
            $_SESSION['username'] = 'test_user';
            echo '<p class="info">Test session created. Refresh to continue.</p>';
        }
        ?>
    </div>

    <!-- Database Connection Test -->
    <div class="test-section">
        <h2>2. Database Connection</h2>
        <?php
        $config_paths = [
            __DIR__ . '/../config.php',
            __DIR__ . '/../../config.php',
            __DIR__ . '/../includes/config.php',
            __DIR__ . '/../includes/db.php'
        ];

        $config_found = false;
        foreach ($config_paths as $path) {
            if (file_exists($path)) {
                echo '<p class="success">✓ Config found: ' . $path . '</p>';
                require_once $path;
                $config_found = true;
                break;
            }
        }

        if (!$config_found) {
            echo '<p class="error">✗ Config file not found</p>';
        }

        if (defined('DB_SERVER')) {
            echo '<p class="success">✓ Database constants defined</p>';

            $conn = @new mysqli(DB_SERVER, DB_USERNAME, DB_PASSWORD, DB_NAME);
            if ($conn->connect_error) {
                echo '<p class="error">✗ Database connection failed: ' . $conn->connect_error . '</p>';
            } else {
                echo '<p class="success">✓ Database connected successfully</p>';

                // Check tables
                $tables = ['members', 'attendance', 'staff', 'staff_attendance'];
                foreach ($tables as $table) {
                    $result = $conn->query("SHOW TABLES LIKE '$table'");
                    if ($result->num_rows > 0) {
                        echo '<p class="success">✓ Table exists: ' . $table . '</p>';
                    } else {
                        echo '<p class="error">✗ Table missing: ' . $table . '</p>';
                    }
                }
            }
        } else {
            echo '<p class="error">✗ Database constants not defined</p>';
        }
        ?>
    </div>

    <!-- Test Members -->
    <div class="test-section">
        <h2>3. Test Members (Pool ID: <?php echo $_SESSION['pool_id'] ?? '1'; ?>)</h2>
        <?php
        if (isset($conn) && !$conn->connect_error) {
            $pool_id = $_SESSION['pool_id'] ?? 1;
            $query = "SELECT member_id, name, barcode, status, end_date FROM members WHERE pool_id = $pool_id LIMIT 5";
            $result = $conn->query($query);

            if ($result && $result->num_rows > 0) {
                echo '<table border="1" cellpadding="5">';
                echo '<tr><th>Member ID</th><th>Name</th><th>Barcode</th><th>Status</th><th>End Date</th></tr>';
                while ($row = $result->fetch_assoc()) {
                    echo '<tr>';
                    echo '<td>' . $row['member_id'] . '</td>';
                    echo '<td>' . $row['name'] . '</td>';
                    echo '<td>' . ($row['barcode'] ?? 'N/A') . '</td>';
                    echo '<td>' . $row['status'] . '</td>';
                    echo '<td>' . $row['end_date'] . '</td>';
                    echo '</tr>';
                }
                echo '</table>';
            } else {
                echo '<p class="error">No members found for pool ID ' . $pool_id . '</p>';
            }
        }
        ?>
    </div>

    <!-- Manual Test Form -->
    <div class="test-section">
        <h2>4. Test Attendance Marking</h2>

        <h3>Member Attendance:</h3>
        <input type="text" id="memberInput" placeholder="Enter Member ID">
        <button onclick="testAttendance('member')">Test Member</button>

        <h3>Staff Attendance:</h3>
        <input type="text" id="staffInput" placeholder="Enter Staff ID">
        <button onclick="testAttendance('staff')">Test Staff</button>

        <h3>Response:</h3>
        <pre id="response"></pre>
    </div>

    <!-- Raw Test -->
    <div class="test-section">
        <h2>5. Direct API Test</h2>
        <button onclick="directTest()">Test Direct API Call</button>
        <pre id="directResponse"></pre>
    </div>

    <script>
        function testAttendance(type) {
            const input = type === 'member' ? document.getElementById('memberInput') : document.getElementById('staffInput');
            const identifier = input.value.trim();

            if (!identifier) {
                alert('Please enter an ID');
                return;
            }

            document.getElementById('response').textContent = 'Sending request...';

            fetch('process_attendance.php', {
                    method: 'POST',
                    headers: {
                        'Content-Type': 'application/x-www-form-urlencoded'
                    },
                    body: 'identifier=' + encodeURIComponent(identifier) + '&type=' + type
                })
                .then(response => {
                    console.log('Response headers:', response.headers);
                    return response.text();
                })
                .then(text => {
                    console.log('Raw response:', text);
                    document.getElementById('response').textContent = 'Raw Response:\n' + text;

                    try {
                        const json = JSON.parse(text);
                        document.getElementById('response').textContent += '\n\nParsed JSON:\n' + JSON.stringify(json, null, 2);
                    } catch (e) {
                        document.getElementById('response').textContent += '\n\nJSON Parse Error: ' + e.message;
                    }
                })
                .catch(error => {
                    document.getElementById('response').textContent = 'Request failed: ' + error;
                });
        }

        function directTest() {
            // Test with a hardcoded member ID
            const testData = 'identifier=101&type=member';

            document.getElementById('directResponse').textContent = 'Testing with: ' + testData;

            fetch('process_attendance.php', {
                    method: 'POST',
                    headers: {
                        'Content-Type': 'application/x-www-form-urlencoded'
                    },
                    body: testData
                })
                .then(response => response.text())
                .then(text => {
                    document.getElementById('directResponse').textContent =
                        'Test Data: ' + testData + '\n\n' +
                        'Response:\n' + text;
                })
                .catch(error => {
                    document.getElementById('directResponse').textContent = 'Error: ' + error;
                });
        }
    </script>
</body>

</html>