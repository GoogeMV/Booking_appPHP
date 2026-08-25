<?php
session_start();
require_once 'config/database.php';

$database = new Database();
$db = $database->getConnection();

$message = '';
$message_type = '';
$valid_token = false;

// Check if token is provided
$token = $_GET['token'] ?? '';

if ($token) {
    // Verify token
    $query = "SELECT uid, name, email FROM user_acc WHERE reset_token = :token AND reset_expires > NOW()";
    $stmt = $db->prepare($query);
    $stmt->bindParam(':token', $token);
    $stmt->execute();
    $user = $stmt->fetch(PDO::FETCH_ASSOC);
    
    if ($user) {
        $valid_token = true;
        
        if ($_SERVER['REQUEST_METHOD'] === 'POST') {
            $password = $_POST['password'];
            $confirm_password = $_POST['confirm_password'];
            
            if (empty($password) || empty($confirm_password)) {
                $message = "Toate câmpurile sunt obligatorii.";
                $message_type = "danger";
            } elseif (strlen($password) < 6) {
                $message = "Parola trebuie să aibă cel puțin 6 caractere.";
                $message_type = "danger";
            } elseif ($password !== $confirm_password) {
                $message = "Parolele nu se potrivesc.";
                $message_type = "danger";
            } else {
                // Hash the new password
                $hashed_password = password_hash($password, PASSWORD_DEFAULT);
                
                // Update password and clear reset token
                $update_query = "UPDATE user_acc SET password = :password, reset_token = NULL, reset_expires = NULL WHERE uid = :uid";
                $update_stmt = $db->prepare($update_query);
                $update_stmt->bindParam(':password', $hashed_password);
                $update_stmt->bindParam(':uid', $user['uid']);
                
                if ($update_stmt->execute()) {
                    $message = "Parola a fost resetată cu succes! Vă puteți conecta cu noua parolă.";
                    $message_type = "success";
                    $valid_token = false; // Hide form after successful reset
                } else {
                    $message = "A apărut o eroare la resetarea parolei. Încercați din nou.";
                    $message_type = "danger";
                }
            }
        }
    } else {
        $message = "Token-ul de resetare este invalid sau a expirat.";
        $message_type = "danger";
    }
} else {
    $message = "Token-ul de resetare este necesar.";
    $message_type = "danger";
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
                        <h3><i class="fas fa-key"></i> Parolă nouă</h3>
                    </div>
                    <div class="card-body">
                        <?php if ($message): ?>
                            <div class="alert alert-<?php echo $message_type; ?>">
                                <?php echo $message; ?>
                            </div>
                        <?php endif; ?>

                        <?php if ($valid_token): ?>
                            <form method="POST">
                                <div class="mb-3">
                                    <label for="password" class="form-label">Parola nouă</label>
                                    <input type="password" class="form-control" id="password" name="password" 
                                           minlength="6" required>
                                    <div class="form-text">
                                        Parola trebuie să aibă cel puțin 6 caractere.
                                    </div>
                                </div>
                                
                                <div class="mb-3">
                                    <label for="confirm_password" class="form-label">Confirmă parola</label>
                                    <input type="password" class="form-control" id="confirm_password" name="confirm_password" 
                                           minlength="6" required>
                                </div>
                                
                                <button type="submit" class="btn btn-primary w-100">
                                    <i class="fas fa-save"></i> Resetează parola
                                </button>
                            </form>
                        <?php else: ?>
                            <div class="text-center">
                                <a href="forgot_password.php" class="btn btn-outline-primary">
                                    <i class="fas fa-arrow-left"></i> Solicitare nouă de resetare
                                </a>
                            </div>
                        <?php endif; ?>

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
    
    <script>
        // Client-side password confirmation validation
        document.getElementById('confirm_password').addEventListener('input', function() {
            const password = document.getElementById('password').value;
            const confirmPassword = this.value;
            
            if (password !== confirmPassword) {
                this.setCustomValidity('Parolele nu se potrivesc');
            } else {
                this.setCustomValidity('');
            }
        });
    </script>
</body>
</html>
