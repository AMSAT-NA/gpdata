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
// create plaintext file
foreach($rows as $row){
    $plaintext .= "Satellite Name: " . strval($row['AMSAT_NAME']) . "\n";
    $plaintext .= "Satellite Secondary Name: " . strval($row['OBJECT_NAME']) . "\n";
    $plaintext .= "Website: ";
    if (!empty($row['website'])) {
        $plaintext .= strval($row['website']) . "\n";
    } else {
        $plaintext .= "None\n";
    }
    $plaintext .= "Changed Date: " . strval($row['date']) . "\n";
    $plaintext .= "Status: " . strval($row['status']) . "\n";
    $plaintext .= "Note: " . strval($row['note']) . "\n";
    $plaintext .= "TLE Data: " . strval($row['tle']) . "\n";
}
header("Content-Type: text/plain");
header("Content-Disposition: attachment; filename=\"satellite-data.txt\"");
header("Content-Length: " . strlen($plaintext));
echo $plaintext;
exit;

?>