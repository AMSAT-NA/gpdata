<?php

require_once __DIR__ . '/../lib/bootstrap.php';

gpdata_refresh_session();

session_start();

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    // Server-side login check: the admin pages only hid this in the browser.
    gpdata_require_login();
    if (!isset($_POST['csrf_token'], $_SESSION['csrf_token']) ||
        !hash_equals($_SESSION['csrf_token'], $_POST['csrf_token'])) {
        echo "400";
        exit;
    }
        error_reporting(E_ALL);

    $con = gpdata_db();

    $AMSAT_NAME = $_POST['AMSAT_NAME'];
    $sec_name = $_POST['sec_name'];
    $website = $_POST['website'];
    $status = $_POST['status'] ?? 'Pre Launch';
    $tle = $_POST['tle'];
    $objnum = $_POST['objnum'];
    $note = $_POST['note'];
    date_default_timezone_set('UTC');
    $date = date("Y-m-d\TH:i:s\Z");
    $check = $con->prepare("SELECT AMSAT_NAME FROM satellites WHERE AMSAT_NAME = ?");
    $check->bind_param("s", $AMSAT_NAME);
    $check->execute();
    $check->store_result();
    if ($check->num_rows > 0) {
        echo "500";
        exit;
    }
    $check->close();
    $stmt = $con->prepare("INSERT INTO satellites (AMSAT_NAME, OBJECT_NAME, website, date, status, note, tle, OBJNUM) VALUES (?, ?, ?, ?, ?, ?, ?, ?)");
    $stmt->bind_param("ssssssss", $AMSAT_NAME, $sec_name, $website, $date, $status, $note, $tle, $objnum);
    $stmt->execute();
    echo "300";
    $stmt->close();
    $con->close();    
}
?>