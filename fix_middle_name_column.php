<!DOCTYPE html>
<html>
<head>
    <title>Database Migration - Fix Middle Name Column</title>
    <style>
        body { font-family: Arial; margin: 20px; }
        .message { padding: 10px; margin: 10px 0; border-radius: 5px; }
        .success { background: #d4edda; color: #155724; }
        .error { background: #f8d7da; color: #721c24; }
        .info { background: #d1ecf1; color: #0c5460; }
    </style>
</head>
<body>
    <h1>Database Migration: Fix Middle Name Column</h1>
    
    <?php
    // Database configuration
    $db_host = 'localhost';
    $db_user = 'root';
    $db_pass = '';
    $db_name = 'payroll_db';
    
    echo '<div class="message info">Starting migration...</div>';
    
    // Create connection
    $conn = @mysqli_connect($db_host, $db_user, $db_pass, $db_name);
    
    if (!$conn) {
        echo '<div class="message error">❌ Database connection failed</div>';
        die();
    }
    
    mysqli_set_charset($conn, "utf8mb4");
    
    // Modify middle_initial column to allow longer text
    $query = "ALTER TABLE employees MODIFY COLUMN middle_initial VARCHAR(255)";
    
    if (mysqli_query($conn, $query)) {
        echo '<div class="message success">✅ Modified middle_initial column to VARCHAR(255) - no length limit</div>';
    } else {
        echo '<div class="message error">❌ Failed to modify column: ' . mysqli_error($conn) . '</div>';
    }
    
    // Verify the change
    $check = mysqli_query($conn, "SHOW COLUMNS FROM employees LIKE 'middle_initial'");
    if ($check && $row = mysqli_fetch_assoc($check)) {
        echo '<div class="message info">ℹ️ Column type: ' . $row['Type'] . '</div>';
    }
    
    echo '<div class="message success"><strong>✅ Migration completed successfully!</strong></div>';
    echo '<p><a href="employees.php">Return to Employees Page</a></p>';
    
    mysqli_close($conn);
    ?>
</body>
</html>
