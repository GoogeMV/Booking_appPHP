<?php
session_start();
require_once 'config/database.php';
require_once 'config/auth.php';

$database = new Database();
$db = $database->getConnection();
$auth = new Auth($db);

if (!$auth->isLoggedIn()) {
    header('Location: login.php');
    exit();
}

$error = '';
$success = '';

if ($_SERVER['REQUEST_METHOD'] == 'POST') {
    $pid = (int)$_POST['pid'];
    $bid = (int)$_POST['bid'];
    $rating = max(1, min(5, (int)$_POST['rating']));
    $review_text = trim($_POST['review_text']);

    // Check if user already reviewed this property
    $check_query = "SELECT rid FROM review WHERE pid = :pid AND uid = :uid";
    $check_stmt = $db->prepare($check_query);
    $check_stmt->bindParam(':pid', $pid);
    $check_stmt->bindParam(':uid', $_SESSION['user_id']);
    $check_stmt->execute();
    
    if ($check_stmt->rowCount() > 0) {
        $error = 'Ați lăsat deja o recenzie pentru această proprietate!';
    } else {
        // Insert review
        $review_query = "INSERT INTO review (pid, uid, rating, revtext, date) VALUES (:pid, :uid, :rating, :revtext, CURDATE())";
        $review_stmt = $db->prepare($review_query);
        $review_stmt->bindParam(':pid', $pid);
        $review_stmt->bindParam(':uid', $_SESSION['user_id']);
        $review_stmt->bindParam(':rating', $rating);
        $review_stmt->bindParam(':revtext', $review_text);
        
        if ($review_stmt->execute()) {
            // Log activity
            $log_query = "INSERT INTO activity_log (uid, role, operation, details, timestamp, sql_query) 
                        VALUES (:uid, :role, 'REVIEW_CREATE', :details, NOW(), :sql_query)";
            $log_stmt = $db->prepare($log_query);
            $log_details = "Created review for property #$pid";
            $log_stmt->bindParam(':uid', $_SESSION['user_id']);
            $log_stmt->bindParam(':role', $_SESSION['user_role']);
            $log_stmt->bindParam(':details', $log_details);
            $log_stmt->bindParam(':sql_query', $review_query);
            $log_stmt->execute();
            
            $success = 'Recenzia a fost trimisă cu succes!';
        } else {
            $error = 'A apărut o eroare la trimiterea recenziei.';
        }
    }
}

// Redirect back to bookings with message
if (!empty($success)) {
    $_SESSION['success_message'] = $success;
} elseif (!empty($error)) {
    $_SESSION['error_message'] = $error;
}

header('Location: bookings.php');
exit();
?>
