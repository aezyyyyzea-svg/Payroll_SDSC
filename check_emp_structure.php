<?php
include 'config/db.php';

echo "=== EMPLOYEES TABLE STRUCTURE ===\n\n";
$result = $conn->query('DESCRIBE employees');
if ($result) {
    while ($row = $result->fetch_assoc()) {
        echo $row['Field'] . " | " . $row['Type'] . " | " . $row['Null'] . " | " . $row['Key'] . "\n";
    }
} else {
    echo 'Error: ' . $conn->error;
}

echo "\n\n=== FIRST FEW EMPLOYEES ===\n";
$result = $conn->query('SELECT * FROM employees LIMIT 2');
if ($result && $result->num_rows > 0) {
    $row = $result->fetch_assoc();
    echo "Columns: " . implode(", ", array_keys($row)) . "\n";
}

$conn->close();
?>
