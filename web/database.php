<?php

require_once __DIR__ . '/../lib/bootstrap.php';
require_once __DIR__ . '/../lib/banner.php';

$verified = gpdata_current_user() !== null;
gpdata_refresh_session();

session_start();
$con = gpdata_db();
$result = mysqli_query($con, "SELECT COUNT(*) AS total FROM satellites");
$row = mysqli_fetch_assoc($result);
$total_records = (int)$row["total"];

$unit = isset($_GET['unit']);
$page = isset($_GET['page']);
$filter = isset($_GET['filter']);
$order = isset($_GET['order']);
if (!$page || !$unit || !$filter || !$order) {
    header("Location: database.php?page=1&unit=25&filter=AMSAT_NAME&order=ASC&search=");
    exit;
}

$unit = $unit ? max(1, (int)$_GET['unit']) : 25;
$page = $page ? max(1, (int)$_GET['page']) : 1;
$filter = $_GET['filter'];
$order = $_GET['order'];
$searchGET = $_GET['search'] ?? '';
$search = "%$searchGET%";

$total_pages = max(1, (int)ceil($total_records / $unit));
if ($page > $total_pages) {
    header("Location: database.php?page=$total_pages&unit=$unit&filter=$filter&order=$order&search=$searchGET");
    exit;
}

$filters = ["AMSAT_NAME", "date", "status", "EPOCH", "MEAN_MOTION", "ECCENTRICITY", "INCLINATION", "RA_OF_ASC_NODE", "ARG_OF_PERICENTER", "MEAN_ANOMALY", "NORAD_CAT_ID", "REV_AT_EPOCH", "BSTAR", "EPHEMERIS_TYPE", "CLASSIFICATION_TYPE", "ELEMENT_SET_NO", "MEAN_MOTION_DDOT", "MEAN_MOTION_DOT", "PERIOD", "APOAPSIS", "PERIAPSIS", "COUNTRY_CODE", "SITE", "DECAY_DATE", "FILE", "GP_ID"];
$orders = ["ASC","DESC"];

if (!in_array($filter, $filters)){$filter = "AMSAT_NAME";}
if (!in_array($order, $orders)){$order = "ASC";}

$offset = ($page - 1) * $unit;
if (!empty($search)) {
  $stmt = $con->prepare("SELECT id, AMSAT_NAME, website, date, tle, note, status, OBJECT_NAME FROM satellites WHERE AMSAT_NAME LIKE ? OR OBJECT_NAME LIKE ? ORDER BY $filter $order LIMIT ? OFFSET ?");
  $stmt->bind_param("ssii", $search, $search, $unit, $offset);
} else {
  $stmt = $con->prepare("SELECT id, AMSAT_NAME, website, date, tle, note, status, OBJECT_NAME FROM satellites ORDER BY $filter $order LIMIT ? OFFSET ?");
  $stmt->bind_param("ii", $unit, $offset);
}

$stmt->execute();
$result = $stmt->get_result();

$current = $page;
$before = max(1, $current - 1);
$after  = min($total_pages, $current + 1);

// Was protocol + domain from website_settings.conf; now SITE_URL.
$siteUrl = rtrim(gpdata_env('SITE_URL'), '/');
?>
<!DOCTYPE html>
<html lang="en">
  <head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <link rel="stylesheet" href="php-style.css">
    <link rel="shortcut icon" href="icon.png" type="image/x-icon">
    <title>AMSAT Orbdata Database</title>
  </head>
  <body>
    <?php
    echo "<div class='top-pane'>
    <button style='font-size:xx-large; background:none;' onclick=\"if ($current <= 1) {return;} else {window.location.href = 'database.php?page=$before&unit=$unit&filter=$filter&order=$order&search=$searchGET'}\">-</button>
    <h2 style='width:auto;white-space:nowrap;'>Page $current of $total_pages</h2>
    <button style='font-size:xx-large; background:none;' onclick=\"if ($current >= $total_pages) {return;} else {window.location.href = 'database.php?page=$after&unit=$unit&filter=$filter&order=$order&search=$searchGET'}\">+</button>
    <h2>Search:</h2>
    <input style='max-width:40%;' type='text' oninput='window.location.href=\"database.php?page=1&unit=$unit&filter=$filter&order=$order&search=\" + this.value' value='$searchGET' placeholder='Satellite Name' id='searchBox'>
    <label style='font-size: x-large; font-weight: bold;' for='filter'>Sort By:</label>
    <select onchange='window.location.href = \"database.php?page=$page&unit=$unit&filter=\" + this.value + \"&order=$order&search=$searchGET\"' id='filter'>
    <option value='AMSAT_NAME'>Name</option>
    <option value='date'>Date</option>
    <option value='status'>Status</option>
    <option value='OBJECT_NAME'>Secondary Name</option>
    <option value='EPOCH'>EPOCH</option>
    <option value='MEAN_MOTION'>MEAN_MOTION</option>
    <option value='ECCENTRICITY'>ECCENTRICITY</option>
    <option value='INCLINATION'>INCLINATION</option>
    <option value='RA_OF_ASC_NODE'>RA_OF_ASC_NODE</option>
    <option value='ARG_OF_PERICENTER'>ARG_OF_PERICENTER</option>
    <option value='MEAN_ANOMALY'>MEAN_ANOMALY</option>
    <option value='NORAD_CAT_ID'>NORAD_CAT_ID</option>
    <option value='REV_AT_EPOCH'>REV_AT_EPOCH</option>
    <option value='BSTAR'>BSTAR</option>
    <option value='EPHEMERIS_TYPE'>EPHEMERIS_TYPE</option>'
    <option value='CLASSIFICATION_TYPE'>CLASSIFICATION_TYPE</option>
    <option value='ELEMENT_SET_NO'>ELEMENT_SET_NO</option>
    <option value='MEAN_MOTION_DDOT'>MEAN_MOTION_DDOT</option>
    <option value='MEAN_MOTION_DOT'>MEAN_MOTION_DOT</option>
    <option value='PERIOD'>PERIOD</option>
    <option value='APOAPSIS'>APOAPSIS</option>
    <option value='PERIAPSIS'>PERIAPSIS</option>
    <option value='COUNTRY_CODE'>COUNTRY_CODE</option>
    <option value='DECAY_DATE'>DECAY_DATE</option>
    <option value='FILE'>FILE</option>
    <option value='GP_ID'>GP_ID</option>
    </select>
    <span class='sort-arrows'><button class='arrow' onclick='window.location.href=\"$siteUrl/database.php?page=$page&unit=$unit&filter=$filter&order=ASC&search=$searchGET\"'>▲</button><button class='arrow' onclick='window.location.href=\"$siteUrl/database.php?page=$page&unit=$unit&filter=$filter&order=DESC&search=$searchGET\"'>▼</button></span>
    </div>";
    if (!empty($search)) {echo "<script>const searchBox = document.getElementById('searchBox');searchBox.focus();const temp = searchBox.value;searchBox.value = '';searchBox.value = temp;</script>";}?>
    <div class="php-website">
    <div class="left-pane">
    <h2>Sign-in:</h2>
    <div class="form-box">
      <h4 style='margin-top:16px;' id="user">Welcome, USER!</h4>
      <form id="authForm">       
        <input style="display: <?php echo $verified ? 'none' : 'block'; ?>;" type="email" placeholder="Email" id="Email" required>
        <input style="display: <?php echo $verified ? 'none' : 'block'; ?>;" type="password" placeholder="Password" id="Password" required>
        <button style="display: <?php echo $verified ? 'none' : 'block'; ?>;" type="submit" id="requestBtn">Sign In</button>
        <button style="display: <?php echo $verified ? 'block' : 'none'; ?>;" type="button" onclick="window.location.href = 'login.php'" id="signUp">Create Account</button>
        <button style="display: <?php echo $verified ? 'block' : 'none'; ?>;" type="button" id="logoutBtn">Sign Out</button>
        <button type="hidden" style="display: none;" id="token" name="csrf_token" value="<?php echo $_SESSION['csrf_token']; ?>"></button>
      </form>
    </div>
    <div class='add-sat'>
      <h2 style='margin-top:32px;'>Add Satellite:</h2>
      <div class="button-field2">
      <button type="button" onclick="create()">Add a Satellite</button>
    </div>
    </div>
<script>
let verified = false;
function verify() {
  fetch("verify.php", {
    method: "POST",
    headers: {"Content-Type": "application/x-www-form-urlencoded"}
  })
  .then(response => response.text())
  .then(result => {
    verified = (result === '300');
  })
  .catch(error => {
    alert("Error verifying account!");
    verified = false;
  });
}
verify();
window.addEventListener("pageshow", function (event) {
  if (event.persisted) {
    verify();
  }
});
let emailField = document.getElementById("Email");
let passField = document.getElementById("Password");
let requestBtn = document.getElementById("requestBtn");
let logoutBtn = document.getElementById("logoutBtn");
let signUpBtn = document.getElementById("signUp");
logoutBtn.onclick = function(){
    fetch("logout.php", {
        method: "POST",
        headers: {
            "Content-Type": "application/x-www-form-urlencoded"
        },
    })
    .then(response => response.text())
    .then(data => {
        if (data === "200") {
            alert("Signed Out.");
            window.location.href = document.referrer;
        } else {
            alert("You are not signed in.");
        }
    });
}

document.getElementById("filter").value = <?php echo json_encode($filter ?? '');?>;

document.querySelector("form").addEventListener("submit", function(e) {
    e.preventDefault();
    const email = document.getElementById("Email").value.trim();
    const password = document.getElementById("Password").value.trim();
    const token = document.getElementById("token").value.trim();

    if (!email || !password) {
        alert("Email and password are required.");
        return;
    }
    const emailRegex = /^[^\s@]+@[^\s@]+\.[^\s@]+$/;
    if (!emailRegex.test(email)) {
        alert("Please enter a valid email address.");
        return;
    }
    fetch("sign-in.php", {
    method: "POST",
    headers: {
        "Content-Type": "application/x-www-form-urlencoded"
    },
    body: `email=${encodeURIComponent(email)}&password=${encodeURIComponent(password)}`
    })
    .then(response => response.text())
    .then(result => {
        if (result === '200') {
            alert('Successfully signed in.');
            window.location.href = document.referrer;
        } else if (result === '500') {
            alert("Incorrect username or password.");
        } else {
            alert('Encountered unknown error, please try again.')
        }
    })
    .catch(error => {
        console.error("Fetch error:", error);
        alert("Error adding user: " + error);
  });
})

let userName = <?php echo json_encode($_COOKIE['userEmail'] ?? null); ?>;

document.getElementById("user").innerHTML = userName ? "Signed in as: " + userName : "You are signed out."

function create(){
  if (verified) {window.location.href = "add-sat-form.php";} 
  else {alert("You must be signed in to add a satellite!")}
}
</script>
<?php
echo "
      <label style='font-size: x-large; font-weight: bold;margin-top:32px;' for='unit'>Unit</label>
      <select id='unit' onchange='window.location.href = this.value'>
      <option value='' select hidden>Select Unit</option>
      <option value='database.php?page=1&unit=1&filter=$filter&order=$order&search=$searchGET'>1</option>
      <option value='database.php?page=1&unit=10&filter=$filter&order=$order&search=$searchGET'>10</option>
      <option value='database.php?page=1&unit=25&filter=$filter&order=$order&search=$searchGET'>25</option>
      <option value='database.php?page=1&unit=50&filter=$filter&order=$order&search=$searchGET'>50</option>
      </select>

      <label style='font-size: x-large; font-weight: bold;margin-top:32px;' for='download'>Download Data:</label>
      <select id='download'>
      <option value='' select hidden>Download options</option>
      <option value='plaintext-download.php'>Download All Fields</option>
      <option value='xml-download.php'>Download XML</option>
      <option value='kvn-download.php'>Download KVN</option>
      <option value='json-download.php'>Download JSON</option>
      <option value='satpc32-download.php'>Download TLE</option>
      </select>
      <button style='margin-top:0;' onclick='window.location.href = document.getElementById(\"download\").value;' >Download</button>
      <label style='font-size: x-large; font-weight: bold;margin-top:32px;' for='unit'>Bulletin</label>
      <a href='$siteUrl/gpdata/AMSAT-GeneralPerturbations.tle'>TLE</a>
      <a href='$siteUrl/gpdata/AMSAT-GeneralPerturbations.json'>GP Data</a>";
echo "</div>";
echo "<div class='right-pane'>";
echo gpdata_banner_embed();
echo "<table>
<tr>
<th>View</th>
<th><span class='header'>Name<span class='sort-arrows'><button class='arrow' onclick='window.location.href=\"$siteUrl/database.php?page=$page&unit=$unit&filter=AMSAT_NAME&order=ASC&search=$searchGET\"'>▲</button><button class='arrow' onclick='window.location.href=\"$siteUrl/database.php?page=$page&unit=$unit&filter=AMSAT_NAME&order=DESC&search=$searchGET\"'>▼</button></span></span></th>
<th>Secondary Name</th>
<th>Website</th>
<th><span class='header'>UTC Date Changed<span class='sort-arrows'><button class='arrow' onclick='window.location.href=\"$siteUrl/database.php?page=$page&unit=$unit&filter=date&order=ASC&search=$searchGET\"'>▲</button><button class='arrow' onclick='window.location.href=\"$siteUrl/database.php?page=$page&unit=$unit&filter=date&order=DESC&search=$searchGET\"'>▼</button></span></span></th>
<th>Notes</th>
<th><span class='header'>Status<span class='sort-arrows'><button class='arrow' onclick='window.location.href=\"$siteUrl/database.php?page=$page&unit=$unit&filter=status&order=ASC&search=$searchGET\"'>▲</button><button class='arrow' onclick='window.location.href=\"$siteUrl/database.php?page=$page&unit=$unit&filter=status&order=DESC&search=$searchGET\"'>▼</button></span></span></th>
<th>Edit</th>
</tr>";
  while ($row = mysqli_fetch_array($result)) {
    echo "<tr>";
      echo "<td><button onclick=\"window.location.href = 'satellite-data-viewer.php?id={$row['id']}'\">View Satellite</button></td>";
      echo "<td>" . htmlspecialchars($row['AMSAT_NAME']) . "</td>";
      if (!empty($row['OBJECT_NAME'])) {echo "<td>" . htmlspecialchars($row['OBJECT_NAME']) . "</td>";} else {echo "<td><h5>None</h5></td>";}
      if (!empty($row['website'])) {echo "<td><a href='https://" . htmlspecialchars($row['website']) . "'>" . htmlspecialchars($row['website']) . "</a></td>";} else {echo "<td><h5>None</h5></td>";}
      echo "<td>" . htmlspecialchars($row['date']) . "</td>";
      if (!empty($row['note'])) {echo "<td>" . htmlspecialchars($row['note']) . "</td>";} else {echo "<td><h5>None</h5></td>";}
      echo "<td>" . htmlspecialchars($row['status']) . "</td>";
      echo "<td><div class='notes'><button onclick=\"if (!verified) {alert('You must be logged in to edit a satellite!');} else {window.location.href='edit-sat.php?id={$row['id']}';}\" id='edit{$row['id']}'>Edit Satellite</button></div></td>";
    echo "</tr>";
  }
echo "</table>";
mysqli_close($con);
?>
</div>
</div>
</body>
</html>