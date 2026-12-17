<?php

require_once __DIR__ . '/../lib/bootstrap.php';

gpdata_refresh_session();

session_start();

// Server-side login check: the admin pages only hid this in the browser.
gpdata_require_login();

error_reporting(E_ALL);

if (!isset($_POST['token'], $_SESSION['csrf_token']) ||
    !hash_equals($_SESSION['csrf_token'], $_POST['token'])) {
    echo "400";
    exit;
}

unset($_SESSION['csrf_token']);

$con = gpdata_db();

$id = $_POST['id'];
$AMSAT_NAME = $_POST['AMSAT_NAME'];
$OBJECT_NAME = $_POST['OBJECT_NAME'];
$website = $_POST['website'];
$tle = $_POST['tle'];
$OBJNUM = $_POST['OBJNUM'];
$note = $_POST['note'];
$status = $_POST['status'] ?? 'Pre Launch';

$date = date("Y-m-d\TH:i:s\Z");
$stmt = $con->prepare("UPDATE satellites SET AMSAT_NAME = ?, OBJECT_NAME = ?, website = ?, tle = ?, OBJNUM = ?, note = ?, status = ?, date = ? WHERE id = ?");
$stmt->bind_param("sssssssss", $AMSAT_NAME, $OBJECT_NAME, $website, $tle, $OBJNUM, $note, $status, $date, $id);
if (!$stmt->execute()) {
    die("Update failed: " . $stmt->error);
}

if ($mode === "tle") {
    $id = (int)$id;
    $result = $con->query("SELECT `AMSAT_NAME` FROM satellites WHERE id = $id LIMIT 1");
    $row = $result->fetch_assoc();
    $table_name = $con->real_escape_string($row['AMSAT_NAME']) . "_tle_log";

    $con2 = gpdata_db(GPDATA_HISTORY_DB);
    $stmt2 = $con2->prepare("INSERT INTO `$table_name` (tle) VALUES (?)");
    $stmt2->bind_param("s", $data);
    if (!$stmt2->execute()) {
        die("TLE log update failed: " . $stmt2->error);
    }
}

echo "OK";
exit();
?>