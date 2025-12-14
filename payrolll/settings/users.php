<?php
$pageTitle = 'System Users';
require_once __DIR__ . '/../config/config.php';
require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/functions.php';

Auth::requireRole('admin');

$database = new Database();
$conn = $database->getConnection();

$error = '';
$success = '';

// Handle create user account for employee
if ($_SERVER['REQUEST_METHOD'] == 'POST' && isset($_POST['create_user'])) {
    $employeeId = intval($_POST['employee_id'] ?? 0);
    $username = sanitize($_POST['username'] ?? '');
    $password = $_POST['password'] ?? '';
    $role = sanitize($_POST['role'] ?? 'employee');
    
    if (empty($employeeId) || empty($username) || empty($password)) {
        $error = 'Please fill in all required fields.';
    } elseif (strlen($password) < PASSWORD_MIN_LENGTH) {
        $error = 'Password must be at least ' . PASSWORD_MIN_LENGTH . ' characters long.';
    } else {
        // Check if employee exists
        $empStmt = $conn->prepare("SELECT id, email, first_name, last_name, user_id FROM employees WHERE id = :id");
        $empStmt->bindParam(':id', $employeeId);
        $empStmt->execute();
        
        if ($empStmt->rowCount() == 0) {
            $error = 'Employee not found.';
        } else {
            $employee = $empStmt->fetch();
            
            // Check if employee already has a user account
            if ($employee['user_id']) {
                $error = 'This employee already has a user account.';
            } else {
                // Check if username already exists
                $userCheck = $conn->prepare("SELECT id FROM users WHERE username = :username OR email = :email");
                $userCheck->bindParam(':username', $username);
                $userCheck->bindParam(':email', $employee['email']);
                $userCheck->execute();
                
                if ($userCheck->rowCount() > 0) {
                    $error = 'Username or email already exists.';
                } else {
                    // Create user account
                    $passwordHash = password_hash($password, PASSWORD_DEFAULT);
                    $insertUser = $conn->prepare("INSERT INTO users (username, email, password_hash, role, first_name, last_name) 
                                                   VALUES (:username, :email, :password_hash, :role, :first_name, :last_name)");
                    $insertUser->bindParam(':username', $username);
                    $insertUser->bindParam(':email', $employee['email']);
                    $insertUser->bindParam(':password_hash', $passwordHash);
                    $insertUser->bindParam(':role', $role);
                    $insertUser->bindParam(':first_name', $employee['first_name']);
                    $insertUser->bindParam(':last_name', $employee['last_name']);
                    
                    if ($insertUser->execute()) {
                        $newUserId = $conn->lastInsertId();
                        
                        // Link user to employee
                        $updateEmp = $conn->prepare("UPDATE employees SET user_id = :user_id WHERE id = :emp_id");
                        $updateEmp->bindParam(':user_id', $newUserId);
                        $updateEmp->bindParam(':emp_id', $employeeId);
                        $updateEmp->execute();
                        
                        logActivity('User Account Created for Employee', 'users', $newUserId);
                        redirect('settings/users.php', 'User account created successfully! Employee can now login.', 'success');
                    } else {
                        $error = 'Failed to create user account.';
                    }
                }
            }
        }
    }
}

// Get all users
$users = $conn->query("SELECT u.*, e.employee_id, e.position 
                       FROM users u 
                       LEFT JOIN employees e ON u.id = e.user_id 
                       ORDER BY u.created_at DESC")->fetchAll();

// Get employees without user accounts
$employeesWithoutUsers = $conn->query("SELECT id, employee_id, first_name, last_name, email, position 
                                       FROM employees 
                                       WHERE user_id IS NULL AND employment_status = 'active'
                                       ORDER BY last_name, first_name")->fetchAll();
?>
<div class="container-fluid">
    <div class="row mb-4">
        <div class="col-12">
            <div class="d-flex justify-content-between align-items-center">
                <div>
                    <h1 class="h3 mb-0">System Users</h1>
                    <p class="text-muted">Manage user accounts and link them to employees</p>
                </div>
            </div>
        </div>
    </div>

    <?php if ($error): ?>
    <div class="alert alert-danger"><?php echo htmlspecialchars($error); ?></div>
    <?php endif; ?>

    <div class="row">
        <!-- Create User Account for Employee -->
        <div class="col-md-4">
            <div class="card">
                <div class="card-header">
                    <h5 class="mb-0">Create Employee Account</h5>
                </div>
                <div class="card-body">
                    <form method="POST" action="">
                        <div class="mb-3">
                            <label class="form-label">Select Employee <span class="text-danger">*</span></label>
                            <select class="form-select" name="employee_id" required>
                                <option value="">Choose Employee...</option>
                                <?php foreach ($employeesWithoutUsers as $emp): ?>
                                <option value="<?php echo $emp['id']; ?>">
                                    <?php echo htmlspecialchars($emp['employee_id'] . ' - ' . $emp['first_name'] . ' ' . $emp['last_name']); ?>
                                </option>
                                <?php endforeach; ?>
                            </select>
                            <?php if (count($employeesWithoutUsers) == 0): ?>
                            <small class="text-muted">All active employees have user accounts.</small>
                            <?php endif; ?>
                        </div>
                        <div class="mb-3">
                            <label class="form-label">Username <span class="text-danger">*</span></label>
                            <input type="text" class="form-control" name="username" required>
                        </div>
                        <div class="mb-3">
                            <label class="form-label">Password <span class="text-danger">*</span></label>
                            <input type="password" class="form-control" name="password" required minlength="<?php echo PASSWORD_MIN_LENGTH; ?>">
                            <small class="text-muted">Minimum <?php echo PASSWORD_MIN_LENGTH; ?> characters</small>
                        </div>
                        <div class="mb-3">
                            <label class="form-label">Role</label>
                            <select class="form-select" name="role">
                                <option value="employee" selected>Employee</option>
                                <option value="hr">HR Manager</option>
                                <option value="accountant">Accountant</option>
                                <option value="admin">Administrator</option>
                            </select>
                        </div>
                        <button type="submit" name="create_user" class="btn btn-primary w-100">
                            <i class="bi bi-person-plus"></i> Create Account
                        </button>
                    </form>
                </div>
            </div>
        </div>

        <!-- Users List -->
        <div class="col-md-8">
            <div class="card">
                <div class="card-header">
                    <h5 class="mb-0">All System Users (<?php echo count($users); ?>)</h5>
                </div>
                <div class="card-body">
                    <?php if (count($users) > 0): ?>
                    <div class="table-responsive">
                        <table class="table table-hover data-table">
                            <thead>
                                <tr>
                                    <th>Username</th>
                                    <th>Name</th>
                                    <th>Email</th>
                                    <th>Role</th>
                                    <th>Employee ID</th>
                                    <th>Status</th>
                                    <th>Last Login</th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php foreach ($users as $user): ?>
                                <tr>
                                    <td><strong><?php echo htmlspecialchars($user['username']); ?></strong></td>
                                    <td><?php echo htmlspecialchars($user['first_name'] . ' ' . $user['last_name']); ?></td>
                                    <td><?php echo htmlspecialchars($user['email']); ?></td>
                                    <td>
                                        <span class="badge bg-<?php echo getRoleBadge($user['role']); ?>">
                                            <?php echo ucfirst($user['role']); ?>
                                        </span>
                                    </td>
                                    <td>
                                        <?php if ($user['employee_id']): ?>
                                        <strong><?php echo htmlspecialchars($user['employee_id']); ?></strong>
                                        <?php else: ?>
                                        <span class="text-muted">-</span>
                                        <?php endif; ?>
                                    </td>
                                    <td>
                                        <span class="badge bg-<?php echo $user['is_active'] ? 'success' : 'danger'; ?>">
                                            <?php echo $user['is_active'] ? 'Active' : 'Inactive'; ?>
                                        </span>
                                    </td>
                                    <td>
                                        <?php echo $user['last_login'] ? formatDateTime($user['last_login']) : 'Never'; ?>
                                    </td>
                                </tr>
                                <?php endforeach; ?>
                            </tbody>
                        </table>
                    </div>
                    <?php else: ?>
                    <p class="text-muted text-center">No users found.</p>
                    <?php endif; ?>
                </div>
            </div>
        </div>
    </div>
</div>

<?php require_once __DIR__ . '/../includes/footer.php'; ?>

