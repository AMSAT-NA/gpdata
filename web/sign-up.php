<?php

require_once __DIR__ . '/../lib/bootstrap.php';

session_start();

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    // Only a signed-in user can add an account (login.php only offers
    // sign-up when verified, but the server never checked).
    gpdata_require_login();
    if (!isset($_POST['csrf_token'], $_SESSION['csrf_token']) ||
        !hash_equals($_SESSION['csrf_token'], $_POST['csrf_token'])) {
        echo"400";
        exit;
    }
        error_reporting(E_ALL);

    $con = gpdata_db();
    $email = $_POST['email'];
    $password = $_POST['password'];
    $password = password_hash($password, PASSWORD_DEFAULT);
    $data = mysqli_query($con, "SELECT * FROM users");
    if ($data) {
        while ($row = mysqli_fetch_assoc($data)) {
            if ($email === $row['email']) {
                echo "300";
                exit;
            }
        }
    }

    $stmt = $con->prepare("INSERT INTO users (email, password) VALUES (?, ?)");
    $stmt->bind_param("ss", $email, $password);
    if ($stmt->execute()) {
        unset($_SESSION['csrf_token']);
        echo "200";
    } 
    else {
        echo "500";
    }
    $stmt->close();
    $con->close();  
}
?>
