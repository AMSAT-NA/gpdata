<?php

require_once __DIR__ . '/../lib/bootstrap.php';

error_reporting(E_ALL);

$correct = false;
$con = gpdata_db();
$email = $_POST['email'];
$password = $_POST['password'];
$data = mysqli_query($con, "SELECT * FROM users");
if ($data) {
    while ($row = mysqli_fetch_assoc($data)) {
        if ($email === $row['email'] && password_verify($password, $row['password'])) {
            $correct = true;
            $sessionId = bin2hex(random_bytes(32));
            $expiryTime = date('Y-m-d H:i:s', time() + 900);
            $stmt = $con->prepare("UPDATE users SET sessionId = ?, expiry_time = ? WHERE email = ?");
            $stmt->bind_param("sss", $sessionId, $expiryTime, $email);
            $stmt->execute();
            gpdata_set_session_cookies($sessionId, $email, time() + 900);
            break;
        }
    }
    $input = $_SERVER['REMOTE_ADDR'] . "|" . $email . "|" . date("Y-m-d\TH:i:s\Z");
    if ($correct) {
        $input .= "|SUCCESSFUL";
        echo "200";
    } else {
        $input .= "|UNSUCCESSFUL";
        echo "500";
    }
    $input .= PHP_EOL;
    file_put_contents(GPDATA_SIGNIN_LOG, $input, FILE_APPEND);
} else {
    echo "404";
}
mysqli_close($con);
exit;
?>
