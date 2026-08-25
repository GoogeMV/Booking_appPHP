<?php
session_start();
require_once 'config/database.php';
require_once 'config/auth.php';
require_once 'config/security.php';
require_once 'config/activity_logger.php';

$database = new Database();
$pdo = $database->getConnection();
$auth = new Auth($pdo);
$logger = new ActivityLogger($pdo);

// Check if user is logged in and is host or admin
if (!$auth->isLoggedIn() || (!$auth->hasRole('host') && !$auth->hasRole('admin'))) {
    $logger->log(
        $_SESSION['user_id'] ?? null,
        'ACCESS_DENIED',
        'Attempted to access edit_property.php without proper authorization',
        'property',
        null,
        'MEDIUM'
    );
    header('Location: login.php');
    exit();
}

// Get property ID with validation
$property_id = isset($_GET['id']) ? (int) Security::sanitizeInput($_GET['id'], 'int') : 0;

if (!$property_id) {
    header('Location: manage_properties.php');
    exit();
}

// Check if user owns this property or is admin
$stmt = $pdo->prepare("SELECT * FROM property WHERE pid = ?");
$stmt->execute([$property_id]);
$property = $stmt->fetch(PDO::FETCH_ASSOC);

if (!$property || ($property['ownerid'] != $_SESSION['user_id'] && !$auth->hasRole('admin'))) {
    $logger->log(
        $_SESSION['user_id'],
        'PROPERTY_ACCESS_DENIED',
        "Attempted to edit property #$property_id without permission",
        'property',
        $property_id,
        'HIGH'
    );
    header('Location: manage_properties.php');
    exit();
}

// Locations for the dropdown; features are boolean flags on the property
$locationsStmt = $pdo->query("SELECT * FROM location ORDER BY city, country");
$locations = $locationsStmt->fetchAll(PDO::FETCH_ASSOC);

$feature_flags = [
    'wifi' => 'Wi-Fi',
    'pool' => 'Piscină',
    'ciubar' => 'Ciubăr',
    'parking' => 'Parcare',
    'kitchen' => 'Bucătărie',
    'balcony' => 'Balcon'
];

function loadPropertyFeatures($pdo, $property_id) {
    $stmt = $pdo->prepare("SELECT f.* FROM features f
                           JOIN property_features pf ON f.fid = pf.fid
                           WHERE pf.pid = ? LIMIT 1");
    $stmt->execute([$property_id]);
    return $stmt->fetch(PDO::FETCH_ASSOC) ?: [];
}

function loadPropertyImages($pdo, $property_id) {
    $stmt = $pdo->prepare("SELECT * FROM images WHERE pid = ? ORDER BY ordine");
    $stmt->execute([$property_id]);
    return $stmt->fetchAll(PDO::FETCH_ASSOC);
}

$currentFeatures = loadPropertyFeatures($pdo, $property_id);
$images = loadPropertyImages($pdo, $property_id);

$message = '';
$error = '';

if ($_SERVER['REQUEST_METHOD'] == 'POST') {
    // Verify CSRF token
    if (!isset($_POST['csrf_token']) || !Security::verifyCSRFToken($_POST['csrf_token'])) {
        $error = 'Security token validation failed. Please try again.';
        $logger->log(
            $_SESSION['user_id'],
            'SECURITY_VIOLATION',
            'CSRF token validation failed on edit property',
            'property',
            $property_id,
            'HIGH'
        );
    } else {
        try {
            $pdo->beginTransaction();

            // Validate and sanitize required fields
            $required_fields = ['name', 'description', 'price', 'location_id', 'max_guests', 'bedrooms', 'bathrooms', 'beds'];
            foreach ($required_fields as $field) {
                if (!isset($_POST[$field]) || $_POST[$field] === '') {
                    throw new Exception("Field $field is required");
                }
            }

            // Sanitize and validate input data
            $name = Security::sanitizeInput($_POST['name']);
            $description = Security::sanitizeInput($_POST['description'], 'html');
            $price = (float) Security::sanitizeInput($_POST['price'], 'float');
            $location_id = (int) Security::sanitizeInput($_POST['location_id'], 'int');
            $max_guests = (int) Security::sanitizeInput($_POST['max_guests'], 'int');
            $bedrooms = (int) Security::sanitizeInput($_POST['bedrooms'], 'int');
            $bathrooms = (int) Security::sanitizeInput($_POST['bathrooms'], 'int');
            $beds = (int) Security::sanitizeInput($_POST['beds'], 'int');

            // Additional validation
            if ($price <= 0) {
                throw new Exception("Price must be greater than 0");
            }
            if ($max_guests <= 0) {
                throw new Exception("Max guests must be at least 1");
            }
            if ($bedrooms < 0 || $bathrooms < 0 || $beds < 0) {
                throw new Exception("Bedrooms, beds and bathrooms cannot be negative");
            }

            // Update property
            $stmt = $pdo->prepare("
                UPDATE property
                SET type = ?, description = ?, price = ?, lid = ?, guests = ?, bedrooms = ?, bathrooms = ?, beds = ?
                WHERE pid = ?
            ");

            $stmt->execute([
                $name,
                $description,
                $price,
                $location_id,
                $max_guests,
                $bedrooms,
                $bathrooms,
                $beds,
                $property_id
            ]);

            // Update features: one boolean-flags row linked through property_features
            $selected = (array)($_POST['features'] ?? []);
            $flag_values = [];
            foreach (array_keys($feature_flags) as $flag) {
                $flag_values[] = in_array($flag, $selected, true) ? 1 : 0;
            }

            $linkStmt = $pdo->prepare("SELECT fid FROM property_features WHERE pid = ? LIMIT 1");
            $linkStmt->execute([$property_id]);
            $existing_fid = $linkStmt->fetchColumn();

            if ($existing_fid) {
                $updateStmt = $pdo->prepare("UPDATE features SET wifi = ?, pool = ?, ciubar = ?, parking = ?, kitchen = ?, balcony = ? WHERE fid = ?");
                $updateStmt->execute(array_merge($flag_values, [$existing_fid]));
            } elseif (array_sum($flag_values) > 0) {
                $insertStmt = $pdo->prepare("INSERT INTO features (wifi, pool, ciubar, parking, kitchen, balcony) VALUES (?, ?, ?, ?, ?, ?)");
                $insertStmt->execute($flag_values);
                $fid = $pdo->lastInsertId();
                $pdo->prepare("INSERT INTO property_features (fid, pid) VALUES (?, ?)")->execute([$fid, $property_id]);
            }

            // Handle image deletions with validation
            if (!empty($_POST['delete_images']) && is_array($_POST['delete_images'])) {
                $deleteImageStmt = $pdo->prepare("DELETE FROM images WHERE id = ? AND pid = ?");
                foreach ($_POST['delete_images'] as $image_id) {
                    $validated_image_id = (int) Security::sanitizeInput($image_id, 'int');
                    if ($validated_image_id > 0) {
                        // Get image path to delete file
                        $imageStmt = $pdo->prepare("SELECT url FROM images WHERE id = ? AND pid = ?");
                        $imageStmt->execute([$validated_image_id, $property_id]);
                        $imageData = $imageStmt->fetch(PDO::FETCH_ASSOC);

                        if ($imageData && strpos($imageData['url'], 'http') !== 0 && file_exists($imageData['url'])) {
                            unlink($imageData['url']);
                        }

                        $deleteImageStmt->execute([$validated_image_id, $property_id]);
                    }
                }
            }

            // Handle new image uploads with security validation
            if (!empty($_FILES['images']['name'][0])) {
                $upload_dir = 'assets/images/properties/';
                if (!is_dir($upload_dir)) {
                    mkdir($upload_dir, 0755, true);
                }

                $maxOrdine = (int)$pdo->query("SELECT COALESCE(MAX(ordine), 0) FROM images WHERE pid = " . (int)$property_id)->fetchColumn();
                $imageStmt = $pdo->prepare("INSERT INTO images (pid, url, ordine) VALUES (?, ?, ?)");
                $allowed_extensions = ['jpg', 'jpeg', 'png', 'webp'];
                $max_file_size = 5 * 1024 * 1024; // 5MB

                foreach ($_FILES['images']['name'] as $key => $filename) {
                    if ($_FILES['images']['error'][$key] == 0) {
                        // Validate file size
                        if ($_FILES['images']['size'][$key] > $max_file_size) {
                            throw new Exception("Image file too large. Maximum size is 5MB.");
                        }

                        // Validate file extension
                        $extension = strtolower(pathinfo($filename, PATHINFO_EXTENSION));
                        if (!in_array($extension, $allowed_extensions)) {
                            throw new Exception("Invalid image format. Only JPG, PNG, and WebP are allowed.");
                        }

                        // Generate secure filename
                        $new_filename = $property_id . '_' . time() . '_' . $key . '.' . $extension;
                        $filepath = $upload_dir . $new_filename;

                        if (move_uploaded_file($_FILES['images']['tmp_name'][$key], $filepath)) {
                            $imageStmt->execute([$property_id, $filepath, ++$maxOrdine]);
                        }
                    }
                }
            }

            $pdo->commit();

            // Log activity using new logger
            $logger->log(
                $_SESSION['user_id'],
                'PROPERTY_UPDATE',
                "Updated property: $name (ID: $property_id)",
                'property',
                $property_id,
                'MEDIUM',
                'SUCCESS'
            );

            $message = 'Property updated successfully!';
            // Refresh property data
            $stmt = $pdo->prepare("SELECT * FROM property WHERE pid = ?");
            $stmt->execute([$property_id]);
            $property = $stmt->fetch(PDO::FETCH_ASSOC);

            $currentFeatures = loadPropertyFeatures($pdo, $property_id);
            $images = loadPropertyImages($pdo, $property_id);

        } catch (Exception $e) {
            $pdo->rollBack();
            $error = 'Error updating property: ' . $e->getMessage();

            // Log the error
            $logger->log(
                $_SESSION['user_id'],
                'PROPERTY_UPDATE_FAILED',
                "Failed to update property #$property_id: " . $e->getMessage(),
                'property',
                $property_id,
                'HIGH',
                'FAILED'
            );
        }
    }
}
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Edit Property - Booking App</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.1.3/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="assets/css/style.css" rel="stylesheet">
</head>
<body>
    <!-- Navigation -->
    <nav class="navbar navbar-expand-lg navbar-dark bg-primary">
        <div class="container">
            <a class="navbar-brand" href="index.php">BookingApp</a>
            <div class="navbar-nav ms-auto">
                <a class="nav-link" href="manage_properties.php">My Properties</a>
                <a class="nav-link" href="bookings.php">My Bookings</a>
                <?php if ($auth->hasRole('admin')): ?>
                    <a class="nav-link" href="admin/dashboard.php">Admin</a>
                <?php endif; ?>
                <a class="nav-link" href="logout.php">Logout</a>
            </div>
        </div>
    </nav>

    <div class="container mt-4">
        <div class="row justify-content-center">
            <div class="col-lg-8">
                <div class="card">
                    <div class="card-header">
                        <h3 class="mb-0">Edit Property</h3>
                    </div>
                    <div class="card-body">
                        <?php if ($message): ?>
                            <div class="alert alert-success"><?php echo htmlspecialchars($message); ?></div>
                        <?php endif; ?>

                        <?php if ($error): ?>
                            <div class="alert alert-danger"><?php echo htmlspecialchars($error); ?></div>
                        <?php endif; ?>

                        <form method="POST" enctype="multipart/form-data" id="editPropertyForm">
                            <input type="hidden" name="csrf_token" value="<?php echo Security::generateCSRFToken(); ?>">
                            <div class="row">
                                <div class="col-md-12 mb-3">
                                    <label for="name" class="form-label">Property Name / Type *</label>
                                    <input type="text" class="form-control" id="name" name="name"
                                           value="<?php echo htmlspecialchars($property['type']); ?>" required>
                                </div>
                            </div>

                            <div class="row">
                                <div class="col-md-6 mb-3">
                                    <label for="location_id" class="form-label">Location *</label>
                                    <select class="form-select" id="location_id" name="location_id" required>
                                        <option value="">Select Location</option>
                                        <?php foreach ($locations as $location): ?>
                                            <option value="<?php echo $location['lid']; ?>"
                                                    <?php echo ($location['lid'] == $property['lid']) ? 'selected' : ''; ?>>
                                                <?php echo htmlspecialchars($location['city'] . ', ' . $location['country'] . ' - ' . $location['address']); ?>
                                            </option>
                                        <?php endforeach; ?>
                                    </select>
                                </div>
                                <div class="col-md-6 mb-3">
                                    <label for="price" class="form-label">Price per Night (RON) *</label>
                                    <input type="number" class="form-control" id="price" name="price"
                                           value="<?php echo $property['price']; ?>" min="0" step="0.01" required>
                                </div>
                            </div>

                            <div class="row">
                                <div class="col-md-3 mb-3">
                                    <label for="max_guests" class="form-label">Max Guests *</label>
                                    <input type="number" class="form-control" id="max_guests" name="max_guests"
                                           value="<?php echo $property['guests']; ?>" min="1" required>
                                </div>
                                <div class="col-md-3 mb-3">
                                    <label for="bedrooms" class="form-label">Bedrooms *</label>
                                    <input type="number" class="form-control" id="bedrooms" name="bedrooms"
                                           value="<?php echo $property['bedrooms']; ?>" min="0" required>
                                </div>
                                <div class="col-md-3 mb-3">
                                    <label for="beds" class="form-label">Beds *</label>
                                    <input type="number" class="form-control" id="beds" name="beds"
                                           value="<?php echo $property['beds']; ?>" min="0" required>
                                </div>
                                <div class="col-md-3 mb-3">
                                    <label for="bathrooms" class="form-label">Bathrooms *</label>
                                    <input type="number" class="form-control" id="bathrooms" name="bathrooms"
                                           value="<?php echo $property['bathrooms']; ?>" min="0" required>
                                </div>
                            </div>

                            <div class="mb-3">
                                <label for="description" class="form-label">Description *</label>
                                <textarea class="form-control" id="description" name="description" rows="4" required><?php echo htmlspecialchars($property['description']); ?></textarea>
                            </div>

                            <div class="mb-3">
                                <label class="form-label">Features</label>
                                <div class="row">
                                    <?php foreach ($feature_flags as $flag => $label): ?>
                                        <div class="col-md-4 mb-2">
                                            <div class="form-check">
                                                <input class="form-check-input" type="checkbox"
                                                       id="feature_<?php echo $flag; ?>"
                                                       name="features[]"
                                                       value="<?php echo $flag; ?>"
                                                       <?php echo !empty($currentFeatures[$flag]) ? 'checked' : ''; ?>>
                                                <label class="form-check-label" for="feature_<?php echo $flag; ?>">
                                                    <?php echo $label; ?>
                                                </label>
                                            </div>
                                        </div>
                                    <?php endforeach; ?>
                                </div>
                            </div>

                            <?php if (!empty($images)): ?>
                                <div class="mb-3">
                                    <label class="form-label">Current Images</label>
                                    <div class="row">
                                        <?php foreach ($images as $image): ?>
                                            <div class="col-md-3 mb-2">
                                                <div class="card">
                                                    <img src="<?php echo htmlspecialchars($image['url']); ?>"
                                                         class="card-img-top" style="height: 150px; object-fit: cover;">
                                                    <div class="card-body p-2">
                                                        <div class="form-check">
                                                            <input class="form-check-input" type="checkbox"
                                                                   id="delete_<?php echo $image['id']; ?>"
                                                                   name="delete_images[]"
                                                                   value="<?php echo $image['id']; ?>">
                                                            <label class="form-check-label small" for="delete_<?php echo $image['id']; ?>">
                                                                Delete this image
                                                            </label>
                                                        </div>
                                                    </div>
                                                </div>
                                            </div>
                                        <?php endforeach; ?>
                                    </div>
                                </div>
                            <?php endif; ?>

                            <div class="mb-3">
                                <label for="images" class="form-label">Add New Images</label>
                                <input type="file" class="form-control" id="images" name="images[]"
                                       accept="image/*" multiple>
                                <div class="form-text">You can select multiple images (JPEG, PNG, WebP)</div>
                            </div>

                            <div class="d-grid gap-2 d-md-flex justify-content-md-end">
                                <a href="manage_properties.php" class="btn btn-secondary me-md-2">Cancel</a>
                                <button type="submit" class="btn btn-primary">Update Property</button>
                            </div>
                        </form>
                    </div>
                </div>
            </div>
        </div>
    </div>

    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.1.3/dist/js/bootstrap.bundle.min.js"></script>
    <script src="assets/js/main.js"></script>
    <script>
        // Form validation
        document.getElementById('editPropertyForm').addEventListener('submit', function(e) {
            const price = document.getElementById('price').value;
            const maxGuests = document.getElementById('max_guests').value;

            if (price <= 0) {
                e.preventDefault();
                alert('Price must be greater than 0');
                return;
            }

            if (maxGuests <= 0) {
                e.preventDefault();
                alert('Max guests must be at least 1');
                return;
            }
        });
    </script>
</body>
</html>
