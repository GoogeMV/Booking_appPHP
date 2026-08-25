<?php
session_start();
require_once 'config/database.php';
require_once 'config/auth.php';

$database = new Database();
$db = $database->getConnection();
$auth = new Auth($db);
?>
<!DOCTYPE html>
<html lang="ro">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Booking App - Acasă</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.1.3/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.0.0/css/all.min.css" rel="stylesheet">
    <link href="assets/css/style.css" rel="stylesheet">
</head>
<body>

    <!-- Navigation -->
    <nav class="navbar navbar-expand-lg navbar-dark bg-primary">
        <div class="container">
            <a class="navbar-brand" href="#"><i class="fas fa-home"></i> BookingApp</a>
            <button class="navbar-toggler" type="button" data-bs-toggle="collapse" data-bs-target="#navbarNav">
                <span class="navbar-toggler-icon"></span>
            </button>
            <div class="collapse navbar-collapse" id="navbarNav">
                <ul class="navbar-nav me-auto">
                    <li class="nav-item">
                        <a class="nav-link active" href="index.php">Acasă</a>
                    </li>                    <li class="nav-item">
                        <a class="nav-link" href="properties.php">Proprietăți</a>
                    </li>
                    <?php if($auth->isLoggedIn()): ?>
                        <li class="nav-item">
                            <a class="nav-link" href="dashboard.php">Dashboard</a>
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
                    <?php endif; ?>
                </ul>
                <ul class="navbar-nav">
                    <?php if($auth->isLoggedIn()): ?>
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
                    <?php else: ?>
                        <li class="nav-item">
                            <a class="nav-link" href="login.php">Conectare</a>
                        </li>
                        <li class="nav-item">
                            <a class="nav-link" href="register.php">Înregistrare</a>
                        </li>
                    <?php endif; ?>
                </ul>
            </div>
        </div>
    </nav>

    <!-- Hero Section -->
    <section class="hero bg-primary text-white py-5">
        <div class="container">
            <div class="row align-items-center">
                <div class="col-lg-6">
                    <h1 class="display-4 fw-bold mb-4">Găsește locul perfect pentru vacanța ta</h1>
                    <p class="lead mb-4">Descoperă proprietăți unice și rezervă în câteva clicuri. De la apartamente moderne la vile de lux.</p>
                    <a href="properties.php" class="btn btn-light btn-lg">Explorează proprietățile</a>
                </div>
                <div class="col-lg-6 text-center">
                    <i class="fas fa-building display-1"></i>
                </div>
            </div>
        </div>
    </section>

    <!-- Search Section -->
    <section class="py-5 bg-light">
        <div class="container">
            <h2 class="text-center mb-4">Caută proprietăți</h2>
            <form action="properties.php" method="GET" class="row g-3">
                <div class="col-md-3">
                    <label for="city" class="form-label">Oraș</label>
                    <input type="text" class="form-control" id="city" name="city" placeholder="Introdu orașul">
                </div>
                <div class="col-md-2">
                    <label for="checkin" class="form-label">Check-in</label>
                    <input type="date" class="form-control" id="checkin" name="checkin">
                </div>
                <div class="col-md-2">
                    <label for="checkout" class="form-label">Check-out</label>
                    <input type="date" class="form-control" id="checkout" name="checkout">
                </div>
                <div class="col-md-2">
                    <label for="guests" class="form-label">Oaspeți</label>
                    <select class="form-select" id="guests" name="guests">
                        <option value="">Oricare</option>
                        <option value="1">1 oaspete</option>
                        <option value="2">2 oaspeți</option>
                        <option value="3">3 oaspeți</option>
                        <option value="4">4 oaspeți</option>
                        <option value="5">5+ oaspeți</option>
                    </select>
                </div>
                <div class="col-md-3">
                    <label for="price_max" class="form-label">Preț maxim</label>
                    <input type="number" class="form-control" id="price_max" name="price_max" placeholder="0">
                </div>
                <div class="col-12 text-center">
                    <button type="submit" class="btn btn-primary btn-lg">
                        <i class="fas fa-search"></i> Caută
                    </button>
                </div>
            </form>
        </div>
    </section>

    <!-- Featured Properties -->
    <section class="py-5">
        <div class="container">
            <h2 class="text-center mb-5">Proprietăți recomandate</h2>
            <div class="row" id="featured-properties">
                <?php
                // Fetch featured properties
                $query = "SELECT p.*, l.city, l.country, 
                         (SELECT url FROM images WHERE pid = p.pid ORDER BY ordine LIMIT 1) as image_url,
                         (SELECT AVG(rating) FROM review WHERE pid = p.pid) as avg_rating,
                         (SELECT COUNT(*) FROM review WHERE pid = p.pid) as review_count
                         FROM property p 
                         JOIN location l ON p.lid = l.lid 
                         WHERE p.favorite = 1 
                         ORDER BY p.pid DESC 
                         LIMIT 6";
                $stmt = $db->prepare($query);
                $stmt->execute();
                $properties = $stmt->fetchAll(PDO::FETCH_ASSOC);
                
                foreach($properties as $property):
                    $avg_rating = $property['avg_rating'] ? round($property['avg_rating'], 1) : 0;
                ?>
                <div class="col-md-4 mb-4">
                    <div class="card h-100 shadow-sm">
                        <img src="<?php echo $property['image_url'] ?: 'https://via.placeholder.com/300x200'; ?>" 
                             class="card-img-top" style="height: 200px; object-fit: cover;" 
                             alt="<?php echo htmlspecialchars($property['type']); ?>">
                        <div class="card-body">
                            <h5 class="card-title"><?php echo htmlspecialchars($property['type']); ?></h5>
                            <p class="card-text text-muted">
                                <i class="fas fa-map-marker-alt"></i> 
                                <?php echo htmlspecialchars($property['city'] . ', ' . $property['country']); ?>
                            </p>
                            <p class="card-text"><?php echo htmlspecialchars(substr($property['description'], 0, 100)) . '...'; ?></p>
                            <div class="d-flex justify-content-between align-items-center">
                                <div>
                                    <span class="h5 text-primary"><?php echo number_format($property['price'], 0); ?> RON</span>
                                    <small class="text-muted">/noapte</small>
                                </div>
                                <div>
                                    <?php if($avg_rating > 0): ?>
                                        <span class="badge bg-warning text-dark">
                                            <i class="fas fa-star"></i> <?php echo $avg_rating; ?> (<?php echo $property['review_count']; ?>)
                                        </span>
                                    <?php endif; ?>
                                </div>
                            </div>
                            <div class="mt-2">
                                <small class="text-muted">
                                    <i class="fas fa-users"></i> <?php echo $property['guests']; ?> oaspeți |
                                    <i class="fas fa-bed"></i> <?php echo $property['bedrooms']; ?> dormitoare |
                                    <i class="fas fa-bath"></i> <?php echo $property['bathrooms']; ?> băi
                                </small>
                            </div>
                        </div>
                        <div class="card-footer bg-transparent">
                            <a href="property_details.php?id=<?php echo $property['pid']; ?>" 
                               class="btn btn-primary w-100">Vezi detalii</a>
                        </div>
                    </div>
                </div>
                <?php endforeach; ?>
            </div>
        </div>
    </section>

    <!-- Footer -->
    <footer class="bg-dark text-white py-4">
        <div class="container text-center">
            <p>&copy; 2025 BookingApp. Toate drepturile rezervate.</p>
        </div>
    </footer>

    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.1.3/dist/js/bootstrap.bundle.min.js"></script>
    <script src="assets/js/main.js"></script>
</body>
</html>
