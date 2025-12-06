<?php
include 'config/db.php';

echo "Checking payrolls table structure...\n\n";

$result = $conn->query("DESCRIBE payrolls");

if ($result) {
    echo "Table columns:\n";
    while ($row = $result->fetch_assoc()) {
        echo $row['Field'] . " (" . $row['Type'] . ") - " . ($row['Null'] == 'YES' ? 'NULL' : 'NOT NULL') . "\n";
    }
} else {
    echo "Error: " . $conn->error;
}

$conn->close();
?>
