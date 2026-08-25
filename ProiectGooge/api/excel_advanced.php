<?php
/**
 * Enhanced Excel Export/Import System
 * Provides robust Excel file handling with PhpSpreadsheet
 * Note: This requires PhpSpreadsheet library to be installed via Composer
 * For demo purposes, includes fallback CSV functionality
 */

require_once '../config/database.php';
require_once '../config/auth.php';
require_once '../config/security.php';
require_once '../config/activity_logger.php';

$database = new Database();
$pdo = $database->getConnection();
$auth = new Auth($pdo);

// Check if user is admin
if (!$auth->isLoggedIn() || !$auth->hasRole('admin')) {
    http_response_code(401);
    echo json_encode(['error' => 'Unauthorized access']);
    exit();
}

// Verify CSRF token for POST requests
if ($_SERVER['REQUEST_METHOD'] === 'POST' && !verify_csrf()) {
    http_response_code(403);
    echo json_encode(['error' => 'CSRF token verification failed']);
    exit();
}

$action = sanitize($_GET['action'] ?? '', 'alphanumeric');

try {
    switch ($action) {
        case 'export_excel':
            exportToExcel($pdo);
            break;
            
        case 'import_excel':
            importFromExcel($pdo);
            break;
            
        case 'export_csv_advanced':
            exportToCSVAdvanced($pdo);
            break;
            
        case 'get_template':
            downloadTemplate();
            break;
            
        default:
            http_response_code(400);
            echo json_encode(['error' => 'Invalid action specified']);
    }
} catch (Exception $e) {
    http_response_code(500);
    Security::logSecurityEvent('excel_operation_error', $e->getMessage(), 'ERROR');
    echo json_encode(['error' => 'Operation failed: ' . $e->getMessage()]);
}

/**
 * Export data to Excel format
 * Fallback to enhanced CSV if PhpSpreadsheet is not available
 */
function exportToExcel($pdo) {
    $type = sanitize($_GET['type'] ?? 'users', 'alphanumeric');
    $format = sanitize($_GET['format'] ?? 'xlsx', 'alphanumeric');
    
    // Check if PhpSpreadsheet is available
    if (class_exists('PhpOffice\\PhpSpreadsheet\\Spreadsheet')) {
        exportWithPhpSpreadsheet($pdo, $type, $format);
    } else {
        // Fallback to enhanced CSV
        exportToCSVAdvanced($pdo);
    }
}

/**
 * Export using PhpSpreadsheet library
 */
function exportWithPhpSpreadsheet($pdo, $type, $format) {
    $spreadsheet = new \PhpOffice\PhpSpreadsheet\Spreadsheet();
    $sheet = $spreadsheet->getActiveSheet();
    
    // Set document properties
    $spreadsheet->getProperties()
        ->setCreator('BookingApp')
        ->setTitle(ucfirst($type) . ' Export')
        ->setSubject('Data Export')
        ->setDescription('Exported data from BookingApp')
        ->setKeywords('booking data export')
        ->setCategory('Data Export');
    
    $data = getExportData($pdo, $type);
    $headers = getExportHeaders($type);
    
    // Set headers
    $col = 1;
    foreach ($headers as $header) {
        $sheet->setCellValueByColumnAndRow($col, 1, $header);
        $sheet->getStyleByColumnAndRow($col, 1)->getFont()->setBold(true);
        $sheet->getColumnDimensionByColumn($col)->setAutoSize(true);
        $col++;
    }
    
    // Set data
    $row = 2;
    foreach ($data as $record) {
        $col = 1;
        foreach ($record as $value) {
            $sheet->setCellValueByColumnAndRow($col, $row, $value);
            $col++;
        }
        $row++;
    }
    
    // Apply styling
    $headerRange = 'A1:' . \PhpOffice\PhpSpreadsheet\Cell\Coordinate::stringFromColumnIndex(count($headers)) . '1';
    $sheet->getStyle($headerRange)->getFill()
        ->setFillType(\PhpOffice\PhpSpreadsheet\Style\Fill::FILL_SOLID)
        ->getStartColor()->setARGB('FFE0E0E0');
    
    // Set writer based on format
    if ($format === 'xlsx') {
        $writer = new \PhpOffice\PhpSpreadsheet\Writer\Xlsx($spreadsheet);
        $contentType = 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet';
        $extension = 'xlsx';
    } else {
        $writer = new \PhpOffice\PhpSpreadsheet\Writer\Xls($spreadsheet);
        $contentType = 'application/vnd.ms-excel';
        $extension = 'xls';
    }
    
    $filename = $type . '_export_' . date('Y-m-d_H-i-s') . '.' . $extension;
    
    header('Content-Type: ' . $contentType);
    header('Content-Disposition: attachment; filename="' . $filename . '"');
    header('Cache-Control: max-age=0');
    
    $writer->save('php://output');
    
    // Log activity
    logActivity($_SESSION['user_id'], 'data_exported', "Exported $type data to Excel");
    Security::logSecurityEvent('excel_export', "Type: $type, Format: $format", 'INFO');
}

/**
 * Enhanced CSV export with better formatting
 */
function exportToCSVAdvanced($pdo) {
    $type = sanitize($_GET['type'] ?? 'users', 'alphanumeric');
    
    $data = getExportData($pdo, $type);
    $headers = getExportHeaders($type);
    
    $filename = $type . '_export_' . date('Y-m-d_H-i-s') . '.csv';
    
    header('Content-Type: text/csv; charset=utf-8');
    header('Content-Disposition: attachment; filename="' . $filename . '"');
    header('Cache-Control: max-age=0');
    
    $output = fopen('php://output', 'w');
    
    // Add BOM for proper UTF-8 encoding in Excel
    fputs($output, "\xEF\xBB\xBF");
    
    // Write headers
    fputcsv($output, $headers);
    
    // Write data
    foreach ($data as $record) {
        fputcsv($output, $record);
    }
    
    fclose($output);
    
    // Log activity
    logActivity($_SESSION['user_id'], 'data_exported', "Exported $type data to CSV");
    Security::logSecurityEvent('csv_export', "Type: $type", 'INFO');
}

/**
 * Import data from Excel file
 */
function importFromExcel($pdo) {
    if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
        throw new Exception('POST method required');
    }
    
    if (!isset($_FILES['import_file'])) {
        throw new Exception('No file uploaded');
    }
    
    $file = $_FILES['import_file'];
    $type = sanitize($_POST['import_type'] ?? '', 'alphanumeric');
    
    // Validate file upload
    $allowedTypes = [
        'application/vnd.ms-excel',
        'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
        'text/csv',
        'application/csv'
    ];
    
    $validationErrors = Security::validateFileUpload($file, $allowedTypes, 10485760); // 10MB
    if (!empty($validationErrors)) {
        throw new Exception('File validation failed: ' . implode(', ', $validationErrors));
    }
    
    $fileExtension = strtolower(pathinfo($file['name'], PATHINFO_EXTENSION));
    
    if (in_array($fileExtension, ['xlsx', 'xls']) && class_exists('PhpOffice\\PhpSpreadsheet\\IOFactory')) {
        $result = importExcelFile($pdo, $file['tmp_name'], $type);
    } elseif ($fileExtension === 'csv') {
        $result = importCSVFile($pdo, $file['tmp_name'], $type);
    } else {
        throw new Exception('Unsupported file format or PhpSpreadsheet library not available');
    }
    
    // Log activity
    logActivity($_SESSION['user_id'], 'data_imported', "Imported $type data from Excel/CSV");
    Security::logSecurityEvent('excel_import', "Type: $type, Records: " . $result['imported'], 'INFO');
    
    echo json_encode($result);
}

/**
 * Import Excel file using PhpSpreadsheet
 */
function importExcelFile($pdo, $filePath, $type) {
    $reader = \PhpOffice\PhpSpreadsheet\IOFactory::createReaderForFile($filePath);
    $reader->setReadDataOnly(true);
    $spreadsheet = $reader->load($filePath);
    $worksheet = $spreadsheet->getActiveSheet();
    
    $highestRow = $worksheet->getHighestRow();
    $highestColumn = $worksheet->getHighestColumn();
    $highestColumnIndex = \PhpOffice\PhpSpreadsheet\Cell\Coordinate::columnIndexFromString($highestColumn);
    
    $imported = 0;
    $errors = [];
    
    // Skip header row, start from row 2
    for ($row = 2; $row <= $highestRow; $row++) {
        $rowData = [];
        for ($col = 1; $col <= $highestColumnIndex; $col++) {
            $cellValue = $worksheet->getCellByColumnAndRow($col, $row)->getValue();
            $rowData[] = $cellValue;
        }
        
        try {
            if (importDataRow($pdo, $rowData, $type)) {
                $imported++;
            }
        } catch (Exception $e) {
            $errors[] = "Row $row: " . $e->getMessage();
        }
    }
    
    return [
        'success' => true,
        'imported' => $imported,
        'errors' => $errors,
        'total_rows' => $highestRow - 1
    ];
}

/**
 * Import CSV file with enhanced validation
 */
function importCSVFile($pdo, $filePath, $type) {
    $handle = fopen($filePath, 'r');
    if (!$handle) {
        throw new Exception('Could not open CSV file');
    }
    
    // Skip header row
    $header = fgetcsv($handle);
    
    $imported = 0;
    $errors = [];
    $rowNumber = 1;
    
    while (($data = fgetcsv($handle)) !== FALSE) {
        $rowNumber++;
        
        try {
            if (importDataRow($pdo, $data, $type)) {
                $imported++;
            }
        } catch (Exception $e) {
            $errors[] = "Row $rowNumber: " . $e->getMessage();
        }
    }
    
    fclose($handle);
    
    return [
        'success' => true,
        'imported' => $imported,
        'errors' => $errors,
        'total_rows' => $rowNumber - 1
    ];
}

/**
 * Import a single data row
 */
function importDataRow($pdo, $data, $type) {
    // Validate and sanitize data
    $data = array_map(function($value) {
        return sanitize($value, 'string');
    }, $data);
    
    switch ($type) {
        case 'users':
            return importUserRow($pdo, $data);
        case 'locations':
            return importLocationRow($pdo, $data);
        default:
            throw new Exception('Invalid import type');
    }
}

/**
 * Import user row
 */
function importUserRow($pdo, $data) {
    if (count($data) < 3) {
        throw new Exception('Insufficient data columns');
    }

    // Expected columns: name,email,password,role
    $validation = validate_input([
        'name' => $data[0],
        'email' => $data[1],
        'password' => $data[2],
        'role' => $data[3] ?? 'client'
    ], [
        'name' => ['required' => true, 'min_length' => 3, 'max_length' => 100],
        'email' => ['required' => true, 'type' => 'email'],
        'password' => ['required' => true, 'min_length' => 6],
        'role' => ['pattern' => '/^(client|host|admin)$/']
    ]);

    if (!empty($validation)) {
        throw new Exception('Validation failed: ' . implode(', ', $validation));
    }

    // Check if user already exists
    $stmt = $pdo->prepare("SELECT uid FROM user_acc WHERE email = ?");
    $stmt->execute([$data[1]]);
    if ($stmt->fetch()) {
        return false; // Skip existing users
    }

    $stmt = $pdo->prepare("
        INSERT INTO user_acc (name, email, password, role)
        VALUES (?, ?, ?, ?)
    ");

    return $stmt->execute([
        $data[0],
        $data[1],
        password_hash($data[2], PASSWORD_DEFAULT),
        $data[3] ?? 'client'
    ]);
}

/**
 * Import location row (columns: country,region,city,address)
 */
function importLocationRow($pdo, $data) {
    if (count($data) < 4) {
        throw new Exception('Insufficient data columns');
    }

    $stmt = $pdo->prepare("INSERT INTO location (country, region, city, address) VALUES (?, ?, ?, ?)");
    return $stmt->execute([$data[0], $data[1], $data[2], $data[3]]);
}

/**
 * Get export data based on type
 */
function getExportData($pdo, $type) {
    switch ($type) {
        case 'users':
            $stmt = $pdo->query("
                SELECT u.uid, u.name, u.email, u.role, u.status, u.created_at,
                       COUNT(DISTINCT b.bid) as total_bookings,
                       COUNT(DISTINCT p.pid) as total_properties,
                       COALESCE(SUM(CASE WHEN b.status = 'confirmed' THEN b.total_price ELSE 0 END), 0) as total_revenue
                FROM user_acc u
                LEFT JOIN booking b ON u.uid = b.uid
                LEFT JOIN property p ON u.uid = p.ownerid
                GROUP BY u.uid
                ORDER BY u.uid DESC
            ");
            break;

        case 'properties':
            $stmt = $pdo->query("
                SELECT p.pid, p.type, p.description, p.price, p.guests, p.bedrooms, p.bathrooms,
                       CONCAT(l.city, ', ', l.country) as location, u.name as owner, p.status, p.created_at,
                       COUNT(DISTINCT b.bid) as total_bookings,
                       COALESCE(SUM(CASE WHEN b.status = 'confirmed' THEN b.total_price ELSE 0 END), 0) as total_revenue,
                       COALESCE(AVG(r.rating), 0) as avg_rating
                FROM property p
                JOIN location l ON p.lid = l.lid
                JOIN user_acc u ON p.ownerid = u.uid
                LEFT JOIN booking b ON p.pid = b.pid
                LEFT JOIN review r ON p.pid = r.pid
                GROUP BY p.pid
                ORDER BY p.pid DESC
            ");
            break;

        case 'bookings':
            $stmt = $pdo->query("
                SELECT b.bid, p.type as property, CONCAT(l.city, ', ', l.country) as location, u.name as guest,
                       b.checkin, b.checkout, b.guests, b.total_price, b.status, b.created_at
                FROM booking b
                JOIN property p ON b.pid = p.pid
                JOIN location l ON p.lid = l.lid
                JOIN user_acc u ON b.uid = u.uid
                ORDER BY b.created_at DESC
            ");
            break;

        default:
            throw new Exception('Invalid export type');
    }
    
    return $stmt->fetchAll(PDO::FETCH_NUM);
}

/**
 * Get export headers based on type
 */
function getExportHeaders($type) {
    switch ($type) {
        case 'users':
            return ['ID', 'Name', 'Email', 'Role', 'Status', 'Created At', 'Total Bookings', 'Total Properties', 'Total Revenue'];
        case 'properties':
            return ['ID', 'Type', 'Description', 'Price', 'Max Guests', 'Bedrooms', 'Bathrooms', 'Location', 'Owner', 'Status', 'Created At', 'Total Bookings', 'Total Revenue', 'Average Rating'];
        case 'bookings':
            return ['ID', 'Property', 'Location', 'Guest', 'Check In', 'Check Out', 'Guests', 'Total Price', 'Status', 'Created At'];
        default:
            return [];
    }
}

/**
 * Download Excel template
 */
function downloadTemplate() {
    $type = sanitize($_GET['type'] ?? 'users', 'alphanumeric');
    
    $templates = [
        'users' => [
            'headers' => ['name', 'email', 'password', 'role'],
            'sample' => ['John Doe', 'john@example.com', 'password123', 'client']
        ],
        'locations' => [
            'headers' => ['country', 'region', 'city', 'address'],
            'sample' => ['Romania', 'Brasov', 'Brasov', 'Strada Lunga 12']
        ]
    ];
    
    if (!isset($templates[$type])) {
        throw new Exception('Invalid template type');
    }
    
    $template = $templates[$type];
    $filename = $type . '_template.csv';
    
    header('Content-Type: text/csv; charset=utf-8');
    header('Content-Disposition: attachment; filename="' . $filename . '"');
    header('Cache-Control: max-age=0');
    
    $output = fopen('php://output', 'w');
    
    // Add BOM for UTF-8
    fputs($output, "\xEF\xBB\xBF");
    
    // Write headers
    fputcsv($output, $template['headers']);
    
    // Write sample data
    fputcsv($output, $template['sample']);
    
    fclose($output);
}
?>
