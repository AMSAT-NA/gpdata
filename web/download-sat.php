<?php

require_once __DIR__ . '/../lib/bootstrap.php';

gpdata_refresh_session();

error_reporting(E_ALL);

$con = gpdata_db();
$id = $_GET['id'];

$stmt = $con->prepare("SELECT id, AMSAT_NAME, OBJECT_NAME, website, date, status, note, tle, OBJNUM FROM satellites WHERE id = ?");
$stmt->bind_param("i", $id);
$stmt->execute();
$stmt->bind_result($id, $AMSAT_NAME, $OBJECT_NAME, $website, $date, $status, $note, $tle, $OBJNUM);
$stmt->fetch();
mysqli_close($con);

function h($v) {
    if (!empty($v)) {
        return strval($v) . "\n";
    } else {
        return "No Data.\n";
    }
}
$plaintext = "Satellite Name: " . h($AMSAT_NAME);
$plaintext .= "Satellite Secondary Name: " . h($OBJECT_NAME);
$plaintext .= "Website: " . h($website);
$plaintext .= "Changed Date: " . h($date);
$plaintext .= "Status: " . h($status);
$plaintext .= "Note: " . h($note);
$plaintext .= "TLE Data: " . h($tle);
header("Content-Type: text/plain");
header("Content-Disposition: attachment; filename=\"$AMSAT_NAME-data.txt\"");
header("Content-Length: " . strlen($plaintext));
echo $plaintext;
exit;
?>

