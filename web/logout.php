<?php

require_once __DIR__ . '/../lib/bootstrap.php';

$email = isset($_COOKIE['userEmail']) ? $_COOKIE['userEmail'] : null;
if (!$email) {
    echo "400";
    exit;
}
setcookie("userEmail", "", time() - 900, "/");
setcookie("sessionId", "", time() - 900, "/");
$con = gpdata_db();
$stmt = $con->prepare("UPDATE users SET sessionId = NULL, expiry_time = NULL WHERE email = ?");
$stmt->bind_param("s", $email);
$stmt->execute();
echo "200";
exit;
?>