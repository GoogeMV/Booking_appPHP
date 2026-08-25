<?php
header('Content-Type: application/json');
header('Access-Control-Allow-Origin: *');
header('Access-Control-Allow-Methods: GET, POST');
header('Access-Control-Allow-Headers: Content-Type');

require_once '../config/database.php';
require_once '../config/auth.php';
require_once '../config/activity_logger.php';

$database = new Database();
$pdo = $database->getConnection();
$auth = new Auth($pdo);

// Check if user is admin
if (!$auth->isLoggedIn() || !$auth->hasRole('admin')) {
    http_response_code(401);
    echo json_encode(['error' => 'Unauthorized - Admin access required']);
    exit();
}

$action = $_GET['action'] ?? '';

try {
    switch ($action) {
        case 'export_users':
            exportUsers($pdo);
            break;
            
        case 'export_properties':
            exportProperties($pdo);
            break;
            
        case 'export_bookings':
            exportBookings($pdo);
            break;
            
        case 'import_data':
            importData($pdo);
            break;
            
        default:
            http_response_code(400);
            echo json_encode(['error' => 'Invalid action']);
    }
    
} catch (Exception $e) {
    http_response_code(500);
    echo json_encode(['error' => 'Error: ' . $e->getMessage()]);
}

function exportUsers($pdo) {
    $stmt = $pdo->query("
        SELECT u.*,
               COUNT(DISTINCT b.bid) as total_bookings,
               COUNT(DISTINCT p.pid) as total_properties,
               SUM(CASE WHEN b.status = 'confirmed' THEN b.total_price ELSE 0 END) as total_revenue
        FROM user_acc u
        LEFT JOIN booking b ON u.uid = b.uid
        LEFT JOIN property p ON u.uid = p.ownerid
        GROUP BY u.uid
        ORDER BY u.uid DESC
    ");
    $users = $stmt->fetchAll(PDO::FETCH_ASSOC);

    // Create CSV content
    $csv_content = "ID,Name,Email,Role,Status,Total Bookings,Total Properties,Total Revenue,Created At\n";

    foreach ($users as $user) {
        $csv_content .= sprintf(
            "%d,%s,%s,%s,%s,%d,%d,%.2f,%s\n",
            $user['uid'],
            escapeCsv($user['name']),
            escapeCsv($user['email']),
            $user['role'],
            $user['status'] ?? 'active',
            $user['total_bookings'],
            $user['total_properties'],
            $user['total_revenue'] ?? 0,
            $user['created_at'] ?? ''
        );
    }
    
    header('Content-Type: text/csv');
    header('Content-Disposition: attachment; filename="users_export_' . date('Y-m-d') . '.csv"');
    echo $csv_content;
    
    logActivity($_SESSION['user_id'], 'data_exported', 'Exported users data');
}

function exportProperties($pdo) {
    $stmt = $pdo->query("
        SELECT p.*, CONCAT(l.city, ', ', l.country) as location_name, u.name as owner_username,
               COUNT(DISTINCT b.bid) as total_bookings,
               SUM(CASE WHEN b.status = 'confirmed' THEN b.total_price ELSE 0 END) as total_revenue,
               AVG(r.rating) as avg_rating
        FROM property p
        JOIN location l ON p.lid = l.lid
        JOIN user_acc u ON p.ownerid = u.uid
        LEFT JOIN booking b ON p.pid = b.pid
        LEFT JOIN review r ON p.pid = r.pid
        GROUP BY p.pid
        ORDER BY p.pid DESC
    ");
    $properties = $stmt->fetchAll(PDO::FETCH_ASSOC);

    // Create CSV content
    $csv_content = "ID,Type,Description,Price,Location,Owner,Max Guests,Bedrooms,Bathrooms,Total Bookings,Total Revenue,Average Rating,Created At\n";

    foreach ($properties as $property) {
        $csv_content .= sprintf(
            "%d,%s,%s,%.2f,%s,%s,%d,%d,%d,%d,%.2f,%.1f,%s\n",
            $property['pid'],
            escapeCsv($property['type']),
            escapeCsv($property['description'] ?? ''),
            $property['price'],
            escapeCsv($property['location_name']),
            escapeCsv($property['owner_username']),
            $property['guests'],
            $property['bedrooms'],
            $property['bathrooms'],
            $property['total_bookings'],
            $property['total_revenue'] ?? 0,
            $property['avg_rating'] ?? 0,
            $property['created_at'] ?? ''
        );
    }
    
    header('Content-Type: text/csv');
    header('Content-Disposition: attachment; filename="properties_export_' . date('Y-m-d') . '.csv"');
    echo $csv_content;
    
    logActivity($_SESSION['user_id'], 'data_exported', 'Exported properties data');
}

function exportBookings($pdo) {
    $stmt = $pdo->query("
        SELECT b.*, p.type as property_name, u.name as username, CONCAT(l.city, ', ', l.country) as location_name
        FROM booking b
        JOIN property p ON b.pid = p.pid
        JOIN user_acc u ON b.uid = u.uid
        JOIN location l ON p.lid = l.lid
        ORDER BY b.created_at DESC
    ");
    $bookings = $stmt->fetchAll(PDO::FETCH_ASSOC);

    // Create CSV content
    $csv_content = "ID,Property,Location,Guest,Check In,Check Out,Guests,Total Price,Status,Created At\n";

    foreach ($bookings as $booking) {
        $csv_content .= sprintf(
            "%d,%s,%s,%s,%s,%s,%d,%.2f,%s,%s\n",
            $booking['bid'],
            escapeCsv($booking['property_name']),
            escapeCsv($booking['location_name']),
            escapeCsv($booking['username']),
            $booking['checkin'],
            $booking['checkout'],
            $booking['guests'],
            $booking['total_price'],
            $booking['status'],
            $booking['created_at'] ?? ''
        );
    }
    
    header('Content-Type: text/csv');
    header('Content-Disposition: attachment; filename="bookings_export_' . date('Y-m-d') . '.csv"');
    echo $csv_content;
    
    logActivity($_SESSION['user_id'], 'data_exported', 'Exported bookings data');
}

function importData($pdo) {
    if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
        throw new Exception('POST method required for import');
    }
    
    if (!isset($_FILES['import_file']) || $_FILES['import_file']['error'] !== UPLOAD_ERR_OK) {
        throw new Exception('No file uploaded or upload error');
    }
    
    $file_path = $_FILES['import_file']['tmp_name'];
    $file_info = pathinfo($_FILES['import_file']['name']);
    $file_extension = strtolower($file_info['extension']);
    
    if (!in_array($file_extension, ['csv', 'xls', 'xlsx'])) {
        throw new Exception('Invalid file format. Only CSV, XLS, and XLSX files are allowed');
    }
    
    $import_type = $_POST['import_type'] ?? '';
    
    if ($file_extension === 'csv') {
        $result = importCSV($pdo, $file_path, $import_type);
    } else {
        // For XLS/XLSX files, convert to CSV first (simplified approach)
        // In production, use libraries like PhpSpreadsheet
        throw new Exception('XLS/XLSX import not implemented in this demo. Please use CSV format.');
    }
    
    logActivity($_SESSION['user_id'], 'data_imported', "Imported $import_type data from file");
    
    echo json_encode($result);
}

function importCSV($pdo, $file_path, $import_type) {
    $handle = fopen($file_path, 'r');
    if (!$handle) {
        throw new Exception('Could not open CSV file');
    }
    
    $header = fgetcsv($handle);
    $imported = 0;
    $errors = [];
    
    switch ($import_type) {
        case 'locations':
            // Expected columns: country,region,city,address
            while (($data = fgetcsv($handle)) !== FALSE) {
                if (count($data) >= 4) {
                    try {
                        $stmt = $pdo->prepare("INSERT INTO location (country, region, city, address) VALUES (?, ?, ?, ?)");
                        $stmt->execute([$data[0], $data[1], $data[2], $data[3]]);
                        if ($stmt->rowCount() > 0) {
                            $imported++;
                        }
                    } catch (Exception $e) {
                        $errors[] = "Row " . ($imported + count($errors) + 2) . ": " . $e->getMessage();
                    }
                }
            }
            break;

        case 'users':
            // Expected columns: name,email,password,role
            while (($data = fgetcsv($handle)) !== FALSE) {
                if (count($data) >= 3) {
                    try {
                        // Check if user already exists
                        $checkStmt = $pdo->prepare("SELECT uid FROM user_acc WHERE email = ?");
                        $checkStmt->execute([$data[1]]);
                        if ($checkStmt->fetch()) {
                            continue; // Skip existing users
                        }

                        $role = in_array($data[3] ?? '', ['client', 'host', 'admin'], true) ? $data[3] : 'client';
                        $stmt = $pdo->prepare("
                            INSERT INTO user_acc (name, email, password, role)
                            VALUES (?, ?, ?, ?)
                        ");
                        $stmt->execute([
                            $data[0], // name
                            $data[1], // email
                            password_hash($data[2] ?? 'defaultpass123', PASSWORD_DEFAULT), // password
                            $role
                        ]);
                        $imported++;
                    } catch (Exception $e) {
                        $errors[] = "Row " . ($imported + count($errors) + 2) . ": " . $e->getMessage();
                    }
                }
            }
            break;

        default:
            throw new Exception('Invalid import type');
    }
    
    fclose($handle);
    
    return [
        'success' => true,
        'imported' => $imported,
        'errors' => $errors,
        'message' => "Imported $imported records successfully"
    ];
}

function escapeCsv($value) {
    if (strpos($value, ',') !== false || strpos($value, '"') !== false || strpos($value, "\n") !== false) {
        return '"' . str_replace('"', '""', $value) . '"';
    }
    return $value;
}
?>
