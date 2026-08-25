<?php
require_once 'config/database.php';
require_once 'config/auth.php';
require_once 'config/activity_logger.php';

$database = new Database();
$pdo = $database->getConnection();
$auth = new Auth($pdo);

// Only hosts and admins may access reports
if (!$auth->isLoggedIn() || (!$auth->hasRole('host') && !$auth->hasRole('admin'))) {
    header('Location: login.php');
    exit();
}

// Handle report generation
$report_type = $_GET['type'] ?? 'bookings';
$date_from = $_GET['date_from'] ?? date('Y-m-01');
$date_to = $_GET['date_to'] ?? date('Y-m-t');
$export_format = $_GET['export'] ?? '';

// Handle export requests
if ($export_format && in_array($export_format, ['pdf', 'excel'])) {
    if ($export_format == 'pdf') {
        generatePDFReport($pdo, $report_type, $date_from, $date_to);
    } else {
        generateExcelReport($pdo, $report_type, $date_from, $date_to);
    }
    exit();
}

// Generate report data based on type
$report_data = [];
$report_title = '';

switch ($report_type) {
    case 'bookings':
        $report_title = 'Bookings Report';
        $stmt = $pdo->prepare("
            SELECT b.*, b.bid as id, p.type as property_name, u.name as username, u.email,
                   CONCAT(l.city, ', ', l.country) as location_name
            FROM booking b
            JOIN property p ON b.pid = p.pid
            JOIN user_acc u ON b.uid = u.uid
            JOIN location l ON p.lid = l.lid
            WHERE b.created_at BETWEEN ? AND ?
            ORDER BY b.created_at DESC
        ");
        $stmt->execute([$date_from . ' 00:00:00', $date_to . ' 23:59:59']);
        $report_data = $stmt->fetchAll(PDO::FETCH_ASSOC);
        break;
        
    case 'revenue':
        $report_title = 'Revenue Report';
        $stmt = $pdo->prepare("
            SELECT DATE(b.created_at) as date, COUNT(*) as bookings_count, 
                   SUM(b.total_price) as daily_revenue,
                   AVG(b.total_price) as avg_booking_value
            FROM booking b
            WHERE b.status = 'confirmed' AND b.created_at BETWEEN ? AND ?
            GROUP BY DATE(b.created_at)
            ORDER BY date DESC
        ");
        $stmt->execute([$date_from . ' 00:00:00', $date_to . ' 23:59:59']);
        $report_data = $stmt->fetchAll(PDO::FETCH_ASSOC);
        break;
        
    case 'properties':
        $report_title = 'Properties Performance Report';
        $stmt = $pdo->prepare("
            SELECT p.*, p.type as name, CONCAT(l.city, ', ', l.country) as location_name, u.name as owner_name,
                   COUNT(DISTINCT b.bid) as total_bookings,
                   SUM(CASE WHEN b.status = 'confirmed' THEN b.total_price ELSE 0 END) as total_revenue,
                   AVG(r.rating) as avg_rating,
                   COUNT(DISTINCT r.rid) as review_count
            FROM property p
            JOIN location l ON p.lid = l.lid
            JOIN user_acc u ON p.ownerid = u.uid
            LEFT JOIN booking b ON p.pid = b.pid AND b.created_at BETWEEN ? AND ?
            LEFT JOIN review r ON p.pid = r.pid
            GROUP BY p.pid
            ORDER BY total_revenue DESC
        ");
        $stmt->execute([$date_from . ' 00:00:00', $date_to . ' 23:59:59']);
        $report_data = $stmt->fetchAll(PDO::FETCH_ASSOC);
        break;

    case 'users':
        $report_title = 'Users Activity Report';
        $stmt = $pdo->prepare("
            SELECT u.*, u.name as username,
                   COUNT(DISTINCT b.bid) as total_bookings,
                   SUM(CASE WHEN b.status = 'confirmed' THEN b.total_price ELSE 0 END) as total_spent,
                   COUNT(DISTINCT p.pid) as properties_owned,
                   MAX(al.timestamp) as last_activity
            FROM user_acc u
            LEFT JOIN booking b ON u.uid = b.uid AND b.created_at BETWEEN ? AND ?
            LEFT JOIN property p ON u.uid = p.ownerid
            LEFT JOIN activity_log al ON u.uid = al.uid
            GROUP BY u.uid
            ORDER BY u.uid DESC
        ");
        $stmt->execute([$date_from . ' 00:00:00', $date_to . ' 23:59:59']);
        $report_data = $stmt->fetchAll(PDO::FETCH_ASSOC);
        break;
}

// Calculate summary statistics
$summary_stats = calculateSummaryStats($pdo, $report_type, $date_from, $date_to);

// Log report generation
logActivity($_SESSION['user_id'], 'report_generated', "Generated $report_type report for $date_from to $date_to");

function calculateSummaryStats($pdo, $report_type, $date_from, $date_to) {
    $stats = [];
    
    switch ($report_type) {
        case 'bookings':
            $stmt = $pdo->prepare("
                SELECT COUNT(*) as total_bookings,
                       SUM(total_price) as total_revenue,
                       AVG(total_price) as avg_booking_value,
                       COUNT(CASE WHEN status = 'confirmed' THEN 1 END) as confirmed_bookings
                FROM booking 
                WHERE created_at BETWEEN ? AND ?
            ");
            $stmt->execute([$date_from . ' 00:00:00', $date_to . ' 23:59:59']);
            $stats = $stmt->fetch(PDO::FETCH_ASSOC);
            break;
            
        case 'revenue':
            $stmt = $pdo->prepare("
                SELECT SUM(total_price) as total_revenue,
                       COUNT(*) as total_bookings,
                       AVG(total_price) as avg_booking_value
                FROM booking 
                WHERE status = 'confirmed' AND created_at BETWEEN ? AND ?
            ");
            $stmt->execute([$date_from . ' 00:00:00', $date_to . ' 23:59:59']);
            $stats = $stmt->fetch(PDO::FETCH_ASSOC);
            break;
    }
    
    return $stats;
}

function generatePDFReport($pdo, $report_type, $date_from, $date_to) {
    // Simple HTML to PDF conversion (for demo purposes)
    // In production, use libraries like TCPDF or mPDF
    
    header('Content-Type: application/pdf');
    header('Content-Disposition: attachment; filename="' . $report_type . '_report_' . date('Y-m-d') . '.pdf"');
    
    // This is a simplified approach - in real implementation use proper PDF library
    $html = generateReportHTML($pdo, $report_type, $date_from, $date_to);
    
    // For demo, we'll just output HTML with PDF headers
    // In production, convert HTML to actual PDF
    echo $html;
}

function generateExcelReport($pdo, $report_type, $date_from, $date_to) {
    header('Content-Type: application/vnd.ms-excel');
    header('Content-Disposition: attachment; filename="' . $report_type . '_report_' . date('Y-m-d') . '.xls"');
    header('Pragma: no-cache');
    header('Expires: 0');
    
    echo generateReportHTML($pdo, $report_type, $date_from, $date_to, true);
}

function generateReportHTML($pdo, $report_type, $date_from, $date_to, $excel = false) {
    // Generate report data
    $report_data = [];
    
    switch ($report_type) {
        case 'bookings':
            $stmt = $pdo->prepare("
                SELECT b.*, b.bid as id, p.type as property_name, u.name as username, u.email,
                       CONCAT(l.city, ', ', l.country) as location_name
                FROM booking b
                JOIN property p ON b.pid = p.pid
                JOIN user_acc u ON b.uid = u.uid
                JOIN location l ON p.lid = l.lid
                WHERE b.created_at BETWEEN ? AND ?
                ORDER BY b.created_at DESC
            ");
            $stmt->execute([$date_from . ' 00:00:00', $date_to . ' 23:59:59']);
            $report_data = $stmt->fetchAll(PDO::FETCH_ASSOC);
            break;
    }
    
    $html = '<html><head><meta charset="UTF-8"><title>' . ucfirst($report_type) . ' Report</title></head><body>';
    $html .= '<h1>' . ucfirst($report_type) . ' Report</h1>';
    $html .= '<p>Period: ' . $date_from . ' to ' . $date_to . '</p>';
    $html .= '<table border="1" cellpadding="5" cellspacing="0">';
    
    if ($report_type == 'bookings' && !empty($report_data)) {
        $html .= '<tr><th>Booking ID</th><th>Property</th><th>Guest</th><th>Check-in</th><th>Check-out</th><th>Total Price</th><th>Status</th></tr>';
        foreach ($report_data as $row) {
            $html .= '<tr>';
            $html .= '<td>' . $row['id'] . '</td>';
            $html .= '<td>' . htmlspecialchars($row['property_name']) . '</td>';
            $html .= '<td>' . htmlspecialchars($row['username']) . '</td>';
            $html .= '<td>' . $row['checkin'] . '</td>';
            $html .= '<td>' . $row['checkout'] . '</td>';
            $html .= '<td>$' . number_format($row['total_price'], 2) . '</td>';
            $html .= '<td>' . $row['status'] . '</td>';
            $html .= '</tr>';
        }
    }
    
    $html .= '</table></body></html>';
    return $html;
}
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Reports - Booking App</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.1.3/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.0.0/css/all.min.css" rel="stylesheet">
    <link href="assets/css/style.css" rel="stylesheet">
    <script src="https://cdn.jsdelivr.net/npm/chart.js"></script>
</head>
<body>
    <!-- Navigation -->
    <nav class="navbar navbar-expand-lg navbar-dark bg-primary">
        <div class="container">
            <a class="navbar-brand" href="index.php">BookingApp</a>
            <div class="navbar-nav ms-auto">
                <?php if ($auth->hasRole('admin')): ?>
                    <a class="nav-link" href="admin/dashboard.php">Dashboard</a>
                <?php endif; ?>
                <a class="nav-link" href="manage_properties.php">My Properties</a>
                <a class="nav-link" href="bookings.php">My Bookings</a>
                <a class="nav-link" href="logout.php">Logout</a>
            </div>
        </div>
    </nav>

    <div class="container-fluid mt-4">
        <div class="row">
            <div class="col-md-3">
                <div class="card">
                    <div class="card-header">
                        <h5>Report Filters</h5>
                    </div>
                    <div class="card-body">
                        <form method="GET" id="reportForm">
                            <div class="mb-3">
                                <label for="type" class="form-label">Report Type</label>
                                <select class="form-select" id="type" name="type">
                                    <option value="bookings" <?php echo $report_type == 'bookings' ? 'selected' : ''; ?>>Bookings</option>
                                    <option value="revenue" <?php echo $report_type == 'revenue' ? 'selected' : ''; ?>>Revenue</option>
                                    <option value="properties" <?php echo $report_type == 'properties' ? 'selected' : ''; ?>>Properties</option>
                                    <option value="users" <?php echo $report_type == 'users' ? 'selected' : ''; ?>>Users</option>
                                </select>
                            </div>
                            
                            <div class="mb-3">
                                <label for="date_from" class="form-label">Date From</label>
                                <input type="date" class="form-control" id="date_from" name="date_from" value="<?php echo $date_from; ?>">
                            </div>
                            
                            <div class="mb-3">
                                <label for="date_to" class="form-label">Date To</label>
                                <input type="date" class="form-control" id="date_to" name="date_to" value="<?php echo $date_to; ?>">
                            </div>
                            
                            <button type="submit" class="btn btn-primary w-100">Generate Report</button>
                        </form>
                        
                        <?php if (!empty($report_data)): ?>
                            <hr>
                            <div class="d-grid gap-2">
                                <a href="?<?php echo http_build_query(array_merge($_GET, ['export' => 'pdf'])); ?>" 
                                   class="btn btn-danger btn-sm">
                                    <i class="fas fa-file-pdf"></i> Export PDF
                                </a>
                                <a href="?<?php echo http_build_query(array_merge($_GET, ['export' => 'excel'])); ?>" 
                                   class="btn btn-success btn-sm">
                                    <i class="fas fa-file-excel"></i> Export Excel
                                </a>
                            </div>
                        <?php endif; ?>
                    </div>
                </div>
            </div>
            
            <div class="col-md-9">
                <div class="card">
                    <div class="card-header d-flex justify-content-between align-items-center">
                        <h5><?php echo $report_title; ?></h5>
                        <small class="text-muted">
                            <?php echo date('M j, Y', strtotime($date_from)); ?> - 
                            <?php echo date('M j, Y', strtotime($date_to)); ?>
                        </small>
                    </div>
                    <div class="card-body">
                        <?php if (!empty($summary_stats)): ?>
                            <div class="row mb-4">
                                <?php foreach ($summary_stats as $key => $value): ?>
                                    <div class="col-md-3">
                                        <div class="text-center p-3 bg-light rounded">
                                            <h4><?php echo is_numeric($value) ? number_format($value, 2) : $value; ?></h4>
                                            <small class="text-muted"><?php echo ucwords(str_replace('_', ' ', $key)); ?></small>
                                        </div>
                                    </div>
                                <?php endforeach; ?>
                            </div>
                        <?php endif; ?>
                        
                        <?php if (!empty($report_data)): ?>
                            <div class="table-responsive">
                                <table class="table table-striped">
                                    <thead>
                                        <tr>
                                            <?php if ($report_type == 'bookings'): ?>
                                                <th>ID</th>
                                                <th>Property</th>
                                                <th>Guest</th>
                                                <th>Location</th>
                                                <th>Check-in</th>
                                                <th>Check-out</th>
                                                <th>Total</th>
                                                <th>Status</th>
                                            <?php elseif ($report_type == 'revenue'): ?>
                                                <th>Date</th>
                                                <th>Bookings</th>
                                                <th>Revenue</th>
                                                <th>Avg Value</th>
                                            <?php elseif ($report_type == 'properties'): ?>
                                                <th>Property</th>
                                                <th>Location</th>
                                                <th>Owner</th>
                                                <th>Bookings</th>
                                                <th>Revenue</th>
                                                <th>Rating</th>
                                                <th>Reviews</th>
                                            <?php elseif ($report_type == 'users'): ?>
                                                <th>Username</th>
                                                <th>Email</th>
                                                <th>Role</th>
                                                <th>Bookings</th>
                                                <th>Total Spent</th>
                                                <th>Properties</th>
                                                <th>Last Activity</th>
                                            <?php endif; ?>
                                        </tr>
                                    </thead>
                                    <tbody>
                                        <?php foreach ($report_data as $row): ?>
                                            <tr>
                                                <?php if ($report_type == 'bookings'): ?>
                                                    <td><?php echo $row['id']; ?></td>
                                                    <td><?php echo htmlspecialchars($row['property_name']); ?></td>
                                                    <td><?php echo htmlspecialchars($row['username']); ?></td>
                                                    <td><?php echo htmlspecialchars($row['location_name']); ?></td>
                                                    <td><?php echo date('M j, Y', strtotime($row['checkin'])); ?></td>
                                                    <td><?php echo date('M j, Y', strtotime($row['checkout'])); ?></td>
                                                    <td>$<?php echo number_format($row['total_price'], 2); ?></td>
                                                    <td>
                                                        <span class="badge bg-<?php 
                                                            echo $row['status'] == 'confirmed' ? 'success' : 
                                                                ($row['status'] == 'pending' ? 'warning' : 'danger'); 
                                                        ?>">
                                                            <?php echo ucfirst($row['status']); ?>
                                                        </span>
                                                    </td>
                                                <?php elseif ($report_type == 'revenue'): ?>
                                                    <td><?php echo date('M j, Y', strtotime($row['date'])); ?></td>
                                                    <td><?php echo $row['bookings_count']; ?></td>
                                                    <td>$<?php echo number_format($row['daily_revenue'], 2); ?></td>
                                                    <td>$<?php echo number_format($row['avg_booking_value'], 2); ?></td>
                                                <?php elseif ($report_type == 'properties'): ?>
                                                    <td><?php echo htmlspecialchars($row['name']); ?></td>
                                                    <td><?php echo htmlspecialchars($row['location_name']); ?></td>
                                                    <td><?php echo htmlspecialchars($row['owner_name']); ?></td>
                                                    <td><?php echo $row['total_bookings']; ?></td>
                                                    <td>$<?php echo number_format($row['total_revenue'], 2); ?></td>
                                                    <td><?php echo $row['avg_rating'] ? number_format($row['avg_rating'], 1) : 'N/A'; ?></td>
                                                    <td><?php echo $row['review_count']; ?></td>
                                                <?php elseif ($report_type == 'users'): ?>
                                                    <td><?php echo htmlspecialchars($row['username']); ?></td>
                                                    <td><?php echo htmlspecialchars($row['email']); ?></td>
                                                    <td><?php echo ucfirst($row['role']); ?></td>
                                                    <td><?php echo $row['total_bookings']; ?></td>
                                                    <td>$<?php echo number_format($row['total_spent'], 2); ?></td>
                                                    <td><?php echo $row['properties_owned']; ?></td>
                                                    <td><?php echo $row['last_activity'] ? date('M j, Y H:i', strtotime($row['last_activity'])) : 'Never'; ?></td>
                                                <?php endif; ?>
                                            </tr>
                                        <?php endforeach; ?>
                                    </tbody>
                                </table>
                            </div>
                        <?php else: ?>
                            <div class="text-center py-4">
                                <i class="fas fa-chart-bar fa-3x text-muted mb-3"></i>
                                <h5>No data found</h5>
                                <p class="text-muted">Try adjusting your filters or date range.</p>
                            </div>
                        <?php endif; ?>
                    </div>
                </div>
            </div>
        </div>
    </div>

    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.1.3/dist/js/bootstrap.bundle.min.js"></script>
</body>
</html>
