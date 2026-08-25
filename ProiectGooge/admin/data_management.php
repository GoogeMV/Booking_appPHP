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

// Handle file upload for import
if ($_SERVER['REQUEST_METHOD'] == 'POST' && isset($_POST['import_action'])) {
    if (isset($_FILES['import_file']) && $_FILES['import_file']['error'] == 0) {
        $import_type = $_POST['import_type'];
        $file_path = $_FILES['import_file']['tmp_name'];
        $file_info = pathinfo($_FILES['import_file']['name']);
        $file_extension = strtolower($file_info['extension']);
        
        if ($file_extension === 'csv') {
            try {
                $result = importCSVData($pdo, $file_path, $import_type);
                $message = "Import successful: {$result['imported']} records imported";
                if (!empty($result['errors'])) {
                    $message .= ". Errors: " . implode(', ', array_slice($result['errors'], 0, 3));
                }
                logActivity($_SESSION['user_id'], 'data_imported', "Imported $import_type data");
            } catch (Exception $e) {
                $error = "Import failed: " . $e->getMessage();
            }
        } else {
            $error = "Please upload a CSV file";
        }
    } else {
        $error = "Please select a file to upload";
    }
}

function importCSVData($pdo, $file_path, $import_type) {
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
                if (count($data) >= 4 && !empty($data[0])) {
                    try {
                        $stmt = $pdo->prepare("INSERT INTO location (country, region, city, address) VALUES (?, ?, ?, ?)");
                        $stmt->execute([trim($data[0]), trim($data[1]), trim($data[2]), trim($data[3])]);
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
            while (($data = fgetcsv($handle)) !== FALSE) {
                if (count($data) >= 3 && !empty($data[0]) && !empty($data[1])) {
                    try {
                        // Check if user already exists (columns: name,email,password,role)
                        $checkStmt = $pdo->prepare("SELECT uid FROM user_acc WHERE email = ?");
                        $checkStmt->execute([trim($data[1])]);
                        if ($checkStmt->fetch()) {
                            continue; // Skip existing users
                        }

                        $stmt = $pdo->prepare("
                            INSERT INTO user_acc (name, email, password, role)
                            VALUES (?, ?, ?, ?)
                        ");
                        $stmt->execute([
                            trim($data[0]), // name
                            trim($data[1]), // email
                            password_hash(trim($data[2]) ?: 'defaultpass123', PASSWORD_DEFAULT), // password
                            in_array(trim($data[3] ?? ''), ['client', 'host', 'admin']) ? trim($data[3]) : 'client' // role
                        ]);
                        $imported++;
                    } catch (Exception $e) {
                        $errors[] = "Row " . ($imported + count($errors) + 2) . ": " . $e->getMessage();
                    }
                }
            }
            break;
    }
    
    fclose($handle);
    
    return [
        'imported' => $imported,
        'errors' => $errors
    ];
}

// Get some statistics for display
$stats = [];
$stats['users'] = $pdo->query("SELECT COUNT(*) FROM user_acc")->fetchColumn();
$stats['properties'] = $pdo->query("SELECT COUNT(*) FROM property")->fetchColumn();
$stats['bookings'] = $pdo->query("SELECT COUNT(*) FROM booking")->fetchColumn();
$stats['locations'] = $pdo->query("SELECT COUNT(*) FROM location")->fetchColumn();
$stats['features'] = $pdo->query("SELECT COUNT(*) FROM features")->fetchColumn();
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Data Management - Admin</title>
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
                <a class="nav-link" href="users.php">Users</a>
                <a class="nav-link" href="properties.php">Properties</a>
                <a class="nav-link" href="bookings.php">Bookings</a>
                <a class="nav-link" href="../reports.php">Reports</a>
                <a class="nav-link" href="../logout.php">Logout</a>
            </div>
        </div>
    </nav>

    <div class="container-fluid mt-4">
        <h2><i class="fas fa-database"></i> Data Management</h2>
        
        <?php if ($message): ?>
            <div class="alert alert-success"><?php echo htmlspecialchars($message); ?></div>
        <?php endif; ?>
        
        <?php if ($error): ?>
            <div class="alert alert-danger"><?php echo htmlspecialchars($error); ?></div>
        <?php endif; ?>

        <div class="row">
            <!-- Export Section -->
            <div class="col-md-6">
                <div class="card">
                    <div class="card-header bg-success text-white">
                        <h5><i class="fas fa-download"></i> Export Data</h5>
                    </div>
                    <div class="card-body">
                        <p>Export data to CSV format for backup or analysis:</p>
                        
                        <div class="d-grid gap-2">
                            <a href="../api/import_export.php?action=export_users" class="btn btn-outline-success">
                                <i class="fas fa-users"></i> Export Users (<?php echo $stats['users']; ?> records)
                            </a>
                            <a href="../api/import_export.php?action=export_properties" class="btn btn-outline-success">
                                <i class="fas fa-home"></i> Export Properties (<?php echo $stats['properties']; ?> records)
                            </a>
                            <a href="../api/import_export.php?action=export_bookings" class="btn btn-outline-success">
                                <i class="fas fa-calendar"></i> Export Bookings (<?php echo $stats['bookings']; ?> records)
                            </a>
                        </div>
                    </div>
                </div>
            </div>

            <!-- Import Section -->
            <div class="col-md-6">
                <div class="card">
                    <div class="card-header bg-primary text-white">
                        <h5><i class="fas fa-upload"></i> Import Data</h5>
                    </div>
                    <div class="card-body">
                        <form method="POST" enctype="multipart/form-data">
                            <input type="hidden" name="import_action" value="1">
                            
                            <div class="mb-3">
                                <label for="import_type" class="form-label">Data Type</label>
                                <select class="form-select" id="import_type" name="import_type" required>
                                    <option value="">Select data type...</option>
                                    <option value="locations">Locations</option>
                                                                        <option value="users">Users</option>
                                </select>
                            </div>
                            
                            <div class="mb-3">
                                <label for="import_file" class="form-label">CSV File</label>
                                <input type="file" class="form-control" id="import_file" name="import_file" 
                                       accept=".csv" required>
                                <div class="form-text">Upload a CSV file with the appropriate format</div>
                            </div>
                            
                            <button type="submit" class="btn btn-primary">
                                <i class="fas fa-upload"></i> Import Data
                            </button>
                        </form>
                    </div>
                </div>
            </div>
        </div>

        <!-- CSV Format Guidelines -->
        <div class="row mt-4">
            <div class="col-12">
                <div class="card">
                    <div class="card-header">
                        <h5><i class="fas fa-info-circle"></i> CSV Format Guidelines</h5>
                    </div>
                    <div class="card-body">
                        <div class="row">
                            <div class="col-md-4">
                                <h6>Locations CSV Format:</h6>
                                <pre class="bg-light p-2 small">country,region,city,address
"Romania","Brasov","Brasov","Strada Lunga 12"
"Romania","Cluj","Cluj-Napoca","Strada Memorandumului 5"</pre>
                            </div>
                            <div class="col-md-4">
                                <h6>Users CSV Format:</h6>
                                <pre class="bg-light p-2 small">name,email,password,role
"John Doe","john@email.com","pass123","client"
"Jane Smith","jane@email.com","pass456","host"</pre>
                            </div>
                        </div>
                        
                        <div class="alert alert-info mt-3">
                            <i class="fas fa-lightbulb"></i>
                            <strong>Tips:</strong>
                            <ul class="mb-0">
                                <li>First row should contain column headers</li>
                                <li>Use quotes around values containing commas or special characters</li>
                                <li>For users: password will be hashed automatically, role can be 'client', 'host', or 'admin'</li>
                                <li>Duplicate entries will be skipped automatically</li>
                            </ul>
                        </div>
                    </div>
                </div>
            </div>
        </div>

        <!-- Sample Data Templates -->
        <div class="row mt-4">
            <div class="col-12">
                <div class="card">
                    <div class="card-header">
                        <h5><i class="fas fa-download"></i> Sample Data Templates</h5>
                    </div>
                    <div class="card-body">
                        <p>Download sample CSV templates to get started:</p>
                        <div class="row">
                            <div class="col-md-4">
                                <button class="btn btn-outline-secondary w-100" onclick="downloadSampleCSV('locations')">
                                    <i class="fas fa-file-csv"></i> Sample Locations CSV
                                </button>
                            </div>
                            <div class="col-md-4">
                                <button class="btn btn-outline-secondary w-100" onclick="downloadSampleCSV('users')">
                                    <i class="fas fa-file-csv"></i> Sample Users CSV
                                </button>
                            </div>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </div>

    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.1.3/dist/js/bootstrap.bundle.min.js"></script>
    <script>
        function downloadSampleCSV(type) {
            let csvContent = '';
            let filename = '';
            
            switch(type) {
                case 'locations':
                    csvContent = 'country,region,city,address
"Romania","Brasov","Brasov","Strada Lunga 12"
"Romania","Cluj","Cluj-Napoca","Strada Memorandumului 5"';
                    filename = 'sample_locations.csv';
                    break;
                case 'users':
                    csvContent = 'name,email,password,role
"John Doe","john@email.com","password123","client"
"Jane Smith","jane@email.com","password456","host"';
                    filename = 'sample_users.csv';
                    break;
            }
            
            const blob = new Blob([csvContent], { type: 'text/csv' });
            const url = window.URL.createObjectURL(blob);
            const a = document.createElement('a');
            a.href = url;
            a.download = filename;
            document.body.appendChild(a);
            a.click();
            document.body.removeChild(a);
            window.URL.revokeObjectURL(url);
        }
    </script>
</body>
</html>
