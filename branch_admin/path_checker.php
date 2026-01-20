<?php
echo "<h3>Barcode Library Path Checker</h3>";
$expected_path = __DIR__ . '/../barcode-library/src/autoload.php';
echo "Checking for file at this location:<br><b>" . $expected_path . "</b><br><br>";
if (file_exists($expected_path)) {
    echo '<h2 style="color: green;">SUCCESS: The file was found!</h2>';
} else {
    echo '<h2 style="color: red;">FAILURE: The file was NOT found. Please carefully repeat Step 1.</h2>';
}
?>