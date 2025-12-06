<?php
// Execute directly through PHP's built-in command
echo "Running database migration...\n";

// Get the host and user from an existing working PHP file
$content = file_get_contents('../pages/employees.php');

// Use the db config that's already working
define('DB_HOST', 'localhost');
define('DB_USER', 'root');
define('DB_PASS', '');
define('DB_NAME', 'payroll_db');

// Create connection the same way db.php does
$conn = @new mysqli(DB_HOST, DB_USER, DB_PASS, DB_NAME);
if ($conn->connect_error) {
    die("❌ Connection failed: " . $conn->connect_error);
}

$conn->set_charset("utf8mb4");

// Check if column exists
$checkCol = $conn->query("SELECT COLUMN_NAME FROM INFORMATION_SCHEMA.COLUMNS WHERE TABLE_NAME='employees' AND COLUMN_NAME='status'");

if ($checkCol->num_rows === 0) {
    // Add the column
    if ($conn->query("ALTER TABLE employees ADD COLUMN status ENUM('active', 'inactive') DEFAULT 'active' AFTER deleted_at")) {
        echo "✅ Added status column\n";
    } else {
        echo "❌ Failed to add column: " . $conn->error . "\n";
        exit;
    }
} else {
    echo "ℹ️ Status column already exists\n";
}

// Update existing records
if ($conn->query("UPDATE employees SET status = 'active' WHERE deleted_at IS NULL")) {
    echo "✅ Updated active employees\n";
} else {
    echo "⚠️ Update warning: " . $conn->error . "\n";
}

// Count records
$result = $conn->query("SELECT COUNT(*) as cnt FROM employees WHERE status = 'active'");
$row = $result->fetch_assoc();
echo "✅ Total active employees: " . $row['cnt'] . "\n";
echo "\n✅ Migration complete!\n";

$conn->close();
?>
