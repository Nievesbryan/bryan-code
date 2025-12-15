<?php
$pageTitle = 'Edit Employee';
require_once __DIR__ . '/../config/config.php';
require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/functions.php';

Auth::requireRole('hr');

$database = new Database();
$conn = $database->getConnection();

$id = intval($_GET['id'] ?? 0);

// Fetch existing employee data
$query = "SELECT * FROM employees WHERE id = :id";
$stmt = $conn->prepare($query);
$stmt->bindParam(':id', $id);
$stmt->execute();

if ($stmt->rowCount() == 0) {
    redirect('employees/index.php', 'Employee not found.', 'error');
}

$employee = $stmt->fetch();

$error = '';
$success = '';

if ($_SERVER['REQUEST_METHOD'] == 'POST') {
    $employeeId = sanitize($_POST['employee_id'] ?? '');
    $firstName = sanitize($_POST['first_name'] ?? '');
    $lastName = sanitize($_POST['last_name'] ?? '');
    $email = sanitize($_POST['email'] ?? '');
    $position = sanitize($_POST['position'] ?? '');
    $department = sanitize($_POST['department'] ?? '');
    $baseSalary = floatval($_POST['base_salary'] ?? 0);
    $hireDate = sanitize($_POST['hire_date'] ?? '');
    
    // Validation
    if (empty($employeeId) || empty($firstName) || empty($lastName) || empty($email) || empty($position) || empty($department) || empty($hireDate)) {
        $error = 'Please fill in all required fields.';
    } elseif (!isValidEmail($email)) {
        $error = 'Please enter a valid email address.';
    } else {
        // Check if employee ID or email already exists (excluding current employee)
        $checkStmt = $conn->prepare("SELECT id FROM employees WHERE (employee_id = :employee_id OR email = :email) AND id != :id");
        $checkStmt->bindParam(':employee_id', $employeeId);
        $checkStmt->bindParam(':email', $email);
        $checkStmt->bindParam(':id', $id);
        $checkStmt->execute();
        
        if ($checkStmt->rowCount() > 0) {
            $error = 'Employee ID or Email already exists.';
        } else {
            // Update employee
            $query = "UPDATE employees SET 
                      employee_id = :employee_id, 
                      first_name = :first_name, 
                      last_name = :last_name, 
                      middle_name = :middle_name, 
                      email = :email, 
                      phone = :phone, 
                      address = :address, 
                      date_of_birth = :date_of_birth, 
                      gender = :gender, 
                      marital_status = :marital_status, 
                      position = :position, 
                      department = :department, 
                      employment_type = :employment_type, 
                      employment_status = :employment_status, 
                      hire_date = :hire_date, 
                      base_salary = :base_salary, 
                      hourly_rate = :hourly_rate, 
                      bank_name = :bank_name, 
                      bank_account = :bank_account, 
                      tax_id = :tax_id, 
                      sss_number = :sss_number, 
                      philhealth_number = :philhealth_number, 
                      pagibig_number = :pagibig_number,
                      updated_at = NOW()
                      WHERE id = :id";
            
            $stmt = $conn->prepare($query);
            $stmt->bindParam(':id', $id);
            $stmt->bindParam(':employee_id', $employeeId);
            $stmt->bindParam(':first_name', $firstName);
            $stmt->bindParam(':last_name', $lastName);
            $stmt->bindValue(':middle_name', sanitize($_POST['middle_name'] ?? ''));
            $stmt->bindParam(':email', $email);
            $stmt->bindValue(':phone', sanitize($_POST['phone'] ?? ''));
            $stmt->bindValue(':address', sanitize($_POST['address'] ?? ''));
            $stmt->bindValue(':date_of_birth', !empty($_POST['date_of_birth']) ? sanitize($_POST['date_of_birth']) : null);
            $stmt->bindValue(':gender', sanitize($_POST['gender'] ?? ''));
            $stmt->bindValue(':marital_status', sanitize($_POST['marital_status'] ?? ''));
            $stmt->bindParam(':position', $position);
            $stmt->bindParam(':department', $department);
            $stmt->bindValue(':employment_type', sanitize($_POST['employment_type'] ?? 'full-time'));
            $stmt->bindValue(':employment_status', sanitize($_POST['employment_status'] ?? 'active'));
            $stmt->bindParam(':hire_date', $hireDate);
            $stmt->bindParam(':base_salary', $baseSalary);
            $stmt->bindValue(':hourly_rate', !empty($_POST['hourly_rate']) ? floatval($_POST['hourly_rate']) : null);
            $stmt->bindValue(':bank_name', sanitize($_POST['bank_name'] ?? ''));
            $stmt->bindValue(':bank_account', sanitize($_POST['bank_account'] ?? ''));
            $stmt->bindValue(':tax_id', sanitize($_POST['tax_id'] ?? ''));
            $stmt->bindValue(':sss_number', sanitize($_POST['sss_number'] ?? ''));
            $stmt->bindValue(':philhealth_number', sanitize($_POST['philhealth_number'] ?? ''));
            $stmt->bindValue(':pagibig_number', sanitize($_POST['pagibig_number'] ?? ''));
            
            if ($stmt->execute()) {
                logActivity('Employee Updated', 'employees', $id, null, ['employee_id' => $employeeId]);
                redirect('employees/view.php?id=' . $id, 'Employee updated successfully!', 'success');
            } else {
                $error = 'Failed to update employee. Please try again.';
            }
        }
    }
}

require_once __DIR__ . '/../includes/header.php';
?>
<div class="container-fluid">
    <div class="row mb-4">
        <div class="col-12">
            <h1 class="h3 mb-0">Edit Employee</h1>
            <nav aria-label="breadcrumb">
                <ol class="breadcrumb">
                    <li class="breadcrumb-item"><a href="<?php echo BASE_URL; ?>index.php">Dashboard</a></li>
                    <li class="breadcrumb-item"><a href="<?php echo BASE_URL; ?>employees/index.php">Employees</a></li>
                    <li class="breadcrumb-item"><a href="<?php echo BASE_URL; ?>employees/view.php?id=<?php echo $id; ?>">View</a></li>
                    <li class="breadcrumb-item active">Edit</li>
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
                        <h5 class="mb-0">Basic Information</h5>
                    </div>
                    <div class="card-body">
                        <div class="row">
                            <div class="col-md-6 mb-3">
                                <label class="form-label">Employee ID <span class="text-danger">*</span></label>
                                <input type="text" class="form-control" name="employee_id" value="<?php echo htmlspecialchars($employee['employee_id']); ?>" required>
                            </div>
                            <div class="col-md-6 mb-3">
                                <label class="form-label">Email <span class="text-danger">*</span></label>
                                <input type="email" class="form-control" name="email" value="<?php echo htmlspecialchars($employee['email']); ?>" required>
                            </div>
                        </div>
                        <div class="row">
                            <div class="col-md-4 mb-3">
                                <label class="form-label">First Name <span class="text-danger">*</span></label>
                                <input type="text" class="form-control" name="first_name" value="<?php echo htmlspecialchars($employee['first_name']); ?>" required>
                            </div>
                            <div class="col-md-4 mb-3">
                                <label class="form-label">Middle Name</label>
                                <input type="text" class="form-control" name="middle_name" value="<?php echo htmlspecialchars($employee['middle_name'] ?? ''); ?>">
                            </div>
                            <div class="col-md-4 mb-3">
                                <label class="form-label">Last Name <span class="text-danger">*</span></label>
                                <input type="text" class="form-control" name="last_name" value="<?php echo htmlspecialchars($employee['last_name']); ?>" required>
                            </div>
                        </div>
                        <div class="row">
                            <div class="col-md-6 mb-3">
                                <label class="form-label">Phone</label>
                                <input type="text" class="form-control" name="phone" value="<?php echo htmlspecialchars($employee['phone'] ?? ''); ?>">
                            </div>
                            <div class="col-md-6 mb-3">
                                <label class="form-label">Date of Birth</label>
                                <input type="date" class="form-control" name="date_of_birth" value="<?php echo $employee['date_of_birth'] ? htmlspecialchars($employee['date_of_birth']) : ''; ?>">
                            </div>
                        </div>
                        <div class="row">
                            <div class="col-md-6 mb-3">
                                <label class="form-label">Gender</label>
                                <select class="form-select" name="gender">
                                    <option value="">Select Gender</option>
                                    <option value="male" <?php echo ($employee['gender'] ?? '') == 'male' ? 'selected' : ''; ?>>Male</option>
                                    <option value="female" <?php echo ($employee['gender'] ?? '') == 'female' ? 'selected' : ''; ?>>Female</option>
                                    <option value="other" <?php echo ($employee['gender'] ?? '') == 'other' ? 'selected' : ''; ?>>Other</option>
                                </select>
                            </div>
                            <div class="col-md-6 mb-3">
                                <label class="form-label">Marital Status</label>
                                <select class="form-select" name="marital_status">
                                    <option value="">Select Status</option>
                                    <option value="single" <?php echo ($employee['marital_status'] ?? '') == 'single' ? 'selected' : ''; ?>>Single</option>
                                    <option value="married" <?php echo ($employee['marital_status'] ?? '') == 'married' ? 'selected' : ''; ?>>Married</option>
                                    <option value="divorced" <?php echo ($employee['marital_status'] ?? '') == 'divorced' ? 'selected' : ''; ?>>Divorced</option>
                                    <option value="widowed" <?php echo ($employee['marital_status'] ?? '') == 'widowed' ? 'selected' : ''; ?>>Widowed</option>
                                </select>
                            </div>
                        </div>
                        <div class="mb-3">
                            <label class="form-label">Address</label>
                            <textarea class="form-control" name="address" rows="2"><?php echo htmlspecialchars($employee['address'] ?? ''); ?></textarea>
                        </div>
                    </div>
                </div>

                <div class="card mt-3">
                    <div class="card-header">
                        <h5 class="mb-0">Employment Information</h5>
                    </div>
                    <div class="card-body">
                        <div class="row">
                            <div class="col-md-6 mb-3">
                                <label class="form-label">Position <span class="text-danger">*</span></label>
                                <input type="text" class="form-control" name="position" value="<?php echo htmlspecialchars($employee['position']); ?>" required>
                            </div>
                            <div class="col-md-6 mb-3">
                                <label class="form-label">Department <span class="text-danger">*</span></label>
                                <input type="text" class="form-control" name="department" value="<?php echo htmlspecialchars($employee['department']); ?>" required>
                            </div>
                        </div>
                        <div class="row">
                            <div class="col-md-4 mb-3">
                                <label class="form-label">Employment Type</label>
                                <select class="form-select" name="employment_type">
                                    <option value="full-time" <?php echo ($employee['employment_type'] ?? 'full-time') == 'full-time' ? 'selected' : ''; ?>>Full-time</option>
                                    <option value="part-time" <?php echo ($employee['employment_type'] ?? '') == 'part-time' ? 'selected' : ''; ?>>Part-time</option>
                                    <option value="contract" <?php echo ($employee['employment_type'] ?? '') == 'contract' ? 'selected' : ''; ?>>Contract</option>
                                    <option value="intern" <?php echo ($employee['employment_type'] ?? '') == 'intern' ? 'selected' : ''; ?>>Intern</option>
                                </select>
                            </div>
                            <div class="col-md-4 mb-3">
                                <label class="form-label">Employment Status</label>
                                <select class="form-select" name="employment_status">
                                    <option value="active" <?php echo ($employee['employment_status'] ?? 'active') == 'active' ? 'selected' : ''; ?>>Active</option>
                                    <option value="on-leave" <?php echo ($employee['employment_status'] ?? '') == 'on-leave' ? 'selected' : ''; ?>>On Leave</option>
                                    <option value="suspended" <?php echo ($employee['employment_status'] ?? '') == 'suspended' ? 'selected' : ''; ?>>Suspended</option>
                                    <option value="terminated" <?php echo ($employee['employment_status'] ?? '') == 'terminated' ? 'selected' : ''; ?>>Terminated</option>
                                </select>
                            </div>
                            <div class="col-md-4 mb-3">
                                <label class="form-label">Hire Date <span class="text-danger">*</span></label>
                                <input type="date" class="form-control" name="hire_date" value="<?php echo htmlspecialchars($employee['hire_date']); ?>" required>
                            </div>
                        </div>
                        <div class="row">
                            <div class="col-md-6 mb-3">
                                <label class="form-label">Base Salary <span class="text-danger">*</span></label>
                                <input type="number" class="form-control currency-input" name="base_salary" step="0.01" min="0" value="<?php echo htmlspecialchars($employee['base_salary']); ?>" required>
                            </div>
                            <div class="col-md-6 mb-3">
                                <label class="form-label">Hourly Rate</label>
                                <input type="number" class="form-control currency-input" name="hourly_rate" step="0.01" min="0" value="<?php echo htmlspecialchars($employee['hourly_rate'] ?? ''); ?>">
                            </div>
                        </div>
                    </div>
                </div>

                <div class="card mt-3">
                    <div class="card-header">
                        <h5 class="mb-0">Bank & Government Information</h5>
                    </div>
                    <div class="card-body">
                        <div class="row">
                            <div class="col-md-6 mb-3">
                                <label class="form-label">Bank Name</label>
                                <input type="text" class="form-control" name="bank_name" value="<?php echo htmlspecialchars($employee['bank_name'] ?? ''); ?>">
                            </div>
                            <div class="col-md-6 mb-3">
                                <label class="form-label">Bank Account</label>
                                <input type="text" class="form-control" name="bank_account" value="<?php echo htmlspecialchars($employee['bank_account'] ?? ''); ?>">
                            </div>
                        </div>
                        <div class="row">
                            <div class="col-md-4 mb-3">
                                <label class="form-label">Tax ID</label>
                                <input type="text" class="form-control" name="tax_id" value="<?php echo htmlspecialchars($employee['tax_id'] ?? ''); ?>">
                            </div>
                            <div class="col-md-4 mb-3">
                                <label class="form-label">SSS Number</label>
                                <input type="text" class="form-control" name="sss_number" value="<?php echo htmlspecialchars($employee['sss_number'] ?? ''); ?>">
                            </div>
                            <div class="col-md-4 mb-3">
                                <label class="form-label">PhilHealth Number</label>
                                <input type="text" class="form-control" name="philhealth_number" value="<?php echo htmlspecialchars($employee['philhealth_number'] ?? ''); ?>">
                            </div>
                        </div>
                        <div class="row">
                            <div class="col-md-6 mb-3">
                                <label class="form-label">Pag-IBIG Number</label>
                                <input type="text" class="form-control" name="pagibig_number" value="<?php echo htmlspecialchars($employee['pagibig_number'] ?? ''); ?>">
                            </div>
                        </div>
                    </div>
                </div>
            </div>

            <div class="col-md-4">
                <div class="card">
                    <div class="card-body">
                        <button type="submit" class="btn btn-primary w-100 mb-2">
                            <i class="bi bi-save"></i> Update Employee
                        </button>
                        <a href="<?php echo BASE_URL; ?>employees/view.php?id=<?php echo $id; ?>" class="btn btn-secondary w-100 mb-2">
                            <i class="bi bi-eye"></i> View Employee
                        </a>
                        <a href="<?php echo BASE_URL; ?>employees/index.php" class="btn btn-outline-secondary w-100">
                            <i class="bi bi-x-circle"></i> Cancel
                        </a>
                    </div>
                </div>
            </div>
        </div>
    </form>
</div>

<?php require_once __DIR__ . '/../includes/footer.php'; ?>



