<?php
include 'config/db.php';

// Check if table exists
$checkTable = $conn->query("SHOW TABLES LIKE 'payroll_records'");
if ($checkTable->num_rows == 0) {
    echo "ERROR: payroll_records table does not exist!\n";
    exit;
}

echo "=== PAYROLL_RECORDS TABLE SCHEMA ===\n\n";
$result = $conn->query('DESCRIBE payroll_records');
while($row = $result->fetch_assoc()) {
    echo $row['Field'] . " - " . $row['Type'] . " (" . $row['Null'] . ")\n";
}

echo "\n=== SAMPLE DATA ===\n";
$sample = $conn->query("SELECT * FROM payroll_records LIMIT 1");
if ($sample->num_rows > 0) {
    $row = $sample->fetch_assoc();
    echo json_encode($row, JSON_PRETTY_PRINT) . "\n";
} else {
    echo "No records found\n";
}

$conn->close();
?>
