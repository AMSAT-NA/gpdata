<?php
// Answers "300" when the browser holds a valid, unexpired session and
// "500" otherwise. The admin pages call it to decide what to show; the
// endpoints that change data check for themselves (lib/bootstrap.php).

require_once __DIR__ . '/../lib/bootstrap.php';

echo gpdata_current_user() !== null ? "300" : "500";
exit;
