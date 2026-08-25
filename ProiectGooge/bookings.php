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

// Get user's bookings
$query = "SELECT b.*, p.type, p.price, l.city, l.country, l.address,
         (SELECT url FROM images WHERE pid = p.pid ORDER BY ordine LIMIT 1) as image_url
         FROM booking b
         JOIN property p ON b.pid = p.pid
         JOIN location l ON p.lid = l.lid
         WHERE b.uid = :uid
         ORDER BY b.checkin DESC";

$stmt = $db->prepare($query);
$stmt->bindParam(':uid', $_SESSION['user_id']);
$stmt->execute();
$bookings = $stmt->fetchAll(PDO::FETCH_ASSOC);
?>

<!DOCTYPE html>
<html lang="ro">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Rezervările mele - BookingApp</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.1.3/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.0.0/css/all.min.css" rel="stylesheet">
    <link href="assets/css/style.css" rel="stylesheet">
</head>
<body>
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
                        <a class="nav-link active" href="bookings.php">Rezervările mele</a>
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

    <div class="container mt-4">
        <?php if (!empty($_SESSION['success_message'])): ?>
            <div class="alert alert-success" role="alert">
                <i class="fas fa-check-circle"></i> <?php echo htmlspecialchars($_SESSION['success_message']); unset($_SESSION['success_message']); ?>
            </div>
        <?php endif; ?>
        <?php if (!empty($_SESSION['error_message'])): ?>
            <div class="alert alert-danger" role="alert">
                <i class="fas fa-exclamation-triangle"></i> <?php echo htmlspecialchars($_SESSION['error_message']); unset($_SESSION['error_message']); ?>
            </div>
        <?php endif; ?>

        <div class="d-flex justify-content-between align-items-center mb-4">
            <h1><i class="fas fa-calendar-check"></i> Rezervările mele</h1>
            <a href="properties.php" class="btn btn-primary">
                <i class="fas fa-plus"></i> Rezervare nouă
            </a>
        </div>

        <?php if (empty($bookings)): ?>
            <div class="text-center py-5">
                <i class="fas fa-calendar-times fa-4x text-muted mb-3"></i>
                <h4>Nu aveți rezervări</h4>
                <p class="text-muted">Începeți să explorați proprietățile noastre!</p>
                <a href="properties.php" class="btn btn-primary">Caută proprietăți</a>
            </div>
        <?php else: ?>
            <div class="row">
                <?php foreach($bookings as $booking): 
                    $checkin_date = new DateTime($booking['checkin']);
                    $checkout_date = new DateTime($booking['checkout']);
                    $today = new DateTime();
                    
                    $status = '';
                    $status_class = '';
                    
                    if ($checkout_date < $today) {
                        $status = 'Finalizată';
                        $status_class = 'success';
                    } elseif ($checkin_date <= $today && $checkout_date >= $today) {
                        $status = 'În curs';
                        $status_class = 'info';
                    } else {
                        $status = 'Viitoare';
                        $status_class = 'warning';
                    }
                ?>
                <div class="col-lg-6 mb-4">
                    <div class="card h-100">
                        <div class="row g-0">
                            <div class="col-md-4">
                                <img src="<?php echo $booking['image_url'] ?: 'https://via.placeholder.com/200x150'; ?>" 
                                     class="img-fluid rounded-start h-100" style="object-fit: cover;" 
                                     alt="<?php echo htmlspecialchars($booking['type']); ?>">
                            </div>
                            <div class="col-md-8">
                                <div class="card-body">
                                    <div class="d-flex justify-content-between align-items-start mb-2">
                                        <h5 class="card-title"><?php echo htmlspecialchars($booking['type']); ?></h5>
                                        <span class="badge bg-<?php echo $status_class; ?>"><?php echo $status; ?></span>
                                    </div>
                                    
                                    <p class="card-text text-muted">
                                        <i class="fas fa-map-marker-alt"></i> 
                                        <?php echo htmlspecialchars($booking['city'] . ', ' . $booking['country']); ?>
                                    </p>
                                    
                                    <div class="mb-2">
                                        <small class="text-muted">
                                            <i class="fas fa-calendar"></i> 
                                            <?php echo $checkin_date->format('d.m.Y'); ?> - <?php echo $checkout_date->format('d.m.Y'); ?>
                                        </small>
                                    </div>
                                    
                                    <div class="mb-2">
                                        <small class="text-muted">
                                            <i class="fas fa-users"></i> <?php echo $booking['guests']; ?> oaspeți
                                        </small>
                                    </div>
                                    
                                    <div class="mb-2">
                                        <strong class="text-primary">
                                            <?php echo number_format($booking['total_price'], 0); ?> RON
                                        </strong>
                                    </div>
                                    
                                    <?php if (!empty($booking['specreq'])): ?>
                                        <div class="mb-2">
                                            <small><strong>Cerințe speciale:</strong> <?php echo htmlspecialchars($booking['specreq']); ?></small>
                                        </div>
                                    <?php endif; ?>
                                    
                                    <div class="d-flex gap-2">
                                        <a href="property_details.php?id=<?php echo $booking['pid']; ?>" 
                                           class="btn btn-outline-primary btn-sm">Vezi proprietatea</a>
                                        
                                        <?php if ($status === 'Finalizată'): ?>
                                            <button class="btn btn-outline-secondary btn-sm" 
                                                    data-bs-toggle="modal" 
                                                    data-bs-target="#reviewModal<?php echo $booking['bid']; ?>">
                                                <i class="fas fa-star"></i> Recenzie
                                            </button>
                                        <?php endif; ?>
                                        
                                        <small class="text-muted align-self-center">
                                            #<?php echo $booking['bid']; ?>
                                        </small>
                                    </div>
                                </div>
                            </div>
                        </div>
                    </div>
                </div>

                <!-- Review Modal -->
                <?php if ($status === 'Finalizată'): ?>
                <div class="modal fade" id="reviewModal<?php echo $booking['bid']; ?>" tabindex="-1">
                    <div class="modal-dialog">
                        <div class="modal-content">
                            <div class="modal-header">
                                <h5 class="modal-title">Scrie o recenzie</h5>
                                <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
                            </div>
                            <form action="add_review.php" method="POST">
                                <div class="modal-body">
                                    <input type="hidden" name="pid" value="<?php echo $booking['pid']; ?>">
                                    <input type="hidden" name="bid" value="<?php echo $booking['bid']; ?>">
                                    
                                    <div class="mb-3">
                                        <label class="form-label">Rating</label>
                                        <div class="rating-input">
                                            <?php for($i = 5; $i >= 1; $i--): ?>
                                                <input type="radio" name="rating" value="<?php echo $i; ?>" id="star<?php echo $i; ?>_<?php echo $booking['bid']; ?>" required>
                                                <label for="star<?php echo $i; ?>_<?php echo $booking['bid']; ?>"><i class="fas fa-star"></i></label>
                                            <?php endfor; ?>
                                        </div>
                                    </div>
                                    
                                    <div class="mb-3">
                                        <label for="review_text" class="form-label">Recenza dumneavoastră</label>
                                        <textarea class="form-control" name="review_text" rows="4" 
                                                  placeholder="Cum a fost experiența dumneavoastră?"></textarea>
                                    </div>
                                </div>
                                <div class="modal-footer">
                                    <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Anulează</button>
                                    <button type="submit" class="btn btn-primary">Trimite recenzia</button>
                                </div>
                            </form>
                        </div>
                    </div>
                </div>
                <?php endif; ?>
                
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
    <script src="assets/js/main.js"></script>
    <style>
        .rating-input {
            display: flex;
            flex-direction: row-reverse;
            justify-content: flex-end;
        }

        .rating-input input[type="radio"] {
            display: none;
        }

        .rating-input label {
            color: #ccc;
            font-size: 1.5rem;
            cursor: pointer;
            margin-right: 0.2rem;
        }

        .rating-input input[type="radio"]:checked ~ label,
        .rating-input label:hover,
        .rating-input label:hover ~ label {
            color: #ffc107;
        }
    </style>
</body>
</html>
