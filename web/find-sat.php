<?php

require_once __DIR__ . '/../lib/bootstrap.php';

gpdata_refresh_session();

$con=gpdata_db();

$search = strtolower($_POST['query'] ?? '');
$searchParam = "%{$search}%";

$stmt = $con->prepare("SELECT id FROM satellites WHERE LOWER(AMSAT_NAME) LIKE ? LIMIT 1");
$stmt->bind_param("s", $searchParam);
$stmt->execute();
$result = $stmt->get_result();

if ($result->num_rows > 0) {
    $row = $result->fetch_assoc();
    echo $row['id'];
} else {
    echo "400";
}

$stmt->close();
$con->close();
?>
