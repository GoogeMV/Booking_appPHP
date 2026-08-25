<?php
session_start();
require_once 'config/database.php';
require_once 'config/auth.php';

$database = new Database();
$db = $database->getConnection();
$auth = new Auth($db);

// Advanced search parameters
$search_term = isset($_GET['search']) ? $_GET['search'] : '';
$city = isset($_GET['city']) ? $_GET['city'] : '';
$country = isset($_GET['country']) ? $_GET['country'] : '';
$checkin = isset($_GET['checkin']) ? $_GET['checkin'] : '';
$checkout = isset($_GET['checkout']) ? $_GET['checkout'] : '';
$guests = isset($_GET['guests']) ? (int)$_GET['guests'] : 0;
$bedrooms = isset($_GET['bedrooms']) ? (int)$_GET['bedrooms'] : 0;
$bathrooms = isset($_GET['bathrooms']) ? (int)$_GET['bathrooms'] : 0;
$price_min = isset($_GET['price_min']) ? (int)$_GET['price_min'] : 0;
$price_max = isset($_GET['price_max']) ? (int)$_GET['price_max'] : 10000;
$property_type = isset($_GET['property_type']) ? $_GET['property_type'] : '';
$rating_min = isset($_GET['rating_min']) ? (float)$_GET['rating_min'] : 0;
$amenities = isset($_GET['amenities']) ? $_GET['amenities'] : [];
$sort_by = isset($_GET['sort_by']) ? $_GET['sort_by'] : 'price_asc';
$page = isset($_GET['page']) ? (int)$_GET['page'] : 1;
$per_page = 12;
$offset = ($page - 1) * $per_page;

// Build search query
$where_conditions = ["p.status = 'active'"];
$params = [];

if (!empty($search_term)) {
    $where_conditions[] = "(p.type LIKE :search OR p.description LIKE :search OR l.city LIKE :search OR l.country LIKE :search)";
    $params[':search'] = '%' . $search_term . '%';
}

if (!empty($city)) {
    $where_conditions[] = "l.city LIKE :city";
    $params[':city'] = '%' . $city . '%';
}

if (!empty($country)) {
    $where_conditions[] = "l.country LIKE :country";
    $params[':country'] = '%' . $country . '%';
}

if ($guests > 0) {
    $where_conditions[] = "p.guests >= :guests";
    $params[':guests'] = $guests;
}

if ($bedrooms > 0) {
    $where_conditions[] = "p.bedrooms >= :bedrooms";
    $params[':bedrooms'] = $bedrooms;
}

if ($bathrooms > 0) {
    $where_conditions[] = "p.bathrooms >= :bathrooms";
    $params[':bathrooms'] = $bathrooms;
}

if ($price_min > 0) {
    $where_conditions[] = "p.price >= :price_min";
    $params[':price_min'] = $price_min;
}

if ($price_max < 10000) {
    $where_conditions[] = "p.price <= :price_max";
    $params[':price_max'] = $price_max;
}

if (!empty($property_type)) {
    $where_conditions[] = "p.type = :property_type";
    $params[':property_type'] = $property_type;
}

if ($rating_min > 0) {
    $where_conditions[] = "(SELECT AVG(rating) FROM review WHERE pid = p.pid) >= :rating_min";
    $params[':rating_min'] = $rating_min;
}

// Check availability if dates are provided
if (!empty($checkin) && !empty($checkout)) {
    $where_conditions[] = "p.pid NOT IN (
        SELECT DISTINCT pid FROM booking 
        WHERE status IN ('confirmed', 'pending') 
        AND (checkin <= :checkout AND checkout >= :checkin)
    )";
    $params[':checkin'] = $checkin;
    $params[':checkout'] = $checkout;
}

// Sorting
$order_by = "ORDER BY ";
switch ($sort_by) {
    case 'price_desc':
        $order_by .= "p.price DESC";
        break;
    case 'price_asc':
        $order_by .= "p.price ASC";
        break;
    case 'rating_desc':
        $order_by .= "avg_rating DESC";
        break;
    case 'guests_desc':
        $order_by .= "p.guests DESC";
        break;
    case 'newest':
        $order_by .= "p.pid DESC";
        break;
    default:
        $order_by .= "p.price ASC";
}

$where_clause = "WHERE " . implode(" AND ", $where_conditions);

// Count total results
$count_query = "SELECT COUNT(*) as total
                FROM property p 
                JOIN location l ON p.lid = l.lid 
                $where_clause";
$count_stmt = $db->prepare($count_query);
foreach ($params as $key => $value) {
    $count_stmt->bindValue($key, $value);
}
$count_stmt->execute();
$total_results = $count_stmt->fetch(PDO::FETCH_ASSOC)['total'];
$total_pages = ceil($total_results / $per_page);

// Get properties
$query = "SELECT p.*, l.city, l.country, l.region, l.address,
         (SELECT url FROM images WHERE pid = p.pid ORDER BY ordine LIMIT 1) as image_url,
         (SELECT AVG(rating) FROM review WHERE pid = p.pid) as avg_rating,
         (SELECT COUNT(*) FROM review WHERE pid = p.pid) as review_count,
         u.name as owner_name
         FROM property p 
         JOIN location l ON p.lid = l.lid 
         JOIN user_acc u ON p.ownerid = u.uid
         $where_clause
         $order_by
         LIMIT :limit OFFSET :offset";

$stmt = $db->prepare($query);
foreach ($params as $key => $value) {
    $stmt->bindValue($key, $value);
}
$stmt->bindValue(':limit', $per_page, PDO::PARAM_INT);
$stmt->bindValue(':offset', $offset, PDO::PARAM_INT);
$stmt->execute();
$properties = $stmt->fetchAll(PDO::FETCH_ASSOC);

// Get available cities and property types for filters
$cities_query = "SELECT DISTINCT city FROM location ORDER BY city";
$cities_stmt = $db->prepare($cities_query);
$cities_stmt->execute();
$cities = $cities_stmt->fetchAll(PDO::FETCH_COLUMN);

$types_query = "SELECT DISTINCT type FROM property ORDER BY type";
$types_stmt = $db->prepare($types_query);
$types_stmt->execute();
$property_types = $types_stmt->fetchAll(PDO::FETCH_COLUMN);

$countries_query = "SELECT DISTINCT country FROM location ORDER BY country";
$countries_stmt = $db->prepare($countries_query);
$countries_stmt->execute();
$countries = $countries_stmt->fetchAll(PDO::FETCH_COLUMN);
?>

<!DOCTYPE html>
<html lang="ro">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Căutare Avansată - BookingApp</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.1.3/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.0.0/css/all.min.css" rel="stylesheet">
    <link href="assets/css/style.css" rel="stylesheet">
    <style>
        .search-sidebar {
            background: #f8f9fa;
            border-radius: 15px;
            padding: 20px;
            margin-bottom: 20px;
            position: sticky;
            top: 20px;
        }
        .filter-section {
            border-bottom: 1px solid #dee2e6;
            padding-bottom: 15px;
            margin-bottom: 15px;
        }
        .filter-section:last-child {
            border-bottom: none;
            margin-bottom: 0;
        }
        .property-card {
            transition: all 0.3s ease;
            border: none;
            box-shadow: 0 2px 15px rgba(0,0,0,0.1);
        }
        .property-card:hover {
            transform: translateY(-5px);
            box-shadow: 0 8px 25px rgba(0,0,0,0.15);
        }
        .result-header {
            background: linear-gradient(135deg, #667eea 0%, #764ba2 100%);
            color: white;
            padding: 20px;
            border-radius: 15px;
            margin-bottom: 30px;
        }
        .price-range-display {
            background: #e9ecef;
            padding: 10px;
            border-radius: 5px;
            margin-top: 10px;
        }
        .clear-filters {
            border-top: 1px solid #dee2e6;
            padding-top: 15px;
            margin-top: 15px;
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
                        <a class="nav-link active" href="advanced_search.php">Căutare Avansată</a>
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

    <div class="container my-4">
        <!-- Results Header -->
        <div class="result-header">
            <div class="row align-items-center">
                <div class="col-md-8">
                    <h1 class="h3 mb-0">
                        <i class="fas fa-search-location"></i> Căutare Avansată
                    </h1>
                    <p class="mb-0"><?php echo $total_results; ?> proprietăți găsite</p>
                </div>
                <div class="col-md-4 text-end">
                    <div class="d-flex align-items-center justify-content-end">
                        <label class="me-2">Sortează după:</label>
                        <select class="form-select form-select-sm w-auto" id="sortSelect" onchange="updateSearch()">
                            <option value="price_asc" <?php echo $sort_by === 'price_asc' ? 'selected' : ''; ?>>Preț crescător</option>
                            <option value="price_desc" <?php echo $sort_by === 'price_desc' ? 'selected' : ''; ?>>Preț descrescător</option>
                            <option value="rating_desc" <?php echo $sort_by === 'rating_desc' ? 'selected' : ''; ?>>Rating</option>
                            <option value="guests_desc" <?php echo $sort_by === 'guests_desc' ? 'selected' : ''; ?>>Număr oaspeți</option>
                            <option value="newest" <?php echo $sort_by === 'newest' ? 'selected' : ''; ?>>Cel mai nou</option>
                        </select>
                    </div>
                </div>
            </div>
        </div>

        <div class="row">
            <!-- Advanced Search Filters -->
            <div class="col-lg-3">
                <div class="search-sidebar">
                    <h5 class="mb-3"><i class="fas fa-filter"></i> Filtre Avansate</h5>
                    
                    <form method="GET" id="searchForm">
                        <!-- Text Search -->
                        <div class="filter-section">
                            <label class="form-label fw-bold">Căutare generală</label>
                            <input type="text" class="form-control" name="search" 
                                   value="<?php echo htmlspecialchars($search_term); ?>" 
                                   placeholder="Caută proprietăți, orașe...">
                        </div>

                        <!-- Location -->
                        <div class="filter-section">
                            <label class="form-label fw-bold">Locația</label>
                            <div class="mb-2">
                                <select class="form-select form-select-sm" name="city">
                                    <option value="">Toate orașele</option>
                                    <?php foreach($cities as $city_option): ?>
                                        <option value="<?php echo htmlspecialchars($city_option); ?>" 
                                                <?php echo $city === $city_option ? 'selected' : ''; ?>>
                                            <?php echo htmlspecialchars($city_option); ?>
                                        </option>
                                    <?php endforeach; ?>
                                </select>
                            </div>
                            <select class="form-select form-select-sm" name="country">
                                <option value="">Toate țările</option>
                                <?php foreach($countries as $country_option): ?>
                                    <option value="<?php echo htmlspecialchars($country_option); ?>" 
                                            <?php echo $country === $country_option ? 'selected' : ''; ?>>
                                        <?php echo htmlspecialchars($country_option); ?>
                                    </option>
                                <?php endforeach; ?>
                            </select>
                        </div>

                        <!-- Dates -->
                        <div class="filter-section">
                            <label class="form-label fw-bold">Perioada</label>
                            <div class="mb-2">
                                <label class="form-label-sm">Check-in</label>
                                <input type="date" class="form-control form-control-sm" name="checkin" 
                                       value="<?php echo $checkin; ?>">
                            </div>
                            <div>
                                <label class="form-label-sm">Check-out</label>
                                <input type="date" class="form-control form-control-sm" name="checkout" 
                                       value="<?php echo $checkout; ?>">
                            </div>
                        </div>

                        <!-- Property Details -->
                        <div class="filter-section">
                            <label class="form-label fw-bold">Detalii proprietate</label>
                            <div class="row">
                                <div class="col-12 mb-2">
                                    <label class="form-label-sm">Oaspeți</label>
                                    <select class="form-select form-select-sm" name="guests">
                                        <option value="0">Oricare</option>
                                        <?php for($i = 1; $i <= 10; $i++): ?>
                                            <option value="<?php echo $i; ?>" <?php echo $guests === $i ? 'selected' : ''; ?>>
                                                <?php echo $i; ?> oaspet<?php echo $i > 1 ? 'e' : ''; ?>
                                            </option>
                                        <?php endfor; ?>
                                    </select>
                                </div>
                                <div class="col-6 mb-2">
                                    <label class="form-label-sm">Dormitoare</label>
                                    <select class="form-select form-select-sm" name="bedrooms">
                                        <option value="0">Oricare</option>
                                        <?php for($i = 1; $i <= 5; $i++): ?>
                                            <option value="<?php echo $i; ?>" <?php echo $bedrooms === $i ? 'selected' : ''; ?>>
                                                <?php echo $i; ?>+
                                            </option>
                                        <?php endfor; ?>
                                    </select>
                                </div>
                                <div class="col-6 mb-2">
                                    <label class="form-label-sm">Băi</label>
                                    <select class="form-select form-select-sm" name="bathrooms">
                                        <option value="0">Oricare</option>
                                        <?php for($i = 1; $i <= 3; $i++): ?>
                                            <option value="<?php echo $i; ?>" <?php echo $bathrooms === $i ? 'selected' : ''; ?>>
                                                <?php echo $i; ?>+
                                            </option>
                                        <?php endfor; ?>
                                    </select>
                                </div>
                            </div>
                        </div>

                        <!-- Property Type -->
                        <div class="filter-section">
                            <label class="form-label fw-bold">Tipul proprietății</label>
                            <select class="form-select form-select-sm" name="property_type">
                                <option value="">Toate tipurile</option>
                                <?php foreach($property_types as $type_option): ?>
                                    <option value="<?php echo htmlspecialchars($type_option); ?>" 
                                            <?php echo $property_type === $type_option ? 'selected' : ''; ?>>
                                        <?php echo htmlspecialchars($type_option); ?>
                                    </option>
                                <?php endforeach; ?>
                            </select>
                        </div>

                        <!-- Price Range -->
                        <div class="filter-section">
                            <label class="form-label fw-bold">Interval de preț (RON/noapte)</label>
                            <div class="row">
                                <div class="col-6">
                                    <input type="number" class="form-control form-control-sm" name="price_min" 
                                           value="<?php echo $price_min; ?>" placeholder="Min">
                                </div>
                                <div class="col-6">
                                    <input type="number" class="form-control form-control-sm" name="price_max" 
                                           value="<?php echo $price_max === 10000 ? '' : $price_max; ?>" placeholder="Max">
                                </div>
                            </div>
                        </div>

                        <!-- Rating -->
                        <div class="filter-section">
                            <label class="form-label fw-bold">Rating minim</label>
                            <select class="form-select form-select-sm" name="rating_min">
                                <option value="0">Oricare</option>
                                <option value="3" <?php echo $rating_min == 3 ? 'selected' : ''; ?>>3+ stele</option>
                                <option value="4" <?php echo $rating_min == 4 ? 'selected' : ''; ?>>4+ stele</option>
                                <option value="4.5" <?php echo $rating_min == 4.5 ? 'selected' : ''; ?>>4.5+ stele</option>
                            </select>
                        </div>

                        <!-- Hidden sort field -->
                        <input type="hidden" name="sort_by" id="sortInput" value="<?php echo $sort_by; ?>">

                        <!-- Submit and Clear -->
                        <div class="d-grid gap-2">
                            <button type="submit" class="btn btn-primary">
                                <i class="fas fa-search"></i> Caută
                            </button>
                        </div>
                        
                        <div class="clear-filters">
                            <a href="advanced_search.php" class="btn btn-outline-secondary btn-sm w-100">
                                <i class="fas fa-times"></i> Șterge toate filtrele
                            </a>
                        </div>
                    </form>
                </div>
            </div>

            <!-- Search Results -->
            <div class="col-lg-9">
                <?php if (empty($properties)): ?>
                    <div class="text-center py-5">
                        <i class="fas fa-search-minus fa-4x text-muted mb-3"></i>
                        <h4>Nu am găsit proprietăți care să corespundă criteriilor</h4>
                        <p class="text-muted">Încearcă să modifici filtrele sau să ștergi toate filtrele pentru a vedea mai multe rezultate.</p>
                        <a href="advanced_search.php" class="btn btn-primary">
                            <i class="fas fa-refresh"></i> Șterge filtrele
                        </a>
                    </div>
                <?php else: ?>
                    <div class="row">
                        <?php foreach($properties as $property): 
                            $avg_rating = $property['avg_rating'] ? round($property['avg_rating'], 1) : 0;
                        ?>
                            <div class="col-md-6 col-xl-4 mb-4">
                                <div class="card property-card h-100">
                                    <div class="position-relative">
                                        <img src="<?php echo $property['image_url'] ?: 'https://via.placeholder.com/300x200'; ?>" 
                                             class="card-img-top" style="height: 200px; object-fit: cover;" 
                                             alt="<?php echo htmlspecialchars($property['type']); ?>">
                                        <?php if($avg_rating >= 4.5): ?>
                                            <span class="badge bg-warning position-absolute top-0 end-0 m-2">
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
                                            <?php echo htmlspecialchars(substr($property['description'], 0, 80)) . '...'; ?>
                                        </p>
                                        
                                        <div class="mb-2">
                                            <small class="text-muted">
                                                <i class="fas fa-users"></i> <?php echo $property['guests']; ?> |
                                                <i class="fas fa-bed"></i> <?php echo $property['bedrooms']; ?> |
                                                <i class="fas fa-bath"></i> <?php echo $property['bathrooms']; ?>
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
                                        
                                        <small class="text-muted mb-2">
                                            <i class="fas fa-user"></i> Proprietar: <?php echo htmlspecialchars($property['owner_name']); ?>
                                        </small>
                                    </div>
                                    <div class="card-footer bg-transparent">
                                        <a href="property_details.php?id=<?php echo $property['pid']; ?>" 
                                           class="btn btn-primary w-100">
                                            <i class="fas fa-eye"></i> Vezi detalii
                                        </a>
                                    </div>
                                </div>
                            </div>
                        <?php endforeach; ?>
                    </div>

                    <!-- Pagination -->
                    <?php if ($total_pages > 1): ?>
                        <nav aria-label="Paginare rezultate căutare">
                            <ul class="pagination justify-content-center">
                                <?php if ($page > 1): ?>
                                    <li class="page-item">
                                        <a class="page-link" href="<?php echo getCurrentURL(['page' => $page - 1]); ?>">
                                            <i class="fas fa-chevron-left"></i> Anterior
                                        </a>
                                    </li>
                                <?php endif; ?>
                                
                                <?php for ($i = max(1, $page - 2); $i <= min($total_pages, $page + 2); $i++): ?>
                                    <li class="page-item <?php echo $i === $page ? 'active' : ''; ?>">
                                        <a class="page-link" href="<?php echo getCurrentURL(['page' => $i]); ?>">
                                            <?php echo $i; ?>
                                        </a>
                                    </li>
                                <?php endfor; ?>
                                
                                <?php if ($page < $total_pages): ?>
                                    <li class="page-item">
                                        <a class="page-link" href="<?php echo getCurrentURL(['page' => $page + 1]); ?>">
                                            Următorul <i class="fas fa-chevron-right"></i>
                                        </a>
                                    </li>
                                <?php endif; ?>
                            </ul>
                        </nav>
                    <?php endif; ?>
                <?php endif; ?>
            </div>
        </div>
    </div>

    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.1.3/dist/js/bootstrap.bundle.min.js"></script>
    <script>
        function updateSearch() {
            const sortSelect = document.getElementById('sortSelect');
            const sortInput = document.getElementById('sortInput');
            sortInput.value = sortSelect.value;
            document.getElementById('searchForm').submit();
        }

        // Auto-submit form when certain filters change
        document.querySelectorAll('select[name="city"], select[name="country"], select[name="property_type"], select[name="rating_min"]')
            .forEach(element => {
                element.addEventListener('change', function() {
                    setTimeout(() => {
                        document.getElementById('searchForm').submit();
                    }, 300);
                });
            });
    </script>
</body>
</html>

<?php
function getCurrentURL($params = []) {
    $current_params = $_GET;
    foreach ($params as $key => $value) {
        $current_params[$key] = $value;
    }
    return 'advanced_search.php?' . http_build_query($current_params);
}
?>
