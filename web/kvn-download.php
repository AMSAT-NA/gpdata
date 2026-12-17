<?php

require_once __DIR__ . '/../lib/bootstrap.php';

gpdata_refresh_session();

$con=gpdata_db();

$result = mysqli_query($con, "SELECT * FROM satellites");

$rows = [];

while ($row = mysqli_fetch_assoc($result)) {

    $row = array_map(function ($value) {return htmlspecialchars($value ?? 'None');}, $row);
    $rows[] = $row;
}

$count = 1;

foreach ($rows as $row) {
    foreach ($row as $key => $value) {
        if ($key == "OBJNUM") {
            continue;
        }
        else {
            $kvn .= strtoupper($key) . " = " . $value . "\n";
        }
    }
    if ($count < count($rows)) {
        $kvn .= "\n";
    }
    $count += 1;
}

header("Content-Type: text/plain");
header("Content-Disposition: attachment; filename=\"satellite-data.kvn\"");
echo $kvn;
exit;

?>