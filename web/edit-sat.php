<?php

require_once __DIR__ . '/../lib/bootstrap.php';

gpdata_require_login_page();
gpdata_refresh_session();

session_start();

if (empty($_SESSION['csrf_token'])) {
    $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
}

$con = gpdata_db();
$stmt = $con->prepare("SELECT AMSAT_NAME, OBJECT_NAME, website, tle, OBJNUM, note, status FROM satellites WHERE id = ? LIMIT 1");
$stmt->bind_param("s", $_GET['id']);
$stmt->execute();
$result = $stmt->get_result();
$row = $result->fetch_assoc();
?>

<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<link rel="stylesheet" href="edit-style.css">
<link rel="shortcut icon" href="icon.png" type="image/x-icon">
<title>Edit Data</title>
</head>
<body>
<div class="container">
    <div class="form-box">
        <h1 style="font-weight: 600;">Edit Satellite Data Form</h1>

        <div class="form-content">

            <div class="view-row">
                <label>Currently Viewed Attribute:</label>
                <select id="view">
                    <option value=".AMSAT_NAME-div">Name</option>
                    <option value=".sec_name-div">Secondary Name</option>
                    <option value=".website-div">Website</option>
                    <option value=".tle-div">TLE</option>
                    <option value=".OBJNUM-div">Object Number</option>
                    <option value=".note-div">Note</option>
                    <option value=".status-div">Status</option>
                </select>
            </div>

            <div class="inputs">
                <div class='AMSAT_NAME-div'>
                    <label>Name: </label>
                    <textarea type="text" id="AMSAT_NAME" placeholder="No Name Data."></textarea>
                </div>
                <div class='sec_name-div'>
                    <label>Secondary Name: </label>
                    <textarea type="text" id="OBJECT_NAME" placeholder="No Secondary Name Data."></textarea>
                </div>
                <div class='website-div'>
                    <label>Website: </label>
                    <textarea type="text" id="website" placeholder="No Website Data."></textarea>
                </div>
                <div class='tle-div'>
                    <label>TLE: </label>
                    <textarea type="text" id="tle" placeholder="No TLE Data."></textarea>
                </div>
                <div class='OBJNUM-div'>
                    <label>Object Number: </label>
                    <textarea type="text" id="OBJNUM" placeholder="No Object Number Data."></textarea>
                </div>
                <div class='note-div'>
                    <label>Note: </label>
                    <textarea type="text" id="note" placeholder="No Note Data."></textarea>
                </div>
                <div class="status-div">
                    <label>Status: </label>
                    <select id='status'>
                        <option value='' selected hidden>Select Satellite Status</option>
                        <option value='Pre Launch'>Pre Launch</option>
                        <option value='Active'>Active</option>
                        <option value='Decommissioned'>Decommissioned</option>
                        <option value='Missing'>Missing</option>
                        <option value='Re Entry'>Re Entry</option>
                    </select>
                </div>
            </div>

        </div>
        <div class='form-buttons'>
            <button onclick='window.location.href = document.referrer;' style='background-color:red;'>Cancel</button>
            <button onclick='edit()' style='background-color:cornflowerblue;'>Submit</button>
        </div>
        <input type="hidden" id="token" value="<?php echo $_SESSION['csrf_token']; ?>">
    </div>
</div>

<script>
function verify() {
    fetch("verify.php", {
        method: "POST",
        headers: { "Content-Type": "application/x-www-form-urlencoded" }
    })
    .then(response => response.text())
    .then(result => {
        verified = (result === '300');
        if (!verified) {
            window.location.href = document.referrer;
        }
        showOnly(".AMSAT_NAME-div");
        populate();
    })
    .catch(error => {
        alert("Error verifying account!");
        window.location.href = "login.php";
    });
}
verify();
window.addEventListener("pageshow", function (event) {
    if (event.persisted) {
        verify();
    }
});

const divs = document.querySelectorAll(".AMSAT_NAME-div, .sec_name-div, .website-div, .tle-div, .OBJNUM-div, .note-div, .status-div");
const inputs = document.querySelectorAll("#AMSAT_NAME, #OBJECT_NAME, #website, #tle, #OBJNUM, #note, #status");
function populate() {
    const satelliteData = <?php echo json_encode($row); ?>;
    Object.keys(satelliteData).forEach(key => {
        const field = document.getElementById(key);
        if(field) field.value = satelliteData[key];
    });
    const statusSelect = document.getElementById("status");
    const originalStatus = "<?php echo $row['status']; ?>";
    Array.from(statusSelect.options).forEach(opt => {
        if(opt.value === originalStatus) {
            opt.setAttribute("data-original", "true");
        } else {
            opt.removeAttribute("data-original");
        }
    });
    statusSelect.value = originalStatus;
}

function showOnly(chosenDiv) {
    divs.forEach(div => {div.style.display = "none";});
    document.querySelector(chosenDiv).style.display = "block";
}

document.getElementById("view").addEventListener("change", function () {
    showOnly(this.value)
});

function edit() {
    if (typeof verified === 'undefined' || verified === false) {
        alert("You must be signed in to edit a sattelite!");
        return;
    }
    id = "<?php echo $_GET['id']; ?>";
    const token = document.getElementById("token").value.trim();
    let jsonbody = `id=${encodeURIComponent(id)}`;
    inputs.forEach(input => {jsonbody += `&${input.id}=${encodeURIComponent(input.value)}`});
    jsonbody += `&token=${encodeURIComponent(token)}`;
    fetch("edit-sat-api.php", {
        method: "POST",
        headers: {"Content-Type": "application/x-www-form-urlencoded"},
        body: jsonbody
    })
    .then(() => {
        alert("Successfully edited the satellite!");
        window.location.href = document.referrer;
    })
    .catch(() => alert("Error editing the satellite! Refresh and try again."));
}
</script>
</body>
</html>
