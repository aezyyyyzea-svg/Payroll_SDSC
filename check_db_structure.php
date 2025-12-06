<?php
include 'config/db.php';

echo "=== PAYROLLS TABLE STRUCTURE ===\n\n";
$result = $conn->query('DESCRIBE payrolls');
if ($result) {
    echo str_pad('Field', 30) . str_pad('Type', 30) . str_pad('Null', 10) . str_pad('Key', 10) . "\n";
    echo str_repeat('-', 80) . "\n";
    while ($row = $result->fetch_assoc()) {
        echo str_pad($row['Field'], 30) . str_pad($row['Type'], 30) . str_pad($row['Null'], 10) . str_pad($row['Key'], 10) . "\n";
    }
} else {
    echo 'Error: ' . $conn->error;
}

echo "\n\n=== CHECKING EMPLOYEES TABLE ===\n\n";
$result = $conn->query('SELECT COUNT(*) as cnt FROM employees');
$row = $result->fetch_assoc();
echo "Total employees: " . $row['cnt'] . "\n";

$conn->close();
?>
