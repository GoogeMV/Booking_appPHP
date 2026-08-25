<?php
require_once '../config/database.php';
require_once '../config/auth.php';
require_once '../config/activity_logger.php';

// Simple HTML to PDF conversion using built-in functionality
// For production, consider libraries like TCPDF, mPDF, or DomPDF

$database = new Database();
$pdo = $database->getConnection();
$auth = new Auth($pdo);

// Check if user is admin
if (!$auth->isLoggedIn() || !$auth->hasRole('admin')) {
    http_response_code(401);
    echo json_encode(['error' => 'Unauthorized']);
    exit();
}

$report_type = $_GET['type'] ?? 'bookings';
$date_from = $_GET['date_from'] ?? date('Y-m-01');
$date_to = $_GET['date_to'] ?? date('Y-m-t');

function generatePDFContent($pdo, $report_type, $date_from, $date_to) {
    $html = '<!DOCTYPE html>
    <html>
    <head>
        <meta charset="UTF-8">
        <title>' . ucfirst($report_type) . ' Report</title>
        <style>
            body { font-family: Arial, sans-serif; margin: 20px; }
            .header { text-align: center; border-bottom: 2px solid #333; padding-bottom: 20px; margin-bottom: 30px; }
            .header h1 { color: #333; margin: 0; }
            .header p { color: #666; margin: 10px 0 0 0; }
            table { width: 100%; border-collapse: collapse; margin: 20px 0; }
            th, td { border: 1px solid #ddd; padding: 12px; text-align: left; }
            th { background-color: #f2f2f2; font-weight: bold; }
            tr:nth-child(even) { background-color: #f9f9f9; }
            .summary { background: #e9ecef; padding: 15px; border-radius: 5px; margin: 20px 0; }
            .summary h3 { margin-top: 0; color: #495057; }
            .footer { text-align: center; margin-top: 30px; padding-top: 20px; border-top: 1px solid #ddd; color: #666; }
        </style>
    </head>
    <body>';
    
    $html .= '<div class="header">';
    $html .= '<h1>' . ucfirst($report_type) . ' Report</h1>';
    $html .= '<p>Generated on: ' . date('F j, Y g:i A') . '</p>';
    $html .= '<p>Period: ' . date('F j, Y', strtotime($date_from)) . ' - ' . date('F j, Y', strtotime($date_to)) . '</p>';
    $html .= '</div>';
    
    // Generate summary statistics
    $summary_stats = generateSummaryStats($pdo, $report_type, $date_from, $date_to);
    if (!empty($summary_stats)) {
        $html .= '<div class="summary">';
        $html .= '<h3>Summary Statistics</h3>';
        foreach ($summary_stats as $key => $value) {
            $html .= '<p><strong>' . ucwords(str_replace('_', ' ', $key)) . ':</strong> ' . 
                    (is_numeric($value) ? number_format($value, 2) : $value) . '</p>';
        }
        $html .= '</div>';
    }
    
    // Generate report data
    $report_data = generateReportData($pdo, $report_type, $date_from, $date_to);
    
    if (!empty($report_data)) {
        $html .= '<table>';
        $html .= generateTableHeaders($report_type);
        $html .= '<tbody>';
        
        foreach ($report_data as $row) {
            $html .= '<tr>';
            $html .= generateTableRow($row, $report_type);
            $html .= '</tr>';
        }
        
        $html .= '</tbody></table>';
    } else {
        $html .= '<p style="text-align: center; color: #666; margin: 40px 0;">No data found for the selected period.</p>';
    }
    
    $html .= '<div class="footer">';
    $html .= '<p>&copy; ' . date('Y') . ' BookingApp - All rights reserved</p>';
    $html .= '</div>';
    
    $html .= '</body></html>';
    
    return $html;
}

function generateSummaryStats($pdo, $report_type, $date_from, $date_to) {
    $stats = [];
    
    try {
        switch ($report_type) {
            case 'bookings':
                $stmt = $pdo->prepare("
                    SELECT 
                        COUNT(*) as total_bookings,
                        COUNT(CASE WHEN status = 'confirmed' THEN 1 END) as confirmed_bookings,
                        COUNT(CASE WHEN status = 'pending' THEN 1 END) as pending_bookings,
                        COUNT(CASE WHEN status = 'cancelled' THEN 1 END) as cancelled_bookings,
                        SUM(CASE WHEN status = 'confirmed' THEN total_price ELSE 0 END) as total_revenue,
                        AVG(CASE WHEN status = 'confirmed' THEN total_price ELSE NULL END) as avg_booking_value
                    FROM booking 
                    WHERE checkin BETWEEN ? AND ?
                ");
                $stmt->execute([$date_from, $date_to]);
                $stats = $stmt->fetch(PDO::FETCH_ASSOC);
                $stats['total_revenue'] = '$' . number_format($stats['total_revenue'] ?? 0, 2);
                $stats['avg_booking_value'] = '$' . number_format($stats['avg_booking_value'] ?? 0, 2);
                break;
                
            case 'properties':
                $stmt = $pdo->prepare("
                    SELECT 
                        COUNT(DISTINCT p.pid) as total_properties,
                        COUNT(DISTINCT b.bid) as total_bookings,
                        SUM(CASE WHEN b.status = 'confirmed' THEN b.total_price ELSE 0 END) as total_revenue,
                        AVG(p.price) as avg_property_price
                    FROM property p
                    LEFT JOIN booking b ON p.pid = b.pid AND b.checkin BETWEEN ? AND ?
                    WHERE p.created_at <= ?
                ");
                $stmt->execute([$date_from, $date_to, $date_to]);
                $stats = $stmt->fetch(PDO::FETCH_ASSOC);
                $stats['total_revenue'] = '$' . number_format($stats['total_revenue'] ?? 0, 2);
                $stats['avg_property_price'] = '$' . number_format($stats['avg_property_price'] ?? 0, 2);
                break;
                
            case 'users':
                $stmt = $pdo->prepare("
                    SELECT 
                        COUNT(*) as total_users,
                        COUNT(CASE WHEN role = 'client' THEN 1 END) as clients,
                        COUNT(CASE WHEN role = 'host' THEN 1 END) as hosts,
                        COUNT(CASE WHEN role = 'admin' THEN 1 END) as admins
                    FROM user_acc 
                    WHERE created_at BETWEEN ? AND ?
                ");
                $stmt->execute([$date_from, $date_to]);
                $stats = $stmt->fetch(PDO::FETCH_ASSOC);
                break;
        }
    } catch (Exception $e) {
        error_log("Error generating summary stats: " . $e->getMessage());
    }
    
    return $stats;
}

function generateReportData($pdo, $report_type, $date_from, $date_to) {
    $data = [];
    
    try {
        switch ($report_type) {
            case 'bookings':
                $stmt = $pdo->prepare("
                    SELECT b.bid, b.checkin, b.checkout, b.guests, b.total_price, b.status,
                           p.type as property_type, l.city, l.country,
                           u.name as guest_name, u.email as guest_email
                    FROM booking b
                    JOIN property p ON b.pid = p.pid
                    JOIN location l ON p.lid = l.lid
                    JOIN user_acc u ON b.uid = u.uid
                    WHERE b.checkin BETWEEN ? AND ?
                    ORDER BY b.checkin DESC
                ");
                $stmt->execute([$date_from, $date_to]);
                $data = $stmt->fetchAll(PDO::FETCH_ASSOC);
                break;
                
            case 'properties':
                $stmt = $pdo->prepare("
                    SELECT p.pid, p.type, p.price, p.guests, l.city, l.country,
                           u.name as owner_name,
                           COUNT(b.bid) as booking_count,
                           SUM(CASE WHEN b.status = 'confirmed' THEN b.total_price ELSE 0 END) as revenue,
                           AVG(r.rating) as avg_rating
                    FROM property p
                    JOIN location l ON p.lid = l.lid
                    JOIN user_acc u ON p.ownerid = u.uid
                    LEFT JOIN booking b ON p.pid = b.pid AND b.checkin BETWEEN ? AND ?
                    LEFT JOIN review r ON p.pid = r.pid
                    WHERE p.created_at <= ?
                    GROUP BY p.pid
                    ORDER BY p.type, l.city
                ");
                $stmt->execute([$date_from, $date_to, $date_to]);
                $data = $stmt->fetchAll(PDO::FETCH_ASSOC);
                break;
                
            case 'users':
                $stmt = $pdo->prepare("
                    SELECT u.uid, u.name, u.email, u.role,
                           COUNT(DISTINCT b.bid) as total_bookings,
                           COUNT(DISTINCT p.pid) as total_properties,
                           SUM(CASE WHEN b.status = 'confirmed' THEN b.total_price ELSE 0 END) as total_spent
                    FROM user_acc u
                    LEFT JOIN booking b ON u.uid = b.uid
                    LEFT JOIN property p ON u.uid = p.ownerid
                    WHERE u.created_at BETWEEN ? AND ?
                    GROUP BY u.uid
                    ORDER BY u.role, u.name
                ");
                $stmt->execute([$date_from, $date_to]);
                $data = $stmt->fetchAll(PDO::FETCH_ASSOC);
                break;
        }
    } catch (Exception $e) {
        error_log("Error generating report data: " . $e->getMessage());
    }
    
    return $data;
}

function generateTableHeaders($report_type) {
    $headers = '';
    
    switch ($report_type) {
        case 'bookings':
            $headers = '<thead><tr>
                <th>Booking ID</th>
                <th>Property Type</th>
                <th>Guest</th>
                <th>Location</th>
                <th>Check-in</th>
                <th>Check-out</th>
                <th>Guests</th>
                <th>Total Price</th>
                <th>Status</th>
            </tr></thead>';
            break;
            
        case 'properties':
            $headers = '<thead><tr>
                <th>Property ID</th>
                <th>Type</th>
                <th>Location</th>
                <th>Owner</th>
                <th>Price/Night</th>
                <th>Max Guests</th>
                <th>Bookings</th>
                <th>Revenue</th>
                <th>Rating</th>
            </tr></thead>';
            break;
            
        case 'users':
            $headers = '<thead><tr>
                <th>User ID</th>
                <th>Name</th>
                <th>Email</th>
                <th>Role</th>
                <th>Total Bookings</th>
                <th>Properties Owned</th>
                <th>Total Spent</th>
            </tr></thead>';
            break;
    }
    
    return $headers;
}

function generateTableRow($row, $report_type) {
    $html = '';
    
    switch ($report_type) {
        case 'bookings':
            $html = '<td>' . $row['bid'] . '</td>';
            $html .= '<td>' . htmlspecialchars($row['property_type']) . '</td>';
            $html .= '<td>' . htmlspecialchars($row['guest_name']) . '</td>';
            $html .= '<td>' . htmlspecialchars($row['city'] . ', ' . $row['country']) . '</td>';
            $html .= '<td>' . date('M j, Y', strtotime($row['checkin'])) . '</td>';
            $html .= '<td>' . date('M j, Y', strtotime($row['checkout'])) . '</td>';
            $html .= '<td>' . $row['guests'] . '</td>';
            $html .= '<td>$' . number_format($row['total_price'], 2) . '</td>';
            $html .= '<td>' . ucfirst($row['status']) . '</td>';
            break;
            
        case 'properties':
            $html = '<td>' . $row['pid'] . '</td>';
            $html .= '<td>' . htmlspecialchars($row['type']) . '</td>';
            $html .= '<td>' . htmlspecialchars($row['city'] . ', ' . $row['country']) . '</td>';
            $html .= '<td>' . htmlspecialchars($row['owner_name']) . '</td>';
            $html .= '<td>$' . number_format($row['price'], 2) . '</td>';
            $html .= '<td>' . $row['guests'] . '</td>';
            $html .= '<td>' . $row['booking_count'] . '</td>';
            $html .= '<td>$' . number_format($row['revenue'] ?? 0, 2) . '</td>';
            $html .= '<td>' . ($row['avg_rating'] ? number_format($row['avg_rating'], 1) . '/5' : 'N/A') . '</td>';
            break;
            
        case 'users':
            $html = '<td>' . $row['uid'] . '</td>';
            $html .= '<td>' . htmlspecialchars($row['name']) . '</td>';
            $html .= '<td>' . htmlspecialchars($row['email']) . '</td>';
            $html .= '<td>' . ucfirst($row['role']) . '</td>';
            $html .= '<td>' . $row['total_bookings'] . '</td>';
            $html .= '<td>' . $row['total_properties'] . '</td>';
            $html .= '<td>$' . number_format($row['total_spent'] ?? 0, 2) . '</td>';
            break;
    }
    
    return $html;
}

// Generate and output PDF
try {
    $html_content = generatePDFContent($pdo, $report_type, $date_from, $date_to);
    
    // Set headers for PDF download
    header('Content-Type: application/pdf');
    header('Content-Disposition: attachment; filename="' . $report_type . '_report_' . date('Y-m-d') . '.pdf"');
    header('Cache-Control: private, max-age=0, must-revalidate');
    header('Pragma: public');
    
    // For demonstration purposes, we'll output HTML with PDF headers
    // In production, use a proper PDF library like TCPDF, mPDF, or DomPDF
    echo $html_content;
    
    // Log the export activity
    if (function_exists('logActivity')) {
        logActivity($_SESSION['user_id'], 'pdf_export', "Exported $report_type report as PDF");
    }
    
} catch (Exception $e) {
    http_response_code(500);
    header('Content-Type: application/json');
    echo json_encode(['error' => 'Failed to generate PDF: ' . $e->getMessage()]);
}
?>
