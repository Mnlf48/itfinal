<?php
session_start();
require_once '../db_connect.php';

// Check if user is logged in and is an admin
if (!isset($_SESSION['user_id']) || $_SESSION['role_id'] != 1) {
    header("Location: ../index.php");
    exit();
}

$user_id = $_SESSION['user_id'];

// Handle create department
if ($_SERVER['REQUEST_METHOD'] == 'POST' && isset($_POST['create_department'])) {
    $department_name = sanitize_input($_POST['department_name']);
    $description = sanitize_input($_POST['description']);
    
    if (!empty($department_name)) {
        // Check if department already exists
        $check_query = "SELECT department_id FROM departments WHERE department_name = ?";
        $check_stmt = mysqli_prepare($conn, $check_query);
        mysqli_stmt_bind_param($check_stmt, "s", $department_name);
        mysqli_stmt_execute($check_stmt);
        $check_result = mysqli_stmt_get_result($check_stmt);
        
        if (mysqli_num_rows($check_result) > 0) {
            $error_message = "Department already exists!";
        } else {
            $insert_query = "INSERT INTO departments (department_name, description) VALUES (?, ?)";
            $insert_stmt = mysqli_prepare($conn, $insert_query);
            mysqli_stmt_bind_param($insert_stmt, "ss", $department_name, $description);
            
            if (mysqli_stmt_execute($insert_stmt)) {
                header("Location: departments.php?success=department_created");
                exit();
            } else {
                $error_message = "Failed to create department!";
            }
            mysqli_stmt_close($insert_stmt);
        }
        mysqli_stmt_close($check_stmt);
    }
}

// Handle edit department
if ($_SERVER['REQUEST_METHOD'] == 'POST' && isset($_POST['edit_department'])) {
    $department_id = intval($_POST['department_id']);
    $department_name = sanitize_input($_POST['department_name']);
    $description = sanitize_input($_POST['description']);
    $is_active = isset($_POST['is_active']) ? 1 : 0;
    
    // Check if name already exists for another department
    $check_query = "SELECT department_id FROM departments WHERE department_name = ? AND department_id != ?";
    $check_stmt = mysqli_prepare($conn, $check_query);
    mysqli_stmt_bind_param($check_stmt, "si", $department_name, $department_id);
    mysqli_stmt_execute($check_stmt);
    $check_result = mysqli_stmt_get_result($check_stmt);
    
    if (mysqli_num_rows($check_result) > 0) {
        $error_message = "Department name already exists!";
    } else {
        $update_query = "UPDATE departments SET department_name = ?, description = ?, is_active = ? WHERE department_id = ?";
        $update_stmt = mysqli_prepare($conn, $update_query);
        mysqli_stmt_bind_param($update_stmt, "ssii", $department_name, $description, $is_active, $department_id);
        
        if (mysqli_stmt_execute($update_stmt)) {
            header("Location: departments.php?success=department_updated");
            exit();
        } else {
            $error_message = "Failed to update department!";
        }
        mysqli_stmt_close($update_stmt);
    }
    mysqli_stmt_close($check_stmt);
}

// Get all departments
$departments_query = "SELECT 
    d.*,
    (SELECT COUNT(*) FROM users WHERE department_id = d.department_id) as user_count,
    (SELECT COUNT(*) FROM tickets t LEFT JOIN users u ON t.user_id = u.user_id WHERE u.department_id = d.department_id) as ticket_count
FROM departments d
ORDER BY d.department_name";
$departments_result = mysqli_query($conn, $departments_query);

// Set page title
$page_title = "Department Management";
$page_subtitle = "Manage company departments";
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Departments - E-Corporation</title>
    
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    <link rel="stylesheet" href="../assets/css/dashboard.css">
    <link rel="stylesheet" href="../assets/css/forms.css">
    
    <style>
        .modal {
            display: none;
            position: fixed;
            z-index: 9999;
            left: 0;
            top: 0;
            width: 100%;
            height: 100%;
            background: rgba(0, 0, 0, 0.8);
        }
        
        .modal-content {
            position: relative;
            margin: 5% auto;
            width: 90%;
            max-width: 600px;
            background: white;
            border-radius: 12px;
            padding: 30px;
        }
    </style>
</head>
<body>
    <?php include 'includes/sidebar.php'; ?>
    
    <div class="main-content">
        <?php include 'includes/topbar.php'; ?>
        
        <div class="dashboard-container">
            <?php if (isset($error_message)): ?>
                <div style="padding: 16px; background: #FEE2E2; color: #991B1B; border-radius: 8px; margin-bottom: 20px; border-left: 4px solid #EF4444;">
                    <i class="fas fa-exclamation-circle"></i>
                    <?php echo htmlspecialchars($error_message); ?>
                </div>
            <?php endif; ?>
            
            <?php if (isset($_GET['success'])): ?>
                <div style="padding: 16px; background: #D1FAE5; color: #065F46; border-radius: 8px; margin-bottom: 20px; border-left: 4px solid #10B981;">
                    <i class="fas fa-check-circle"></i>
                    <?php
                    switch($_GET['success']) {
                        case 'department_created':
                            echo 'Department created successfully!';
                            break;
                        case 'department_updated':
                            echo 'Department updated successfully!';
                            break;
                    }
                    ?>
                </div>
            <?php endif; ?>
            
            <div class="page-header">
                <div>
                    <h2 class="section-title">Department Management</h2>
                </div>
                <button onclick="document.getElementById('createModal').style.display='block'" class="btn btn-primary">
                    <i class="fas fa-plus"></i>
                    Add Department
                </button>
            </div>
            
            <!-- Search -->
            <div class="form-card" style="margin-bottom: 20px;">
                <div class="form-group" style="margin-bottom: 0;">
                    <label for="searchInput">
                        <i class="fas fa-search"></i>
                        Search Departments
                    </label>
                    <input 
                        type="text" 
                        id="searchInput" 
                        class="form-control" 
                        placeholder="Search by department name..."
                    >
                </div>
            </div>
            
            <div class="table-container">
                <table class="data-table" id="departmentsTable">
                    <thead>
                        <tr>
                            <th>Department Name</th>
                            <th>Description</th>
                            <th>Total Users</th>
                            <th>Total Tickets</th>
                            <th>Status</th>
                            <th>Created</th>
                            <th>Actions</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php if (mysqli_num_rows($departments_result) > 0): ?>
                            <?php while ($department = mysqli_fetch_assoc($departments_result)): ?>
                                <tr>
                                    <td><strong><?php echo htmlspecialchars($department['department_name']); ?></strong></td>
                                    <td>
                                        <div style="max-width: 400px;">
                                            <?php echo htmlspecialchars($department['description'] ?: '-'); ?>
                                        </div>
                                    </td>
                                    <td>
                                        <span class="badge-category">
                                            <?php echo $department['user_count']; ?> users
                                        </span>
                                    </td>
                                    <td>
                                        <span class="badge-category">
                                            <?php echo $department['ticket_count']; ?> tickets
                                        </span>
                                    </td>
                                    <td>
                                        <?php if ($department['is_active']): ?>
                                            <span class="badge-status status-resolved">Active</span>
                                        <?php else: ?>
                                            <span class="badge-status status-cancelled">Inactive</span>
                                        <?php endif; ?>
                                    </td>
                                    <td>
                                        <?php echo date('M d, Y', strtotime($department['created_at'])); ?>
                                    </td>
                                    <td>
                                        <button onclick='editDepartment(<?php echo json_encode($department); ?>)' class="btn-action" title="Edit">
                                            <i class="fas fa-edit"></i>
                                        </button>
                                    </td>
                                </tr>
                            <?php endwhile; ?>
                        <?php else: ?>
                            <tr>
                                <td colspan="7">
                                    <div class="empty-state">
                                        <i class="fas fa-building"></i>
                                        <p>No departments found</p>
                                    </div>
                                </td>
                            </tr>
                        <?php endif; ?>
                    </tbody>
                </table>
            </div>
        </div>
    </div>
    
    <!-- Create Department Modal -->
    <div id="createModal" class="modal">
        <div class="modal-content">
            <div style="display: flex; justify-content: space-between; align-items: center; margin-bottom: 20px;">
                <h3><i class="fas fa-plus"></i> Add New Department</h3>
                <button onclick="document.getElementById('createModal').style.display='none'" style="background: none; border: none; font-size: 24px; cursor: pointer;">
                    <i class="fas fa-times"></i>
                </button>
            </div>
            
            <form method="POST">
                <div class="form-group">
                    <label for="department_name">
                        <i class="fas fa-building"></i>
                        Department Name <span class="required">*</span>
                    </label>
                    <input type="text" id="department_name" name="department_name" class="form-control" required>
                </div>
                
                <div class="form-group">
                    <label for="description">
                        <i class="fas fa-align-left"></i>
                        Description
                    </label>
                    <textarea id="description" name="description" class="form-control" rows="3"></textarea>
                </div>
                
                <div style="display: flex; gap: 10px; justify-content: flex-end; margin-top: 20px;">
                    <button type="button" onclick="document.getElementById('createModal').style.display='none'" class="btn btn-secondary">
                        Cancel
                    </button>
                    <button type="submit" name="create_department" class="btn btn-primary">
                        <i class="fas fa-save"></i>
                        Create Department
                    </button>
                </div>
            </form>
        </div>
    </div>
    
    <!-- Edit Department Modal -->
    <div id="editModal" class="modal">
        <div class="modal-content">
            <div style="display: flex; justify-content: space-between; align-items: center; margin-bottom: 20px;">
                <h3><i class="fas fa-edit"></i> Edit Department</h3>
                <button onclick="document.getElementById('editModal').style.display='none'" style="background: none; border: none; font-size: 24px; cursor: pointer;">
                    <i class="fas fa-times"></i>
                </button>
            </div>
            
            <form method="POST" id="editForm">
                <input type="hidden" name="department_id" id="edit_department_id">
                
                <div class="form-group">
                    <label for="edit_department_name">
                        <i class="fas fa-building"></i>
                        Department Name <span class="required">*</span>
                    </label>
                    <input type="text" id="edit_department_name" name="department_name" class="form-control" required>
                </div>
                
                <div class="form-group">
                    <label for="edit_description">
                        <i class="fas fa-align-left"></i>
                        Description
                    </label>
                    <textarea id="edit_description" name="description" class="form-control" rows="3"></textarea>
                </div>
                
                <div class="form-group">
                    <label class="checkbox-container">
                        <input type="checkbox" name="is_active" id="edit_is_active">
                        <span>Department Active</span>
                    </label>
                    <small class="form-text">Inactive departments cannot be assigned to users</small>
                </div>
                
                <div style="display: flex; gap: 10px; justify-content: flex-end; margin-top: 20px;">
                    <button type="button" onclick="document.getElementById('editModal').style.display='none'" class="btn btn-secondary">
                        Cancel
                    </button>
                    <button type="submit" name="edit_department" class="btn btn-primary">
                        <i class="fas fa-save"></i>
                        Save Changes
                    </button>
                </div>
            </form>
        </div>
    </div>
    
    <script src="../assets/js/dashboard.js"></script>
    <script>
        filterTable('searchInput', 'departmentsTable');
        
        function editDepartment(department) {
            document.getElementById('edit_department_id').value = department.department_id;
            document.getElementById('edit_department_name').value = department.department_name;
            document.getElementById('edit_description').value = department.description || '';
            document.getElementById('edit_is_active').checked = department.is_active == 1;
            document.getElementById('editModal').style.display = 'block';
        }
        
        // Close modals on outside click
        document.querySelectorAll('.modal').forEach(modal => {
            modal.addEventListener('click', function(e) {
                if (e.target === this) {
                    this.style.display = 'none';
                }
            });
        });
        
        // Close modals on ESC key
        document.addEventListener('keydown', function(e) {
            if (e.key === 'Escape') {
                document.querySelectorAll('.modal').forEach(modal => {
                    modal.style.display = 'none';
                });
            }
        });
    </script>
</body>
</html>

<?php
mysqli_close($conn);
?>