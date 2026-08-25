<?php
session_start();
require_once 'config/database.php';
require_once 'config/auth.php';

$database = new Database();
$db = $database->getConnection();
$auth = new Auth($db);

// Filters and search parameters
$city = isset($_GET['city']) ? $_GET['city'] : '';
$checkin = isset($_GET['checkin']) ? $_GET['checkin'] : '';
$checkout = isset($_GET['checkout']) ? $_GET['checkout'] : '';
$guests = isset($_GET['guests']) ? $_GET['guests'] : '';
$price_min = isset($_GET['price_min']) ? (int)$_GET['price_min'] : 0;
$price_max = isset($_GET['price_max']) ? (int)$_GET['price_max'] : 10000;
$type = isset($_GET['type']) ? $_GET['type'] : '';
$features = isset($_GET['features']) ? $_GET['features'] : [];
$sort = isset($_GET['sort']) ? $_GET['sort'] : 'price_asc';

// Build WHERE clause
$where_conditions = [];
$params = [];

if (!empty($city)) {
    $where_conditions[] = "(l.city LIKE :city OR l.country LIKE :city OR l.region LIKE :city)";
    $params[':city'] = '%' . $city . '%';
}

if (!empty($guests)) {
    $where_conditions[] = "p.guests >= :guests";
    $params[':guests'] = $guests;
}

if ($price_min > 0) {
    $where_conditions[] = "p.price >= :price_min";
    $params[':price_min'] = $price_min;
}

if ($price_max < 10000) {
    $where_conditions[] = "p.price <= :price_max";
    $params[':price_max'] = $price_max;
}

if (!empty($type)) {
    $where_conditions[] = "p.type LIKE :type";
    $params[':type'] = '%' . $type . '%';
}

// Check availability if dates are provided
if (!empty($checkin) && !empty($checkout)) {
    $where_conditions[] = "p.pid NOT IN (
        SELECT DISTINCT pid FROM booking 
        WHERE (checkin <= :checkout AND checkout >= :checkin)
    )";
    $params[':checkin'] = $checkin;
    $params[':checkout'] = $checkout;
}

// Build ORDER BY clause
$order_by = "";
switch ($sort) {
    case 'price_desc':
        $order_by = "ORDER BY p.price DESC";
        break;
    case 'price_asc':
        $order_by = "ORDER BY p.price ASC";
        break;
    case 'rating_desc':
        $order_by = "ORDER BY avg_rating DESC";
        break;
    case 'guests_desc':
        $order_by = "ORDER BY p.guests DESC";
        break;
    default:
        $order_by = "ORDER BY p.price ASC";
}

$where_clause = !empty($where_conditions) ? "WHERE " . implode(" AND ", $where_conditions) : "";

// Get properties
$query = "SELECT p.*, l.city, l.country, l.region, l.address,
         (SELECT url FROM images WHERE pid = p.pid ORDER BY ordine LIMIT 1) as image_url,
         (SELECT AVG(rating) FROM review WHERE pid = p.pid) as avg_rating,
         (SELECT COUNT(*) FROM review WHERE pid = p.pid) as review_count
         FROM property p 
         JOIN location l ON p.lid = l.lid 
         $where_clause
         $order_by";

$stmt = $db->prepare($query);
foreach ($params as $key => $value) {
    $stmt->bindValue($key, $value);
}
$stmt->execute();
$properties = $stmt->fetchAll(PDO::FETCH_ASSOC);

// Get property types for filter
$types_query = "SELECT DISTINCT type FROM property ORDER BY type";
$types_stmt = $db->prepare($types_query);
$types_stmt->execute();
$property_types = $types_stmt->fetchAll(PDO::FETCH_COLUMN);

// Get available features
$features_query = "SELECT * FROM features";
$features_stmt = $db->prepare($features_query);
$features_stmt->execute();
$available_features = $features_stmt->fetchAll(PDO::FETCH_ASSOC);
?>

<!DOCTYPE html>
<html lang="ro">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Proprietăți - BookingApp</title>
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
                        <a class="nav-link active" href="properties.php">Proprietăți</a>
                    </li>
                    <?php if($auth->isLoggedIn()): ?>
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

    <div class="container mt-4">
        <div class="row">
            <!-- Filters Sidebar -->
            <div class="col-lg-3">
                <div class="filter-section mb-4">
                    <h5><i class="fas fa-filter"></i> Filtrează rezultatele</h5>
                    <form method="GET" action="" id="filter-form">
                        <!-- Search -->
                        <div class="mb-3">
                            <label for="city" class="form-label">Căutare locație</label>
                            <input type="text" class="form-control" id="city" name="city" 
                                   value="<?php echo htmlspecialchars($city); ?>" 
                                   placeholder="Oraș, țară, regiune...">
                        </div>

                        <!-- Dates -->
                        <div class="row mb-3">
                            <div class="col-6">
                                <label for="checkin" class="form-label">Check-in</label>
                                <input type="date" class="form-control" id="checkin" name="checkin" 
                                       value="<?php echo $checkin; ?>" min="<?php echo date('Y-m-d'); ?>">
                            </div>
                            <div class="col-6">
                                <label for="checkout" class="form-label">Check-out</label>
                                <input type="date" class="form-control" id="checkout" name="checkout" 
                                       value="<?php echo $checkout; ?>" min="<?php echo date('Y-m-d'); ?>">
                            </div>
                        </div>

                        <!-- Guests -->
                        <div class="mb-3">
                            <label for="guests" class="form-label">Oaspeți</label>
                            <select class="form-select" id="guests" name="guests">
                                <option value="">Oricare</option>
                                <?php for($i = 1; $i <= 10; $i++): ?>
                                    <option value="<?php echo $i; ?>" <?php echo ($guests == $i) ? 'selected' : ''; ?>>
                                        <?php echo $i; ?> oaspet<?php echo $i > 1 ? 'e' : ''; ?>
                                    </option>
                                <?php endfor; ?>
                            </select>
                        </div>

                        <!-- Price Range -->
                        <div class="mb-3">
                            <label for="price_range" class="form-label">Preț pe noapte</label>
                            <div class="row">
                                <div class="col-6">
                                    <input type="number" class="form-control" name="price_min" 
                                           value="<?php echo $price_min; ?>" placeholder="Min" min="0">
                                </div>
                                <div class="col-6">
                                    <input type="number" class="form-control" name="price_max" 
                                           value="<?php echo $price_max; ?>" placeholder="Max" min="0">
                                </div>
                            </div>
                        </div>

                        <!-- Property Type -->
                        <div class="mb-3">
                            <label for="type" class="form-label">Tipul proprietății</label>
                            <select class="form-select" id="type" name="type">
                                <option value="">Toate tipurile</option>
                                <?php foreach($property_types as $pt): ?>
                                    <option value="<?php echo $pt; ?>" <?php echo ($type == $pt) ? 'selected' : ''; ?>>
                                        <?php echo ucfirst($pt); ?>
                                    </option>
                                <?php endforeach; ?>
                            </select>
                        </div>

                        <!-- Sort -->
                        <div class="mb-3">
                            <label for="sort" class="form-label">Sortează după</label>
                            <select class="form-select" id="sort" name="sort">
                                <option value="price_asc" <?php echo ($sort == 'price_asc') ? 'selected' : ''; ?>>Preț crescător</option>
                                <option value="price_desc" <?php echo ($sort == 'price_desc') ? 'selected' : ''; ?>>Preț descrescător</option>
                                <option value="rating_desc" <?php echo ($sort == 'rating_desc') ? 'selected' : ''; ?>>Rating</option>
                                <option value="guests_desc" <?php echo ($sort == 'guests_desc') ? 'selected' : ''; ?>>Număr oaspeți</option>
                            </select>
                        </div>

                        <button type="submit" class="btn btn-primary w-100">
                            <i class="fas fa-search"></i> Aplică filtrele
                        </button>

                        <a href="properties.php" class="btn btn-outline-secondary w-100 mt-2">
                            <i class="fas fa-times"></i> Resetează
                        </a>
                    </form>
                </div>
            </div>

            <!-- Properties List -->
            <div class="col-lg-9">
                <div class="d-flex justify-content-between align-items-center mb-4">
                    <h2>Proprietăți disponibile</h2>
                    <span class="text-muted"><?php echo count($properties); ?> rezultate găsite</span>
                </div>

                <?php if (empty($properties)): ?>
                    <div class="text-center py-5">
                        <i class="fas fa-home fa-4x text-muted mb-3"></i>
                        <h4>Nu au fost găsite proprietăți</h4>
                        <p class="text-muted">Încercați să modificați criteriile de căutare.</p>
                        <a href="properties.php" class="btn btn-primary">Vezi toate proprietățile</a>
                    </div>
                <?php else: ?>
                    <div class="row">
                        <?php foreach($properties as $property): 
                            $avg_rating = $property['avg_rating'] ? round($property['avg_rating'], 1) : 0;
                        ?>
                        <div class="col-md-6 col-xl-4 mb-4">
                            <div class="card h-100 shadow-sm property-card">
                                <div class="position-relative">
                                    <img src="<?php echo $property['image_url'] ?: 'https://via.placeholder.com/300x200'; ?>" 
                                         class="card-img-top property-image" 
                                         alt="<?php echo htmlspecialchars($property['type']); ?>">
                                    <?php if($property['favorite']): ?>
                                        <span class="badge bg-warning position-absolute top-0 end-0 m-2">
                                            <i class="fas fa-star"></i> Recomandat
                                        </span>
                                    <?php endif; ?>
                                </div>
                                <div class="card-body">
                                    <h5 class="card-title"><?php echo htmlspecialchars($property['type']); ?></h5>
                                    <p class="card-text text-muted">
                                        <i class="fas fa-map-marker-alt"></i> 
                                        <?php echo htmlspecialchars($property['city'] . ', ' . $property['country']); ?>
                                    </p>
                                    <p class="card-text"><?php echo htmlspecialchars(substr($property['description'], 0, 80)) . '...'; ?></p>
                                    
                                    <div class="row text-center mb-3">
                                        <div class="col-4">
                                            <small class="text-muted">
                                                <i class="fas fa-users"></i><br>
                                                <?php echo $property['guests']; ?> oaspeți
                                            </small>
                                        </div>
                                        <div class="col-4">
                                            <small class="text-muted">
                                                <i class="fas fa-bed"></i><br>
                                                <?php echo $property['bedrooms']; ?> dormitoare
                                            </small>
                                        </div>
                                        <div class="col-4">
                                            <small class="text-muted">
                                                <i class="fas fa-bath"></i><br>
                                                <?php echo $property['bathrooms']; ?> băi
                                            </small>
                                        </div>
                                    </div>

                                    <div class="d-flex justify-content-between align-items-center">
                                        <div>
                                            <span class="h5 text-primary"><?php echo number_format($property['price'], 0); ?> RON</span>
                                            <small class="text-muted">/noapte</small>
                                        </div>
                                        <div>
                                            <?php if($avg_rating > 0): ?>
                                                <span class="badge bg-warning text-dark">
                                                    <i class="fas fa-star"></i> <?php echo $avg_rating; ?>
                                                </span>
                                            <?php endif; ?>
                                        </div>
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
                <?php endif; ?>
            </div>
        </div>
    </div>

    <!-- Footer -->
    <footer class="bg-dark text-white py-4 mt-5">
        <div class="container text-center">
            <p>&copy; 2025 BookingApp. Toate drepturile rezervate.</p>
        </div>
    </footer>

    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.1.3/dist/js/bootstrap.bundle.min.js"></script>
    <script src="assets/js/main.js"></script>
</body>
</html>
