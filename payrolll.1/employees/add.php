<?php
$pageTitle = 'Add Employee';
require_once __DIR__ . '/../config/config.php';
require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/functions.php';

Auth::requireRole('hr');

$database = new Database();
$conn = $database->getConnection();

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
        // Check if employee ID or email already exists
        $checkStmt = $conn->prepare("SELECT id FROM employees WHERE employee_id = :employee_id OR email = :email");
        $checkStmt->bindParam(':employee_id', $employeeId);
        $checkStmt->bindParam(':email', $email);
        $checkStmt->execute();
        
        if ($checkStmt->rowCount() > 0) {
            $error = 'Employee ID or Email already exists.';
        } else {
            // Insert employee
            $query = "INSERT INTO employees (employee_id, first_name, last_name, middle_name, email, phone, address, 
                      date_of_birth, gender, marital_status, position, department, employment_type, employment_status, 
                      hire_date, base_salary, hourly_rate, bank_name, bank_account, tax_id, sss_number, philhealth_number, pagibig_number) 
                      VALUES (:employee_id, :first_name, :last_name, :middle_name, :email, :phone, :address, 
                      :date_of_birth, :gender, :marital_status, :position, :department, :employment_type, :employment_status, 
                      :hire_date, :base_salary, :hourly_rate, :bank_name, :bank_account, :tax_id, :sss_number, :philhealth_number, :pagibig_number)";
            
            $stmt = $conn->prepare($query);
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
            $stmt->bindValue(':employment_status', 'active');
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
                $newEmployeeId = $conn->lastInsertId();
                logActivity('Employee Created', 'employees', $newEmployeeId, null, ['employee_id' => $employeeId]);
                redirect('employees/index.php', 'Employee added successfully!', 'success');
            } else {
                $error = 'Failed to add employee. Please try again.';
            }
        }
    }
}

require_once __DIR__ . '/../includes/header.php';
?>
<div class="container-fluid">
    <div class="row mb-4">
        <div class="col-12">
            <h1 class="h3 mb-0">Add New Employee</h1>
            <nav aria-label="breadcrumb">
                <ol class="breadcrumb">
                    <li class="breadcrumb-item"><a href="<?php echo BASE_URL; ?>index.php">Dashboard</a></li>
                    <li class="breadcrumb-item"><a href="<?php echo BASE_URL; ?>employees/index.php">Employees</a></li>
                    <li class="breadcrumb-item active">Add Employee</li>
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
                                <input type="text" class="form-control" name="employee_id" required>
                            </div>
                            <div class="col-md-6 mb-3">
                                <label class="form-label">Email <span class="text-danger">*</span></label>
                                <input type="email" class="form-control" name="email" required>
                            </div>
                        </div>
                        <div class="row">
                            <div class="col-md-4 mb-3">
                                <label class="form-label">First Name <span class="text-danger">*</span></label>
                                <input type="text" class="form-control" name="first_name" required>
                            </div>
                            <div class="col-md-4 mb-3">
                                <label class="form-label">Middle Name</label>
                                <input type="text" class="form-control" name="middle_name">
                            </div>
                            <div class="col-md-4 mb-3">
                                <label class="form-label">Last Name <span class="text-danger">*</span></label>
                                <input type="text" class="form-control" name="last_name" required>
                            </div>
                        </div>
                        <div class="row">
                            <div class="col-md-6 mb-3">
                                <label class="form-label">Phone</label>
                                <input type="text" class="form-control" name="phone">
                            </div>
                            <div class="col-md-6 mb-3">
                                <label class="form-label">Date of Birth</label>
                                <input type="date" class="form-control" name="date_of_birth">
                            </div>
                        </div>
                        <div class="row">
                            <div class="col-md-6 mb-3">
                                <label class="form-label">Gender</label>
                                <select class="form-select" name="gender">
                                    <option value="">Select Gender</option>
                                    <option value="male">Male</option>
                                    <option value="female">Female</option>
                                    <option value="other">Other</option>
                                </select>
                            </div>
                            <div class="col-md-6 mb-3">
                                <label class="form-label">Marital Status</label>
                                <select class="form-select" name="marital_status">
                                    <option value="">Select Status</option>
                                    <option value="single">Single</option>
                                    <option value="married">Married</option>
                                    <option value="divorced">Divorced</option>
                                    <option value="widowed">Widowed</option>
                                </select>
                            </div>
                        </div>
                        <div class="mb-3">
                            <label class="form-label">Address</label>
                            <textarea class="form-control" name="address" rows="2"></textarea>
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
                                <input type="text" class="form-control" name="position" required>
                            </div>
                            <div class="col-md-6 mb-3">
                                <label class="form-label">Department <span class="text-danger">*</span></label>
                                <input type="text" class="form-control" name="department" required>
                            </div>
                        </div>
                        <div class="row">
                            <div class="col-md-6 mb-3">
                                <label class="form-label">Employment Type</label>
                                <select class="form-select" name="employment_type">
                                    <option value="full-time">Full-time</option>
                                    <option value="part-time">Part-time</option>
                                    <option value="contract">Contract</option>
                                    <option value="intern">Intern</option>
                                </select>
                            </div>
                            <div class="col-md-6 mb-3">
                                <label class="form-label">Hire Date <span class="text-danger">*</span></label>
                                <input type="date" class="form-control" name="hire_date" required>
                            </div>
                        </div>
                        <div class="row">
                            <div class="col-md-6 mb-3">
                                <label class="form-label">Base Salary <span class="text-danger">*</span></label>
                                <input type="number" class="form-control currency-input" name="base_salary" step="0.01" min="0" required>
                            </div>
                            <div class="col-md-6 mb-3">
                                <label class="form-label">Hourly Rate</label>
                                <input type="number" class="form-control currency-input" name="hourly_rate" step="0.01" min="0">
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
                                <input type="text" class="form-control" name="bank_name">
                            </div>
                            <div class="col-md-6 mb-3">
                                <label class="form-label">Bank Account</label>
                                <input type="text" class="form-control" name="bank_account">
                            </div>
                        </div>
                        <div class="row">
                            <div class="col-md-4 mb-3">
                                <label class="form-label">Tax ID</label>
                                <input type="text" class="form-control" name="tax_id">
                            </div>
                            <div class="col-md-4 mb-3">
                                <label class="form-label">SSS Number</label>
                                <input type="text" class="form-control" name="sss_number">
                            </div>
                            <div class="col-md-4 mb-3">
                                <label class="form-label">PhilHealth Number</label>
                                <input type="text" class="form-control" name="philhealth_number">
                            </div>
                        </div>
                        <div class="row">
                            <div class="col-md-6 mb-3">
                                <label class="form-label">Pag-IBIG Number</label>
                                <input type="text" class="form-control" name="pagibig_number">
                            </div>
                        </div>
                    </div>
                </div>
            </div>

            <div class="col-md-4">
                <div class="card">
                    <div class="card-body">
                        <button type="submit" class="btn btn-primary w-100 mb-2">
                            <i class="bi bi-save"></i> Save Employee
                        </button>
                        <a href="<?php echo BASE_URL; ?>employees/index.php" class="btn btn-secondary w-100">
                            <i class="bi bi-x-circle"></i> Cancel
                        </a>
                    </div>
                </div>
            </div>
        </div>
    </form>
</div>

<?php require_once __DIR__ . '/../includes/footer.php'; ?>

