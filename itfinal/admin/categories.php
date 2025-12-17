<?php
session_start();
require_once '../db_connect.php';

// Check if user is logged in and is an admin
if (!isset($_SESSION['user_id']) || $_SESSION['role_id'] != 1) {
    header("Location: ../index.php");
    exit();
}

$user_id = $_SESSION['user_id'];

// Handle create category
if ($_SERVER['REQUEST_METHOD'] == 'POST' && isset($_POST['create_category'])) {
    $category_name = sanitize_input($_POST['category_name']);
    $description = sanitize_input($_POST['description']);
    
    if (!empty($category_name)) {
        // Check if category already exists
        $check_query = "SELECT category_id FROM categories WHERE category_name = ?";
        $check_stmt = mysqli_prepare($conn, $check_query);
        mysqli_stmt_bind_param($check_stmt, "s", $category_name);
        mysqli_stmt_execute($check_stmt);
        $check_result = mysqli_stmt_get_result($check_stmt);
        
        if (mysqli_num_rows($check_result) > 0) {
            $error_message = "Category already exists!";
        } else {
            $insert_query = "INSERT INTO categories (category_name, description) VALUES (?, ?)";
            $insert_stmt = mysqli_prepare($conn, $insert_query);
            mysqli_stmt_bind_param($insert_stmt, "ss", $category_name, $description);
            
            if (mysqli_stmt_execute($insert_stmt)) {
                header("Location: categories.php?success=category_created");
                exit();
            } else {
                $error_message = "Failed to create category!";
            }
            mysqli_stmt_close($insert_stmt);
        }
        mysqli_stmt_close($check_stmt);
    }
}

// Handle edit category
if ($_SERVER['REQUEST_METHOD'] == 'POST' && isset($_POST['edit_category'])) {
    $category_id = intval($_POST['category_id']);
    $category_name = sanitize_input($_POST['category_name']);
    $description = sanitize_input($_POST['description']);
    $is_active = isset($_POST['is_active']) ? 1 : 0;
    
    // Check if name already exists for another category
    $check_query = "SELECT category_id FROM categories WHERE category_name = ? AND category_id != ?";
    $check_stmt = mysqli_prepare($conn, $check_query);
    mysqli_stmt_bind_param($check_stmt, "si", $category_name, $category_id);
    mysqli_stmt_execute($check_stmt);
    $check_result = mysqli_stmt_get_result($check_stmt);
    
    if (mysqli_num_rows($check_result) > 0) {
        $error_message = "Category name already exists!";
    } else {
        $update_query = "UPDATE categories SET category_name = ?, description = ?, is_active = ? WHERE category_id = ?";
        $update_stmt = mysqli_prepare($conn, $update_query);
        mysqli_stmt_bind_param($update_stmt, "ssii", $category_name, $description, $is_active, $category_id);
        
        if (mysqli_stmt_execute($update_stmt)) {
            header("Location: categories.php?success=category_updated");
            exit();
        } else {
            $error_message = "Failed to update category!";
        }
        mysqli_stmt_close($update_stmt);
    }
    mysqli_stmt_close($check_stmt);
}

// Get all categories
$categories_query = "SELECT 
    c.*,
    (SELECT COUNT(*) FROM tickets WHERE category_id = c.category_id) as ticket_count
FROM categories c
ORDER BY c.category_name";
$categories_result = mysqli_query($conn, $categories_query);

// Set page title
$page_title = "Category Management";
$page_subtitle = "Manage ticket categories";
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Categories - E-Corporation</title>
    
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
                        case 'category_created':
                            echo 'Category created successfully!';
                            break;
                        case 'category_updated':
                            echo 'Category updated successfully!';
                            break;
                    }
                    ?>
                </div>
            <?php endif; ?>
            
            <div class="page-header">
                <div>
                    <h2 class="section-title">Category Management</h2>
                </div>
                <button onclick="document.getElementById('createModal').style.display='block'" class="btn btn-primary">
                    <i class="fas fa-plus"></i>
                    Add Category
                </button>
            </div>
            
            <!-- Search -->
            <div class="form-card" style="margin-bottom: 20px;">
                <div class="form-group" style="margin-bottom: 0;">
                    <label for="searchInput">
                        <i class="fas fa-search"></i>
                        Search Categories
                    </label>
                    <input 
                        type="text" 
                        id="searchInput" 
                        class="form-control" 
                        placeholder="Search by category name..."
                    >
                </div>
            </div>
            
            <div class="table-container">
                <table class="data-table" id="categoriesTable">
                    <thead>
                        <tr>
                            <th>Category Name</th>
                            <th>Description</th>
                            <th>Total Tickets</th>
                            <th>Status</th>
                            <th>Created</th>
                            <th>Actions</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php if (mysqli_num_rows($categories_result) > 0): ?>
                            <?php while ($category = mysqli_fetch_assoc($categories_result)): ?>
                                <tr>
                                    <td><strong><?php echo htmlspecialchars($category['category_name']); ?></strong></td>
                                    <td>
                                        <div style="max-width: 400px;">
                                            <?php echo htmlspecialchars($category['description'] ?: '-'); ?>
                                        </div>
                                    </td>
                                    <td>
                                        <span class="badge-category">
                                            <?php echo $category['ticket_count']; ?> tickets
                                        </span>
                                    </td>
                                    <td>
                                        <?php if ($category['is_active']): ?>
                                            <span class="badge-status status-resolved">Active</span>
                                        <?php else: ?>
                                            <span class="badge-status status-cancelled">Inactive</span>
                                        <?php endif; ?>
                                    </td>
                                    <td>
                                        <?php echo date('M d, Y', strtotime($category['created_at'])); ?>
                                    </td>
                                    <td>
                                        <button onclick='editCategory(<?php echo json_encode($category); ?>)' class="btn-action" title="Edit">
                                            <i class="fas fa-edit"></i>
                                        </button>
                                    </td>
                                </tr>
                            <?php endwhile; ?>
                        <?php else: ?>
                            <tr>
                                <td colspan="6">
                                    <div class="empty-state">
                                        <i class="fas fa-tags"></i>
                                        <p>No categories found</p>
                                    </div>
                                </td>
                            </tr>
                        <?php endif; ?>
                    </tbody>
                </table>
            </div>
        </div>
    </div>
    
    <!-- Create Category Modal -->
    <div id="createModal" class="modal">
        <div class="modal-content">
            <div style="display: flex; justify-content: space-between; align-items: center; margin-bottom: 20px;">
                <h3><i class="fas fa-plus"></i> Add New Category</h3>
                <button onclick="document.getElementById('createModal').style.display='none'" style="background: none; border: none; font-size: 24px; cursor: pointer;">
                    <i class="fas fa-times"></i>
                </button>
            </div>
            
            <form method="POST">
                <div class="form-group">
                    <label for="category_name">
                        <i class="fas fa-tag"></i>
                        Category Name <span class="required">*</span>
                    </label>
                    <input type="text" id="category_name" name="category_name" class="form-control" required>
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
                    <button type="submit" name="create_category" class="btn btn-primary">
                        <i class="fas fa-save"></i>
                        Create Category
                    </button>
                </div>
            </form>
        </div>
    </div>
    
    <!-- Edit Category Modal -->
    <div id="editModal" class="modal">
        <div class="modal-content">
            <div style="display: flex; justify-content: space-between; align-items: center; margin-bottom: 20px;">
                <h3><i class="fas fa-edit"></i> Edit Category</h3>
                <button onclick="document.getElementById('editModal').style.display='none'" style="background: none; border: none; font-size: 24px; cursor: pointer;">
                    <i class="fas fa-times"></i>
                </button>
            </div>
            
            <form method="POST" id="editForm">
                <input type="hidden" name="category_id" id="edit_category_id">
                
                <div class="form-group">
                    <label for="edit_category_name">
                        <i class="fas fa-tag"></i>
                        Category Name <span class="required">*</span>
                    </label>
                    <input type="text" id="edit_category_name" name="category_name" class="form-control" required>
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
                        <span>Category Active</span>
                    </label>
                    <small class="form-text">Inactive categories cannot be used for new tickets</small>
                </div>
                
                <div style="display: flex; gap: 10px; justify-content: flex-end; margin-top: 20px;">
                    <button type="button" onclick="document.getElementById('editModal').style.display='none'" class="btn btn-secondary">
                        Cancel
                    </button>
                    <button type="submit" name="edit_category" class="btn btn-primary">
                        <i class="fas fa-save"></i>
                        Save Changes
                    </button>
                </div>
            </form>
        </div>
    </div>
    
    <script src="../assets/js/dashboard.js"></script>
    <script>
        filterTable('searchInput', 'categoriesTable');
        
        function editCategory(category) {
            document.getElementById('edit_category_id').value = category.category_id;
            document.getElementById('edit_category_name').value = category.category_name;
            document.getElementById('edit_description').value = category.description || '';
            document.getElementById('edit_is_active').checked = category.is_active == 1;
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