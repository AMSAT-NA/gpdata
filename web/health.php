<?php
/*
 * Health and freshness, for Uptime Kuma (docs/agents/monitoring.md).
 *
 * status:
 *   ok    - database reachable, the last Space-Track update and every
 *           bulletin newer than HEALTH_STALE_AFTER_MINUTES
 *   stale - still HTTP 200, but the update or a bulletin is older than
 *           that (a missed or failed run); "reasons" says which
 *   down  - HTTP 503, the database is unreachable
 *
 * The update time comes from docker/bin/run-gpupdate.sh, which writes
 * $GPDATA_STATE_DIR/gpupdate.json after each successful run. Bulletin
 * times are the files' modification times: docker/bin/generate-bulletins.sh
 * replaces a file only when its run succeeded.
 */
require_once __DIR__ . '/../lib/bootstrap.php';

header('Content-Type: application/json');
header('Cache-Control: no-store');

$now = time();
// Jobs run every 12 hours; the default allows one hour after a missed run.
$staleAfter = (int) gpdata_env('HEALTH_STALE_AFTER_MINUTES', '780');
$stateDir = gpdata_env('GPDATA_STATE_DIR', '/var/lib/gpdata');

function gpdata_age(?int $t, int $now): ?int
{
    return $t === null ? null : intdiv($now - $t, 60);
}

$reasons = [];

// Database
mysqli_report(MYSQLI_REPORT_OFF);
$con = @mysqli_connect(GPDATA_DB_HOST, GPDATA_DB_USER, GPDATA_DB_PASSWORD, GPDATA_DB_NAME);
$active = null;
if ($con) {
    $res = $con->query("SELECT COUNT(*) FROM satellites WHERE status = 'Active' AND tle IS NOT NULL");
    $active = $res ? (int) $res->fetch_row()[0] : null;
}
$dbOk = $con && $active !== null;
if (!$dbOk) {
    $reasons[] = 'database_unavailable';
}

// Last successful Space-Track update
$update = null;
$updateTime = null;
$raw = @file_get_contents("$stateDir/gpupdate.json");
if ($raw !== false) {
    $update = json_decode($raw, true);
    $parsed = is_array($update) ? strtotime($update['finished'] ?? '') : false;
    $updateTime = $parsed === false ? null : $parsed;
}
$updateAge = gpdata_age($updateTime, $now);
if ($updateAge === null) {
    $reasons[] = 'update_never_recorded';
} elseif ($updateAge > $staleAfter) {
    $reasons[] = 'update_stale';
}

// Bulletins: the public files other tools fetch
$web = __DIR__;
$files = [
    '/gpdata/AMSAT-GeneralPerturbations.tle',
    '/gpdata/AMSAT-GeneralPerturbations.json',
    '/gpdata/AMSAT-GeneralPerturbations.xml',
    '/gpdata/AMSAT-GeneralPerturbations.kvn',
    '/gpdata/AMSAT-SatPC32.xml',
    '/tle/current/daily-bulletin.txt',
    '/tle/current/nasabare.txt',
    '/tle/current/dailytle.txt',
    '/gpdata/current/daily-bulletin.json',
    '/gpdata/current/daily-bulletin.xml',
    '/gpdata/current/daily-bulletin.kvn',
    '/gpdata/current/daily-bulletinPC32.xml',
];
$bulletins = [];
$oldest = null;
$missing = false;
foreach ($files as $path) {
    $mtime = @filemtime($web . $path);
    if ($mtime === false) {
        $missing = true;
        $bulletins[$path] = null;
        continue;
    }
    $bulletins[$path] = gmdate('Y-m-d\TH:i:s\Z', $mtime);
    $oldest = $oldest === null ? $mtime : min($oldest, $mtime);
}
$bulletinAge = gpdata_age($oldest, $now);
if ($missing) {
    $reasons[] = 'bulletin_missing';
} elseif ($bulletinAge > $staleAfter) {
    $reasons[] = 'bulletins_stale';
}

$status = !$dbOk ? 'down' : ($reasons ? 'stale' : 'ok');
http_response_code($status === 'down' ? 503 : 200);

echo json_encode([
    'status' => $status,
    'reasons' => $reasons,
    'checked_at' => gmdate('Y-m-d\TH:i:s\Z', $now),
    'stale_after_minutes' => $staleAfter,
    'database' => ['ok' => $dbOk, 'active_satellites' => $active],
    'update' => [
        'last_success' => $updateTime === null ? null : gmdate('Y-m-d\TH:i:s\Z', $updateTime),
        'age_minutes' => $updateAge,
        'fresh' => $updateAge !== null && $updateAge <= $staleAfter,
        'element_sets' => isset($update['element_sets']) ? (int) $update['element_sets'] : null,
        'schedule_utc' => ['11:46', '23:46'],
    ],
    'bulletins' => [
        'oldest_written' => $oldest === null ? null : gmdate('Y-m-d\TH:i:s\Z', $oldest),
        'age_minutes' => $bulletinAge,
        'fresh' => !$missing && $bulletinAge !== null && $bulletinAge <= $staleAfter,
        'files' => $bulletins,
        'schedule_utc' => ['11:46', '23:46'],
    ],
    'commit' => getenv('APP_COMMIT_SHA') ?: null,
], JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES) . "\n";
