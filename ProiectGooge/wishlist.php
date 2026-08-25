<?php
session_start();
require_once 'config/database.php';
require_once 'config/auth.php';

// Check if user is logged in
if (!isset($_SESSION['user_id'])) {
    header('Location: login.php');
    exit();
}

$database = new Database();
$db = $database->getConnection();
$auth = new Auth($db);

$user_id = $_SESSION['user_id'];
$message = '';
$error = '';

// Handle wishlist actions
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (isset($_POST['action']) && isset($_POST['property_id'])) {
        $property_id = (int)$_POST['property_id'];
        
        try {
            if ($_POST['action'] === 'add') {
                // Check if already in wishlist
                $check_query = "SELECT id FROM wishlist WHERE user_id = :user_id AND property_id = :property_id";
                $check_stmt = $db->prepare($check_query);
                $check_stmt->bindParam(':user_id', $user_id);
                $check_stmt->bindParam(':property_id', $property_id);
                $check_stmt->execute();
                
                if ($check_stmt->rowCount() === 0) {
                    $add_query = "INSERT INTO wishlist (user_id, property_id, created_at) VALUES (:user_id, :property_id, NOW())";
                    $add_stmt = $db->prepare($add_query);
                    $add_stmt->bindParam(':user_id', $user_id);
                    $add_stmt->bindParam(':property_id', $property_id);
                    $add_stmt->execute();
                    
                    // Log activity
                    $log_query = "INSERT INTO activity_log (uid, role, operation, details, timestamp) VALUES (:uid, :role, 'WISHLIST_ADD', :details, NOW())";
                    $log_stmt = $db->prepare($log_query);
                    $log_details = "Added property #$property_id to wishlist";
                    $log_stmt->bindParam(':uid', $user_id);
                    $log_stmt->bindValue(':role', $_SESSION['user_role'] ?? null);
                    $log_stmt->bindParam(':details', $log_details);
                    $log_stmt->execute();
                    
                    $message = 'Proprietatea a fost adăugată în lista de dorințe!';
                } else {
                    $error = 'Proprietatea este deja în lista de dorințe!';
                }
            } elseif ($_POST['action'] === 'remove') {
                $remove_query = "DELETE FROM wishlist WHERE user_id = :user_id AND property_id = :property_id";
                $remove_stmt = $db->prepare($remove_query);
                $remove_stmt->bindParam(':user_id', $user_id);
                $remove_stmt->bindParam(':property_id', $property_id);
                $remove_stmt->execute();
                
                // Log activity
                $log_query = "INSERT INTO activity_log (uid, role, operation, details, timestamp) VALUES (:uid, :role, 'WISHLIST_REMOVE', :details, NOW())";
                $log_stmt = $db->prepare($log_query);
                $log_details = "Removed property #$property_id from wishlist";
                $log_stmt->bindParam(':uid', $user_id);
                $log_stmt->bindValue(':role', $_SESSION['user_role'] ?? null);
                $log_stmt->bindParam(':details', $log_details);
                $log_stmt->execute();
                
                $message = 'Proprietatea a fost eliminată din lista de dorințe!';
            }
        } catch (Exception $e) {
            $error = 'A apărut o eroare: ' . $e->getMessage();
        }
    }
}

// Get wishlist properties
$query = "SELECT p.*, l.city, l.country, l.region, w.created_at as added_date,
         (SELECT url FROM images WHERE pid = p.pid ORDER BY ordine LIMIT 1) as image_url,
         (SELECT AVG(rating) FROM review WHERE pid = p.pid) as avg_rating,
         (SELECT COUNT(*) FROM review WHERE pid = p.pid) as review_count,
         u.name as owner_name
         FROM wishlist w
         JOIN property p ON w.property_id = p.pid
         JOIN location l ON p.lid = l.lid
         JOIN user_acc u ON p.ownerid = u.uid
         WHERE w.user_id = :user_id
         ORDER BY w.created_at DESC";

$stmt = $db->prepare($query);
$stmt->bindParam(':user_id', $user_id);
$stmt->execute();
$wishlist_properties = $stmt->fetchAll(PDO::FETCH_ASSOC);

// Get wishlist statistics
$stats_query = "SELECT 
                COUNT(*) as total_items,
                AVG(p.price) as avg_price,
                MIN(p.price) as min_price,
                MAX(p.price) as max_price
                FROM wishlist w
                JOIN property p ON w.property_id = p.pid
                WHERE w.user_id = :user_id";
$stats_stmt = $db->prepare($stats_query);
$stats_stmt->bindParam(':user_id', $user_id);
$stats_stmt->execute();
$stats = $stats_stmt->fetch(PDO::FETCH_ASSOC);
?>

<!DOCTYPE html>
<html lang="ro">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Lista de Dorințe - BookingApp</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.1.3/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.0.0/css/all.min.css" rel="stylesheet">
    <link href="assets/css/style.css" rel="stylesheet">
    <style>
        .wishlist-header {
            background: linear-gradient(135deg, #667eea 0%, #764ba2 100%);
            color: white;
            padding: 40px 0;
            border-radius: 15px;
            margin-bottom: 30px;
        }
        .stats-card {
            transition: transform 0.2s, box-shadow 0.2s;
            border: none;
            border-radius: 15px;
        }
        .stats-card:hover {
            transform: translateY(-3px);
            box-shadow: 0 8px 25px rgba(0,0,0,0.15);
        }
        .property-card {
            transition: all 0.3s ease;
            border: none;
            box-shadow: 0 2px 15px rgba(0,0,0,0.1);
            border-radius: 15px;
            overflow: hidden;
        }
        .property-card:hover {
            transform: translateY(-5px);
            box-shadow: 0 8px 25px rgba(0,0,0,0.15);
        }
        .wishlist-actions {
            position: absolute;
            top: 10px;
            right: 10px;
            z-index: 2;
        }
        .added-date {
            background: rgba(0,0,0,0.7);
            color: white;
            padding: 5px 10px;
            border-radius: 15px;
            font-size: 0.8rem;
            position: absolute;
            bottom: 10px;
            left: 10px;
            z-index: 2;
        }
        .empty-wishlist {
            background: white;
            border-radius: 15px;
            padding: 60px 20px;
            text-align: center;
            box-shadow: 0 2px 15px rgba(0,0,0,0.1);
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
                        <a class="nav-link" href="advanced_search.php">Căutare Avansată</a>
                    </li>
                    <li class="nav-item">
                        <a class="nav-link" href="dashboard.php">Dashboard</a>
                    </li>
                    <li class="nav-item">
                        <a class="nav-link active" href="wishlist.php">Lista de Dorințe</a>
                    </li>
                    <li class="nav-item">
                        <a class="nav-link" href="bookings.php">Rezervările mele</a>
                    </li>
                    <?php if($auth->hasRole('host') || $auth->hasRole('admin')): ?>
                        <li class="nav-item">
                            <a class="nav-link" href="manage_properties.php">Administrare proprietăți</a>
                        </li>
                    <?php endif; ?>
                    <?php if($auth->hasRole('admin')): ?>
                        <li class="nav-item">
                            <a class="nav-link" href="admin/dashboard.php">Dashboard Admin</a>
                        </li>
                    <?php endif; ?>
                </ul>
                <ul class="navbar-nav">
                    <li class="nav-item dropdown">
                        <a class="nav-link dropdown-toggle" href="#" id="navbarDropdown" role="button" data-bs-toggle="dropdown">
                            <i class="fas fa-user"></i> <?php echo htmlspecialchars($_SESSION['user_name']); ?>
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
        <div class="wishlist-header">
            <div class="container">
                <div class="row align-items-center">
                    <div class="col-md-8">
                        <h1 class="h2 mb-2">
                            <i class="fas fa-heart"></i> Lista mea de dorințe
                        </h1>
                        <p class="mb-0">Proprietățile tale favorite salvate pentru mai târziu</p>
                    </div>
                    <div class="col-md-4 text-end">
                        <div class="d-flex align-items-center justify-content-end">
                            <span class="badge bg-white text-dark fs-6">
                                <?php echo count($wishlist_properties); ?> proprietăți
                            </span>
                        </div>
                    </div>
                </div>
            </div>
        </div>

        <!-- Messages -->
        <?php if ($message): ?>
            <div class="alert alert-success alert-dismissible fade show" role="alert">
                <i class="fas fa-check-circle"></i> <?php echo htmlspecialchars($message); ?>
                <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
            </div>
        <?php endif; ?>

        <?php if ($error): ?>
            <div class="alert alert-danger alert-dismissible fade show" role="alert">
                <i class="fas fa-exclamation-triangle"></i> <?php echo htmlspecialchars($error); ?>
                <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
            </div>
        <?php endif; ?>

        <?php if (!empty($wishlist_properties)): ?>
            <!-- Statistics -->
            <div class="row mb-4">
                <div class="col-md-3 mb-3">
                    <div class="card stats-card text-center">
                        <div class="card-body">
                            <i class="fas fa-heart fa-2x text-danger mb-2"></i>
                            <h4 class="card-title"><?php echo $stats['total_items']; ?></h4>
                            <p class="card-text text-muted">Proprietăți salvate</p>
                        </div>
                    </div>
                </div>
                <div class="col-md-3 mb-3">
                    <div class="card stats-card text-center">
                        <div class="card-body">
                            <i class="fas fa-chart-line fa-2x text-success mb-2"></i>
                            <h4 class="card-title"><?php echo $stats['avg_price'] ? number_format($stats['avg_price'], 0) : '0'; ?> RON</h4>
                            <p class="card-text text-muted">Preț mediu</p>
                        </div>
                    </div>
                </div>
                <div class="col-md-3 mb-3">
                    <div class="card stats-card text-center">
                        <div class="card-body">
                            <i class="fas fa-euro-sign fa-2x text-primary mb-2"></i>
                            <h4 class="card-title"><?php echo $stats['min_price'] ? number_format($stats['min_price'], 0) : '0'; ?> RON</h4>
                            <p class="card-text text-muted">Cel mai mic preț</p>
                        </div>
                    </div>
                </div>
                <div class="col-md-3 mb-3">
                    <div class="card stats-card text-center">
                        <div class="card-body">
                            <i class="fas fa-star fa-2x text-warning mb-2"></i>
                            <h4 class="card-title"><?php echo $stats['max_price'] ? number_format($stats['max_price'], 0) : '0'; ?> RON</h4>
                            <p class="card-text text-muted">Cel mai mare preț</p>
                        </div>
                    </div>
                </div>
            </div>

            <!-- Wishlist Properties -->
            <div class="row">
                <?php foreach($wishlist_properties as $property): 
                    $avg_rating = $property['avg_rating'] ? round($property['avg_rating'], 1) : 0;
                ?>
                    <div class="col-md-6 col-lg-4 mb-4">
                        <div class="card property-card h-100">
                            <div class="position-relative">
                                <img src="<?php echo $property['image_url'] ?: 'https://via.placeholder.com/300x200'; ?>" 
                                     class="card-img-top" style="height: 220px; object-fit: cover;" 
                                     alt="<?php echo htmlspecialchars($property['type']); ?>">
                                
                                <!-- Remove from wishlist button -->
                                <div class="wishlist-actions">
                                    <form method="POST" style="display: inline;">
                                        <input type="hidden" name="action" value="remove">
                                        <input type="hidden" name="property_id" value="<?php echo $property['pid']; ?>">
                                        <button type="submit" class="btn btn-danger btn-sm" 
                                                onclick="return confirm('Sigur vrei să elimini această proprietate din lista de dorințe?')"
                                                title="Elimină din lista de dorințe">
                                            <i class="fas fa-heart-broken"></i>
                                        </button>
                                    </form>
                                </div>
                                
                                <!-- Added date -->
                                <div class="added-date">
                                    <i class="fas fa-calendar-plus"></i> 
                                    <?php echo date('d M Y', strtotime($property['added_date'])); ?>
                                </div>
                                
                                <?php if($avg_rating >= 4.5): ?>
                                    <span class="badge bg-warning position-absolute" style="top: 50px; right: 10px;">
                                        <i class="fas fa-crown"></i> Top Rated
                                    </span>
                                <?php endif; ?>
                            </div>
                            
                            <div class="card-body d-flex flex-column">
                                <h6 class="card-title"><?php echo htmlspecialchars($property['type']); ?></h6>
                                <p class="text-muted mb-2">
                                    <i class="fas fa-map-marker-alt"></i> 
                                    <?php echo htmlspecialchars($property['city'] . ', ' . $property['country']); ?>
                                </p>
                                <p class="card-text small flex-grow-1">
                                    <?php echo htmlspecialchars(substr($property['description'], 0, 100)) . '...'; ?>
                                </p>
                                
                                <div class="mb-2">
                                    <small class="text-muted">
                                        <i class="fas fa-users"></i> <?php echo $property['guests']; ?> oaspeți |
                                        <i class="fas fa-bed"></i> <?php echo $property['bedrooms']; ?> dormitoare |
                                        <i class="fas fa-bath"></i> <?php echo $property['bathrooms']; ?> băi
                                    </small>
                                </div>
                                
                                <div class="d-flex justify-content-between align-items-center mb-2">
                                    <div>
                                        <span class="h6 text-primary"><?php echo number_format($property['price'], 0); ?> RON</span>
                                        <small class="text-muted">/noapte</small>
                                    </div>
                                    <?php if($avg_rating > 0): ?>
                                        <div>
                                            <span class="badge bg-warning text-dark">
                                                <i class="fas fa-star"></i> <?php echo $avg_rating; ?>
                                            </span>
                                            <small class="text-muted">(<?php echo $property['review_count']; ?>)</small>
                                        </div>
                                    <?php endif; ?>
                                </div>
                                
                                <small class="text-muted mb-3">
                                    <i class="fas fa-user"></i> Proprietar: <?php echo htmlspecialchars($property['owner_name']); ?>
                                </small>
                            </div>
                            
                            <div class="card-footer bg-transparent">
                                <div class="d-grid gap-2">
                                    <a href="property_details.php?id=<?php echo $property['pid']; ?>" 
                                       class="btn btn-primary">
                                        <i class="fas fa-eye"></i> Vezi detalii și rezervă
                                    </a>
                                </div>
                            </div>
                        </div>
                    </div>
                <?php endforeach; ?>
            </div>
        <?php else: ?>
            <!-- Empty Wishlist -->
            <div class="empty-wishlist">
                <i class="fas fa-heart-broken fa-4x text-muted mb-4"></i>
                <h3>Lista ta de dorințe este goală</h3>
                <p class="text-muted mb-4">
                    Începe să explorezi proprietățile și adaugă-le pe cele care îți plac în lista de dorințe 
                    pentru a le putea găsi mai ușor mai târziu.
                </p>
                <div class="d-flex gap-3 justify-content-center">
                    <a href="properties.php" class="btn btn-primary">
                        <i class="fas fa-search"></i> Explorează proprietăți
                    </a>
                    <a href="advanced_search.php" class="btn btn-outline-primary">
                        <i class="fas fa-search-location"></i> Căutare avansată
                    </a>
                </div>
            </div>
        <?php endif; ?>

        <!-- Quick Actions -->
        <div class="row mt-5">
            <div class="col-12">
                <div class="card">
                    <div class="card-header">
                        <h5 class="mb-0">
                            <i class="fas fa-bolt"></i> Acțiuni rapide
                        </h5>
                    </div>
                    <div class="card-body">
                        <div class="row">
                            <div class="col-md-3 mb-2">
                                <a href="properties.php" class="btn btn-outline-primary w-100">
                                    <i class="fas fa-building"></i> Toate proprietățile
                                </a>
                            </div>
                            <div class="col-md-3 mb-2">
                                <a href="advanced_search.php" class="btn btn-outline-success w-100">
                                    <i class="fas fa-search-plus"></i> Căutare avansată
                                </a>
                            </div>
                            <div class="col-md-3 mb-2">
                                <a href="bookings.php" class="btn btn-outline-info w-100">
                                    <i class="fas fa-calendar-check"></i> Rezervările mele
                                </a>
                            </div>
                            <div class="col-md-3 mb-2">
                                <a href="dashboard.php" class="btn btn-outline-secondary w-100">
                                    <i class="fas fa-tachometer-alt"></i> Dashboard
                                </a>
                            </div>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </div>

    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.1.3/dist/js/bootstrap.bundle.min.js"></script>
    <script>
        // Auto-dismiss alerts after 5 seconds
        setTimeout(function() {
            const alerts = document.querySelectorAll('.alert');
            alerts.forEach(alert => {
                if (alert.classList.contains('show')) {
                    alert.classList.remove('show');
                    alert.classList.add('fade');
                }
            });
        }, 5000);
    </script>
</body>
</html>
