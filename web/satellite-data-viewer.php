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

function h($v) {
    if (!empty($v)) {
        return htmlspecialchars($v);
    } else {
        return "No Data.";
    }
}

if ($stmt->fetch()) {
    echo "<title>". h($AMSAT_NAME) . "'s Data</title>";
    echo "    
    <div class='container'>
        <div class='sat-data-viewer-box'>
            <h1>Viewing Satellite " . h($AMSAT_NAME) . "'s Data</h1> 
            <h3>ID: " . h($id) . "</h3>
            <h3>Name: " . h($AMSAT_NAME) . "</h3>
            <h3>Secondary Name: " . h($OBJECT_NAME) . "</h3>";
        if(h($website) == "No Data.") { echo "<h3>Website: No Data.</h3>";} else { echo "<h3>Website: <a href='https://" . h($website) . "'>" . h($website) . "</a></h3>";}
        echo "
            <h3>Date: " . h($date) . "</h3>
            <h3>Status: " . h($status) . "</h3>
            <h3>Note: " . h($note) . "</h3>
            <h3>TLE Data: " . h($tle) . "</h3>
            <div class='sat-data-viewer-btn-field'>
                <button type='button' id='downloadBtn'>Download " . h($AMSAT_NAME) . "'s Data</button>
            </div>
        </div>
    </div>";
} else {
    echo "<h1>Satellite with ID: " . h($id) . " does not exist.</h1>";
}
mysqli_close($con);
echo "<script>let id = " . json_encode("$id") . ";</script>";
?>
<!DOCTYPE html>
<html>
<head>
    <link rel="stylesheet" href="style.css">
    <link rel="shortcut icon" href="icon.png" type="image/x-icon">
    
<body>

<script>
let downloadBtn = document.getElementById("downloadBtn");
downloadBtn.onclick = function(){
    window.location.href = `download-sat.php?id=${encodeURIComponent(id)}`;
}
</script>


</body>
</html>

