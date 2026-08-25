<?php
if (session_status() == PHP_SESSION_NONE) {
    session_start();
}
require_once __DIR__ . '/database.php';

class Auth {
    private $conn;
    private $table_name = "user_acc";

    public function __construct($db) {
        $this->conn = $db;
    }

    public function login($email, $password) {
        $query = "SELECT uid, email, name, role, password, status FROM " . $this->table_name . " WHERE email = :email";
        $stmt = $this->conn->prepare($query);
        $stmt->bindParam(':email', $email);
        $stmt->execute();

        $row = $stmt->fetch(PDO::FETCH_ASSOC);
        if (!$row) {
            return false;
        }

        if (isset($row['status']) && $row['status'] === 'inactive') {
            return false;
        }

        if (password_verify($password, $row['password'])) {
            // Upgrade hash if PHP's default algorithm changed
            if (password_needs_rehash($row['password'], PASSWORD_DEFAULT)) {
                $this->updatePasswordHash($row['uid'], $password);
            }
        } elseif (hash_equals($row['password'], $password)) {
            // Legacy plain-text password: accept once and convert to a hash
            $this->updatePasswordHash($row['uid'], $password);
        } else {
            return false;
        }

        session_regenerate_id(true);
        $_SESSION['user_id'] = $row['uid'];
        $_SESSION['user_email'] = $row['email'];
        $_SESSION['user_name'] = $row['name'];
        $_SESSION['user_role'] = $row['role'];

        // Log login activity
        $this->logActivity($row['uid'], $row['role'], 'LOGIN', 'User logged in');

        return true;
    }

    public function register($email, $name, $password, $role = 'client') {
        // Never allow self-registration as admin
        if (!in_array($role, ['client', 'host'], true)) {
            $role = 'client';
        }

        $hashed = password_hash($password, PASSWORD_DEFAULT);

        $query = "INSERT INTO " . $this->table_name . " (email, name, password, role) VALUES (:email, :name, :password, :role)";
        $stmt = $this->conn->prepare($query);
        $stmt->bindParam(':email', $email);
        $stmt->bindParam(':name', $name);
        $stmt->bindParam(':password', $hashed);
        $stmt->bindParam(':role', $role);

        if($stmt->execute()) {
            $uid = $this->conn->lastInsertId();
            $this->logActivity($uid, $role, 'REGISTER', 'User registered');
            return true;
        }
        return false;
    }

    public function logout() {
        if(isset($_SESSION['user_id'])) {
            $this->logActivity($_SESSION['user_id'], $_SESSION['user_role'] ?? null, 'LOGOUT', 'User logged out');
        }
        session_destroy();
    }

    public function isLoggedIn() {
        return isset($_SESSION['user_id']);
    }

    public function hasRole($role) {
        return isset($_SESSION['user_role']) && $_SESSION['user_role'] === $role;
    }

    private function updatePasswordHash($uid, $password) {
        try {
            $stmt = $this->conn->prepare("UPDATE " . $this->table_name . " SET password = :password WHERE uid = :uid");
            $stmt->bindValue(':password', password_hash($password, PASSWORD_DEFAULT));
            $stmt->bindValue(':uid', $uid);
            $stmt->execute();
        } catch (Exception $e) {
            error_log("Password rehash failed: " . $e->getMessage());
        }
    }

    private function logActivity($uid, $role, $operation, $details) {
        try {
            $query = "INSERT INTO activity_log (uid, role, operation, details, timestamp, sql_query) VALUES (:uid, :role, :operation, :details, NOW(), :sql_query)";
            $stmt = $this->conn->prepare($query);
            $stmt->bindParam(':uid', $uid);
            $stmt->bindParam(':role', $role);
            $stmt->bindParam(':operation', $operation);
            $stmt->bindParam(':details', $details);
            $stmt->bindParam(':sql_query', $query);
            $stmt->execute();
        } catch(Exception $e) {
            // Log error but don't break the flow
            error_log("Activity logging failed: " . $e->getMessage());
        }
    }
}
?>
