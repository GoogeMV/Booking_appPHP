<?php
session_start();
require_once 'config/database.php';
require_once 'config/email.php';

$database = new Database();
$db = $database->getConnection();

$message = '';
$message_type = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $email = trim($_POST['email']);
    
    if (empty($email)) {
        $message = "Vă rugăm să introduceți adresa de email.";
        $message_type = "danger";
    } else {
        // Check if email exists
        $query = "SELECT uid, name, email FROM user_acc WHERE email = :email";
        $stmt = $db->prepare($query);
        $stmt->bindParam(':email', $email);
        $stmt->execute();
        $user = $stmt->fetch(PDO::FETCH_ASSOC);

        if ($user) {
            // Generate password reset token
            $reset_token = bin2hex(random_bytes(32));
            $reset_expires = date('Y-m-d H:i:s', strtotime('+1 hour'));

            // Store reset token in database
            $update_query = "UPDATE user_acc SET reset_token = :token, reset_expires = :expires WHERE uid = :uid";
            $update_stmt = $db->prepare($update_query);
            $update_stmt->bindParam(':token', $reset_token);
            $update_stmt->bindParam(':expires', $reset_expires);
            $update_stmt->bindParam(':uid', $user['uid']);
            $update_stmt->execute();

            // Send password reset email
            $emailNotification = new EmailNotification();

            if ($emailNotification->sendPasswordReset($user, $reset_token)) {
                $message = "Emailul cu instrucțiunile de resetare a fost trimis la adresa dvs. de email.";
                $message_type = "success";
            } else {
                $message = "A apărut o eroare la trimiterea emailului. Încercați din nou.";
                $message_type = "danger";
            }
        } else {
            // Don't reveal if email exists or not for security
            $message = "Dacă adresa de email există în sistem, veți primi instrucțiunile de resetare.";
            $message_type = "info";
        }
    }
}
?>

<!DOCTYPE html>
<html lang="ro">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Resetare parolă - BookingApp</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.1.3/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.0.0/css/all.min.css" rel="stylesheet">
    <link href="assets/css/style.css" rel="stylesheet">
</head>
<body>
    <!-- Navigation -->
    <nav class="navbar navbar-expand-lg navbar-dark bg-primary">
        <div class="container">
            <a class="navbar-brand" href="index.php"><i class="fas fa-home"></i> BookingApp</a>
            <div class="navbar-nav ms-auto">
                <a class="nav-link" href="login.php">Conectare</a>
                <a class="nav-link" href="register.php">Înregistrare</a>
            </div>
        </div>
    </nav>

    <div class="container mt-5">
        <div class="row justify-content-center">
            <div class="col-md-6 col-lg-4">
                <div class="card shadow">
                    <div class="card-header text-center bg-primary text-white">
                        <h3><i class="fas fa-key"></i> Resetare parolă</h3>
                    </div>
                    <div class="card-body">
                        <?php if ($message): ?>
                            <div class="alert alert-<?php echo $message_type; ?>">
                                <?php echo $message; ?>
                            </div>
                        <?php endif; ?>

                        <form method="POST">
                            <div class="mb-3">
                                <label for="email" class="form-label">Adresa de email</label>
                                <input type="email" class="form-control" id="email" name="email" 
                                       value="<?php echo isset($_POST['email']) ? htmlspecialchars($_POST['email']) : ''; ?>" 
                                       required>
                                <div class="form-text">
                                    Introduceți adresa de email asociată contului dvs.
                                </div>
                            </div>
                            
                            <button type="submit" class="btn btn-primary w-100">
                                <i class="fas fa-paper-plane"></i> Trimite instrucțiuni
                            </button>
                        </form>

                        <div class="text-center mt-3">
                            <a href="login.php" class="text-decoration-none">
                                <i class="fas fa-arrow-left"></i> Înapoi la conectare
                            </a>
                        </div>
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
</body>
</html>
