<?php
session_start();
require_once '../config/database.php';
require_once '../config/auth.php';

$database = new Database();
$db = $database->getConnection();
$auth = new Auth($db);

if (!$auth->isLoggedIn() || !$auth->hasRole('admin')) {
    header('Location: ../login.php');
    exit();
}

// Handle property actions
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action'])) {
    $property_id = (int)$_POST['property_id'];
    $action = $_POST['action'];
    
    try {
        if ($action === 'activate') {
            $query = "UPDATE property SET status = 'active' WHERE pid = :pid";
            $stmt = $db->prepare($query);
            $stmt->bindParam(':pid', $property_id);
            $stmt->execute();
            
            $message = "Proprietatea a fost activată cu succes!";
            $message_type = "success";
        } elseif ($action === 'deactivate') {
            $query = "UPDATE property SET status = 'inactive' WHERE pid = :pid";
            $stmt = $db->prepare($query);
            $stmt->bindParam(':pid', $property_id);
            $stmt->execute();
            
            $message = "Proprietatea a fost dezactivată cu succes!";
            $message_type = "success";
        } elseif ($action === 'delete') {
            // Check if property has active bookings
            $booking_check = "SELECT COUNT(*) as booking_count FROM booking WHERE pid = :pid AND status IN ('pending', 'confirmed')";
            $booking_stmt = $db->prepare($booking_check);
            $booking_stmt->bindParam(':pid', $property_id);
            $booking_stmt->execute();
            $booking_result = $booking_stmt->fetch(PDO::FETCH_ASSOC);
            
            if ($booking_result['booking_count'] > 0) {
                $message = "Nu se poate șterge proprietatea! Există rezervări active.";
                $message_type = "danger";
            } else {
                // Delete associated images first
                $image_query = "DELETE FROM images WHERE pid = :pid";
                $image_stmt = $db->prepare($image_query);
                $image_stmt->bindParam(':pid', $property_id);
                $image_stmt->execute();
                
                // Delete associated features
                $feature_query = "DELETE FROM property_features WHERE pid = :pid";
                $feature_stmt = $db->prepare($feature_query);
                $feature_stmt->bindParam(':pid', $property_id);
                $feature_stmt->execute();
                
                // Delete property
                $delete_query = "DELETE FROM property WHERE pid = :pid";
                $delete_stmt = $db->prepare($delete_query);
                $delete_stmt->bindParam(':pid', $property_id);
                $delete_stmt->execute();
                
                $message = "Proprietatea a fost ștearsă cu succes!";
                $message_type = "success";
            }
        }
        
        // Log activity
        $log_query = "INSERT INTO activity_log (uid, role, operation, details, timestamp) VALUES (:uid, :role, :operation, :details, NOW())";
        $log_stmt = $db->prepare($log_query);
        $log_stmt->bindParam(':uid', $_SESSION['user_id']);
        $log_stmt->bindValue(':role', $_SESSION['user_role'] ?? null);
        $log_stmt->bindValue(':operation', "property_$action");
        $log_stmt->bindValue(':details', "Admin $action property #$property_id");
        $log_stmt->execute();
        
    } catch (Exception $e) {
        $message = "Eroare la procesarea acțiunii: " . $e->getMessage();
        $message_type = "danger";
    }
}

// Get filter parameters
$status_filter = $_GET['status'] ?? '';
$type_filter = $_GET['type'] ?? '';
$city_filter = $_GET['city'] ?? '';
$owner_filter = $_GET['owner'] ?? '';
$search = $_GET['search'] ?? '';

// Build query conditions
$where_conditions = [];
$params = [];

if ($status_filter) {
    $where_conditions[] = "p.status = :status";
    $params[':status'] = $status_filter;
}

if ($type_filter) {
    $where_conditions[] = "p.type = :type";
    $params[':type'] = $type_filter;
}

if ($city_filter) {
    $where_conditions[] = "l.city = :city";
    $params[':city'] = $city_filter;
}

if ($owner_filter) {
    $where_conditions[] = "p.ownerid = :owner_id";
    $params[':owner_id'] = $owner_filter;
}

if ($search) {
    $where_conditions[] = "(p.type LIKE :search OR l.city LIKE :search OR l.country LIKE :search OR u.name LIKE :search)";
    $params[':search'] = "%$search%";
}

$where_clause = !empty($where_conditions) ? 'WHERE ' . implode(' AND ', $where_conditions) : '';

// Get properties with all details
$query = "SELECT p.*, l.city, l.country, l.address, u.name as owner_name, u.email as owner_email,
         (SELECT url FROM images WHERE pid = p.pid ORDER BY ordine LIMIT 1) as image_url,
         (SELECT COUNT(*) FROM booking WHERE pid = p.pid) as total_bookings,
         (SELECT COUNT(*) FROM booking WHERE pid = p.pid AND status = 'confirmed') as confirmed_bookings,
         (SELECT SUM(total_price) FROM booking WHERE pid = p.pid AND status = 'confirmed') as total_revenue
         FROM property p
         JOIN location l ON p.lid = l.lid
         JOIN user_acc u ON p.ownerid = u.uid
         $where_clause
         ORDER BY p.created_at DESC";

$stmt = $db->prepare($query);
foreach ($params as $key => $value) {
    $stmt->bindValue($key, $value);
}
$stmt->execute();
$properties = $stmt->fetchAll(PDO::FETCH_ASSOC);

// Get filter options
$types_query = "SELECT DISTINCT type FROM property ORDER BY type";
$types_stmt = $db->prepare($types_query);
$types_stmt->execute();
$property_types = $types_stmt->fetchAll(PDO::FETCH_COLUMN);

$cities_query = "SELECT DISTINCT l.city FROM property p JOIN location l ON p.lid = l.lid ORDER BY l.city";
$cities_stmt = $db->prepare($cities_query);
$cities_stmt->execute();
$cities = $cities_stmt->fetchAll(PDO::FETCH_COLUMN);

$owners_query = "SELECT DISTINCT u.uid, u.name as username FROM property p JOIN user_acc u ON p.ownerid = u.uid ORDER BY u.name";
$owners_stmt = $db->prepare($owners_query);
$owners_stmt->execute();
$owners = $owners_stmt->fetchAll(PDO::FETCH_ASSOC);

// Calculate statistics
$stats_query = "SELECT 
    COUNT(*) as total_properties,
    COUNT(CASE WHEN p.status = 'active' THEN 1 END) as active_properties,
    COUNT(CASE WHEN p.status = 'inactive' THEN 1 END) as inactive_properties,
    AVG(p.price) as avg_price,
    (SELECT COUNT(*) FROM booking b JOIN property p2 ON b.pid = p2.pid) as total_bookings,
    (SELECT SUM(total_price) FROM booking b JOIN property p3 ON b.pid = p3.pid WHERE b.status = 'confirmed') as total_revenue
    FROM property p";

$stats_stmt = $db->prepare($stats_query);
$stats_stmt->execute();
$stats = $stats_stmt->fetch(PDO::FETCH_ASSOC);
?>

<!DOCTYPE html>
<html lang="ro">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Administrare proprietăți - Admin Dashboard</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.1.3/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.0.0/css/all.min.css" rel="stylesheet">
    <link href="../assets/css/style.css" rel="stylesheet">
    <style>
        .stats-card {
            transition: transform 0.2s;
        }
        .stats-card:hover {
            transform: translateY(-2px);
            box-shadow: 0 4px 15px rgba(0,0,0,0.1);
        }
        .property-card {
            transition: all 0.2s;
            border-left: 4px solid transparent;
        }
        .property-card.status-active {
            border-left-color: #28a745;
        }
        .property-card.status-inactive {
            border-left-color: #dc3545;
        }
        .property-card:hover {
            box-shadow: 0 4px 15px rgba(0,0,0,0.1);
        }
        .filter-section {
            background: #f8f9fa;
            border-radius: 10px;
            padding: 20px;
            margin-bottom: 20px;
        }
    </style>
</head>
<body>
    <!-- Navigation -->
    <nav class="navbar navbar-expand-lg navbar-dark bg-primary">
        <div class="container">
            <a class="navbar-brand" href="../index.php"><i class="fas fa-home"></i> BookingApp</a>
            <button class="navbar-toggler" type="button" data-bs-toggle="collapse" data-bs-target="#navbarNav">
                <span class="navbar-toggler-icon"></span>
            </button>
            <div class="collapse navbar-collapse" id="navbarNav">
                <ul class="navbar-nav me-auto">
                    <li class="nav-item">
                        <a class="nav-link" href="../index.php">Acasă</a>
                    </li>
                    <li class="nav-item">
                        <a class="nav-link" href="dashboard.php">Dashboard</a>
                    </li>
                    <li class="nav-item">
                        <a class="nav-link" href="users.php">Utilizatori</a>
                    </li>
                    <li class="nav-item">
                        <a class="nav-link active" href="properties.php">Proprietăți</a>
                    </li>
                    <li class="nav-item">
                        <a class="nav-link" href="data_management.php">Import/Export</a>
                    </li>
                </ul>
                <ul class="navbar-nav">
                    <li class="nav-item dropdown">
                        <a class="nav-link dropdown-toggle" href="#" id="navbarDropdown" role="button" data-bs-toggle="dropdown">
                            <i class="fas fa-user"></i> <?php echo htmlspecialchars($_SESSION['user_name']); ?>
                        </a>
                        <ul class="dropdown-menu">
                            <li><a class="dropdown-item" href="../profile.php">Profil</a></li>
                            <li><hr class="dropdown-divider"></li>
                            <li><a class="dropdown-item" href="../logout.php">Deconectare</a></li>
                        </ul>
                    </li>
                </ul>
            </div>
        </div>
    </nav>

    <div class="container mt-4">
        <!-- Header -->
        <div class="d-flex justify-content-between align-items-center mb-4">
            <h1><i class="fas fa-building"></i> Administrare proprietăți</h1>
            <div>
                <a href="../reports.php" class="btn btn-outline-primary">
                    <i class="fas fa-chart-bar"></i> Rapoarte
                </a>
                <a href="../property_bookings.php" class="btn btn-info text-white">
                    <i class="fas fa-calendar-alt"></i> Rezervări
                </a>
            </div>
        </div>

        <!-- Success/Error Messages -->
        <?php if (isset($message)): ?>
            <div class="alert alert-<?php echo $message_type; ?> alert-dismissible fade show" role="alert">
                <?php echo $message; ?>
                <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
            </div>
        <?php endif; ?>

        <!-- Statistics Cards -->
        <div class="row mb-4">
            <div class="col-lg-3 col-md-6 mb-3">
                <div class="card stats-card h-100 border-0 shadow-sm">
                    <div class="card-body text-center">
                        <div class="text-primary mb-2">
                            <i class="fas fa-building fa-2x"></i>
                        </div>
                        <h3 class="mb-1"><?php echo number_format($stats['total_properties']); ?></h3>
                        <p class="text-muted mb-0">Total proprietăți</p>
                    </div>
                </div>
            </div>
            <div class="col-lg-3 col-md-6 mb-3">
                <div class="card stats-card h-100 border-0 shadow-sm">
                    <div class="card-body text-center">
                        <div class="text-success mb-2">
                            <i class="fas fa-check-circle fa-2x"></i>
                        </div>
                        <h3 class="mb-1"><?php echo number_format($stats['active_properties']); ?></h3>
                        <p class="text-muted mb-0">Active</p>
                    </div>
                </div>
            </div>
            <div class="col-lg-3 col-md-6 mb-3">
                <div class="card stats-card h-100 border-0 shadow-sm">
                    <div class="card-body text-center">
                        <div class="text-warning mb-2">
                            <i class="fas fa-coins fa-2x"></i>
                        </div>
                        <h3 class="mb-1"><?php echo number_format($stats['avg_price'], 0); ?> RON</h3>
                        <p class="text-muted mb-0">Preț mediu/noapte</p>
                    </div>
                </div>
            </div>
            <div class="col-lg-3 col-md-6 mb-3">
                <div class="card stats-card h-100 border-0 shadow-sm">
                    <div class="card-body text-center">
                        <div class="text-info mb-2">
                            <i class="fas fa-chart-line fa-2x"></i>
                        </div>
                        <h3 class="mb-1"><?php echo number_format($stats['total_revenue'] ?? 0, 0); ?> RON</h3>
                        <p class="text-muted mb-0">Venituri totale</p>
                    </div>
                </div>
            </div>
        </div>

        <!-- Filters -->
        <div class="filter-section">
            <form method="GET" class="row g-3">
                <div class="col-md-2">
                    <label for="status" class="form-label">Status</label>
                    <select class="form-select" name="status" id="status">
                        <option value="">Toate</option>
                        <option value="active" <?php echo $status_filter === 'active' ? 'selected' : ''; ?>>Active</option>
                        <option value="inactive" <?php echo $status_filter === 'inactive' ? 'selected' : ''; ?>>Inactive</option>
                    </select>
                </div>
                <div class="col-md-2">
                    <label for="type" class="form-label">Tip</label>
                    <select class="form-select" name="type" id="type">
                        <option value="">Toate tipurile</option>
                        <?php foreach ($property_types as $type): ?>
                            <option value="<?php echo $type; ?>" <?php echo $type_filter === $type ? 'selected' : ''; ?>>
                                <?php echo htmlspecialchars($type); ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="col-md-2">
                    <label for="city" class="form-label">Oraș</label>
                    <select class="form-select" name="city" id="city">
                        <option value="">Toate orașele</option>
                        <?php foreach ($cities as $city): ?>
                            <option value="<?php echo $city; ?>" <?php echo $city_filter === $city ? 'selected' : ''; ?>>
                                <?php echo htmlspecialchars($city); ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="col-md-2">
                    <label for="owner" class="form-label">Proprietar</label>
                    <select class="form-select" name="owner" id="owner">
                        <option value="">Toți proprietarii</option>
                        <?php foreach ($owners as $owner): ?>
                            <option value="<?php echo $owner['uid']; ?>" <?php echo $owner_filter == $owner['uid'] ? 'selected' : ''; ?>>
                                <?php echo htmlspecialchars($owner['username']); ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="col-md-3">
                    <label for="search" class="form-label">Căutare</label>
                    <input type="text" class="form-control" name="search" id="search" 
                           placeholder="Tip, oraș, proprietar..." value="<?php echo htmlspecialchars($search); ?>">
                </div>
                <div class="col-md-1">
                    <label class="form-label">&nbsp;</label>
                    <div>
                        <button type="submit" class="btn btn-primary">
                            <i class="fas fa-search"></i>
                        </button>
                        <a href="properties.php" class="btn btn-outline-secondary">
                            <i class="fas fa-times"></i>
                        </a>
                    </div>
                </div>
            </form>
        </div>

        <!-- Properties List -->
        <?php if (empty($properties)): ?>
            <div class="text-center py-5">
                <i class="fas fa-building fa-4x text-muted mb-3"></i>
                <h4>Nu s-au găsit proprietăți</h4>
                <p class="text-muted">Modificați filtrele pentru a vedea alte proprietăți.</p>
            </div>
        <?php else: ?>
            <div class="row">
                <?php foreach($properties as $property): ?>
                <div class="col-12 mb-4">
                    <div class="card property-card status-<?php echo $property['status']; ?>">
                        <div class="card-body">
                            <div class="row">
                                <!-- Property Image -->
                                <div class="col-lg-2 col-md-3 mb-3">
                                    <img src="<?php echo $property['image_url'] ?: 'https://via.placeholder.com/150x100'; ?>" 
                                         class="img-fluid rounded" style="object-fit: cover; height: 100px; width: 100%;" 
                                         alt="<?php echo htmlspecialchars($property['type']); ?>">
                                </div>
                                
                                <!-- Property Details -->
                                <div class="col-lg-6 col-md-9 mb-3">
                                    <div class="d-flex justify-content-between align-items-start mb-2">
                                        <h5 class="mb-1"><?php echo htmlspecialchars($property['type']); ?></h5>
                                        <span class="badge bg-<?php echo $property['status'] === 'active' ? 'success' : 'danger'; ?>">
                                            <?php echo ucfirst($property['status']); ?>
                                        </span>
                                    </div>
                                    
                                    <p class="text-muted mb-2">
                                        <i class="fas fa-map-marker-alt"></i> 
                                        <?php echo htmlspecialchars($property['address'] . ', ' . $property['city'] . ', ' . $property['country']); ?>
                                    </p>
                                    
                                    <div class="row">
                                        <div class="col-md-6">
                                            <small class="text-muted d-block">
                                                <i class="fas fa-user"></i> 
                                                Proprietar: <?php echo htmlspecialchars($property['owner_name']); ?>
                                            </small>
                                            <small class="text-muted d-block">
                                                <i class="fas fa-envelope"></i> 
                                                <?php echo htmlspecialchars($property['owner_email']); ?>
                                            </small>
                                            <small class="text-muted d-block">
                                                <i class="fas fa-users"></i> 
                                                Capacitate: <?php echo $property['capacity']; ?> persoane
                                            </small>
                                        </div>
                                        <div class="col-md-6">
                                            <small class="text-muted d-block">
                                                <i class="fas fa-calendar-plus"></i> 
                                                Creat: <?php echo date('d.m.Y', strtotime($property['created_at'])); ?>
                                            </small>
                                            <small class="text-muted d-block">
                                                <i class="fas fa-calendar-check"></i> 
                                                Rezervări: <?php echo $property['confirmed_bookings']; ?>/<?php echo $property['total_bookings']; ?>
                                            </small>
                                            <small class="text-muted d-block">
                                                <strong>ID: #<?php echo $property['pid']; ?></strong>
                                            </small>
                                        </div>
                                    </div>
                                    
                                    <?php if (!empty($property['description'])): ?>
                                        <div class="mt-2">
                                            <p class="small text-muted mb-0">
                                                <?php echo htmlspecialchars(substr($property['description'], 0, 100)); ?>
                                                <?php if (strlen($property['description']) > 100): ?>...<?php endif; ?>
                                            </p>
                                        </div>
                                    <?php endif; ?>
                                </div>
                                
                                <!-- Price & Actions -->
                                <div class="col-lg-4">
                                    <div class="text-end">
                                        <h4 class="text-primary mb-2">
                                            <?php echo number_format($property['price'], 0); ?> RON/noapte
                                        </h4>
                                        
                                        <?php if ($property['total_revenue']): ?>
                                            <div class="mb-3">
                                                <small class="text-success">
                                                    <i class="fas fa-coins"></i> 
                                                    Venituri: <?php echo number_format($property['total_revenue'], 0); ?> RON
                                                </small>
                                            </div>
                                        <?php endif; ?>
                                        
                                        <div class="d-flex flex-column gap-2">
                                            <a href="../property_details.php?id=<?php echo $property['pid']; ?>" 
                                               class="btn btn-outline-primary btn-sm">
                                                <i class="fas fa-eye"></i> Vezi detalii
                                            </a>
                                            <a href="../edit_property.php?id=<?php echo $property['pid']; ?>" 
                                               class="btn btn-outline-secondary btn-sm">
                                                <i class="fas fa-edit"></i> Editează
                                            </a>
                                            
                                            <?php if ($property['status'] === 'active'): ?>
                                                <form method="POST" style="display: inline;">
                                                    <input type="hidden" name="property_id" value="<?php echo $property['pid']; ?>">
                                                    <input type="hidden" name="action" value="deactivate">
                                                    <button type="submit" class="btn btn-warning btn-sm w-100" 
                                                            onclick="return confirm('Dezactivați această proprietate?')">
                                                        <i class="fas fa-pause"></i> Dezactivează
                                                    </button>
                                                </form>
                                            <?php else: ?>
                                                <form method="POST" style="display: inline;">
                                                    <input type="hidden" name="property_id" value="<?php echo $property['pid']; ?>">
                                                    <input type="hidden" name="action" value="activate">
                                                    <button type="submit" class="btn btn-success btn-sm w-100" 
                                                            onclick="return confirm('Activați această proprietate?')">
                                                        <i class="fas fa-play"></i> Activează
                                                    </button>
                                                </form>
                                            <?php endif; ?>
                                            
                                            <form method="POST" style="display: inline;">
                                                <input type="hidden" name="property_id" value="<?php echo $property['pid']; ?>">
                                                <input type="hidden" name="action" value="delete">
                                                <button type="submit" class="btn btn-danger btn-sm w-100" 
                                                        onclick="return confirm('ATENȚIE! Această acțiune va șterge definitiv proprietatea și toate datele asociate. Continuați?')">
                                                    <i class="fas fa-trash"></i> Șterge
                                                </button>
                                            </form>
                                        </div>
                                    </div>
                                </div>
                            </div>
                        </div>
                    </div>
                </div>
                <?php endforeach; ?>
            </div>
        <?php endif; ?>
    </div>

    <!-- Footer -->
    <footer class="bg-dark text-white py-4 mt-5">
        <div class="container text-center">
            <p>&copy; 2025 BookingApp. Toate drepturile rezervate.</p>
        </div>
    </footer>

    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.1.3/dist/js/bootstrap.bundle.min.js"></script>
    <script src="../assets/js/main.js"></script>
</body>
</html>
