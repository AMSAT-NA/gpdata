<?php

require_once __DIR__ . '/../lib/bootstrap.php';

gpdata_refresh_session();

$con=gpdata_db();

$result = mysqli_query($con,"SELECT * FROM satellites");
$rows = [];
while($row = mysqli_fetch_assoc($result)) {
    $rows[] = $row;
}
unset($rows[0]['OBJNUM']);
unset($rows[0]['iscustom']);

header("Content-Type: application/json");
header("Content-Disposition: attachment; filename=\"satellite-data.json\"");
echo json_encode($rows, JSON_PRETTY_PRINT);
exit;
?>