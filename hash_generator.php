<?php
// We want to create the password for 'Akola'
$passwordToHash = 'Akola';

$hashedPassword = password_hash($passwordToHash, PASSWORD_DEFAULT);

echo "<h3>Password Hashing Tool</h3>";
echo "<b>Original Password:</b> " . htmlspecialchars($passwordToHash) . "<br><br>";
echo "<b>Hashed Version for 'Akola' (Copy this entire string):</b><br>";
echo '<textarea rows="4" cols="70" readonly>' . htmlspecialchars($hashedPassword) . '</textarea>';
?>