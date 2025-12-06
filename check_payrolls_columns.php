<?php
require_once './config/db.php';

echo "<h1>Payrolls Table Structure</h1>";

$result = $conn->query("DESCRIBE payrolls");
if ($result) {
    echo "<table border='1' cellpadding='10'>";
    echo "<tr><th>Field</th><th>Type</th><th>Null</th><th>Key</th><th>Default</th><th>Extra</th></tr>";
    while ($row = $result->fetch_assoc()) {
        echo "<tr>";
        echo "<td>" . htmlspecialchars($row['Field']) . "</td>";
        echo "<td>" . htmlspecialchars($row['Type']) . "</td>";
        echo "<td>" . htmlspecialchars($row['Null']) . "</td>";
        echo "<td>" . htmlspecialchars($row['Key']) . "</td>";
        echo "<td>" . htmlspecialchars($row['Default']) . "</td>";
        echo "<td>" . htmlspecialchars($row['Extra']) . "</td>";
        echo "</tr>";
    }
    echo "</table>";
} else {
    echo "Error: " . $conn->error;
}

echo "<h2>All Columns:</h2>";
$cols = $conn->query("SELECT COLUMN_NAME FROM INFORMATION_SCHEMA.COLUMNS WHERE TABLE_NAME='payrolls' AND TABLE_SCHEMA='payroll_db'");
if ($cols) {
    echo "<ul>";
    while ($col = $cols->fetch_assoc()) {
        echo "<li>" . $col['COLUMN_NAME'] . "</li>";
    }
    echo "</ul>";
}

$conn->close();
?>
