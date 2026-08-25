<?php
session_start();
require_once 'config/database.php';
require_once 'config/auth.php';



$database = new Database();
$db = $database->getConnection();
$auth = new Auth($db);

if (!$auth->isLoggedIn()) {
    header('Location: login.php');
    exit();
}

$user_id = $_SESSION['user_id'];
$user_role = $_SESSION['user_role'];
$user_name = $_SESSION['user_name'];

// Get user statistics
$stats = [];

// Common stats for all users
$query = "SELECT COUNT(*) as total_bookings FROM booking WHERE uid = :user_id";
$stmt = $db->prepare($query);
$stmt->bindParam(':user_id', $user_id);
$stmt->execute();
$stats['total_bookings'] = $stmt->fetch(PDO::FETCH_ASSOC)['total_bookings'];

$query = "SELECT COUNT(*) as confirmed_bookings FROM booking WHERE uid = :user_id AND status = 'confirmed'";
$stmt = $db->prepare($query);
$stmt->bindParam(':user_id', $user_id);
$stmt->execute();
$stats['confirmed_bookings'] = $stmt->fetch(PDO::FETCH_ASSOC)['confirmed_bookings'];

$query = "SELECT COUNT(*) as pending_bookings FROM booking WHERE uid = :user_id AND status = 'pending'";
$stmt = $db->prepare($query);
$stmt->bindParam(':user_id', $user_id);
$stmt->execute();
$stats['pending_bookings'] = $stmt->fetch(PDO::FETCH_ASSOC)['pending_bookings'];

// Get recent bookings
$query = "SELECT b.*, p.type, p.price, l.city, l.country, 
         (SELECT url FROM images WHERE pid = p.pid ORDER BY ordine LIMIT 1) as image_url
         FROM booking b 
         JOIN property p ON b.pid = p.pid 
         JOIN location l ON p.lid = l.lid 
         WHERE b.uid = :user_id 
         ORDER BY b.created_at DESC 
         LIMIT 5";
$stmt = $db->prepare($query);
$stmt->bindParam(':user_id', $user_id);
$stmt->execute();
$recent_bookings = $stmt->fetchAll(PDO::FETCH_ASSOC);

// Additional stats for hosts
$host_stats = [];
if ($user_role === 'host' || $user_role === 'admin') {
    $query = "SELECT COUNT(*) as total_properties FROM property WHERE ownerid = :user_id";
    $stmt = $db->prepare($query);
    $stmt->bindParam(':user_id', $user_id);
    $stmt->execute();
    $host_stats['total_properties'] = $stmt->fetch(PDO::FETCH_ASSOC)['total_properties'];
    
    $query = "SELECT COUNT(*) as active_properties FROM property WHERE ownerid = :user_id AND status = 'active'";
    $stmt = $db->prepare($query);
    $stmt->bindParam(':user_id', $user_id);
    $stmt->execute();
    $host_stats['active_properties'] = $stmt->fetch(PDO::FETCH_ASSOC)['active_properties'];
    
    $query = "SELECT COALESCE(SUM(total_price), 0) as total_revenue 
             FROM booking b 
             JOIN property p ON b.pid = p.pid 
             WHERE p.ownerid = :user_id AND b.status = 'confirmed'";
    $stmt = $db->prepare($query);
    $stmt->bindParam(':user_id', $user_id);
    $stmt->execute();
    $host_stats['total_revenue'] = $stmt->fetch(PDO::FETCH_ASSOC)['total_revenue'];
    
    // Get recent bookings for host's properties
    $query = "SELECT b.*, p.type, p.price, l.city, l.country, u.name as guest_name, u.email as guest_email,
             (SELECT url FROM images WHERE pid = p.pid ORDER BY ordine LIMIT 1) as image_url
             FROM booking b 
             JOIN property p ON b.pid = p.pid 
             JOIN location l ON p.lid = l.lid 
             JOIN user_acc u ON b.uid = u.uid
             WHERE p.ownerid = :user_id
             ORDER BY b.created_at DESC
             LIMIT 5";
    $stmt = $db->prepare($query);
    $stmt->bindParam(':user_id', $user_id);
    $stmt->execute();
    $host_bookings = $stmt->fetchAll(PDO::FETCH_ASSOC);
}

// Get activity log
$query = "SELECT *, operation AS action, timestamp AS created_at FROM activity_log WHERE uid = :user_id ORDER BY timestamp DESC LIMIT 10";
$stmt = $db->prepare($query);
$stmt->bindParam(':user_id', $user_id);
$stmt->execute();
$activities = $stmt->fetchAll(PDO::FETCH_ASSOC);
?>

<!DOCTYPE html>
<html lang="ro">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Dashboard - BookingApp</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.1.3/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.0.0/css/all.min.css" rel="stylesheet">
    <link href="assets/css/style.css" rel="stylesheet">
    <style>
        .stats-card {
            transition: transform 0.2s, box-shadow 0.2s;
        }
        .stats-card:hover {
            transform: translateY(-5px);
            box-shadow: 0 4px 25px rgba(0,0,0,0.15) !important;
        }
        .activity-item {
            border-left: 3px solid #007bff;
            padding-left: 15px;
            margin-bottom: 15px;
        }
        .activity-item:last-child {
            margin-bottom: 0;
        }
        .booking-card {
            transition: all 0.2s;
        }
        .booking-card:hover {
            box-shadow: 0 4px 15px rgba(0,0,0,0.1);
        }
    </style>
</head>
<body class="bg-light">
    <!-- Navigation -->
    <nav class="navbar navbar-expand-lg navbar-dark bg-primary">
        <div class="container">
            <a class="navbar-brand" href="index.php"><i class="fas fa-home"></i> BookingApp</a>
            <button class="navbar-toggler" type="button" data-bs-toggle="collapse" data-bs-target="#navbarNav">
                <span class="navbar-toggler-icon"></span>
            </button>
            <div class="collapse navbar-collapse" id="navbarNav">
                <ul class="navbar-nav me-auto">
                    <li class="nav-item">
                        <a class="nav-link" href="index.php">Acasă</a>
                    </li>
                    <li class="nav-item">
                        <a class="nav-link" href="properties.php">Proprietăți</a>
                    </li>
                    <li class="nav-item">
                        <a class="nav-link active" href="dashboard.php">Dashboard</a>
                    </li>
                    <li class="nav-item">
                        <a class="nav-link" href="bookings.php">Rezervările mele</a>
                    </li>
                    <?php if($user_role === 'host' || $user_role === 'admin'): ?>
                        <li class="nav-item">
                            <a class="nav-link" href="manage_properties.php">Administrare proprietăți</a>
                        </li>
                    <?php endif; ?>
                    <?php if($user_role === 'admin'): ?>
                        <li class="nav-item">
                            <a class="nav-link" href="admin/dashboard.php">Dashboard Admin</a>
                        </li>
                    <?php endif; ?>
                </ul>
                <ul class="navbar-nav">
                    <li class="nav-item dropdown">
                        <a class="nav-link dropdown-toggle" href="#" id="navbarDropdown" role="button" data-bs-toggle="dropdown">
                            <i class="fas fa-user"></i> <?php echo htmlspecialchars($user_name); ?>
                        </a>
                        <ul class="dropdown-menu">
                            <li><a class="dropdown-item" href="profile.php">Profil</a></li>
                            <li><hr class="dropdown-divider"></li>
                            <li><a class="dropdown-item" href="logout.php">Deconectare</a></li>
                        </ul>
                    </li>
                </ul>
            </div>
        </div>
    </nav>

    <div class="container my-4">
        <!-- Header -->
        <div class="row mb-4">
            <div class="col-12">
                <div class="d-flex justify-content-between align-items-center">
                    <div>
                        <h1 class="h3 mb-0">Bine ai venit, <?php echo htmlspecialchars($user_name); ?>! 👋</h1>
                        <p class="text-muted mb-0">Iată o privire generală asupra activității tale</p>
                    </div>
                    <div>
                        <span class="badge bg-primary fs-6">
                            <i class="fas fa-user-tag"></i> <?php echo ucfirst($user_role); ?>
                        </span>
                    </div>
                </div>
            </div>
        </div>

        <!-- Statistics Cards -->
        <div class="row mb-4">
            <div class="col-md-3 mb-3">
                <div class="card stats-card h-100 shadow-sm border-0">
                    <div class="card-body text-center">
                        <div class="mb-2">
                            <i class="fas fa-calendar-check fa-2x text-primary"></i>
                        </div>
                        <h4 class="card-title"><?php echo $stats['total_bookings']; ?></h4>
                        <p class="card-text text-muted">Total rezervări</p>
                    </div>
                </div>
            </div>
            <div class="col-md-3 mb-3">
                <div class="card stats-card h-100 shadow-sm border-0">
                    <div class="card-body text-center">
                        <div class="mb-2">
                            <i class="fas fa-check-circle fa-2x text-success"></i>
                        </div>
                        <h4 class="card-title text-success"><?php echo $stats['confirmed_bookings']; ?></h4>
                        <p class="card-text text-muted">Rezervări confirmate</p>
                    </div>
                </div>
            </div>
            <div class="col-md-3 mb-3">
                <div class="card stats-card h-100 shadow-sm border-0">
                    <div class="card-body text-center">
                        <div class="mb-2">
                            <i class="fas fa-clock fa-2x text-warning"></i>
                        </div>
                        <h4 class="card-title text-warning"><?php echo $stats['pending_bookings']; ?></h4>
                        <p class="card-text text-muted">În așteptare</p>
                    </div>
                </div>
            </div>
            <?php if($user_role === 'host' || $user_role === 'admin'): ?>
            <div class="col-md-3 mb-3">
                <div class="card stats-card h-100 shadow-sm border-0">
                    <div class="card-body text-center">
                        <div class="mb-2">
                            <i class="fas fa-euro-sign fa-2x text-info"></i>
                        </div>
                        <h4 class="card-title text-info"><?php echo number_format($host_stats['total_revenue'], 0); ?> RON</h4>
                        <p class="card-text text-muted">Venituri totale</p>
                    </div>
                </div>
            </div>
            <?php endif; ?>
        </div>

        <?php if($user_role === 'host' || $user_role === 'admin'): ?>
        <!-- Host Statistics -->
        <div class="row mb-4">
            <div class="col-md-6 mb-3">
                <div class="card stats-card h-100 shadow-sm border-0">
                    <div class="card-body text-center">
                        <div class="mb-2">
                            <i class="fas fa-building fa-2x text-secondary"></i>
                        </div>
                        <h4 class="card-title"><?php echo $host_stats['total_properties']; ?></h4>
                        <p class="card-text text-muted">Total proprietăți</p>
                    </div>
                </div>
            </div>
            <div class="col-md-6 mb-3">
                <div class="card stats-card h-100 shadow-sm border-0">
                    <div class="card-body text-center">
                        <div class="mb-2">
                            <i class="fas fa-home fa-2x text-success"></i>
                        </div>
                        <h4 class="card-title text-success"><?php echo $host_stats['active_properties']; ?></h4>
                        <p class="card-text text-muted">Proprietăți active</p>
                    </div>
                </div>
            </div>
        </div>
        <?php endif; ?>

        <div class="row">
            <!-- Recent Bookings -->
            <div class="col-lg-8 mb-4">
                <div class="card shadow-sm border-0">
                    <div class="card-header bg-white">
                        <div class="d-flex justify-content-between align-items-center">
                            <h5 class="mb-0">
                                <i class="fas fa-calendar-alt"></i> 
                                <?php echo ($user_role === 'host' || $user_role === 'admin') && isset($host_bookings) ? 'Rezervări recente pentru proprietățile tale' : 'Rezervările tale recente'; ?>
                            </h5>
                            <a href="<?php echo ($user_role === 'host' || $user_role === 'admin') ? 'property_bookings.php' : 'bookings.php'; ?>" class="btn btn-outline-primary btn-sm">
                                Vezi toate
                            </a>
                        </div>
                    </div>
                    <div class="card-body">
                        <?php 
                        $bookings_to_show = ($user_role === 'host' || $user_role === 'admin') && isset($host_bookings) ? $host_bookings : $recent_bookings;
                        if (empty($bookings_to_show)): 
                        ?>
                            <div class="text-center py-4">
                                <i class="fas fa-calendar-times fa-3x text-muted mb-3"></i>
                                <p class="text-muted">Nu ai rezervări încă.</p>
                                <?php if($user_role === 'client'): ?>
                                    <a href="properties.php" class="btn btn-primary">Explorează proprietățile</a>
                                <?php endif; ?>
                            </div>
                        <?php else: ?>
                            <?php foreach($bookings_to_show as $booking): ?>
                                <div class="booking-card mb-3 p-3 border rounded">
                                    <div class="row align-items-center">
                                        <div class="col-md-2">
                                            <img src="<?php echo $booking['image_url'] ?: 'https://via.placeholder.com/100x80'; ?>" 
                                                 class="img-fluid rounded" style="height: 80px; object-fit: cover; width: 100%;">
                                        </div>
                                        <div class="col-md-6">
                                            <h6 class="mb-1"><?php echo htmlspecialchars($booking['type']); ?></h6>
                                            <p class="mb-1 text-muted">
                                                <i class="fas fa-map-marker-alt"></i> 
                                                <?php echo htmlspecialchars($booking['city'] . ', ' . $booking['country']); ?>
                                            </p>
                                            <?php if(isset($booking['guest_name'])): ?>
                                                <p class="mb-1 text-muted">
                                                    <i class="fas fa-user"></i> <?php echo htmlspecialchars($booking['guest_name']); ?>
                                                </p>
                                            <?php endif; ?>
                                            <small class="text-muted">
                                                <i class="fas fa-calendar"></i> 
                                                <?php echo date('d M Y', strtotime($booking['checkin'])); ?> - 
                                                <?php echo date('d M Y', strtotime($booking['checkout'])); ?>
                                            </small>
                                        </div>
                                        <div class="col-md-2 text-center">
                                            <span class="badge bg-<?php 
                                                echo $booking['status'] === 'confirmed' ? 'success' : 
                                                    ($booking['status'] === 'pending' ? 'warning' : 'danger'); 
                                            ?>">
                                                <?php echo ucfirst($booking['status']); ?>
                                            </span>
                                        </div>
                                        <div class="col-md-2 text-end">
                                            <strong class="text-primary"><?php echo number_format($booking['total_price'], 0); ?> RON</strong>
                                        </div>
                                    </div>
                                </div>
                            <?php endforeach; ?>
                        <?php endif; ?>
                    </div>
                </div>
            </div>

            <!-- Activity Log -->
            <div class="col-lg-4 mb-4">
                <div class="card shadow-sm border-0">
                    <div class="card-header bg-white">
                        <h5 class="mb-0">
                            <i class="fas fa-history"></i> Activitate recentă
                        </h5>
                    </div>
                    <div class="card-body" style="max-height: 400px; overflow-y: auto;">
                        <?php if (empty($activities)): ?>
                            <div class="text-center py-4">
                                <i class="fas fa-history fa-2x text-muted mb-3"></i>
                                <p class="text-muted">Nicio activitate recentă.</p>
                            </div>
                        <?php else: ?>
                            <?php foreach($activities as $activity): ?>
                                <div class="activity-item">
                                    <div class="d-flex justify-content-between align-items-start">
                                        <div class="flex-grow-1">
                                            <p class="mb-1"><?php echo htmlspecialchars($activity['action']); ?></p>
                                            <small class="text-muted">
                                                <i class="fas fa-clock"></i> 
                                                <?php echo date('d M Y H:i', strtotime($activity['created_at'])); ?>
                                            </small>
                                        </div>
                                    </div>
                                </div>
                            <?php endforeach; ?>
                        <?php endif; ?>
                    </div>
                </div>
            </div>
        </div>

        <!-- Quick Actions -->
        <div class="row">
            <div class="col-12">
                <div class="card shadow-sm border-0">
                    <div class="card-header bg-white">
                        <h5 class="mb-0">
                            <i class="fas fa-bolt"></i> Acțiuni rapide
                        </h5>
                    </div>
                    <div class="card-body">
                        <div class="row">
                            <div class="col-md-3 mb-2">
                                <a href="properties.php" class="btn btn-outline-primary w-100">
                                    <i class="fas fa-search"></i> Caută proprietăți
                                </a>
                            </div>
                            <div class="col-md-3 mb-2">
                                <a href="bookings.php" class="btn btn-outline-secondary w-100">
                                    <i class="fas fa-calendar-alt"></i> Rezervările mele
                                </a>
                            </div>
                            <?php if($user_role === 'host' || $user_role === 'admin'): ?>
                                <div class="col-md-3 mb-2">
                                    <a href="manage_properties.php" class="btn btn-outline-success w-100">
                                        <i class="fas fa-plus"></i> Adaugă proprietate
                                    </a>
                                </div>
                                <div class="col-md-3 mb-2">
                                    <a href="property_bookings.php" class="btn btn-outline-info w-100">
                                        <i class="fas fa-chart-bar"></i> Gestionează rezervări
                                    </a>
                                </div>
                            <?php else: ?>
                                <div class="col-md-3 mb-2">
                                    <a href="profile.php" class="btn btn-outline-info w-100">
                                        <i class="fas fa-user"></i> Editează profil
                                    </a>
                                </div>
                                <div class="col-md-3 mb-2">
                                    <a href="index.php" class="btn btn-outline-dark w-100">
                                        <i class="fas fa-home"></i> Pagina principală
                                    </a>
                                </div>
                            <?php endif; ?>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </div>

    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.1.3/dist/js/bootstrap.bundle.min.js"></script>
</body>
</html>
