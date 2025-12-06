<?php
$file = 'c:\xampp\htdocs\payroll_system\pages\payroll.php';
$content = file_get_contents($file);

// Find and replace the form section
$search = <<<'SEARCH'
          <div class="form-row">
            <!-- Employee Selection -->
            <div class="form-group">
              <label for="emp_select">
                <i class="fas fa-user"></i> Employee
              </label>
              <select name="emp_id" id="emp_select" required>
                <option value="">Select Employee</option>
                <?php
                $employees->data_seek(0);
                while($emp = $employees->fetch_assoc()): 
                  $selected = ($edit && $edit['emp_id'] == $emp['id']) ? 'selected' : '';
                ?>
                  <option value="<?= $emp['id'] ?>" <?= $selected ?>><?= htmlspecialchars($emp['emp_name']) ?> - <?= htmlspecialchars($emp['department']) ?></option>
                <?php endwhile; ?>
              </select>
              <small class="input-help">Choose an employee</small>
            </div>
          </div>
SEARCH;

$replace = <<<'REPLACE'
          <div class="form-row">
            <!-- Department Selection with Search -->
            <div class="form-group">
              <label for="dept_search">
                <i class="fas fa-building"></i> Department
              </label>
              <input type="text" id="dept_search" class="search-input" placeholder="Search or select department..." autocomplete="off">
              <div id="dept_dropdown" class="dropdown-menu" style="display: none;">
                <div class="dropdown-list">
                  <?php
                  $depts = [];
                  $employees->data_seek(0);
                  while($emp = $employees->fetch_assoc()): 
                    $dept = trim($emp['department']);
                    if (!in_array($dept, $depts)) {
                      $depts[] = $dept;
                      echo '<div class="dropdown-item" data-dept="' . htmlspecialchars($dept) . '">' . htmlspecialchars($dept) . '</div>';
                    }
                  endwhile;
                  ?>
                </div>
              </div>
              <small class="input-help">Filter employees by department</small>
            </div>

            <!-- Employee Selection with Search -->
            <div class="form-group">
              <label for="emp_search">
                <i class="fas fa-user"></i> Employee
              </label>
              <input type="text" id="emp_search" class="search-input" placeholder="Search employee by name..." autocomplete="off">
              <div id="emp_dropdown" class="dropdown-menu" style="display: none;">
                <div class="dropdown-list">
                  <?php
                  $employees->data_seek(0);
                  while($emp = $employees->fetch_assoc()): 
                    $status = ($emp['deleted_at'] !== NULL) ? 'inactive' : 'active';
                    $statusClass = $status === 'inactive' ? ' inactive-employee' : '';
                    echo '<div class="dropdown-item' . $statusClass . '" data-id="' . $emp['id'] . '" data-dept="' . htmlspecialchars(trim($emp['department'])) . '" data-status="' . $status . '" data-position="' . htmlspecialchars($emp['position']) . '" data-salary="' . $emp['salary'] . '">' . htmlspecialchars($emp['emp_name']) . ' (' . htmlspecialchars(trim($emp['department'])) . ')' . ($status === 'inactive' ? ' <span class="badge-inactive">Inactive</span>' : '') . '</div>';
                  endwhile;
                  ?>
                </div>
              </div>
              <input type="hidden" name="emp_id" id="emp_id" required>
              <small class="input-help">Choose an employee</small>
            </div>
          </div>
REPLACE;

if (strpos($content, $search) !== false) {
    $content = str_replace($search, $replace, $content);
    file_put_contents($file, $content);
    echo "Form section replaced successfully!";
} else {
    echo "Search pattern not found!";
}
?>
