<?php
require_once '../config/database.php';
require_once '../config/auth.php';
require_once '../config/activity_logger.php';

$database = new Database();
$pdo = $database->getConnection();
$auth = new Auth($pdo);

// Check if user is admin
if (!$auth->isLoggedIn() || !$auth->hasRole('admin')) {
    header('Location: ../login.php');
    exit();
}

$message = '';
$error = '';

// Handle user actions
if ($_SERVER['REQUEST_METHOD'] == 'POST') {
    if (isset($_POST['action'])) {
        switch ($_POST['action']) {
            case 'toggle_status':
                $user_id = intval($_POST['user_id']);
                $current_status = $_POST['current_status'];
                $new_status = $current_status == 'active' ? 'inactive' : 'active';
                
                $stmt = $pdo->prepare("UPDATE user_acc SET status = ? WHERE uid = ?");
                if ($stmt->execute([$new_status, $user_id])) {
                    $message = "User status updated successfully";
                    logActivity($_SESSION['user_id'], 'user_status_changed', "Changed user $user_id status to $new_status");
                } else {
                    $error = "Failed to update user status";
                }
                break;
                
            case 'change_role':
                $user_id = intval($_POST['user_id']);
                $new_role = $_POST['new_role'];
                
                if (in_array($new_role, ['client', 'host', 'admin'])) {
                    $stmt = $pdo->prepare("UPDATE user_acc SET role = ? WHERE uid = ?");
                    if ($stmt->execute([$new_role, $user_id])) {
                        $message = "User role updated successfully";
                        logActivity($_SESSION['user_id'], 'user_role_changed', "Changed user $user_id role to $new_role");
                    } else {
                        $error = "Failed to update user role";
                    }
                }
                break;
                
            case 'delete_user':
                $user_id = intval($_POST['user_id']);
                
                try {
                    $pdo->beginTransaction();

                    // Delete related records first
                    $pdo->prepare("DELETE FROM activity_log WHERE uid = ?")->execute([$user_id]);
                    $pdo->prepare("DELETE FROM review WHERE uid = ?")->execute([$user_id]);
                    $pdo->prepare("DELETE FROM booking WHERE uid = ?")->execute([$user_id]);

                    // Delete user's properties and related data
                    $stmt = $pdo->prepare("SELECT pid FROM property WHERE ownerid = ?");
                    $stmt->execute([$user_id]);
                    $properties = $stmt->fetchAll(PDO::FETCH_COLUMN);

                    foreach ($properties as $property_id) {
                        $pdo->prepare("DELETE FROM property_features WHERE pid = ?")->execute([$property_id]);
                        $pdo->prepare("DELETE FROM images WHERE pid = ?")->execute([$property_id]);
                        $pdo->prepare("DELETE FROM booking WHERE pid = ?")->execute([$property_id]);
                        $pdo->prepare("DELETE FROM review WHERE pid = ?")->execute([$property_id]);
                    }

                    $pdo->prepare("DELETE FROM property WHERE ownerid = ?")->execute([$user_id]);

                    // Finally delete the user
                    $stmt = $pdo->prepare("DELETE FROM user_acc WHERE uid = ?");
                    $stmt->execute([$user_id]);
                    
                    $pdo->commit();
                    $message = "User deleted successfully";
                    logActivity($_SESSION['user_id'], 'user_deleted', "Deleted user ID: $user_id");
                    
                } catch (Exception $e) {
                    $pdo->rollBack();
                    $error = "Failed to delete user: " . $e->getMessage();
                }
                break;
        }
    }
}

// Get search and filter parameters
$search = $_GET['search'] ?? '';
$role_filter = $_GET['role'] ?? '';
$status_filter = $_GET['status'] ?? '';
// Whitelist sortable columns to prevent SQL injection through ORDER BY
$allowed_sorts = ['uid' => 'u.uid', 'id' => 'u.uid', 'username' => 'u.name', 'created_at' => 'u.created_at', 'email' => 'u.email', 'role' => 'u.role'];
$sort = $allowed_sorts[$_GET['sort'] ?? 'created_at'] ?? 'u.created_at';
$order = strtoupper($_GET['order'] ?? 'DESC') === 'ASC' ? 'ASC' : 'DESC';

// Build query
$where_conditions = [];
$params = [];

if ($search) {
    $where_conditions[] = "(u.name LIKE ? OR u.email LIKE ?)";
    $params[] = "%$search%";
    $params[] = "%$search%";
}

if ($role_filter) {
    $where_conditions[] = "u.role = ?";
    $params[] = $role_filter;
}

if ($status_filter) {
    $where_conditions[] = "u.status = ?";
    $params[] = $status_filter;
}

$where_clause = !empty($where_conditions) ? 'WHERE ' . implode(' AND ', $where_conditions) : '';

// Get users with statistics
$stmt = $pdo->prepare("
    SELECT u.*, u.uid as id, u.name as username,
           COUNT(DISTINCT b.bid) as total_bookings,
           COUNT(DISTINCT p.pid) as total_properties,
           SUM(CASE WHEN b.status = 'confirmed' THEN b.total_price ELSE 0 END) as total_revenue,
           MAX(al.timestamp) as last_activity
    FROM user_acc u
    LEFT JOIN booking b ON u.uid = b.uid
    LEFT JOIN property p ON u.uid = p.ownerid
    LEFT JOIN activity_log al ON u.uid = al.uid
    $where_clause
    GROUP BY u.uid
    ORDER BY $sort $order
");

$stmt->execute($params);
$users = $stmt->fetchAll(PDO::FETCH_ASSOC);

// Get user statistics
$stats_stmt = $pdo->query("
    SELECT 
        COUNT(*) as total_users,
        COUNT(CASE WHEN role = 'client' THEN 1 END) as clients,
        COUNT(CASE WHEN role = 'host' THEN 1 END) as hosts,
        COUNT(CASE WHEN role = 'admin' THEN 1 END) as admins,
        COUNT(CASE WHEN status = 'active' THEN 1 END) as active_users,
        COUNT(CASE WHEN status = 'inactive' THEN 1 END) as inactive_users
    FROM user_acc
");
$user_stats = $stats_stmt->fetch(PDO::FETCH_ASSOC);
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>User Management - Admin</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.1.3/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.0.0/css/all.min.css" rel="stylesheet">
    <link href="../assets/css/style.css" rel="stylesheet">
</head>
<body>
    <!-- Navigation -->
    <nav class="navbar navbar-expand-lg navbar-dark bg-primary">
        <div class="container-fluid">
            <a class="navbar-brand" href="../index.php">BookingApp</a>
            <div class="navbar-nav ms-auto">
                <a class="nav-link" href="dashboard.php">Dashboard</a>
                <a class="nav-link" href="properties.php">Properties</a>
                <a class="nav-link" href="bookings.php">Bookings</a>
                <a class="nav-link" href="../reports.php">Reports</a>
                <a class="nav-link" href="../logout.php">Logout</a>
            </div>
        </div>
    </nav>

    <div class="container-fluid mt-4">
        <!-- Statistics Cards -->
        <div class="row mb-4">
            <div class="col-md-2">
                <div class="card bg-primary text-white">
                    <div class="card-body text-center">
                        <h4><?php echo $user_stats['total_users']; ?></h4>
                        <small>Total Users</small>
                    </div>
                </div>
            </div>
            <div class="col-md-2">
                <div class="card bg-info text-white">
                    <div class="card-body text-center">
                        <h4><?php echo $user_stats['clients']; ?></h4>
                        <small>Clients</small>
                    </div>
                </div>
            </div>
            <div class="col-md-2">
                <div class="card bg-success text-white">
                    <div class="card-body text-center">
                        <h4><?php echo $user_stats['hosts']; ?></h4>
                        <small>Hosts</small>
                    </div>
                </div>
            </div>
            <div class="col-md-2">
                <div class="card bg-warning text-white">
                    <div class="card-body text-center">
                        <h4><?php echo $user_stats['admins']; ?></h4>
                        <small>Admins</small>
                    </div>
                </div>
            </div>
            <div class="col-md-2">
                <div class="card bg-light text-dark">
                    <div class="card-body text-center">
                        <h4><?php echo $user_stats['active_users']; ?></h4>
                        <small>Active</small>
                    </div>
                </div>
            </div>
            <div class="col-md-2">
                <div class="card bg-secondary text-white">
                    <div class="card-body text-center">
                        <h4><?php echo $user_stats['inactive_users']; ?></h4>
                        <small>Inactive</small>
                    </div>
                </div>
            </div>
        </div>

        <div class="card">
            <div class="card-header">
                <div class="row align-items-center">
                    <div class="col-md-6">
                        <h5 class="mb-0">User Management</h5>
                    </div>
                    <div class="col-md-6">
                        <form method="GET" class="d-flex">
                            <input type="text" class="form-control me-2" name="search" placeholder="Search users..." value="<?php echo htmlspecialchars($search); ?>">
                            <select class="form-select me-2" name="role">
                                <option value="">All Roles</option>
                                <option value="client" <?php echo $role_filter == 'client' ? 'selected' : ''; ?>>Client</option>
                                <option value="host" <?php echo $role_filter == 'host' ? 'selected' : ''; ?>>Host</option>
                                <option value="admin" <?php echo $role_filter == 'admin' ? 'selected' : ''; ?>>Admin</option>
                            </select>
                            <select class="form-select me-2" name="status">
                                <option value="">All Status</option>
                                <option value="active" <?php echo $status_filter == 'active' ? 'selected' : ''; ?>>Active</option>
                                <option value="inactive" <?php echo $status_filter == 'inactive' ? 'selected' : ''; ?>>Inactive</option>
                            </select>
                            <button type="submit" class="btn btn-primary">Filter</button>
                        </form>
                    </div>
                </div>
            </div>
            <div class="card-body">
                <?php if ($message): ?>
                    <div class="alert alert-success"><?php echo htmlspecialchars($message); ?></div>
                <?php endif; ?>
                
                <?php if ($error): ?>
                    <div class="alert alert-danger"><?php echo htmlspecialchars($error); ?></div>
                <?php endif; ?>

                <div class="table-responsive">
                    <table class="table table-striped">
                        <thead>
                            <tr>
                                <th><a href="?<?php echo http_build_query(array_merge($_GET, ['sort' => 'id', 'order' => $sort == 'id' && $order == 'ASC' ? 'DESC' : 'ASC'])); ?>">ID</a></th>
                                <th><a href="?<?php echo http_build_query(array_merge($_GET, ['sort' => 'username', 'order' => $sort == 'username' && $order == 'ASC' ? 'DESC' : 'ASC'])); ?>">Username</a></th>
                                <th>Email</th>
                                <th>Phone</th>
                                <th>Role</th>
                                <th>Status</th>
                                <th>Bookings</th>
                                <th>Properties</th>
                                <th>Revenue</th>
                                <th>Last Activity</th>
                                <th>Actions</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach ($users as $user): ?>
                                <tr>
                                    <td><?php echo $user['id']; ?></td>
                                    <td><?php echo htmlspecialchars($user['username']); ?></td>
                                    <td><?php echo htmlspecialchars($user['email']); ?></td>
                                    <td><?php echo htmlspecialchars($user['phone'] ?? 'N/A'); ?></td>
                                    <td>
                                        <form method="POST" class="d-inline">
                                            <input type="hidden" name="action" value="change_role">
                                            <input type="hidden" name="user_id" value="<?php echo $user['id']; ?>">
                                            <select name="new_role" class="form-select form-select-sm d-inline w-auto" onchange="this.form.submit()">
                                                <option value="client" <?php echo $user['role'] == 'client' ? 'selected' : ''; ?>>Client</option>
                                                <option value="host" <?php echo $user['role'] == 'host' ? 'selected' : ''; ?>>Host</option>
                                                <option value="admin" <?php echo $user['role'] == 'admin' ? 'selected' : ''; ?>>Admin</option>
                                            </select>
                                        </form>
                                    </td>
                                    <td>
                                        <span class="badge bg-<?php echo $user['status'] == 'active' ? 'success' : 'secondary'; ?>">
                                            <?php echo ucfirst($user['status']); ?>
                                        </span>
                                    </td>
                                    <td><?php echo $user['total_bookings']; ?></td>
                                    <td><?php echo $user['total_properties']; ?></td>
                                    <td><?php echo number_format($user['total_revenue'] ?? 0, 0); ?> RON</td>
                                    <td><?php echo $user['last_activity'] ? date('M j, Y H:i', strtotime($user['last_activity'])) : 'Never'; ?></td>
                                    <td>
                                        <div class="btn-group btn-group-sm">
                                            <form method="POST" class="d-inline">
                                                <input type="hidden" name="action" value="toggle_status">
                                                <input type="hidden" name="user_id" value="<?php echo $user['id']; ?>">
                                                <input type="hidden" name="current_status" value="<?php echo $user['status']; ?>">
                                                <button type="submit" class="btn btn-outline-primary" title="Toggle Status">
                                                    <i class="fas fa-toggle-<?php echo $user['status'] == 'active' ? 'on' : 'off'; ?>"></i>
                                                </button>
                                            </form>
                                            
                                            <?php if ($user['id'] != $_SESSION['user_id']): ?>
                                                <form method="POST" class="d-inline" onsubmit="return confirm('Are you sure you want to delete this user? This action cannot be undone.')">
                                                    <input type="hidden" name="action" value="delete_user">
                                                    <input type="hidden" name="user_id" value="<?php echo $user['id']; ?>">
                                                    <button type="submit" class="btn btn-outline-danger" title="Delete User">
                                                        <i class="fas fa-trash"></i>
                                                    </button>
                                                </form>
                                            <?php endif; ?>
                                        </div>
                                    </td>
                                </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
            </div>
        </div>
    </div>

    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.1.3/dist/js/bootstrap.bundle.min.js"></script>
</body>
</html>
