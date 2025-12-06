<?php
// Simple database check without mysqli_report
$conn = new mysqli('localhost', 'root', '', 'payroll_db');
if ($conn->connect_error) {
    die('Connection failed: ' . $conn->connect_error);
}

echo "=== PAYROLL_RECORDS TABLE SCHEMA ===\n\n";
$result = $conn->query('DESCRIBE payroll_records');
if (!$result) {
    echo "ERROR: " . $conn->error . "\n";
    exit;
}

while($row = $result->fetch_assoc()) {
    echo $row['Field'] . " - " . $row['Type'] . " (Null: " . $row['Null'] . ")\n";
}

echo "\n=== TABLE COUNT ===\n";
$count = $conn->query("SELECT COUNT(*) as cnt FROM payroll_records");
$c = $count->fetch_assoc();
echo "Records in table: " . $c['cnt'] . "\n";

$conn->close();
?>
