<?php
header('Content-Type: application/json');
header('Access-Control-Allow-Origin: *');
header('Access-Control-Allow-Methods: GET');
header('Access-Control-Allow-Headers: Content-Type');

require_once '../config/database.php';
require_once '../config/auth.php';

$database = new Database();
$pdo = $database->getConnection();
$auth = new Auth($pdo);

// Check if user is logged in
if (!$auth->isLoggedIn()) {
    http_response_code(401);
    echo json_encode(['error' => 'Unauthorized']);
    exit();
}

$chart_type = $_GET['type'] ?? '';
$period = $_GET['period'] ?? '6'; // months

try {
    switch ($chart_type) {
        case 'bookings_monthly':
            $stmt = $pdo->prepare("
                SELECT 
                    DATE_FORMAT(created_at, '%M %Y') as month,
                    COUNT(*) as count 
                FROM booking 
                WHERE created_at >= DATE_SUB(NOW(), INTERVAL ? MONTH) 
                GROUP BY YEAR(created_at), MONTH(created_at) 
                ORDER BY created_at ASC
            ");
            $stmt->execute([intval($period)]);
            $data = $stmt->fetchAll(PDO::FETCH_ASSOC);
            
            echo json_encode([
                'labels' => array_column($data, 'month'),
                'data' => array_column($data, 'count'),
                'title' => 'Bookings by Month'
            ]);
            break;
            
        case 'revenue_monthly':
            $stmt = $pdo->prepare("
                SELECT 
                    DATE_FORMAT(created_at, '%M %Y') as month,
                    SUM(total_price) as revenue 
                FROM booking 
                WHERE status = 'confirmed' AND created_at >= DATE_SUB(NOW(), INTERVAL ? MONTH) 
                GROUP BY YEAR(created_at), MONTH(created_at) 
                ORDER BY created_at ASC
            ");
            $stmt->execute([intval($period)]);
            $data = $stmt->fetchAll(PDO::FETCH_ASSOC);
            
            echo json_encode([
                'labels' => array_column($data, 'month'),
                'data' => array_column($data, 'revenue'),
                'title' => 'Revenue by Month'
            ]);
            break;
            
        case 'booking_status':
            $stmt = $pdo->query("
                SELECT status, COUNT(*) as count 
                FROM booking 
                GROUP BY status
            ");
            $data = $stmt->fetchAll(PDO::FETCH_ASSOC);
            
            echo json_encode([
                'labels' => array_column($data, 'status'),
                'data' => array_column($data, 'count'),
                'title' => 'Booking Status Distribution'
            ]);
            break;
            
        case 'properties_by_location':
            $stmt = $pdo->query("
                SELECT CONCAT(l.city, ', ', l.country) as location, COUNT(p.pid) as count
                FROM location l
                LEFT JOIN property p ON l.lid = p.lid
                GROUP BY l.lid
                ORDER BY count DESC
            ");
            $data = $stmt->fetchAll(PDO::FETCH_ASSOC);
            
            echo json_encode([
                'labels' => array_column($data, 'location'),
                'data' => array_column($data, 'count'),
                'title' => 'Properties by Location'
            ]);
            break;
            
        case 'user_registrations':
            $stmt = $pdo->prepare("
                SELECT 
                    DATE_FORMAT(created_at, '%M %Y') as month,
                    COUNT(*) as count 
                FROM user_acc 
                WHERE created_at >= DATE_SUB(NOW(), INTERVAL ? MONTH) 
                GROUP BY YEAR(created_at), MONTH(created_at) 
                ORDER BY created_at ASC
            ");
            $stmt->execute([intval($period)]);
            $data = $stmt->fetchAll(PDO::FETCH_ASSOC);
            
            echo json_encode([
                'labels' => array_column($data, 'month'),
                'data' => array_column($data, 'count'),
                'title' => 'User Registrations by Month'
            ]);
            break;
            
        case 'top_properties':
            $stmt = $pdo->query("
                SELECT p.type as name, COUNT(b.bid) as booking_count
                FROM property p
                JOIN booking b ON p.pid = b.pid
                WHERE b.status = 'confirmed'
                GROUP BY p.pid
                ORDER BY booking_count DESC
                LIMIT 10
            ");
            $data = $stmt->fetchAll(PDO::FETCH_ASSOC);
            
            echo json_encode([
                'labels' => array_column($data, 'name'),
                'data' => array_column($data, 'booking_count'),
                'title' => 'Top Properties by Bookings'
            ]);
            break;
            
        case 'revenue_by_property':
            $user_condition = '';
            $params = [];
            
            // If not admin, only show user's properties
            if (!$auth->hasRole('admin')) {
                $user_condition = 'WHERE p.ownerid = ?';
                $params[] = $_SESSION['user_id'];
            }

            $stmt = $pdo->prepare("
                SELECT p.type as name, SUM(CASE WHEN b.status = 'confirmed' THEN b.total_price ELSE 0 END) as revenue
                FROM property p
                LEFT JOIN booking b ON p.pid = b.pid
                $user_condition
                GROUP BY p.pid
                ORDER BY revenue DESC
                LIMIT 10
            ");
            $stmt->execute($params);
            $data = $stmt->fetchAll(PDO::FETCH_ASSOC);
            
            echo json_encode([
                'labels' => array_column($data, 'name'),
                'data' => array_column($data, 'revenue'),
                'title' => 'Revenue by Property'
            ]);
            break;
            
        case 'bookings_by_day_of_week':
            $stmt = $pdo->query("
                SELECT
                    DAYNAME(checkin) as day_name,
                    COUNT(*) as count
                FROM booking
                WHERE created_at >= DATE_SUB(NOW(), INTERVAL 3 MONTH)
                GROUP BY DAYOFWEEK(checkin), DAYNAME(checkin)
                ORDER BY DAYOFWEEK(checkin)
            ");
            $data = $stmt->fetchAll(PDO::FETCH_ASSOC);
            
            echo json_encode([
                'labels' => array_column($data, 'day_name'),
                'data' => array_column($data, 'count'),
                'title' => 'Bookings by Day of Week'
            ]);
            break;
            
        case 'average_booking_value':
            $stmt = $pdo->prepare("
                SELECT 
                    DATE_FORMAT(created_at, '%M %Y') as month,
                    AVG(total_price) as avg_value 
                FROM booking 
                WHERE status = 'confirmed' AND created_at >= DATE_SUB(NOW(), INTERVAL ? MONTH) 
                GROUP BY YEAR(created_at), MONTH(created_at) 
                ORDER BY created_at ASC
            ");
            $stmt->execute([intval($period)]);
            $data = $stmt->fetchAll(PDO::FETCH_ASSOC);
            
            echo json_encode([
                'labels' => array_column($data, 'month'),
                'data' => array_map('floatval', array_column($data, 'avg_value')),
                'title' => 'Average Booking Value by Month'
            ]);
            break;
            
        default:
            http_response_code(400);
            echo json_encode(['error' => 'Invalid chart type']);
    }
    
} catch (Exception $e) {
    http_response_code(500);
    echo json_encode(['error' => 'Database error: ' . $e->getMessage()]);
}
?>
