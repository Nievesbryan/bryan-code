<?php
$pageTitle = 'Attendance';
require_once __DIR__ . '/../includes/header.php';
require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/functions.php';

Auth::requireLogin();

$database = new Database();
$conn = $database->getConnection();

// Get filter parameters
$employeeId = intval($_GET['employee_id'] ?? 0);
$startDate = sanitize($_GET['start_date'] ?? date('Y-m-01'));
$endDate = sanitize($_GET['end_date'] ?? date('Y-m-t'));

// Build query
$query = "SELECT a.*, e.employee_id, e.first_name, e.last_name, e.position 
          FROM attendance a 
          INNER JOIN employees e ON a.employee_id = e.id 
          WHERE a.attendance_date BETWEEN :start_date AND :end_date";

$params = [':start_date' => $startDate, ':end_date' => $endDate];

// If employee, only show their own records
if (Auth::hasRole('employee') && !Auth::hasRole('hr') && !Auth::hasRole('admin')) {
    // Get employee ID from user_id
    $empStmt = $conn->prepare("SELECT id FROM employees WHERE user_id = :user_id");
    $empStmt->bindValue(':user_id', $_SESSION['user_id']);
    $empStmt->execute();
    if ($empStmt->rowCount() > 0) {
        $empData = $empStmt->fetch();
        $query .= " AND a.employee_id = :current_employee_id";
        $params[':current_employee_id'] = $empData['id'];
    }
} elseif ($employeeId > 0) {
    $query .= " AND a.employee_id = :employee_id";
    $params[':employee_id'] = $employeeId;
}

$query .= " ORDER BY a.attendance_date DESC, e.last_name, e.first_name";

$stmt = $conn->prepare($query);
foreach ($params as $key => $value) {
    $stmt->bindValue($key, $value);
}
$stmt->execute();
$attendance = $stmt->fetchAll();

// Get employees for filter (only for HR/Admin)
$employees = [];
if (Auth::hasRole('hr') || Auth::hasRole('admin')) {
    $employees = $conn->query("SELECT id, employee_id, first_name, last_name FROM employees WHERE employment_status = 'active' ORDER BY last_name, first_name")->fetchAll();
}
?>
<div class="container-fluid">
    <div class="row mb-4">
        <div class="col-12">
            <div class="d-flex justify-content-between align-items-center">
                <div>
                    <h1 class="h3 mb-0">Attendance Records</h1>
                    <p class="text-muted">View and manage employee attendance</p>
                </div>
                <?php if (Auth::hasRole('hr') || Auth::hasRole('admin')): ?>
                <a href="<?php echo BASE_URL; ?>attendance/manage.php" class="btn btn-primary">
                    <i class="bi bi-plus-circle"></i> Record Attendance
                </a>
                <?php endif; ?>
            </div>
        </div>
    </div>

    <!-- Filters -->
    <div class="card mb-4">
        <div class="card-body">
            <form method="GET" action="" class="row g-3">
                <?php if (Auth::hasRole('hr') || Auth::hasRole('admin')): ?>
                <div class="col-md-4">
                    <label class="form-label">Employee</label>
                    <select class="form-select" name="employee_id">
                        <option value="0">All Employees</option>
                        <?php foreach ($employees as $emp): ?>
                        <option value="<?php echo $emp['id']; ?>" <?php echo $employeeId == $emp['id'] ? 'selected' : ''; ?>>
                            <?php echo htmlspecialchars($emp['employee_id'] . ' - ' . $emp['first_name'] . ' ' . $emp['last_name']); ?>
                        </option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <?php else: ?>
                <div class="col-md-4">
                    <div class="alert alert-info mb-0">
                        <i class="bi bi-info-circle"></i> Showing your attendance records only
                    </div>
                </div>
                <?php endif; ?>
                <div class="col-md-3">
                    <label class="form-label">Start Date</label>
                    <input type="date" class="form-control" name="start_date" value="<?php echo htmlspecialchars($startDate); ?>">
                </div>
                <div class="col-md-3">
                    <label class="form-label">End Date</label>
                    <input type="date" class="form-control" name="end_date" value="<?php echo htmlspecialchars($endDate); ?>">
                </div>
                <div class="col-md-2">
                    <label class="form-label">&nbsp;</label>
                    <button type="submit" class="btn btn-primary w-100">
                        <i class="bi bi-search"></i> Filter
                    </button>
                </div>
            </form>
        </div>
    </div>

    <!-- Attendance Table -->
    <div class="card">
        <div class="card-header">
            <h5 class="mb-0">Attendance Records (<?php echo count($attendance); ?>)</h5>
        </div>
        <div class="card-body">
            <?php if (count($attendance) > 0): ?>
            <div class="table-responsive">
                <table class="table table-hover data-table">
                    <thead>
                        <tr>
                            <th>Date</th>
                            <th>Employee</th>
                            <th>Time In</th>
                            <th>Time Out</th>
                            <th>Total Hours</th>
                            <th>Overtime</th>
                            <th>Late (min)</th>
                            <th>Status</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($attendance as $record): ?>
                        <tr>
                            <td><?php echo formatDate($record['attendance_date']); ?></td>
                            <td>
                                <strong><?php echo htmlspecialchars($record['employee_id']); ?></strong><br>
                                <small><?php echo htmlspecialchars($record['first_name'] . ' ' . $record['last_name']); ?></small>
                            </td>
                            <td><?php echo $record['time_in'] ? date('h:i A', strtotime($record['time_in'])) : '-'; ?></td>
                            <td><?php echo $record['time_out'] ? date('h:i A', strtotime($record['time_out'])) : '-'; ?></td>
                            <td><?php echo number_format($record['total_hours'], 2); ?> hrs</td>
                            <td><?php echo number_format($record['overtime_hours'], 2); ?> hrs</td>
                            <td>
                                <?php if ($record['late_minutes'] > 0): ?>
                                <span class="text-danger"><?php echo $record['late_minutes']; ?></span>
                                <?php else: ?>
                                <span class="text-success">0</span>
                                <?php endif; ?>
                            </td>
                            <td>
                                <span class="badge bg-<?php echo getStatusBadge($record['status']); ?>">
                                    <?php echo ucfirst(str_replace('-', ' ', $record['status'])); ?>
                                </span>
                            </td>
                        </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
            <?php else: ?>
            <div class="text-center py-5">
                <i class="bi bi-inbox fs-1 text-muted"></i>
                <p class="text-muted mt-3">No attendance records found.</p>
            </div>
            <?php endif; ?>
        </div>
    </div>
</div>

<?php require_once __DIR__ . '/../includes/footer.php'; ?>

