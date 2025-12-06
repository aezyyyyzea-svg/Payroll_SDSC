<?php
include 'config/db.php';
session_start();

// Check if user is admin
if (!isset($_SESSION['user_id'])) {
    die('Not authorized. Please log in first.');
}

echo "<h2>Payroll Database Migration</h2>\n";

// Read the migration SQL file
$sql_file = 'migrate_payroll_db.sql';
if (!file_exists($sql_file)) {
    die("Migration file not found: $sql_file\n");
}

$sql_content = file_get_contents($sql_file);

// Split SQL statements (simple split by semicolon)
$statements = array_filter(array_map('trim', explode(';', $sql_content)));

$success_count = 0;
$error_count = 0;
$errors = [];

echo "<pre style='background: #f5f5f5; padding: 15px; border: 1px solid #ddd; border-radius: 4px;'>\n";

foreach ($statements as $statement) {
    if (empty($statement)) continue;
    
    // Remove comments
    $statement = preg_replace('/--.*$/m', '', $statement);
    $statement = trim($statement);
    
    if (empty($statement)) continue;
    
    echo "Executing: " . substr($statement, 0, 80) . "...\n";
    
    if ($conn->multi_query($statement)) {
        // Consume all results
        do {
            if ($result = $conn->store_result()) {
                while ($row = $result->fetch_assoc()) {
                    echo "  ✅ " . implode(' | ', $row) . "\n";
                }
                $result->free();
            }
        } while ($conn->more_results() && $conn->next_result());
        
        $success_count++;
    } else {
        echo "  ❌ Error: " . $conn->error . "\n";
        $errors[] = $conn->error;
        $error_count++;
    }
}

echo "</pre>\n";

echo "<h3>Migration Summary</h3>\n";
echo "<p>✅ Successful: $success_count</p>\n";
echo "<p>❌ Errors: $error_count</p>\n";

if (!empty($errors)) {
    echo "<h4>Error Details:</h4>\n";
    echo "<ul style='color: red;'>\n";
    foreach ($errors as $error) {
        echo "<li>$error</li>\n";
    }
    echo "</ul>\n";
} else {
    echo "<p style='color: green; font-weight: bold;'>✅ Migration completed successfully!</p>\n";
}

echo "<p><a href='pages/payroll.php'>Return to Payroll</a></p>\n";

$conn->close();
?>
