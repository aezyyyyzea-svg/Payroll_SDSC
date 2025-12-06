<!DOCTYPE html>
<html>
<head>
    <title>Database Migration - Name Fields</title>
    <style>
        body { font-family: Arial; margin: 20px; }
        .message { padding: 10px; margin: 10px 0; border-radius: 5px; }
        .success { background: #d4edda; color: #155724; }
        .error { background: #f8d7da; color: #721c24; }
        .info { background: #d1ecf1; color: #0c5460; }
    </style>
</head>
<body>
    <h1>Database Migration: Add Name Fields</h1>
    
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
    
    // Check and add columns
    $columns_to_add = [
        'surname' => "ALTER TABLE employees ADD COLUMN surname VARCHAR(100) AFTER emp_name",
        'first_name' => "ALTER TABLE employees ADD COLUMN first_name VARCHAR(100) AFTER surname",
        'middle_initial' => "ALTER TABLE employees ADD COLUMN middle_initial VARCHAR(5) AFTER first_name",
        'suffix' => "ALTER TABLE employees ADD COLUMN suffix VARCHAR(20) AFTER middle_initial"
    ];
    
    foreach ($columns_to_add as $col_name => $query) {
        $result = mysqli_query($conn, "SHOW COLUMNS FROM employees LIKE '$col_name'");
        
        if ($result && mysqli_num_rows($result) === 0) {
            if (mysqli_query($conn, $query)) {
                echo '<div class="message success">✅ Added ' . $col_name . ' column</div>';
            } else {
                echo '<div class="message error">❌ Failed to add ' . $col_name . ': ' . mysqli_error($conn) . '</div>';
            }
        } else {
            echo '<div class="message info">ℹ️ ' . $col_name . ' column already exists</div>';
        }
    }
    
    // Migrate existing emp_name data
    $check = mysqli_query($conn, "SELECT COUNT(*) as cnt FROM employees WHERE emp_name IS NOT NULL AND (surname IS NULL OR surname = '')");
    $row = mysqli_fetch_assoc($check);
    
    if ($row['cnt'] > 0) {
        // For existing data, use emp_name as first_name and leave surname empty
        $migrate = "UPDATE employees SET first_name = emp_name WHERE emp_name IS NOT NULL AND (first_name IS NULL OR first_name = '')";
        if (mysqli_query($conn, $migrate)) {
            echo '<div class="message success">✅ Migrated ' . $row['cnt'] . ' existing employee names</div>';
        } else {
            echo '<div class="message error">⚠️ Migration partial: ' . mysqli_error($conn) . '</div>';
        }
    }
    
    echo '<div class="message success"><strong>✅ Migration completed successfully!</strong></div>';
    echo '<p><a href="employees.php">Return to Employees Page</a></p>';
    
    mysqli_close($conn);
    ?>
</body>
</html>
