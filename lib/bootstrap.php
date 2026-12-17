<?php
/*
 * Shared setup for every page: configuration, database connections and
 * the server-side login check.
 *
 * Lives outside the web root (/var/www/lib in the image), so it can't be
 * requested over HTTP. Settings come from the environment (see
 * .env.example). On newark192 they were read from
 * /home/kgolda/tle_settings.conf, and two scripts had the database login
 * typed in.
 */

function gpdata_env(string $name, ?string $default = null): string
{
    $value = getenv($name);
    if ($value === false || $value === '') {
        if ($default === null) {
            http_response_code(500);
            error_log("gpdata: required setting $name is not set");
            exit("Server configuration error.");
        }
        return $default;
    }
    return $value;
}

define('GPDATA_DB_HOST', gpdata_env('MYSQL_HOST', 'db'));
define('GPDATA_DB_USER', gpdata_env('MYSQL_USER'));
define('GPDATA_DB_PASSWORD', gpdata_env('MYSQL_PASSWORD'));
define('GPDATA_DB_NAME', gpdata_env('MYSQL_DATABASE', 'gpdata'));
// Per-satellite element history (one table per satellite).
define('GPDATA_HISTORY_DB', gpdata_env('MYSQL_HISTORY_DATABASE', 'sat_tle'));
// Cookies are Secure in production (TLS ends at Traefik). Local dev over
// plain http sets COOKIE_SECURE=false, or the browser drops the login cookie.
define('GPDATA_COOKIE_SECURE', gpdata_env('COOKIE_SECURE', 'true') !== 'false');
// Sign-in attempts, one line each, for fail2ban. Outside the web root:
// on newark192 the log was in /var/www/html and anyone could download it.
define('GPDATA_SIGNIN_LOG', gpdata_env('SIGNIN_LOG', '/var/log/gpdata/signin.log'));

// Variables the original pages use.
$database = GPDATA_DB_NAME;
$username = GPDATA_DB_USER;
$password = GPDATA_DB_PASSWORD;

date_default_timezone_set('UTC');

/** Connection to the main database, or to $db (e.g. GPDATA_HISTORY_DB). */
function gpdata_db(?string $db = null): mysqli
{
    mysqli_report(MYSQLI_REPORT_OFF);
    $con = mysqli_connect(GPDATA_DB_HOST, GPDATA_DB_USER, GPDATA_DB_PASSWORD, $db ?? GPDATA_DB_NAME);
    if (!$con) {
        http_response_code(500);
        error_log('gpdata: database connection failed: ' . mysqli_connect_error());
        exit("Database unavailable.");
    }
    $con->set_charset('utf8mb4');
    return $con;
}

function gpdata_set_session_cookies(string $sessionId, string $email, int $expires): void
{
    $opts = ["expires" => $expires, "path" => "/", "secure" => GPDATA_COOKIE_SECURE, "httponly" => true, "samesite" => "Strict"];
    setcookie("sessionId", $sessionId, $opts);
    setcookie("userEmail", $email, $opts);
}

/**
 * The signed-in user's email, or null. A session counts only if the
 * cookie's sessionId matches the users table and hasn't expired.
 */
function gpdata_current_user(): ?string
{
    static $checked = false, $user = null;
    if ($checked) {
        return $user;
    }
    $checked = true;
    $email = $_COOKIE['userEmail'] ?? null;
    $sessionId = $_COOKIE['sessionId'] ?? null;
    if (!is_string($email) || !is_string($sessionId) || $email === '' || $sessionId === '') {
        return null;
    }
    $con = gpdata_db();
    $stmt = $con->prepare("SELECT 1 FROM users WHERE email = ? AND sessionId = ? AND expiry_time > UTC_TIMESTAMP() LIMIT 1");
    $stmt->bind_param("ss", $email, $sessionId);
    $stmt->execute();
    $stmt->store_result();
    if ($stmt->num_rows > 0) {
        $user = $email;
    }
    return $user;
}

/**
 * Sliding 15-minute session: each request by a signed-in user pushes the
 * expiry out. Replaces the block every page used to have, which extended
 * the expiry for any email in a cookie without checking the session.
 */
function gpdata_refresh_session(): void
{
    $email = gpdata_current_user();
    if ($email === null) {
        return;
    }
    $expires = time() + 900;
    gpdata_set_session_cookies($_COOKIE['sessionId'], $email, $expires);
    $expiryTime = gmdate('Y-m-d H:i:s', $expires);
    $con = gpdata_db();
    $stmt = $con->prepare("UPDATE users SET expiry_time = ? WHERE email = ?");
    $stmt->bind_param("ss", $expiryTime, $email);
    $stmt->execute();
}

/** For endpoints the admin pages call: answer 401 unless signed in. */
function gpdata_require_login(): string
{
    $email = gpdata_current_user();
    if ($email === null) {
        http_response_code(401);
        echo "401";
        exit;
    }
    return $email;
}

/** For admin pages: send a visitor who isn't signed in to the login page. */
function gpdata_require_login_page(): string
{
    $email = gpdata_current_user();
    if ($email === null) {
        header("Location: login.php");
        exit;
    }
    return $email;
}
