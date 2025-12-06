<?php
// Migrate database: Add status column to employees
error_reporting(E_ALL);
ini_set('display_errors', 1);

$db_host = 'localhost';
$db_user = 'root';
$db_pass = '';
$db_name = 'payroll_db';

// Try to connect using PDO instead
try {
    $pdo = new PDO("mysql:host=$db_host;dbname=$db_name", $db_user, $db_pass);
    $pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
    
    // Check if status column exists
    $stmt = $pdo->query("SHOW COLUMNS FROM employees LIKE 'status'");
    $result = $stmt->fetchAll();
    
    if (empty($result)) {
        // Column doesn't exist, add it
        $pdo->exec("ALTER TABLE employees ADD COLUMN status ENUM('active', 'inactive') DEFAULT 'active' AFTER deleted_at");
        echo "✅ Added status column to employees table\n";
    } else {
        echo "ℹ️ Status column already exists\n";
    }
    
    // Update all existing active employees to have status = 'active'
    $pdo->exec("UPDATE employees SET status = 'active' WHERE deleted_at IS NULL AND (status IS NULL OR status = '')");
    echo "✅ Updated existing employees to active status\n";
    
    // Verify the changes
    $stmt = $pdo->query("SELECT COUNT(*) as active_count FROM employees WHERE status = 'active' AND deleted_at IS NULL");
    $row = $stmt->fetch(PDO::FETCH_ASSOC);
    echo "✅ Total active employees: " . $row['active_count'] . "\n";
    
    echo "\n✅ Migration completed successfully!\n";
    
} catch (PDOException $e) {
    echo "❌ Migration failed: " . $e->getMessage() . "\n";
}
?>
