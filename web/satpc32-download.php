<?php

require_once __DIR__ . '/../lib/bootstrap.php';

gpdata_refresh_session();

$con=gpdata_db();

$result = mysqli_query($con,"SELECT * FROM satellites");
$rows = [];
while($row = mysqli_fetch_array($result)) {
    $rows[] = $row;
}
$plaintext = '';

foreach($rows as $row){
    $plaintext .= strval($row['AMSAT_NAME']) . "\n";
    $tle_lines = explode("\n", strval($row['tle']));
    $plaintext .= $tle_lines[1] . "\n";
    $plaintext .= $tle_lines[2] . "\n";
}
header("Content-Type: text/plain");
header("Content-Disposition: attachment; filename=\"tle-satellite-data.txt\"");
header("Content-Length: " . strlen($plaintext));
echo $plaintext;
exit;

?>