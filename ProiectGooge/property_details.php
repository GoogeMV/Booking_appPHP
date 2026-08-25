<?php
session_start();
require_once 'config/database.php';
require_once 'config/auth.php';
require_once 'config/email.php';

$database = new Database();
$db = $database->getConnection();
$auth = new Auth($db);

$property_id = isset($_GET['id']) ? (int)$_GET['id'] : 0;
$error = '';
$success = '';

if ($property_id == 0) {
    header('Location: properties.php');
    exit();
}

// Handle booking submission
if ($_SERVER['REQUEST_METHOD'] == 'POST' && isset($_POST['book_property'])) {
    if (!$auth->isLoggedIn()) {
        $error = 'Trebuie să fiți conectat pentru a face o rezervare!';
    } else {
        $checkin = $_POST['checkin'];
        $checkout = $_POST['checkout'];
        $guests = (int)$_POST['guests'];
        $special_requests = $_POST['special_requests'];
        
        // Validate dates
        $checkin_date = new DateTime($checkin);
        $checkout_date = new DateTime($checkout);
        $today = new DateTime();
        
        if ($checkin_date <= $today) {
            $error = 'Data de check-in trebuie să fie în viitor!';
        } elseif ($checkout_date <= $checkin_date) {
            $error = 'Data de check-out trebuie să fie după data de check-in!';
        } else {
            // Check availability
            $availability_query = "SELECT COUNT(*) FROM booking
                                 WHERE pid = :pid
                                 AND status != 'cancelled'
                                 AND (checkin <= :checkout AND checkout >= :checkin)";
            $availability_stmt = $db->prepare($availability_query);
            $availability_stmt->bindParam(':pid', $property_id);
            $availability_stmt->bindParam(':checkin', $checkin);
            $availability_stmt->bindParam(':checkout', $checkout);
            $availability_stmt->execute();
            
            if ($availability_stmt->fetchColumn() > 0) {
                $error = 'Proprietatea nu este disponibilă în perioada selectată!';
            } else {
                // Get property price
                $price_query = "SELECT price FROM property WHERE pid = :pid";
                $price_stmt = $db->prepare($price_query);
                $price_stmt->bindParam(':pid', $property_id);
                $price_stmt->execute();
                $price = $price_stmt->fetchColumn();
                
                // Calculate total price
                $nights = $checkin_date->diff($checkout_date)->days;
                $total_price = $price * $nights;
                
                // Insert booking
                $booking_query = "INSERT INTO booking (checkin, checkout, uid, pid, total_price, specreq, guests) 
                                VALUES (:checkin, :checkout, :uid, :pid, :total_price, :specreq, :guests)";
                $booking_stmt = $db->prepare($booking_query);
                $booking_stmt->bindParam(':checkin', $checkin);
                $booking_stmt->bindParam(':checkout', $checkout);
                $booking_stmt->bindParam(':uid', $_SESSION['user_id']);
                $booking_stmt->bindParam(':pid', $property_id);
                $booking_stmt->bindParam(':total_price', $total_price);
                $booking_stmt->bindParam(':specreq', $special_requests);
                $booking_stmt->bindParam(':guests', $guests);
                  if ($booking_stmt->execute()) {
                    $booking_id = $db->lastInsertId();
                    
                    // Log activity
                    $log_query = "INSERT INTO activity_log (uid, role, operation, details, timestamp, sql_query) 
                                VALUES (:uid, :role, 'BOOKING_CREATE', :details, NOW(), :sql_query)";
                    $log_stmt = $db->prepare($log_query);
                    $log_details = "Created booking #$booking_id for property #$property_id";
                    $log_stmt->bindParam(':uid', $_SESSION['user_id']);
                    $log_stmt->bindParam(':role', $_SESSION['user_role']);
                    $log_stmt->bindParam(':details', $log_details);
                    $log_stmt->bindParam(':sql_query', $booking_query);
                    $log_stmt->execute();
                    
                    // Get guest and property details for email
                    $email_query = "SELECT b.*, b.bid as booking_id, b.specreq as special_requests,
                                   p.type as property_type, p.price, l.city, l.country, l.address,
                                   u.name as guest_name, u.email as guest_email,
                                   owner.name as host_name, owner.email as host_email
                                   FROM booking b
                                   JOIN property p ON b.pid = p.pid
                                   JOIN location l ON p.lid = l.lid
                                   JOIN user_acc u ON b.uid = u.uid
                                   JOIN user_acc owner ON p.ownerid = owner.uid
                                   WHERE b.bid = :bid";
                    $email_stmt = $db->prepare($email_query);
                    $email_stmt->bindParam(':bid', $booking_id);
                    $email_stmt->execute();
                    $booking_data = $email_stmt->fetch(PDO::FETCH_ASSOC);
                    
                    // Send email notifications
                    if ($booking_data) {
                        $emailNotification = new EmailNotification();
                        
                        // Send confirmation email to guest
                        $emailNotification->sendBookingConfirmation($booking_data);
                        
                        // Send new booking notification to host
                        $emailNotification->sendNewBookingNotification($booking_data);
                    }
                    
                    $success = 'Rezervarea a fost efectuată cu succes! Numărul rezervării: #' . $booking_id;
                } else {
                    $error = 'A apărut o eroare la efectuarea rezervării. Încercați din nou.';
                }
            }
        }
    }
}

// Get property details
$query = "SELECT p.*, l.city, l.country, l.region, l.address,
         (SELECT AVG(rating) FROM review WHERE pid = p.pid) as avg_rating,
         (SELECT COUNT(*) FROM review WHERE pid = p.pid) as review_count,
         u.name as owner_name
         FROM property p 
         JOIN location l ON p.lid = l.lid 
         JOIN user_acc u ON p.ownerid = u.uid
         WHERE p.pid = :pid";

$stmt = $db->prepare($query);
$stmt->bindParam(':pid', $property_id);
$stmt->execute();
$property = $stmt->fetch(PDO::FETCH_ASSOC);

if (!$property) {
    header('Location: properties.php');
    exit();
}

// Get property images
$images_query = "SELECT * FROM images WHERE pid = :pid ORDER BY ordine";
$images_stmt = $db->prepare($images_query);
$images_stmt->bindParam(':pid', $property_id);
$images_stmt->execute();
$images = $images_stmt->fetchAll(PDO::FETCH_ASSOC);

// Get property features
$features_query = "SELECT f.* FROM features f 
                  JOIN property_features pf ON f.fid = pf.fid 
                  WHERE pf.pid = :pid";
$features_stmt = $db->prepare($features_query);
$features_stmt->bindParam(':pid', $property_id);
$features_stmt->execute();
$features = $features_stmt->fetchAll(PDO::FETCH_ASSOC);

// Get reviews
$reviews_query = "SELECT r.*, u.name as user_name 
                 FROM review r 
                 JOIN user_acc u ON r.uid = u.uid 
                 WHERE r.pid = :pid 
                 ORDER BY r.date DESC 
                 LIMIT 10";
$reviews_stmt = $db->prepare($reviews_query);
$reviews_stmt->bindParam(':pid', $property_id);
$reviews_stmt->execute();
$reviews = $reviews_stmt->fetchAll(PDO::FETCH_ASSOC);

$avg_rating = $property['avg_rating'] ? round($property['avg_rating'], 1) : 0;
?>

<!DOCTYPE html>
<html lang="ro">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title><?php echo htmlspecialchars($property['type']); ?> - BookingApp</title>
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
        <!-- Breadcrumb -->
        <nav aria-label="breadcrumb">
            <ol class="breadcrumb">
                <li class="breadcrumb-item"><a href="index.php">Acasă</a></li>
                <li class="breadcrumb-item"><a href="properties.php">Proprietăți</a></li>
                <li class="breadcrumb-item active"><?php echo htmlspecialchars($property['type']); ?></li>
            </ol>
        </nav>

        <?php if ($error): ?>
            <div class="alert alert-danger" role="alert">
                <i class="fas fa-exclamation-triangle"></i> <?php echo $error; ?>
            </div>
        <?php endif; ?>

        <?php if ($success): ?>
            <div class="alert alert-success" role="alert">
                <i class="fas fa-check-circle"></i> <?php echo $success; ?>
            </div>
        <?php endif; ?>

        <div class="row">
            <!-- Property Images -->
            <div class="col-lg-8">
                <div class="property-gallery mb-4">
                    <?php if (!empty($images)): ?>
                        <div id="propertyCarousel" class="carousel slide" data-bs-ride="carousel">
                            <div class="carousel-indicators">
                                <?php foreach($images as $index => $image): ?>
                                    <button type="button" data-bs-target="#propertyCarousel" data-bs-slide-to="<?php echo $index; ?>"
                                            <?php echo $index === 0 ? 'class="active"' : ''; ?>></button>
                                <?php endforeach; ?>
                            </div>
                            <div class="carousel-inner">
                                <?php foreach($images as $index => $image): ?>
                                    <div class="carousel-item <?php echo $index === 0 ? 'active' : ''; ?>">
                                        <img src="<?php echo $image['url']; ?>" class="d-block w-100 property-image" 
                                             alt="Property Image" style="height: 400px; object-fit: cover;">
                                    </div>
                                <?php endforeach; ?>
                            </div>
                            <button class="carousel-control-prev" type="button" data-bs-target="#propertyCarousel" data-bs-slide="prev">
                                <span class="carousel-control-prev-icon"></span>
                            </button>
                            <button class="carousel-control-next" type="button" data-bs-target="#propertyCarousel" data-bs-slide="next">
                                <span class="carousel-control-next-icon"></span>
                            </button>
                        </div>
                    <?php else: ?>
                        <img src="https://via.placeholder.com/800x400" class="img-fluid property-image" alt="No Image Available">
                    <?php endif; ?>
                </div>

                <!-- Property Details -->
                <div class="card mb-4">
                    <div class="card-body">
                        <div class="d-flex justify-content-between align-items-start mb-3">
                            <div>
                                <h1 class="h2"><?php echo htmlspecialchars($property['type']); ?></h1>
                                <p class="text-muted mb-1">
                                    <i class="fas fa-map-marker-alt"></i> 
                                    <?php echo htmlspecialchars($property['address'] . ', ' . $property['city'] . ', ' . $property['country']); ?>
                                </p>
                                <p class="text-muted">Gazda: <?php echo htmlspecialchars($property['owner_name']); ?></p>
                            </div>
                            <div class="text-end">
                                <div class="h3 text-primary"><?php echo number_format($property['price'], 0); ?> RON <small class="text-muted">/noapte</small></div>
                                <?php if($avg_rating > 0): ?>
                                    <span class="badge bg-warning text-dark">
                                        <i class="fas fa-star"></i> <?php echo $avg_rating; ?> (<?php echo $property['review_count']; ?> recenzii)
                                    </span>
                                <?php endif; ?>
                            </div>
                        </div>

                        <div class="row mb-4">
                            <div class="col-md-3">
                                <div class="text-center p-3 border rounded">
                                    <i class="fas fa-users fa-2x text-primary mb-2"></i>
                                    <div><?php echo $property['guests']; ?> oaspeți</div>
                                </div>
                            </div>
                            <div class="col-md-3">
                                <div class="text-center p-3 border rounded">
                                    <i class="fas fa-bed fa-2x text-primary mb-2"></i>
                                    <div><?php echo $property['bedrooms']; ?> dormitoare</div>
                                </div>
                            </div>
                            <div class="col-md-3">
                                <div class="text-center p-3 border rounded">
                                    <i class="fas fa-door-open fa-2x text-primary mb-2"></i>
                                    <div><?php echo $property['beds']; ?> paturi</div>
                                </div>
                            </div>
                            <div class="col-md-3">
                                <div class="text-center p-3 border rounded">
                                    <i class="fas fa-bath fa-2x text-primary mb-2"></i>
                                    <div><?php echo $property['bathrooms']; ?> băi</div>
                                </div>
                            </div>
                        </div>

                        <h4>Descriere</h4>
                        <p class="mb-4"><?php echo nl2br(htmlspecialchars($property['description'])); ?></p>

                        <!-- Features -->
                        <?php if (!empty($features)): ?>
                            <h4>Facilități</h4>
                            <div class="row">
                                <?php foreach($features as $feature): ?>
                                    <?php if($feature['wifi']): ?><div class="col-sm-6 mb-2"><i class="fas fa-wifi text-success"></i> Wi-Fi gratuit</div><?php endif; ?>
                                    <?php if($feature['pool']): ?><div class="col-sm-6 mb-2"><i class="fas fa-swimming-pool text-success"></i> Piscină</div><?php endif; ?>
                                    <?php if($feature['ciubar']): ?><div class="col-sm-6 mb-2"><i class="fas fa-hot-tub text-success"></i> Ciubăr</div><?php endif; ?>
                                    <?php if($feature['parking']): ?><div class="col-sm-6 mb-2"><i class="fas fa-car text-success"></i> Parcare</div><?php endif; ?>
                                    <?php if($feature['kitchen']): ?><div class="col-sm-6 mb-2"><i class="fas fa-utensils text-success"></i> Bucătărie</div><?php endif; ?>
                                    <?php if($feature['balcony']): ?><div class="col-sm-6 mb-2"><i class="fas fa-building text-success"></i> Balcon</div><?php endif; ?>
                                <?php endforeach; ?>
                            </div>
                        <?php endif; ?>
                    </div>
                </div>

                <!-- Reviews -->
                <?php if (!empty($reviews)): ?>
                    <div class="card">
                        <div class="card-header">
                            <h4 class="mb-0"><i class="fas fa-star"></i> Recenzii (<?php echo count($reviews); ?>)</h4>
                        </div>
                        <div class="card-body">
                            <?php foreach($reviews as $review): ?>
                                <div class="review-card p-3 mb-3">
                                    <div class="d-flex justify-content-between mb-2">
                                        <strong><?php echo htmlspecialchars($review['user_name']); ?></strong>
                                        <div>
                                            <?php for($i = 1; $i <= 5; $i++): ?>
                                                <i class="fas fa-star <?php echo $i <= $review['rating'] ? 'text-warning' : 'text-muted'; ?>"></i>
                                            <?php endfor; ?>
                                            <small class="text-muted ms-2"><?php echo date('d.m.Y', strtotime($review['date'])); ?></small>
                                        </div>
                                    </div>
                                    <p class="mb-0"><?php echo nl2br(htmlspecialchars($review['revtext'])); ?></p>
                                </div>
                            <?php endforeach; ?>
                        </div>
                    </div>
                <?php endif; ?>
            </div>

            <!-- Booking Sidebar -->
            <div class="col-lg-4">
                <div class="card sticky-top">
                    <div class="card-header">
                        <h4 class="mb-0"><i class="fas fa-calendar-check"></i> Rezervă acum</h4>
                    </div>
                    <div class="card-body">
                        <?php if (!$auth->isLoggedIn()): ?>
                            <div class="alert alert-info">
                                <i class="fas fa-info-circle"></i> 
                                <a href="login.php">Conectați-vă</a> pentru a face o rezervare.
                            </div>
                        <?php else: ?>
                            <form method="POST" action="" id="booking-form">
                                <div class="mb-3">
                                    <label for="checkin" class="form-label">Check-in</label>
                                    <input type="date" class="form-control" id="checkin" name="checkin" 
                                           min="<?php echo date('Y-m-d'); ?>" required>
                                </div>

                                <div class="mb-3">
                                    <label for="checkout" class="form-label">Check-out</label>
                                    <input type="date" class="form-control" id="checkout" name="checkout" 
                                           min="<?php echo date('Y-m-d'); ?>" required>
                                </div>

                                <div class="mb-3">
                                    <label for="guests" class="form-label">Numărul de oaspeți</label>
                                    <select class="form-select" id="guests" name="guests" required>
                                        <option value="">Selectează...</option>
                                        <?php for($i = 1; $i <= $property['guests']; $i++): ?>
                                            <option value="<?php echo $i; ?>"><?php echo $i; ?> oaspet<?php echo $i > 1 ? 'e' : ''; ?></option>
                                        <?php endfor; ?>
                                    </select>
                                </div>

                                <div class="mb-3">
                                    <label for="special_requests" class="form-label">Cerințe speciale (opțional)</label>
                                    <textarea class="form-control" id="special_requests" name="special_requests" 
                                              rows="3" placeholder="Aveți cerințe speciale?"></textarea>
                                </div>

                                <div class="mb-3">
                                    <div class="border p-3 rounded bg-light">
                                        <div class="d-flex justify-content-between">
                                            <span><?php echo number_format($property['price'], 0); ?> RON × <span id="nights">0</span> nopți</span>
                                        </div>
                                        <hr>
                                        <div class="d-flex justify-content-between fw-bold">
                                            <span>Total</span>
                                            <span id="total-price">0 RON</span>
                                        </div>
                                    </div>
                                </div>

                                <button type="submit" name="book_property" class="btn btn-primary w-100 btn-lg">
                                    <i class="fas fa-calendar-check"></i> Rezervă
                                </button>
                            </form>
                        <?php endif; ?>
                    </div>
                </div>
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
    <script>
        // Calculate total price when dates change
        document.addEventListener('DOMContentLoaded', function() {
            const checkinInput = document.getElementById('checkin');
            const checkoutInput = document.getElementById('checkout');
            const nightsSpan = document.getElementById('nights');
            const totalPriceSpan = document.getElementById('total-price');
            const pricePerNight = <?php echo $property['price']; ?>;

            function calculateTotal() {
                if (checkinInput.value && checkoutInput.value) {
                    const checkinDate = new Date(checkinInput.value);
                    const checkoutDate = new Date(checkoutInput.value);
                    
                    if (checkoutDate > checkinDate) {
                        const timeDiff = checkoutDate.getTime() - checkinDate.getTime();
                        const nights = Math.ceil(timeDiff / (1000 * 3600 * 24));
                        const total = pricePerNight * nights;
                        
                        nightsSpan.textContent = nights;
                        totalPriceSpan.textContent = total.toLocaleString('ro-RO') + ' RON';
                    } else {
                        nightsSpan.textContent = '0';
                        totalPriceSpan.textContent = '0 RON';
                    }
                }
            }

            checkinInput.addEventListener('change', calculateTotal);
            checkoutInput.addEventListener('change', calculateTotal);
        });
    </script>
</body>
</html>
