<?php
require_once './config/db.php';

$result = $conn->query("SHOW COLUMNS FROM payrolls");
$columns = [];
while ($row = $result->fetch_assoc()) {
    $columns[] = $row['Field'];
}

echo json_encode($columns, JSON_PRETTY_PRINT);
?>
