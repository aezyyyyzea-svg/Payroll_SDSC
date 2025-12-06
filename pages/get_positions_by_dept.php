<?php
require_once '../config/db.php';

header('Content-Type: application/json');

$department = isset($_GET['department']) ? $conn->real_escape_string($_GET['department']) : '';

if (!$department) {
    echo json_encode([]);
    exit;
}

$query = "
    SELECT p.name AS position_name, p.salary
    FROM positions p
    JOIN departments d ON p.department_id = d.id
    WHERE d.name = '$department'
    ORDER BY p.name ASC
";

$result = $conn->query($query);
$positions = [];

if ($result && $result->num_rows > 0) {
    while ($row = $result->fetch_assoc()) {
        $positions[] = [
            'name' => $row['position_name'],
            'salary' => $row['salary']
        ];
    }
}

echo json_encode($positions);
$conn->close();
?>
