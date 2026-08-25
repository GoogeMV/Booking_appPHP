<?php
require_once 'config/database.php';
require_once 'config/auth.php';
require_once 'config/security.php';
require_once 'config/activity_logger.php';

// Check if user is logged in
if (!isset($_SESSION['user_id'])) {
    header('Location: login.php');
    exit();
}

$database = new Database();
$pdo = $database->getConnection();
$auth = new Auth($pdo);
$logger = new ActivityLogger($pdo);

$message = '';
$error = '';

// Get user data
$stmt = $pdo->prepare("SELECT * FROM user_acc WHERE uid = ?");
$stmt->execute([$_SESSION['user_id']]);
$user = $stmt->fetch(PDO::FETCH_ASSOC);

// Get user statistics
$stats_stmt = $pdo->prepare("
    SELECT
        COUNT(DISTINCT b.bid) as total_bookings,
        COUNT(DISTINCT p.pid) as total_properties,
        SUM(CASE WHEN b.status = 'confirmed' THEN b.total_price ELSE 0 END) as total_spent,
        COUNT(DISTINCT r.rid) as total_reviews
    FROM user_acc u
    LEFT JOIN booking b ON u.uid = b.uid
    LEFT JOIN property p ON u.uid = p.ownerid
    LEFT JOIN review r ON u.uid = r.uid
    WHERE u.uid = ?
");
$stats_stmt->execute([$_SESSION['user_id']]);
$user_stats = $stats_stmt->fetch(PDO::FETCH_ASSOC);

// Handle form submission
if ($_SERVER['REQUEST_METHOD'] == 'POST') {    // Verify CSRF token
    if (!isset($_POST['csrf_token']) || !Security::verifyCSRFToken($_POST['csrf_token'])) {
        $error = 'Security token validation failed. Please try again.';
        $logger->log(
            $_SESSION['user_id'],
            'SECURITY_VIOLATION',
            'CSRF token validation failed on profile update',
            'profile',
            null,
            'HIGH'
        );
    } else {
        if (isset($_POST['action'])) {
            switch ($_POST['action']) {
                case 'update_profile':
                    try {
                        // Validate and sanitize input
                        $validation = Security::validateInput([
                            'full_name' => $_POST['full_name'] ?? '',
                            'phone' => $_POST['phone'] ?? ''
                        ], [
                            'full_name' => ['required' => true, 'max_length' => 100],
                            'phone' => ['max_length' => 20, 'pattern' => '/^[\d\+\-\(\)\s]*$/']
                        ]);

                        if (!empty($validation)) {
                            throw new Exception('Validation failed: ' . implode(', ', $validation));
                        }

                        $stmt = $pdo->prepare("
                            UPDATE user_acc
                            SET name = ?, phone = ?
                            WHERE uid = ?
                        ");

                        $stmt->execute([
                            Security::sanitizeInput($_POST['full_name']),
                            Security::sanitizeInput($_POST['phone']),
                            $_SESSION['user_id']
                        ]);
                        $_SESSION['user_name'] = Security::sanitizeInput($_POST['full_name']);
                          $message = 'Profile updated successfully!';
                        $logger->log(
                            $_SESSION['user_id'],
                            'PROFILE_UPDATE',
                            'Profile information updated successfully',
                            'user',
                            $_SESSION['user_id']
                        );
                        
                        // Refresh user data
                        $stmt = $pdo->prepare("SELECT * FROM user_acc WHERE uid = ?");
                        $stmt->execute([$_SESSION['user_id']]);
                        $user = $stmt->fetch(PDO::FETCH_ASSOC);
                          } catch (Exception $e) {
                        $error = 'Error updating profile: ' . $e->getMessage();
                        $logger->log(
                            $_SESSION['user_id'],
                            'PROFILE_UPDATE_FAILED',
                            'Profile update failed: ' . $e->getMessage(),
                            'user',
                            $_SESSION['user_id'],
                            'MEDIUM',
                            'FAILED'
                        );
                    }
                    break;
                    
                case 'change_password':                    try {
                        // Validate password strength
                        $password_errors = Security::validatePassword($_POST['new_password']);
                        if (!empty($password_errors)) {
                            throw new Exception('Password does not meet security requirements: ' . implode(', ', $password_errors));
                        }
                        
                        // Verify current password (accepts legacy plain-text passwords too)
                        if (!password_verify($_POST['current_password'], $user['password'])
                            && !hash_equals($user['password'], $_POST['current_password'])) {
                            throw new Exception('Current password is incorrect');
                        }

                        // Validate new password
                        if ($_POST['new_password'] !== $_POST['confirm_password']) {
                            throw new Exception('New passwords do not match');
                        }

                        // Update password
                        $stmt = $pdo->prepare("UPDATE user_acc SET password = ? WHERE uid = ?");
                        $stmt->execute([
                            password_hash($_POST['new_password'], PASSWORD_DEFAULT),
                            $_SESSION['user_id']
                        ]);
                          $message = 'Password changed successfully!';
                        $logger->log(
                            $_SESSION['user_id'],
                            'PASSWORD_CHANGE',
                            'Password changed successfully',
                            'user',
                            $_SESSION['user_id'],
                            'MEDIUM'
                        );
                          } catch (Exception $e) {
                        $error = 'Error changing password: ' . $e->getMessage();
                        $logger->log(
                            $_SESSION['user_id'],
                            'PASSWORD_CHANGE_FAILED',
                            'Password change failed: ' . $e->getMessage(),
                            'user',
                            $_SESSION['user_id'],
                            'HIGH',
                            'FAILED'
                        );
                    }
                    break;
                      case 'update_role':
                    // Only a client can upgrade themselves to host
                    if ($_POST['new_role'] == 'host' && $user['role'] == 'client') {
                        {
                            $stmt = $pdo->prepare("UPDATE user_acc SET role = ? WHERE uid = ?");
                            $stmt->execute(['host', $_SESSION['user_id']]);
                              $_SESSION['user_role'] = 'host';
                            $message = 'You are now a host! You can start adding properties.';
                            $logger->log(
                                $_SESSION['user_id'],
                                'ROLE_UPGRADE',
                                'User upgraded to host role',
                                'user',
                                $_SESSION['user_id'],
                                'MEDIUM'
                            );
                            
                            // Refresh user data
                            $stmt = $pdo->prepare("SELECT * FROM user_acc WHERE uid = ?");
                            $stmt->execute([$_SESSION['user_id']]);
                            $user = $stmt->fetch(PDO::FETCH_ASSOC);
                        }
                    }
                    break;
            }
        }
    }
}

// Get recent activity
$activity_stmt = $pdo->prepare("
    SELECT *, operation AS action, timestamp AS created_at FROM activity_log
    WHERE uid = ?
    ORDER BY timestamp DESC
    LIMIT 10
");
$activity_stmt->execute([$_SESSION['user_id']]);
$recent_activity = $activity_stmt->fetchAll(PDO::FETCH_ASSOC);

// Get recent bookings
$bookings_stmt = $pdo->prepare("
    SELECT b.*, p.type as property_name, CONCAT(l.city, ', ', l.country) as location_name
    FROM booking b
    JOIN property p ON b.pid = p.pid
    JOIN location l ON p.lid = l.lid
    WHERE b.uid = ?
    ORDER BY b.created_at DESC
    LIMIT 5
");
$bookings_stmt->execute([$_SESSION['user_id']]);
$recent_bookings = $bookings_stmt->fetchAll(PDO::FETCH_ASSOC);
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>My Profile - Booking App</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.1.3/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.0.0/css/all.min.css" rel="stylesheet">
    <link href="assets/css/style.css" rel="stylesheet">
</head>
<body>
    <!-- Navigation -->
    <nav class="navbar navbar-expand-lg navbar-dark bg-primary">
        <div class="container">
            <a class="navbar-brand" href="index.php">BookingApp</a>            <div class="navbar-nav ms-auto">
                <a class="nav-link" href="properties.php">Properties</a>
                <a class="nav-link" href="bookings.php">My Bookings</a>
                <?php if ($auth->hasRole('host') || $auth->hasRole('admin')): ?>
                    <a class="nav-link" href="manage_properties.php">My Properties</a>
                <?php endif; ?>
                <?php if ($auth->hasRole('admin')): ?>
                    <a class="nav-link" href="admin/dashboard.php">Admin</a>
                <?php endif; ?>
                <a class="nav-link active" href="profile.php">Profile</a>
                <a class="nav-link" href="logout.php">Logout</a>
            </div>
        </div>
    </nav>

    <div class="container mt-4">
        <?php if ($message): ?>
            <div class="alert alert-success"><?php echo htmlspecialchars($message); ?></div>
        <?php endif; ?>
        
        <?php if ($error): ?>
            <div class="alert alert-danger"><?php echo htmlspecialchars($error); ?></div>
        <?php endif; ?>

        <div class="row">
            <!-- Profile Information -->
            <div class="col-lg-8">
                <div class="card mb-4">
                    <div class="card-header">
                        <h5><i class="fas fa-user"></i> Profile Information</h5>
                    </div>
                    <div class="card-body">                        <form method="POST" id="profileForm">
                            <input type="hidden" name="action" value="update_profile">
                            <input type="hidden" name="csrf_token" value="<?php echo Security::getCSRFToken(); ?>">
                            
                            <div class="row">
                                <div class="col-md-6 mb-3">
                                    <label for="email" class="form-label">Email</label>
                                    <input type="email" class="form-control" id="email"
                                           value="<?php echo htmlspecialchars($user['email']); ?>" readonly>
                                </div>
                                <div class="col-md-6 mb-3">
                                    <label for="phone" class="form-label">Phone</label>
                                    <input type="text" class="form-control" id="phone" name="phone"
                                           value="<?php echo htmlspecialchars($user['phone'] ?? ''); ?>">
                                </div>
                            </div>

                            <div class="mb-3">
                                <label for="full_name" class="form-label">Full Name</label>
                                <input type="text" class="form-control" id="full_name" name="full_name"
                                       value="<?php echo htmlspecialchars($user['name'] ?? ''); ?>" required>
                            </div>

                            <div class="row">
                                <div class="col-md-6 mb-3">
                                    <label class="form-label">Role</label>
                                    <div class="d-flex align-items-center">
                                        <span class="badge bg-<?php 
                                            echo $user['role'] == 'admin' ? 'danger' : 
                                                ($user['role'] == 'host' ? 'success' : 'primary'); 
                                        ?> me-2">
                                            <?php echo ucfirst($user['role']); ?>
                                        </span>                                        <?php if ($user['role'] == 'client'): ?>
                                            <form method="POST" class="d-inline">
                                                <input type="hidden" name="action" value="update_role">
                                                <input type="hidden" name="new_role" value="host">
                                                <input type="hidden" name="csrf_token" value="<?php echo Security::getCSRFToken(); ?>">
                                                <button type="submit" class="btn btn-sm btn-outline-success">
                                                    Become a Host
                                                </button>
                                            </form>
                                        <?php endif; ?>
                                    </div>
                                </div>
                                <div class="col-md-6 mb-3">
                                    <label class="form-label">Status</label>
                                    <div>
                                        <span class="badge bg-<?php echo ($user['status'] ?? 'active') == 'active' ? 'success' : 'secondary'; ?>">
                                            <?php echo ucfirst($user['status'] ?? 'active'); ?>
                                        </span>
                                    </div>
                                </div>
                            </div>
                            
                            <button type="submit" class="btn btn-primary">Update Profile</button>
                        </form>
                    </div>
                </div>

                <!-- Change Password -->
                <div class="card mb-4">
                    <div class="card-header">
                        <h5><i class="fas fa-lock"></i> Change Password</h5>
                    </div>
                    <div class="card-body">                        <form method="POST" id="passwordForm">
                            <input type="hidden" name="action" value="change_password">
                            <input type="hidden" name="csrf_token" value="<?php echo Security::getCSRFToken(); ?>">
                            
                            <div class="mb-3">
                                <label for="current_password" class="form-label">Current Password</label>
                                <input type="password" class="form-control" id="current_password" name="current_password" required>
                            </div>
                            
                            <div class="row">
                                <div class="col-md-6 mb-3">
                                    <label for="new_password" class="form-label">New Password</label>
                                    <input type="password" class="form-control" id="new_password" name="new_password" required>
                                </div>
                                <div class="col-md-6 mb-3">
                                    <label for="confirm_password" class="form-label">Confirm New Password</label>
                                    <input type="password" class="form-control" id="confirm_password" name="confirm_password" required>
                                </div>
                            </div>
                            
                            <button type="submit" class="btn btn-warning">Change Password</button>
                        </form>
                    </div>
                </div>
            </div>

            <!-- Statistics and Activity -->
            <div class="col-lg-4">
                <!-- User Statistics -->
                <div class="card mb-4">
                    <div class="card-header">
                        <h5><i class="fas fa-chart-bar"></i> Your Statistics</h5>
                    </div>
                    <div class="card-body">
                        <div class="row text-center">
                            <div class="col-6 mb-3">
                                <div class="bg-primary text-white p-3 rounded">
                                    <h4><?php echo $user_stats['total_bookings']; ?></h4>
                                    <small>Bookings</small>
                                </div>
                            </div>
                            <div class="col-6 mb-3">
                                <div class="bg-success text-white p-3 rounded">
                                    <h4><?php echo $user_stats['total_properties']; ?></h4>
                                    <small>Properties</small>
                                </div>
                            </div>
                            <div class="col-6 mb-3">
                                <div class="bg-info text-white p-3 rounded">
                                    <h4><?php echo number_format($user_stats['total_spent'] ?? 0, 0); ?> RON</h4>
                                    <small>Total Spent</small>
                                </div>
                            </div>
                            <div class="col-6 mb-3">
                                <div class="bg-warning text-white p-3 rounded">
                                    <h4><?php echo $user_stats['total_reviews']; ?></h4>
                                    <small>Reviews</small>
                                </div>
                            </div>
                        </div>
                    </div>
                </div>

                <!-- Recent Bookings -->
                <div class="card mb-4">
                    <div class="card-header">
                        <h5><i class="fas fa-calendar-check"></i> Recent Bookings</h5>
                    </div>
                    <div class="card-body">
                        <?php if (!empty($recent_bookings)): ?>
                            <?php foreach ($recent_bookings as $booking): ?>
                                <div class="d-flex justify-content-between align-items-center mb-3">
                                    <div>
                                        <strong><?php echo htmlspecialchars($booking['property_name']); ?></strong><br>
                                        <small class="text-muted"><?php echo htmlspecialchars($booking['location_name']); ?></small>
                                    </div>
                                    <div class="text-end">
                                        <span class="badge bg-<?php 
                                            echo $booking['status'] == 'confirmed' ? 'success' : 
                                                ($booking['status'] == 'pending' ? 'warning' : 'danger'); 
                                        ?>">
                                            <?php echo ucfirst($booking['status']); ?>
                                        </span><br>
                                        <small class="text-muted"><?php echo number_format($booking['total_price'], 0); ?> RON</small>
                                    </div>
                                </div>
                            <?php endforeach; ?>
                            <a href="bookings.php" class="btn btn-sm btn-outline-primary w-100">View All Bookings</a>
                        <?php else: ?>
                            <p class="text-muted">No bookings yet</p>
                        <?php endif; ?>
                    </div>
                </div>

                <!-- Recent Activity -->
                <div class="card">
                    <div class="card-header">
                        <h5><i class="fas fa-history"></i> Recent Activity</h5>
                    </div>
                    <div class="card-body">
                        <?php if (!empty($recent_activity)): ?>
                            <?php foreach ($recent_activity as $activity): ?>
                                <div class="d-flex justify-content-between align-items-center mb-2">
                                    <div>
                                        <small><strong><?php echo htmlspecialchars($activity['action']); ?></strong></small><br>
                                        <small class="text-muted"><?php echo htmlspecialchars($activity['details']); ?></small>
                                    </div>
                                    <div class="text-end">
                                        <small class="text-muted"><?php echo date('M j, H:i', strtotime($activity['created_at'])); ?></small>
                                    </div>
                                </div>
                            <?php endforeach; ?>
                        <?php else: ?>
                            <p class="text-muted">No recent activity</p>
                        <?php endif; ?>
                    </div>
                </div>
            </div>
        </div>
    </div>

    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.1.3/dist/js/bootstrap.bundle.min.js"></script>
    <script>
        // Password form validation
        document.getElementById('passwordForm').addEventListener('submit', function(e) {
            const newPassword = document.getElementById('new_password').value;
            const confirmPassword = document.getElementById('confirm_password').value;
            
            if (newPassword !== confirmPassword) {
                e.preventDefault();
                alert('New passwords do not match');
                return;
            }
            
            if (newPassword.length < 6) {
                e.preventDefault();
                alert('Password must be at least 6 characters long');
                return;
            }
        });
    </script>
</body>
</html>
