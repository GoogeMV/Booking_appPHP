<?php
session_start();
require_once 'config/database.php';
require_once 'config/auth.php';
require_once 'config/email.php';

$database = new Database();
$db = $database->getConnection();
$auth = new Auth($db);

$error = '';
$success = '';

if ($_SERVER['REQUEST_METHOD'] == 'POST') {
    $email = trim($_POST['email']);
    $name = trim($_POST['name']);
    $password = trim($_POST['password']);
    $confirm_password = trim($_POST['confirm_password']);
    // Only client/host accounts can be self-registered
    $role = in_array($_POST['role'] ?? '', ['client', 'host'], true) ? $_POST['role'] : 'client';

    if (empty($email) || empty($name) || empty($password) || empty($confirm_password)) {
        $error = 'Vă rugăm să completați toate câmpurile!';
    } elseif ($password !== $confirm_password) {
        $error = 'Parolele nu se potrivesc!';
    } elseif (strlen($password) < 6) {
        $error = 'Parola trebuie să aibă cel puțin 6 caractere!';
    } else {
        // Check if email already exists
        $query = "SELECT uid FROM user_acc WHERE email = :email";
        $stmt = $db->prepare($query);
        $stmt->bindParam(':email', $email);
        $stmt->execute();
          if ($stmt->rowCount() > 0) {
            $error = 'Această adresă de email este deja înregistrată!';
        } else {
            if ($auth->register($email, $name, $password, $role)) {
                // Send welcome email
                $emailSent = sendEmailNotification('welcome', [
                    'email' => $email,
                    'name' => $name,
                    'role' => $role
                ]);
                
                if ($emailSent) {
                    $success = 'Contul a fost creat cu succes! Un email de bun venit a fost trimis la adresa ta. Vă puteți conecta acum.';
                } else {
                    $success = 'Contul a fost creat cu succes! Vă puteți conecta acum.';
                }
            } else {
                $error = 'A apărut o eroare la crearea contului. Încercați din nou.';
            }
        }
    }
}
?>

<!DOCTYPE html>
<html lang="ro">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Înregistrare - BookingApp</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.1.3/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.0.0/css/all.min.css" rel="stylesheet">
    <link href="assets/css/style.css" rel="stylesheet">
</head>
<body class="bg-light">
    <div class="container">
        <div class="row justify-content-center">
            <div class="col-md-6 col-lg-5">
                <div class="card shadow-sm mt-5">
                    <div class="card-body p-4">
                        <div class="text-center mb-4">
                            <i class="fas fa-user-plus fa-3x text-primary mb-3"></i>
                            <h2>Creează cont nou</h2>
                            <p class="text-muted">Alătură-te comunității BookingApp</p>
                        </div>

                        <?php if ($error): ?>
                            <div class="alert alert-danger" role="alert">
                                <i class="fas fa-exclamation-triangle"></i> <?php echo $error; ?>
                            </div>
                        <?php endif; ?>

                        <?php if ($success): ?>
                            <div class="alert alert-success" role="alert">
                                <i class="fas fa-check-circle"></i> <?php echo $success; ?>
                                <div class="mt-2">
                                    <a href="login.php" class="btn btn-success btn-sm">Conectează-te acum</a>
                                </div>
                            </div>
                        <?php endif; ?>

                        <form method="POST" action="">
                            <div class="form-floating mb-3">
                                <input type="text" class="form-control" id="name" name="name" 
                                       placeholder="Numele complet" required value="<?php echo isset($_POST['name']) ? htmlspecialchars($_POST['name']) : ''; ?>">
                                <label for="name">Numele complet</label>
                            </div>

                            <div class="form-floating mb-3">
                                <input type="email" class="form-control" id="email" name="email" 
                                       placeholder="nume@exemplu.com" required value="<?php echo isset($_POST['email']) ? htmlspecialchars($_POST['email']) : ''; ?>">
                                <label for="email">Adresa de email</label>
                            </div>

                            <div class="form-floating mb-3">
                                <select class="form-select" id="role" name="role" required>
                                    <option value="">Selectează tipul de cont</option>
                                    <option value="client" <?php echo (!isset($_POST['role']) || $_POST['role'] == 'client') ? 'selected' : ''; ?>>Client</option>
                                    <option value="host" <?php echo (isset($_POST['role']) && $_POST['role'] == 'host') ? 'selected' : ''; ?>>Gazdă (proprietar)</option>
                                </select>
                                <label for="role">Tipul de cont</label>
                            </div>

                            <div class="form-floating mb-3">
                                <input type="password" class="form-control" id="password" name="password" 
                                       placeholder="Parola" required minlength="6">
                                <label for="password">Parola</label>
                                <small class="form-text text-muted">Cel puțin 6 caractere</small>
                            </div>

                            <div class="form-floating mb-3">
                                <input type="password" class="form-control" id="confirm_password" name="confirm_password" 
                                       placeholder="Confirmă parola" required minlength="6">
                                <label for="confirm_password">Confirmă parola</label>
                            </div>

                            <div class="d-grid mb-3">
                                <button type="submit" class="btn btn-primary btn-lg">
                                    <i class="fas fa-user-plus"></i> Creează cont
                                </button>
                            </div>
                        </form>

                        <hr>

                        <div class="text-center">
                            <p class="mb-0">Ai deja cont? <a href="login.php" class="text-primary">Conectează-te aici</a></p>
                            <p class="mt-2"><a href="index.php" class="text-muted">← Înapoi la pagina principală</a></p>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </div>

    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.1.3/dist/js/bootstrap.bundle.min.js"></script>
    <script>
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
