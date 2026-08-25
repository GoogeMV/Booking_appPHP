<?php
session_start();
require_once 'config/database.php';
require_once 'config/auth.php';
require_once 'config/security.php';
require_once 'config/activity_logger.php';

$database = new Database();
$db = $database->getConnection();
$auth = new Auth($db);
$logger = new ActivityLogger($db);

if (!$auth->isLoggedIn() || (!$auth->hasRole('host') && !$auth->hasRole('admin'))) {
    header('Location: index.php');
    exit();
}

$error = '';
$success = '';

// Handle property actions
if ($_SERVER['REQUEST_METHOD'] == 'POST') {
    // Verify CSRF token
    if (!isset($_POST['csrf_token']) || !Security::verifyCSRFToken($_POST['csrf_token'])) {
        $error = 'Security token validation failed. Please try again.';
        $logger->log(
            $_SESSION['user_id'],
            'SECURITY_VIOLATION',
            'CSRF token validation failed on property management',
            'property',
            null,
            'HIGH'
        );
    } else {
        if (isset($_POST['delete_property'])) {
            $pid = (int)$_POST['property_id'];
            
            // Check if user owns the property or is admin
            $owner_check = "SELECT ownerid FROM property WHERE pid = :pid";
            $owner_stmt = $db->prepare($owner_check);
            $owner_stmt->bindParam(':pid', $pid);
            $owner_stmt->execute();
            $owner_result = $owner_stmt->fetch(PDO::FETCH_ASSOC);
            
            if ($auth->hasRole('admin') || ($owner_result && $owner_result['ownerid'] == $_SESSION['user_id'])) {
                try {
                    $db->beginTransaction();

                    // Remove children that have no ON DELETE CASCADE (bookings, feature links)
                    $db->prepare("DELETE FROM booking WHERE pid = :pid")->execute([':pid' => $pid]);

                    $fid_stmt = $db->prepare("SELECT fid FROM property_features WHERE pid = :pid");
                    $fid_stmt->execute([':pid' => $pid]);
                    $fids = $fid_stmt->fetchAll(PDO::FETCH_COLUMN);

                    $db->prepare("DELETE FROM property_features WHERE pid = :pid")->execute([':pid' => $pid]);
                    foreach ($fids as $fid) {
                        $db->prepare("DELETE FROM features WHERE fid = :fid")->execute([':fid' => $fid]);
                    }

                    // Images and reviews cascade via FK
                    $db->prepare("DELETE FROM property WHERE pid = :pid")->execute([':pid' => $pid]);

                    $db->commit();
                    $deleted = true;
                } catch (Exception $e) {
                    $db->rollBack();
                    $deleted = false;
                    error_log("Property delete failed: " . $e->getMessage());
                }

                if ($deleted) {
                    // Log activity using new logger
                    $logger->log(
                        $_SESSION['user_id'],
                        'PROPERTY_DELETE',
                        "Deleted property #$pid",
                        'property',
                        $pid,
                        'MEDIUM'
                    );
                              $success = 'Proprietatea a fost ștearsă cu succes!';
                } else {
                    $error = 'A apărut o eroare la ștergerea proprietății.';
                }
            } else {
                $error = 'Nu aveți permisiunea să ștergeți această proprietate.';
                $logger->log(
                    $_SESSION['user_id'],
                    'PROPERTY_DELETE_UNAUTHORIZED',
                    "Attempted to delete property #$pid without permission",
                    'property',
                    $pid,
                    'HIGH'
                );
            }
        }
    }
}

// Get properties based on user role
if ($auth->hasRole('admin')) {
    // Admin sees all properties
    $properties_query = "SELECT p.*, l.city, l.country, u.name as owner_name,
                        (SELECT url FROM images WHERE pid = p.pid ORDER BY ordine LIMIT 1) as image_url,
                        (SELECT AVG(rating) FROM review WHERE pid = p.pid) as avg_rating,
                        (SELECT COUNT(*) FROM review WHERE pid = p.pid) as review_count,
                        (SELECT COUNT(*) FROM booking WHERE pid = p.pid) as booking_count
                        FROM property p
                        JOIN location l ON p.lid = l.lid
                        JOIN user_acc u ON p.ownerid = u.uid
                        ORDER BY p.pid DESC";
    $properties_stmt = $db->prepare($properties_query);
} else {
    // Host sees only their properties
    $properties_query = "SELECT p.*, l.city, l.country, u.name as owner_name,
                        (SELECT url FROM images WHERE pid = p.pid ORDER BY ordine LIMIT 1) as image_url,
                        (SELECT AVG(rating) FROM review WHERE pid = p.pid) as avg_rating,
                        (SELECT COUNT(*) FROM review WHERE pid = p.pid) as review_count,
                        (SELECT COUNT(*) FROM booking WHERE pid = p.pid) as booking_count
                        FROM property p
                        JOIN location l ON p.lid = l.lid
                        JOIN user_acc u ON p.ownerid = u.uid
                        WHERE p.ownerid = :owner_id
                        ORDER BY p.pid DESC";
    $properties_stmt = $db->prepare($properties_query);
    $properties_stmt->bindParam(':owner_id', $_SESSION['user_id']);
}

$properties_stmt->execute();
$properties = $properties_stmt->fetchAll(PDO::FETCH_ASSOC);
?>

<!DOCTYPE html>
<html lang="ro">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Administrare proprietăți - BookingApp</title>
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
                    </li>                    <li class="nav-item">
                        <a class="nav-link" href="bookings.php">Rezervările mele</a>
                    </li>
                    <?php if($auth->hasRole('host') || $auth->hasRole('admin')): ?>
                        <li class="nav-item">
                            <a class="nav-link active" href="manage_properties.php">Administrare proprietăți</a>
                        </li>
                        <li class="nav-item">
                            <a class="nav-link" href="property_bookings.php">Gestionare rezervări</a>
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

    <div class="container mt-4">        <div class="d-flex justify-content-between align-items-center mb-4">
            <h1><i class="fas fa-building"></i> Administrare proprietăți</h1>
            <div>
                <a href="property_bookings.php" class="btn btn-outline-primary">
                    <i class="fas fa-calendar-alt"></i> Gestionare rezervări
                </a>
                <a href="add_property.php" class="btn btn-success">
                    <i class="fas fa-plus"></i> Adaugă proprietate
                </a>
                <a href="reports.php" class="btn btn-info">
                    <i class="fas fa-chart-bar"></i> Rapoarte
                </a>
            </div>
        </div>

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

        <?php if (empty($properties)): ?>
            <div class="text-center py-5">
                <i class="fas fa-building fa-4x text-muted mb-3"></i>
                <h4>Nu aveți proprietăți înregistrate</h4>
                <p class="text-muted">Începeți prin a adăuga prima proprietate!</p>
                <a href="add_property.php" class="btn btn-success">
                    <i class="fas fa-plus"></i> Adaugă proprietate
                </a>
            </div>
        <?php else: ?>
            <div class="row">
                <div class="col-12">
                    <div class="table-responsive">
                        <table class="table table-striped">
                            <thead class="table-dark">
                                <tr>
                                    <th>Proprietate</th>
                                    <th>Locație</th>
                                    <th>Preț/noapte</th>
                                    <th>Rating</th>
                                    <th>Rezervări</th>
                                    <?php if($auth->hasRole('admin')): ?>
                                        <th>Proprietar</th>
                                    <?php endif; ?>
                                    <th>Acțiuni</th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php foreach($properties as $property): 
                                    $avg_rating = $property['avg_rating'] ? round($property['avg_rating'], 1) : 0;
                                ?>
                                <tr>
                                    <td>
                                        <div class="d-flex align-items-center">
                                            <img src="<?php echo $property['image_url'] ?: 'https://via.placeholder.com/60x40'; ?>" 
                                                 class="rounded me-3" style="width: 60px; height: 40px; object-fit: cover;" 
                                                 alt="Property">
                                            <div>
                                                <strong><?php echo htmlspecialchars($property['type']); ?></strong>
                                                <br>
                                                <small class="text-muted">
                                                    <i class="fas fa-users"></i> <?php echo $property['guests']; ?> |
                                                    <i class="fas fa-bed"></i> <?php echo $property['bedrooms']; ?> |
                                                    <i class="fas fa-bath"></i> <?php echo $property['bathrooms']; ?>
                                                </small>
                                            </div>
                                        </div>
                                    </td>
                                    <td>
                                        <i class="fas fa-map-marker-alt text-muted"></i>
                                        <?php echo htmlspecialchars($property['city'] . ', ' . $property['country']); ?>
                                    </td>
                                    <td>
                                        <strong class="text-primary"><?php echo number_format($property['price'], 0); ?> RON</strong>
                                    </td>
                                    <td>
                                        <?php if($avg_rating > 0): ?>
                                            <span class="badge bg-warning text-dark">
                                                <i class="fas fa-star"></i> <?php echo $avg_rating; ?>
                                            </span>
                                            <br>
                                            <small class="text-muted"><?php echo $property['review_count']; ?> recenzii</small>
                                        <?php else: ?>
                                            <span class="text-muted">Fără recenzii</span>
                                        <?php endif; ?>
                                    </td>
                                    <td>
                                        <span class="badge bg-info"><?php echo $property['booking_count']; ?></span>
                                        <br>
                                        <small class="text-muted">rezervări</small>
                                    </td>
                                    <?php if($auth->hasRole('admin')): ?>
                                        <td><?php echo htmlspecialchars($property['owner_name']); ?></td>
                                    <?php endif; ?>
                                    <td>
                                        <div class="btn-group-vertical btn-group-sm" role="group">
                                            <a href="property_details.php?id=<?php echo $property['pid']; ?>" 
                                               class="btn btn-outline-primary btn-sm">
                                                <i class="fas fa-eye"></i> Vezi
                                            </a>
                                            <a href="edit_property.php?id=<?php echo $property['pid']; ?>" 
                                               class="btn btn-outline-secondary btn-sm">
                                                <i class="fas fa-edit"></i> Editează
                                            </a>
                                            <a href="property_bookings.php?id=<?php echo $property['pid']; ?>" 
                                               class="btn btn-outline-info btn-sm">
                                                <i class="fas fa-calendar"></i> Rezervări
                                            </a>
                                            <button type="button" class="btn btn-outline-danger btn-sm btn-delete" 
                                                    data-bs-toggle="modal" 
                                                    data-bs-target="#deleteModal<?php echo $property['pid']; ?>">
                                                <i class="fas fa-trash"></i> Șterge
                                            </button>
                                        </div>
                                    </td>
                                </tr>

                                <!-- Delete Modal -->
                                <div class="modal fade" id="deleteModal<?php echo $property['pid']; ?>" tabindex="-1">
                                    <div class="modal-dialog">
                                        <div class="modal-content">
                                            <div class="modal-header">
                                                <h5 class="modal-title">Confirmare ștergere</h5>
                                                <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
                                            </div>
                                            <div class="modal-body">
                                                <p>Sunteți sigur că doriți să ștergeți proprietatea 
                                                   <strong><?php echo htmlspecialchars($property['type']); ?></strong>?</p>
                                                <p class="text-danger">
                                                    <i class="fas fa-exclamation-triangle"></i>
                                                    Această acțiune nu poate fi anulată și va șterge toate rezervările și recenziile asociate.
                                                </p>
                                            </div>
                                            <div class="modal-footer">
                                                <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Anulează</button>                                                <form method="POST" class="d-inline">
                                                    <input type="hidden" name="property_id" value="<?php echo $property['pid']; ?>">
                                                    <input type="hidden" name="csrf_token" value="<?php echo Security::generateCSRFToken(); ?>">
                                                    <button type="submit" name="delete_property" class="btn btn-danger">
                                                        <i class="fas fa-trash"></i> Șterge definitiv
                                                    </button>
                                                </form>
                                            </div>
                                        </div>
                                    </div>
                                </div>

                                <?php endforeach; ?>
                            </tbody>
                        </table>
                    </div>
                </div>
            </div>

            <!-- Statistics Summary -->
            <div class="row mt-4">
                <div class="col-md-3">
                    <div class="card text-center stats-card">
                        <div class="card-body">
                            <h3><?php echo count($properties); ?></h3>
                            <p class="mb-0">Proprietăți totale</p>
                        </div>
                    </div>
                </div>
                <div class="col-md-3">
                    <div class="card text-center stats-card">
                        <div class="card-body">
                            <h3><?php echo array_sum(array_column($properties, 'booking_count')); ?></h3>
                            <p class="mb-0">Rezervări totale</p>
                        </div>
                    </div>
                </div>
                <div class="col-md-3">
                    <div class="card text-center stats-card">
                        <div class="card-body">
                            <h3><?php echo array_sum(array_column($properties, 'review_count')); ?></h3>
                            <p class="mb-0">Recenzii totale</p>
                        </div>
                    </div>
                </div>
                <div class="col-md-3">
                    <div class="card text-center stats-card">
                        <div class="card-body">
                            <?php 
                            $total_ratings = array_filter(array_column($properties, 'avg_rating'));
                            $overall_rating = !empty($total_ratings) ? round(array_sum($total_ratings) / count($total_ratings), 1) : 0;
                            ?>
                            <h3><?php echo $overall_rating; ?></h3>
                            <p class="mb-0">Rating mediu</p>
                        </div>
                    </div>
                </div>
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
</body>
</html>
