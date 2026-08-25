<?php
session_start();
require_once '../config/database.php';
require_once '../config/auth.php';
require_once '../config/email.php';

$database = new Database();
$db = $database->getConnection();
$auth = new Auth($db);

if (!$auth->isLoggedIn() || !$auth->hasRole('admin')) {
    header('Location: ../login.php');
    exit();
}

// Handle booking actions
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action'])) {
    $booking_id = (int)$_POST['booking_id'];
    $action = $_POST['action'];
      try {
        if ($action === 'confirm') {
            $query = "UPDATE booking SET status = 'confirmed' WHERE bid = :bid";
            $stmt = $db->prepare($query);
            $stmt->bindParam(':bid', $booking_id);
            $stmt->execute();
            
            // Get booking details for email
            $email_query = "SELECT b.*, p.type as property_type, p.price, l.city, l.country, l.address,
                           u.name as guest_name, u.email as guest_email
                           FROM booking b
                           JOIN property p ON b.pid = p.pid
                           JOIN location l ON p.lid = l.lid
                           JOIN user_acc u ON b.uid = u.uid
                           WHERE b.bid = :bid";
            $email_stmt = $db->prepare($email_query);
            $email_stmt->bindParam(':bid', $booking_id);
            $email_stmt->execute();
            $booking_data = $email_stmt->fetch(PDO::FETCH_ASSOC);
            
            // Send status update email
            if ($booking_data) {
                $booking_data['status'] = 'confirmed';
                $emailNotification = new EmailNotification();
                $emailNotification->sendBookingStatusUpdate($booking_data);
            }
            
            $message = "Rezervarea a fost confirmată cu succes!";
            $message_type = "success";
        } elseif ($action === 'cancel') {
            $query = "UPDATE booking SET status = 'cancelled' WHERE bid = :bid";
            $stmt = $db->prepare($query);
            $stmt->bindParam(':bid', $booking_id);
            $stmt->execute();
            
            // Get booking details for email
            $email_query = "SELECT b.*, p.type as property_type, p.price, l.city, l.country, l.address,
                           u.name as guest_name, u.email as guest_email
                           FROM booking b
                           JOIN property p ON b.pid = p.pid
                           JOIN location l ON p.lid = l.lid
                           JOIN user_acc u ON b.uid = u.uid
                           WHERE b.bid = :bid";
            $email_stmt = $db->prepare($email_query);
            $email_stmt->bindParam(':bid', $booking_id);
            $email_stmt->execute();
            $booking_data = $email_stmt->fetch(PDO::FETCH_ASSOC);
            
            // Send cancellation email
            if ($booking_data) {
                $emailNotification = new EmailNotification();
                $emailNotification->sendBookingCancellation($booking_data);
            }
            
            $message = "Rezervarea a fost anulată cu succes!";
            $message_type = "success";
        } elseif ($action === 'delete') {
            // Delete booking (only if cancelled or admin override)
            $delete_query = "DELETE FROM booking WHERE bid = :bid";
            $delete_stmt = $db->prepare($delete_query);
            $delete_stmt->bindParam(':bid', $booking_id);
            $delete_stmt->execute();
            
            $message = "Rezervarea a fost ștearsă cu succes!";
            $message_type = "success";
        }
        
        // Log activity
        $log_query = "INSERT INTO activity_log (uid, role, operation, details, timestamp) VALUES (:uid, :role, :operation, :details, NOW())";
        $log_stmt = $db->prepare($log_query);
        $log_stmt->bindParam(':uid', $_SESSION['user_id']);
        $log_stmt->bindValue(':role', $_SESSION['user_role'] ?? null);
        $log_stmt->bindValue(':operation', "admin_booking_$action");
        $log_stmt->bindValue(':details', "Admin $action booking #$booking_id");
        $log_stmt->execute();
        
    } catch (Exception $e) {
        $message = "Eroare la procesarea acțiunii: " . $e->getMessage();
        $message_type = "danger";
    }
}

// Get filter parameters
$status_filter = $_GET['status'] ?? '';
$property_filter = $_GET['property'] ?? '';
$user_filter = $_GET['user'] ?? '';
$date_from = $_GET['date_from'] ?? '';
$date_to = $_GET['date_to'] ?? '';
$search = $_GET['search'] ?? '';

// Build query conditions
$where_conditions = [];
$params = [];

if ($status_filter) {
    $where_conditions[] = "b.status = :status";
    $params[':status'] = $status_filter;
}

if ($property_filter) {
    $where_conditions[] = "b.pid = :pid";
    $params[':pid'] = $property_filter;
}

if ($user_filter) {
    $where_conditions[] = "b.uid = :uid";
    $params[':uid'] = $user_filter;
}

if ($date_from) {
    $where_conditions[] = "b.checkin >= :date_from";
    $params[':date_from'] = $date_from;
}

if ($date_to) {
    $where_conditions[] = "b.checkout <= :date_to";
    $params[':date_to'] = $date_to;
}

if ($search) {
    $where_conditions[] = "(u.name LIKE :search OR u.email LIKE :search OR p.type LIKE :search OR l.city LIKE :search)";
    $params[':search'] = "%$search%";
}

$where_clause = !empty($where_conditions) ? 'WHERE ' . implode(' AND ', $where_conditions) : '';

// Get bookings with all details
$query = "SELECT b.*, p.type as property_type, p.price, l.city, l.country, l.address,
         u.name as username, u.email, u.phone, owner.name as owner_name,
         (SELECT url FROM images WHERE pid = p.pid ORDER BY ordine LIMIT 1) as image_url,
         CASE 
            WHEN b.checkout < NOW() THEN 'completed'
            WHEN b.checkin <= NOW() AND b.checkout >= NOW() THEN 'active'
            WHEN b.checkin > NOW() THEN 'upcoming'
            ELSE 'unknown'
         END as booking_phase
         FROM booking b
         JOIN property p ON b.pid = p.pid
         JOIN location l ON p.lid = l.lid
         JOIN user_acc u ON b.uid = u.uid
         JOIN user_acc owner ON p.ownerid = owner.uid
         $where_clause
         ORDER BY b.created_at DESC";

$stmt = $db->prepare($query);
foreach ($params as $key => $value) {
    $stmt->bindValue($key, $value);
}
$stmt->execute();
$bookings = $stmt->fetchAll(PDO::FETCH_ASSOC);

// Get filter options
$properties_query = "SELECT p.pid, p.type, l.city FROM property p JOIN location l ON p.lid = l.lid ORDER BY p.type";
$properties_stmt = $db->prepare($properties_query);
$properties_stmt->execute();
$properties = $properties_stmt->fetchAll(PDO::FETCH_ASSOC);

$users_query = "SELECT uid, name as username FROM user_acc WHERE role IN ('client', 'host') ORDER BY name";
$users_stmt = $db->prepare($users_query);
$users_stmt->execute();
$users = $users_stmt->fetchAll(PDO::FETCH_ASSOC);

// Calculate statistics
$stats_query = "SELECT 
    COUNT(*) as total_bookings,
    COUNT(CASE WHEN b.status = 'pending' THEN 1 END) as pending_bookings,
    COUNT(CASE WHEN b.status = 'confirmed' THEN 1 END) as confirmed_bookings,
    COUNT(CASE WHEN b.status = 'cancelled' THEN 1 END) as cancelled_bookings,
    SUM(CASE WHEN b.status = 'confirmed' THEN b.total_price ELSE 0 END) as total_revenue,
    AVG(CASE WHEN b.status = 'confirmed' THEN b.total_price ELSE NULL END) as avg_booking_value
    FROM booking b";

$stats_stmt = $db->prepare($stats_query);
$stats_stmt->execute();
$stats = $stats_stmt->fetch(PDO::FETCH_ASSOC);
?>

<!DOCTYPE html>
<html lang="ro">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Administrare rezervări - Admin Dashboard</title>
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
        .booking-card {
            transition: all 0.2s;
            border-left: 4px solid transparent;
        }
        .booking-card.status-pending {
            border-left-color: #ffc107;
        }
        .booking-card.status-confirmed {
            border-left-color: #28a745;
        }
        .booking-card.status-cancelled {
            border-left-color: #dc3545;
        }
        .booking-card:hover {
            box-shadow: 0 4px 15px rgba(0,0,0,0.1);
        }
        .filter-section {
            background: #f8f9fa;
            border-radius: 10px;
            padding: 20px;
            margin-bottom: 20px;
        }
        .phase-badge.active {
            background: linear-gradient(45deg, #28a745, #20c997);
        }
        .phase-badge.upcoming {
            background: linear-gradient(45deg, #007bff, #17a2b8);
        }
        .phase-badge.completed {
            background: linear-gradient(45deg, #6c757d, #495057);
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
                        <a class="nav-link" href="properties.php">Proprietăți</a>
                    </li>
                    <li class="nav-item">
                        <a class="nav-link active" href="bookings.php">Rezervări</a>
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
            <h1><i class="fas fa-calendar-alt"></i> Administrare rezervări</h1>
            <div>
                <a href="../reports.php" class="btn btn-outline-primary">
                    <i class="fas fa-chart-bar"></i> Rapoarte
                </a>
                <a href="properties.php" class="btn btn-info text-white">
                    <i class="fas fa-building"></i> Proprietăți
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
                            <i class="fas fa-calendar-check fa-2x"></i>
                        </div>
                        <h3 class="mb-1"><?php echo number_format($stats['total_bookings']); ?></h3>
                        <p class="text-muted mb-0">Total rezervări</p>
                    </div>
                </div>
            </div>
            <div class="col-lg-3 col-md-6 mb-3">
                <div class="card stats-card h-100 border-0 shadow-sm">
                    <div class="card-body text-center">
                        <div class="text-warning mb-2">
                            <i class="fas fa-clock fa-2x"></i>
                        </div>
                        <h3 class="mb-1"><?php echo number_format($stats['pending_bookings']); ?></h3>
                        <p class="text-muted mb-0">În așteptare</p>
                    </div>
                </div>
            </div>
            <div class="col-lg-3 col-md-6 mb-3">
                <div class="card stats-card h-100 border-0 shadow-sm">
                    <div class="card-body text-center">
                        <div class="text-success mb-2">
                            <i class="fas fa-check-circle fa-2x"></i>
                        </div>
                        <h3 class="mb-1"><?php echo number_format($stats['confirmed_bookings']); ?></h3>
                        <p class="text-muted mb-0">Confirmate</p>
                    </div>
                </div>
            </div>
            <div class="col-lg-3 col-md-6 mb-3">
                <div class="card stats-card h-100 border-0 shadow-sm">
                    <div class="card-body text-center">
                        <div class="text-info mb-2">
                            <i class="fas fa-coins fa-2x"></i>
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
                        <option value="pending" <?php echo $status_filter === 'pending' ? 'selected' : ''; ?>>În așteptare</option>
                        <option value="confirmed" <?php echo $status_filter === 'confirmed' ? 'selected' : ''; ?>>Confirmat</option>
                        <option value="cancelled" <?php echo $status_filter === 'cancelled' ? 'selected' : ''; ?>>Anulat</option>
                    </select>
                </div>
                <div class="col-md-2">
                    <label for="property" class="form-label">Proprietate</label>
                    <select class="form-select" name="property" id="property">
                        <option value="">Toate</option>
                        <?php foreach ($properties as $property): ?>
                            <option value="<?php echo $property['pid']; ?>" <?php echo $property_filter == $property['pid'] ? 'selected' : ''; ?>>
                                <?php echo htmlspecialchars($property['type'] . ' - ' . $property['city']); ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="col-md-2">
                    <label for="user" class="form-label">Utilizator</label>
                    <select class="form-select" name="user" id="user">
                        <option value="">Toți</option>
                        <?php foreach ($users as $user): ?>
                            <option value="<?php echo $user['uid']; ?>" <?php echo $user_filter == $user['uid'] ? 'selected' : ''; ?>>
                                <?php echo htmlspecialchars($user['username']); ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="col-md-2">
                    <label for="date_from" class="form-label">De la</label>
                    <input type="date" class="form-control" name="date_from" id="date_from" value="<?php echo $date_from; ?>">
                </div>
                <div class="col-md-2">
                    <label for="date_to" class="form-label">Până la</label>
                    <input type="date" class="form-control" name="date_to" id="date_to" value="<?php echo $date_to; ?>">
                </div>
                <div class="col-md-2">
                    <label for="search" class="form-label">Căutare</label>
                    <input type="text" class="form-control" name="search" id="search" 
                           placeholder="Nume, email..." value="<?php echo htmlspecialchars($search); ?>">
                </div>
                <div class="col-12">
                    <button type="submit" class="btn btn-primary">
                        <i class="fas fa-search"></i> Filtrează
                    </button>
                    <a href="bookings.php" class="btn btn-outline-secondary">
                        <i class="fas fa-times"></i> Resetează
                    </a>
                </div>
            </form>
        </div>

        <!-- Bookings List -->
        <?php if (empty($bookings)): ?>
            <div class="text-center py-5">
                <i class="fas fa-calendar-times fa-4x text-muted mb-3"></i>
                <h4>Nu s-au găsit rezervări</h4>
                <p class="text-muted">Modificați filtrele pentru a vedea alte rezervări.</p>
            </div>
        <?php else: ?>
            <div class="row">
                <?php foreach($bookings as $booking): 
                    $checkin_date = new DateTime($booking['checkin']);
                    $checkout_date = new DateTime($booking['checkout']);
                    $booking_date = new DateTime($booking['created_at']);
                    
                    $days = $checkin_date->diff($checkout_date)->days;
                ?>
                <div class="col-12 mb-4">
                    <div class="card booking-card status-<?php echo $booking['status']; ?>">
                        <div class="card-body">
                            <div class="row">
                                <!-- Property Image -->
                                <div class="col-lg-2 col-md-3 mb-3">
                                    <img src="<?php echo $booking['image_url'] ?: 'https://via.placeholder.com/150x100'; ?>" 
                                         class="img-fluid rounded" style="object-fit: cover; height: 100px; width: 100%;" 
                                         alt="<?php echo htmlspecialchars($booking['property_type']); ?>">
                                </div>
                                
                                <!-- Booking Details -->
                                <div class="col-lg-6 col-md-9 mb-3">
                                    <div class="d-flex justify-content-between align-items-start mb-2">
                                        <h5 class="mb-1"><?php echo htmlspecialchars($booking['property_type']); ?></h5>
                                        <div class="d-flex gap-2">
                                            <span class="badge bg-<?php echo $booking['status'] === 'pending' ? 'warning' : ($booking['status'] === 'confirmed' ? 'success' : 'danger'); ?>">
                                                <?php echo ucfirst($booking['status']); ?>
                                            </span>
                                            <span class="badge phase-badge <?php echo $booking['booking_phase']; ?> text-white">
                                                <?php echo ucfirst($booking['booking_phase']); ?>
                                            </span>
                                        </div>
                                    </div>
                                    
                                    <p class="text-muted mb-2">
                                        <i class="fas fa-map-marker-alt"></i> 
                                        <?php echo htmlspecialchars($booking['address'] . ', ' . $booking['city'] . ', ' . $booking['country']); ?>
                                    </p>
                                    
                                    <div class="row">
                                        <div class="col-md-6">
                                            <small class="text-muted d-block">
                                                <i class="fas fa-calendar"></i> 
                                                Check-in: <?php echo $checkin_date->format('d.m.Y'); ?>
                                            </small>
                                            <small class="text-muted d-block">
                                                <i class="fas fa-calendar"></i> 
                                                Check-out: <?php echo $checkout_date->format('d.m.Y'); ?>
                                            </small>
                                            <small class="text-muted d-block">
                                                <i class="fas fa-moon"></i> 
                                                <?php echo $days; ?> <?php echo $days == 1 ? 'noapte' : 'nopți'; ?>
                                            </small>
                                        </div>
                                        <div class="col-md-6">
                                            <small class="text-muted d-block">
                                                <i class="fas fa-users"></i> 
                                                <?php echo $booking['guests']; ?> oaspeți
                                            </small>
                                            <small class="text-muted d-block">
                                                <i class="fas fa-user"></i> 
                                                Proprietar: <?php echo htmlspecialchars($booking['owner_name']); ?>
                                            </small>
                                            <small class="text-muted d-block">
                                                <strong>ID: #<?php echo $booking['bid']; ?></strong>
                                            </small>
                                        </div>
                                    </div>
                                    
                                    <?php if (!empty($booking['specreq'])): ?>
                                        <div class="mt-2">
                                            <small><strong>Cerințe speciale:</strong></small>
                                            <p class="small text-muted mb-0"><?php echo htmlspecialchars($booking['specreq']); ?></p>
                                        </div>
                                    <?php endif; ?>
                                </div>
                                
                                <!-- Guest & Actions -->
                                <div class="col-lg-4">
                                    <div class="text-end">
                                        <h4 class="text-primary mb-2">
                                            <?php echo number_format($booking['total_price'], 0); ?> RON
                                        </h4>
                                        
                                        <div class="mb-3">
                                            <strong>Oaspete:</strong><br>
                                            <small><?php echo htmlspecialchars($booking['username']); ?></small><br>
                                            <small class="text-muted"><?php echo htmlspecialchars($booking['email']); ?></small><br>
                                            <?php if ($booking['phone']): ?>
                                                <small class="text-muted">
                                                    <i class="fas fa-phone"></i> <?php echo htmlspecialchars($booking['phone']); ?>
                                                </small>
                                            <?php endif; ?>
                                            <br><small class="text-muted">
                                                Rezervat: <?php echo $booking_date->format('d.m.Y H:i'); ?>
                                            </small>
                                        </div>
                                        
                                        <div class="d-flex flex-column gap-2">
                                            <?php if ($booking['status'] === 'pending'): ?>
                                                <form method="POST" style="display: inline;">
                                                    <input type="hidden" name="booking_id" value="<?php echo $booking['bid']; ?>">
                                                    <input type="hidden" name="action" value="confirm">
                                                    <button type="submit" class="btn btn-success btn-sm w-100" 
                                                            onclick="return confirm('Confirmați această rezervare?')">
                                                        <i class="fas fa-check"></i> Confirmă
                                                    </button>
                                                </form>
                                                <form method="POST" style="display: inline;">
                                                    <input type="hidden" name="booking_id" value="<?php echo $booking['bid']; ?>">
                                                    <input type="hidden" name="action" value="cancel">
                                                    <button type="submit" class="btn btn-warning btn-sm w-100" 
                                                            onclick="return confirm('Anulați această rezervare?')">
                                                        <i class="fas fa-times"></i> Anulează
                                                    </button>
                                                </form>
                                            <?php endif; ?>
                                            
                                            <a href="../property_details.php?id=<?php echo $booking['pid']; ?>" 
                                               class="btn btn-outline-primary btn-sm">
                                                <i class="fas fa-eye"></i> Vezi proprietatea
                                            </a>
                                            
                                            <?php if ($booking['status'] === 'cancelled'): ?>
                                                <form method="POST" style="display: inline;">
                                                    <input type="hidden" name="booking_id" value="<?php echo $booking['bid']; ?>">
                                                    <input type="hidden" name="action" value="delete">
                                                    <button type="submit" class="btn btn-danger btn-sm w-100" 
                                                            onclick="return confirm('ATENȚIE! Această acțiune va șterge definitiv rezervarea. Continuați?')">
                                                        <i class="fas fa-trash"></i> Șterge
                                                    </button>
                                                </form>
                                            <?php endif; ?>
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
