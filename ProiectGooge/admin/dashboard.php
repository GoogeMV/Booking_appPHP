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

// Get dashboard statistics
$stats = [];

// Total users
$stmt = $pdo->query("SELECT COUNT(*) as count FROM user_acc");
$stats['total_users'] = $stmt->fetch(PDO::FETCH_ASSOC)['count'];

// Total properties
$stmt = $pdo->query("SELECT COUNT(*) as count FROM property");
$stats['total_properties'] = $stmt->fetch(PDO::FETCH_ASSOC)['count'];

// Total bookings
$stmt = $pdo->query("SELECT COUNT(*) as count FROM booking");
$stats['total_bookings'] = $stmt->fetch(PDO::FETCH_ASSOC)['count'];

// Total revenue
$stmt = $pdo->query("SELECT SUM(total_price) as total FROM booking WHERE status = 'confirmed'");
$stats['total_revenue'] = $stmt->fetch(PDO::FETCH_ASSOC)['total'] ?? 0;

// Recent bookings
$stmt = $pdo->query("
    SELECT b.*, p.type as property_name, u.name as username, u.email
    FROM booking b
    JOIN property p ON b.pid = p.pid
    JOIN user_acc u ON b.uid = u.uid
    ORDER BY b.created_at DESC
    LIMIT 10
");
$recent_bookings = $stmt->fetchAll(PDO::FETCH_ASSOC);

// User registrations by month (last 6 months)
$stmt = $pdo->query("
    SELECT DATE_FORMAT(created_at, '%M %Y') as month, COUNT(*) as count 
    FROM user_acc 
    WHERE created_at >= DATE_SUB(NOW(), INTERVAL 6 MONTH) 
    GROUP BY YEAR(created_at), MONTH(created_at) 
    ORDER BY created_at DESC
");
$user_registrations = $stmt->fetchAll(PDO::FETCH_ASSOC);

// Booking statistics by status
$stmt = $pdo->query("
    SELECT status, COUNT(*) as count 
    FROM booking 
    GROUP BY status
");
$booking_stats = $stmt->fetchAll(PDO::FETCH_ASSOC);

// Top properties by booking count
$stmt = $pdo->query("
    SELECT p.type as name, p.price, COUNT(b.bid) as booking_count, COALESCE(SUM(b.total_price), 0) as total_revenue
    FROM property p
    LEFT JOIN booking b ON p.pid = b.pid
    GROUP BY p.pid
    ORDER BY booking_count DESC
    LIMIT 10
");
$top_properties = $stmt->fetchAll(PDO::FETCH_ASSOC);

// Recent activity
$stmt = $pdo->query("
    SELECT al.*, al.operation AS action, al.timestamp AS created_at, u.name as username
    FROM activity_log al
    LEFT JOIN user_acc u ON al.uid = u.uid
    ORDER BY al.timestamp DESC
    LIMIT 20
");
$recent_activity = $stmt->fetchAll(PDO::FETCH_ASSOC);

// Log admin dashboard access
logActivity($_SESSION['user_id'], 'admin_dashboard_access', 'Accessed admin dashboard');
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Admin Dashboard - Booking App</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.1.3/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.0.0/css/all.min.css" rel="stylesheet">
    <link href="../assets/css/style.css" rel="stylesheet">
    <script src="https://cdn.jsdelivr.net/npm/chart.js"></script>
</head>
<body>
    <!-- Navigation -->
    <nav class="navbar navbar-expand-lg navbar-dark bg-primary">
        <div class="container-fluid">
            <a class="navbar-brand" href="../index.php">BookingApp</a>
            <div class="navbar-nav ms-auto">
                <a class="nav-link" href="users.php">Users</a>
                <a class="nav-link" href="properties.php">Properties</a>
                <a class="nav-link" href="bookings.php">Bookings</a>
                <a class="nav-link" href="reports.php">Reports</a>
                <a class="nav-link" href="../logout.php">Logout</a>
            </div>
        </div>
    </nav>

    <div class="container-fluid mt-4">
        <div class="row">
            <!-- Statistics Cards -->
            <div class="col-md-3 mb-4">
                <div class="card bg-primary text-white">
                    <div class="card-body">
                        <div class="d-flex justify-content-between">
                            <div>
                                <h4><?php echo number_format($stats['total_users']); ?></h4>
                                <p class="mb-0">Total Users</p>
                            </div>
                            <div class="align-self-center">
                                <i class="fas fa-users fa-2x"></i>
                            </div>
                        </div>
                    </div>
                </div>
            </div>

            <div class="col-md-3 mb-4">
                <div class="card bg-success text-white">
                    <div class="card-body">
                        <div class="d-flex justify-content-between">
                            <div>
                                <h4><?php echo number_format($stats['total_properties']); ?></h4>
                                <p class="mb-0">Total Properties</p>
                            </div>
                            <div class="align-self-center">
                                <i class="fas fa-home fa-2x"></i>
                            </div>
                        </div>
                    </div>
                </div>
            </div>

            <div class="col-md-3 mb-4">
                <div class="card bg-info text-white">
                    <div class="card-body">
                        <div class="d-flex justify-content-between">
                            <div>
                                <h4><?php echo number_format($stats['total_bookings']); ?></h4>
                                <p class="mb-0">Total Bookings</p>
                            </div>
                            <div class="align-self-center">
                                <i class="fas fa-calendar-check fa-2x"></i>
                            </div>
                        </div>
                    </div>
                </div>
            </div>

            <div class="col-md-3 mb-4">
                <div class="card bg-warning text-white">
                    <div class="card-body">
                        <div class="d-flex justify-content-between">
                            <div>
                                <h4>$<?php echo number_format($stats['total_revenue'], 2); ?></h4>
                                <p class="mb-0">Total Revenue</p>
                            </div>
                            <div class="align-self-center">
                                <i class="fas fa-dollar-sign fa-2x"></i>
                            </div>
                        </div>
                    </div>
                </div>
            </div>
        </div>

        <div class="row">
            <!-- Charts -->
            <div class="col-md-6 mb-4">
                <div class="card">
                    <div class="card-header">
                        <h5>User Registrations (Last 6 Months)</h5>
                    </div>
                    <div class="card-body">
                        <canvas id="userRegistrationsChart"></canvas>
                    </div>
                </div>
            </div>

            <div class="col-md-6 mb-4">
                <div class="card">
                    <div class="card-header">
                        <h5>Booking Status Distribution</h5>
                    </div>
                    <div class="card-body">
                        <canvas id="bookingStatusChart"></canvas>
                    </div>
                </div>
            </div>
        </div>

        <div class="row">
            <!-- Recent Bookings -->
            <div class="col-md-8 mb-4">
                <div class="card">
                    <div class="card-header">
                        <h5>Recent Bookings</h5>
                    </div>
                    <div class="card-body">
                        <div class="table-responsive">
                            <table class="table table-striped">
                                <thead>
                                    <tr>
                                        <th>Property</th>
                                        <th>Guest</th>
                                        <th>Check-in</th>
                                        <th>Check-out</th>
                                        <th>Total</th>
                                        <th>Status</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    <?php foreach ($recent_bookings as $booking): ?>
                                        <tr>
                                            <td><?php echo htmlspecialchars($booking['property_name']); ?></td>
                                            <td><?php echo htmlspecialchars($booking['username']); ?></td>
                                            <td><?php echo date('M j, Y', strtotime($booking['checkin'])); ?></td>
                                            <td><?php echo date('M j, Y', strtotime($booking['checkout'])); ?></td>
                                            <td><?php echo number_format($booking['total_price'], 0); ?> RON</td>
                                            <td>
                                                <span class="badge bg-<?php 
                                                    echo $booking['status'] == 'confirmed' ? 'success' : 
                                                        ($booking['status'] == 'pending' ? 'warning' : 'danger'); 
                                                ?>">
                                                    <?php echo ucfirst($booking['status']); ?>
                                                </span>
                                            </td>
                                        </tr>
                                    <?php endforeach; ?>
                                </tbody>
                            </table>
                        </div>
                    </div>
                </div>
            </div>

            <!-- Top Properties -->
            <div class="col-md-4 mb-4">
                <div class="card">
                    <div class="card-header">
                        <h5>Top Properties</h5>
                    </div>
                    <div class="card-body">
                        <?php foreach ($top_properties as $property): ?>
                            <div class="d-flex justify-content-between align-items-center mb-3">
                                <div>
                                    <strong><?php echo htmlspecialchars($property['name']); ?></strong><br>
                                    <small class="text-muted"><?php echo $property['booking_count']; ?> bookings</small>
                                </div>
                                <div class="text-end">
                                    <div>$<?php echo number_format($property['price'], 2); ?>/night</div>
                                    <small class="text-success">$<?php echo number_format($property['total_revenue'], 2); ?> total</small>
                                </div>
                            </div>
                        <?php endforeach; ?>
                    </div>
                </div>
            </div>
        </div>

        <!-- Recent Activity -->
        <div class="row">
            <div class="col-12">
                <div class="card">
                    <div class="card-header">
                        <h5>Recent Activity</h5>
                    </div>
                    <div class="card-body">
                        <div class="table-responsive">
                            <table class="table table-sm">
                                <thead>
                                    <tr>
                                        <th>User</th>
                                        <th>Action</th>
                                        <th>Details</th>
                                        <th>Date</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    <?php foreach ($recent_activity as $activity): ?>
                                        <tr>
                                            <td><?php echo htmlspecialchars($activity['username'] ?? 'N/A'); ?></td>
                                            <td><?php echo htmlspecialchars($activity['action']); ?></td>
                                            <td><?php echo htmlspecialchars($activity['details']); ?></td>
                                            <td><?php echo date('M j, Y H:i', strtotime($activity['created_at'])); ?></td>
                                        </tr>
                                    <?php endforeach; ?>
                                </tbody>
                            </table>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </div>

    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.1.3/dist/js/bootstrap.bundle.min.js"></script>
    <script>
        // User Registrations Chart
        const userCtx = document.getElementById('userRegistrationsChart').getContext('2d');
        new Chart(userCtx, {
            type: 'line',
            data: {
                labels: <?php echo json_encode(array_column($user_registrations, 'month')); ?>,
                datasets: [{
                    label: 'New Users',
                    data: <?php echo json_encode(array_column($user_registrations, 'count')); ?>,
                    borderColor: 'rgb(75, 192, 192)',
                    backgroundColor: 'rgba(75, 192, 192, 0.2)',
                    tension: 0.1
                }]
            },
            options: {
                responsive: true,
                scales: {
                    y: {
                        beginAtZero: true
                    }
                }
            }
        });

        // Booking Status Chart
        const statusCtx = document.getElementById('bookingStatusChart').getContext('2d');
        new Chart(statusCtx, {
            type: 'doughnut',
            data: {
                labels: <?php echo json_encode(array_column($booking_stats, 'status')); ?>,
                datasets: [{
                    data: <?php echo json_encode(array_column($booking_stats, 'count')); ?>,
                    backgroundColor: [
                        'rgba(40, 167, 69, 0.8)',
                        'rgba(255, 193, 7, 0.8)',
                        'rgba(220, 53, 69, 0.8)',
                        'rgba(13, 110, 253, 0.8)'
                    ]
                }]
            },
            options: {
                responsive: true,
                plugins: {
                    legend: {
                        position: 'bottom'
                    }
                }
            }
        });
    </script>
</body>
</html>
