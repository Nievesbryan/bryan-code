<?php
$pageTitle = 'Compute Payroll';
require_once __DIR__ . '/../config/config.php';
require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/functions.php';

Auth::requireRole('accountant');

$database = new Database();
$conn = $database->getConnection();

$error = '';
$success = '';

// Get system settings
$settings = [];
$settingsQuery = $conn->query("SELECT setting_key, setting_value FROM system_settings");
foreach ($settingsQuery->fetchAll() as $setting) {
    $settings[$setting['setting_key']] = $setting['setting_value'];
}

$regularHoursPerDay = floatval($settings['regular_hours_per_day'] ?? 8);
$overtimeRate = floatval($settings['overtime_rate_multiplier'] ?? 1.25);
$taxRate = floatval($settings['tax_rate'] ?? 0.20);
$sssRate = floatval($settings['sss_rate'] ?? 0.11);
$philhealthRate = floatval($settings['philhealth_rate'] ?? 0.03);
$pagibigRate = floatval($settings['pagibig_rate'] ?? 0.02);
$latePenaltyPerMinute = floatval($settings['late_penalty_per_minute'] ?? 10);

if ($_SERVER['REQUEST_METHOD'] == 'POST') {
    $periodId = intval($_POST['period_id'] ?? 0);
    $employeeIds = $_POST['employee_ids'] ?? [];
    
    if (empty($periodId) || empty($employeeIds)) {
        $error = 'Please select a payroll period and at least one employee.';
    } else {
        // Get period details
        $periodStmt = $conn->prepare("SELECT * FROM payroll_periods WHERE id = :id");
        $periodStmt->bindParam(':id', $periodId);
        $periodStmt->execute();
        $period = $periodStmt->fetch();
        
        if (!$period) {
            $error = 'Payroll period not found.';
        } else {
            $conn->beginTransaction();
            $successCount = 0;
            
            try {
                foreach ($employeeIds as $empId) {
                    $empId = intval($empId);
                    
                    // Get employee
                    $empStmt = $conn->prepare("SELECT * FROM employees WHERE id = :id");
                    $empStmt->bindParam(':id', $empId);
                    $empStmt->execute();
                    $employee = $empStmt->fetch();
                    
                    if (!$employee) continue;
                    
                    // Get attendance for the period
                    $attStmt = $conn->prepare("SELECT * FROM attendance 
                                               WHERE employee_id = :emp_id 
                                               AND attendance_date BETWEEN :start_date AND :end_date");
                    $attStmt->bindParam(':emp_id', $empId);
                    $attStmt->bindParam(':start_date', $period['start_date']);
                    $attStmt->bindParam(':end_date', $period['end_date']);
                    $attStmt->execute();
                    $attendance = $attStmt->fetchAll();
                    
                    // Calculate totals
                    $totalRegularHours = 0;
                    $totalOvertimeHours = 0;
                    $totalLateMinutes = 0;
                    $totalAbsences = 0;
                    
                    foreach ($attendance as $att) {
                        if ($att['status'] == 'present' || $att['status'] == 'half-day') {
                            $totalRegularHours += $att['total_hours'];
                            $totalOvertimeHours += $att['overtime_hours'];
                            $totalLateMinutes += $att['late_minutes'];
                        } elseif ($att['status'] == 'absent') {
                            $totalAbsences++;
                        }
                    }
                    
                    // Calculate basic salary (monthly / 2 for bi-weekly, adjust as needed)
                    $basicSalary = $employee['base_salary'] / 2; // Assuming bi-weekly
                    
                    // Calculate overtime pay
                    $hourlyRate = $employee['hourly_rate'] ?? ($employee['base_salary'] / (22 * $regularHoursPerDay));
                    $overtimePay = $totalOvertimeHours * $hourlyRate * $overtimeRate;
                    
                    // Calculate gross salary
                    $grossSalary = $basicSalary + $overtimePay;
                    
                    // Calculate deductions
                    $lateDeduction = $totalLateMinutes * $latePenaltyPerMinute;
                    $absenceDeduction = $totalAbsences * ($basicSalary / 22); // Assuming 22 working days
                    
                    $sssDeduction = $grossSalary * $sssRate;
                    $philhealthDeduction = $grossSalary * $philhealthRate;
                    $pagibigDeduction = $grossSalary * $pagibigRate;
                    $taxDeduction = $grossSalary * $taxRate;
                    
                    $totalDeductions = $lateDeduction + $absenceDeduction + $sssDeduction + 
                                      $philhealthDeduction + $pagibigDeduction + $taxDeduction;
                    
                    // Get employee incentives
                    $incStmt = $conn->prepare("SELECT SUM(amount) as total FROM employee_incentives 
                                               WHERE employee_id = :emp_id AND is_active = 1 
                                               AND start_date <= :end_date 
                                               AND (end_date IS NULL OR end_date >= :start_date)");
                    $incStmt->bindParam(':emp_id', $empId);
                    $incStmt->bindParam(':start_date', $period['start_date']);
                    $incStmt->bindParam(':end_date', $period['end_date']);
                    $incStmt->execute();
                    $incentives = $incStmt->fetch();
                    $totalIncentives = floatval($incentives['total'] ?? 0);
                    
                    // Calculate net pay
                    $netPay = $grossSalary - $totalDeductions + $totalIncentives;
                    
                    // Insert or update payroll record
                    $checkStmt = $conn->prepare("SELECT id FROM payroll_records 
                                                 WHERE payroll_period_id = :period_id AND employee_id = :emp_id");
                    $checkStmt->bindParam(':period_id', $periodId);
                    $checkStmt->bindParam(':emp_id', $empId);
                    $checkStmt->execute();
                    
                    if ($checkStmt->rowCount() > 0) {
                        // Update
                        $payrollQuery = "UPDATE payroll_records SET 
                                        basic_salary = :basic_salary, regular_hours = :regular_hours, 
                                        overtime_hours = :overtime_hours, overtime_pay = :overtime_pay,
                                        gross_salary = :gross_salary, tax_deduction = :tax_deduction,
                                        sss_deduction = :sss_deduction, philhealth_deduction = :philhealth_deduction,
                                        pagibig_deduction = :pagibig_deduction, late_deduction = :late_deduction,
                                        absence_deduction = :absence_deduction, total_deductions = :total_deductions,
                                        bonus = :bonus, allowance = :allowance, incentive = :incentive,
                                        total_incentives = :total_incentives, net_pay = :net_pay
                                        WHERE payroll_period_id = :period_id AND employee_id = :emp_id";
                    } else {
                        // Insert
                        $payrollQuery = "INSERT INTO payroll_records 
                                        (payroll_period_id, employee_id, basic_salary, regular_hours, 
                                        overtime_hours, overtime_pay, gross_salary, tax_deduction,
                                        sss_deduction, philhealth_deduction, pagibig_deduction, 
                                        late_deduction, absence_deduction, total_deductions,
                                        bonus, allowance, incentive, total_incentives, net_pay) 
                                        VALUES 
                                        (:period_id, :emp_id, :basic_salary, :regular_hours, 
                                        :overtime_hours, :overtime_pay, :gross_salary, :tax_deduction,
                                        :sss_deduction, :philhealth_deduction, :pagibig_deduction, 
                                        :late_deduction, :absence_deduction, :total_deductions,
                                        :bonus, :allowance, :incentive, :total_incentives, :net_pay)";
                    }
                    
                    $payrollStmt = $conn->prepare($payrollQuery);
                    $payrollStmt->bindParam(':period_id', $periodId);
                    $payrollStmt->bindParam(':emp_id', $empId);
                    $payrollStmt->bindValue(':basic_salary', $basicSalary);
                    $payrollStmt->bindValue(':regular_hours', $totalRegularHours);
                    $payrollStmt->bindValue(':overtime_hours', $totalOvertimeHours);
                    $payrollStmt->bindValue(':overtime_pay', $overtimePay);
                    $payrollStmt->bindValue(':gross_salary', $grossSalary);
                    $payrollStmt->bindValue(':tax_deduction', $taxDeduction);
                    $payrollStmt->bindValue(':sss_deduction', $sssDeduction);
                    $payrollStmt->bindValue(':philhealth_deduction', $philhealthDeduction);
                    $payrollStmt->bindValue(':pagibig_deduction', $pagibigDeduction);
                    $payrollStmt->bindValue(':late_deduction', $lateDeduction);
                    $payrollStmt->bindValue(':absence_deduction', $absenceDeduction);
                    $payrollStmt->bindValue(':total_deductions', $totalDeductions);
                    $payrollStmt->bindValue(':bonus', 0);
                    $payrollStmt->bindValue(':allowance', 0);
                    $payrollStmt->bindValue(':incentive', $totalIncentives);
                    $payrollStmt->bindValue(':total_incentives', $totalIncentives);
                    $payrollStmt->bindValue(':net_pay', $netPay);
                    $payrollStmt->execute();
                    
                    $successCount++;
                }
                
                $conn->commit();
                redirect('payroll/periods.php', "Payroll computed successfully for $successCount employee(s)!", 'success');
                
            } catch (Exception $e) {
                $conn->rollBack();
                $error = 'Error computing payroll: ' . $e->getMessage();
            }
        }
    }
}

// Get payroll periods
$periods = $conn->query("SELECT * FROM payroll_periods ORDER BY start_date DESC")->fetchAll();

// Get active employees
$employees = $conn->query("SELECT id, employee_id, first_name, last_name, base_salary FROM employees WHERE employment_status = 'active' ORDER BY last_name, first_name")->fetchAll();

require_once __DIR__ . '/../includes/header.php';
?>
<div class="container-fluid">
    <div class="row mb-4">
        <div class="col-12">
            <h1 class="h3 mb-0">Compute Payroll</h1>
            <nav aria-label="breadcrumb">
                <ol class="breadcrumb">
                    <li class="breadcrumb-item"><a href="<?php echo BASE_URL; ?>index.php">Dashboard</a></li>
                    <li class="breadcrumb-item"><a href="<?php echo BASE_URL; ?>payroll/periods.php">Payroll Periods</a></li>
                    <li class="breadcrumb-item active">Compute Payroll</li>
                </ol>
            </nav>
        </div>
    </div>

    <?php if ($error): ?>
    <div class="alert alert-danger"><?php echo htmlspecialchars($error); ?></div>
    <?php endif; ?>

    <form method="POST" action="">
        <div class="row">
            <div class="col-md-8">
                <div class="card">
                    <div class="card-header">
                        <h5 class="mb-0">Payroll Computation</h5>
                    </div>
                    <div class="card-body">
                        <div class="mb-3">
                            <label class="form-label">Payroll Period <span class="text-danger">*</span></label>
                            <select class="form-select" name="period_id" required>
                                <option value="">Select Period</option>
                                <?php foreach ($periods as $period): ?>
                                <option value="<?php echo $period['id']; ?>">
                                    <?php echo htmlspecialchars($period['period_name'] . ' (' . formatDate($period['start_date']) . ' - ' . formatDate($period['end_date']) . ')'); ?>
                                </option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                        
                        <div class="mb-3">
                            <label class="form-label">Select Employees <span class="text-danger">*</span></label>
                            <div class="border rounded p-3" style="max-height: 400px; overflow-y: auto;">
                                <div class="form-check mb-2">
                                    <input class="form-check-input" type="checkbox" id="selectAll">
                                    <label class="form-check-label" for="selectAll">
                                        <strong>Select All</strong>
                                    </label>
                                </div>
                                <hr>
                                <?php foreach ($employees as $emp): ?>
                                <div class="form-check mb-2">
                                    <input class="form-check-input employee-checkbox" type="checkbox" name="employee_ids[]" value="<?php echo $emp['id']; ?>" id="emp_<?php echo $emp['id']; ?>">
                                    <label class="form-check-label" for="emp_<?php echo $emp['id']; ?>">
                                        <?php echo htmlspecialchars($emp['employee_id'] . ' - ' . $emp['first_name'] . ' ' . $emp['last_name']); ?>
                                        <small class="text-muted">(<?php echo formatCurrency($emp['base_salary']); ?>)</small>
                                    </label>
                                </div>
                                <?php endforeach; ?>
                            </div>
                        </div>
                    </div>
                </div>
            </div>

            <div class="col-md-4">
                <div class="card">
                    <div class="card-header">
                        <h5 class="mb-0">Computation Settings</h5>
                    </div>
                    <div class="card-body">
                        <p><strong>Regular Hours/Day:</strong> <?php echo $regularHoursPerDay; ?></p>
                        <p><strong>Overtime Rate:</strong> <?php echo ($overtimeRate * 100); ?>%</p>
                        <p><strong>Tax Rate:</strong> <?php echo ($taxRate * 100); ?>%</p>
                        <p><strong>SSS Rate:</strong> <?php echo ($sssRate * 100); ?>%</p>
                        <p><strong>PhilHealth Rate:</strong> <?php echo ($philhealthRate * 100); ?>%</p>
                        <p><strong>Pag-IBIG Rate:</strong> <?php echo ($pagibigRate * 100); ?>%</p>
                        <hr>
                        <button type="submit" class="btn btn-primary w-100">
                            <i class="bi bi-calculator"></i> Compute Payroll
                        </button>
                        <a href="<?php echo BASE_URL; ?>payroll/periods.php" class="btn btn-secondary w-100 mt-2">
                            <i class="bi bi-x-circle"></i> Cancel
                        </a>
                    </div>
                </div>
            </div>
        </div>
    </form>
</div>

<script>
document.getElementById('selectAll').addEventListener('change', function() {
    const checkboxes = document.querySelectorAll('.employee-checkbox');
    checkboxes.forEach(cb => cb.checked = this.checked);
});
</script>

<?php require_once __DIR__ . '/../includes/footer.php'; ?>

