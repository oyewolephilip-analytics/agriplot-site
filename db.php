<?php
$host = 'sql108.infinityfree.com'; // Verify this exact hostname from your InfinityFree panel
$dbname = 'if0_42423212_agriplot'; // Points directly to your active compliance database table
$username = 'if0_42423212';        // Your active system profile account user ID
$password = 'Phil24gh';            // Your account access password

try {
    $pdo = new PDO("mysql:host=$host;dbname=$dbname;charset=utf8mb4", $username, $password);
    $pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
} catch (PDOException $e) {
    die("Database connection failed: " . $e->getMessage());
}
?>
