<?php

require_once __DIR__ . '/../lib/bootstrap.php';

gpdata_require_login_page();
gpdata_refresh_session();

session_start();

if (empty($_SESSION['csrf_token'])) {
    $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
}
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <link rel="shortcut icon" href="icon.png" type="image/x-icon">
    <link rel="stylesheet" href="add-sat-style.css">
    <title>Add Satellite</title>
</head>
<body>
<div class="form-box">
    <div class="container">
        <h2>Satellite Registration Form</h2>
    </div>

    <div class="form-row">
        <div class="form-group">
            <label for="nameBox" style="color: red;">Name:</label>
            <input type="text" placeholder="Satellite Name" id="nameBox" name="AMSAT_NAME" required>
        </div>
        <div class="form-group">
            <label for="sec_nameBox">Secondary Name:</label>
            <input type="text" placeholder="Satellite Secondary Name" id="sec_nameBox" name="sec_name">
        </div>
    </div>

    <div class="form-row">
        <div class="form-group">
            <label for="websiteBox">Website:</label>
            <input type="text" placeholder="Satellite Website" id="websiteBox" name="website">
        </div>
        <div class="form-group">
            <label for="tleBox">TLE Data:</label>
            <input type="text" placeholder="Satellite TLE Data" id="tleBox" name="tle">
        </div>
    </div>

    <div class="form-row">
        <div class="form-group">
            <label for="objnumBox">Object Number (Integer Only):</label>
            <input type="text" inputmode="numeric" pattern="[0-9]" maxlength="8" oninput="this.value = this.value.replace(/[^0-9]/g, '')" placeholder="Satellite Object Number (Integer Part Only)" id="objnumBox" name="OBJNUM">
        </div>
        <div class="form-group">
            <label for="noteBox">Note:</label>
            <div class="textarea-wrapper">
                <textarea type="text" placeholder="Satellite Note" id="noteBox" name="note"></textarea>
            </div>
        </div>
    </div>
    <label for="statusBox">Status: </label>
    <select id='statusSelect'>
    <option value='Pre Launch' selected hidden>Satellite Status</option>
    <option value='Pre Launch'>Pre Launch</option>
    <option value='Active'>Active</option>
    <option value='Decommissioned'>Decommissioned</option>
    <option value='Missing'>Missing</option>
    <option value='Re Entry'>Re Entry</option>
    </select>
    <h4 style="color:red;text-align:center;margin:0;padding:0;">All fields in red must be specified!</h4>
    <input type="hidden" name="csrf_token" id="token" value="<?php echo $_SESSION['csrf_token']; ?>">
    <div class="btns"><button type="button" onclick="addSatellite()">Add Satellite</button><button type="button" style="background-color:red;" onclick='window.location.href = document.referrer;'>Cancel</button></span>
</div>
<script>
    let verified = false;
    function verify() {
        fetch("verify.php", {
            method: "POST",
            headers: {
                "Content-Type": "application/x-www-form-urlencoded"
            }
        })
        .then(response => response.text())
        .then(result => {
            verified = (result === '300');
            if (verified == false) {
                window.location.href = document.referrer;
            }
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
    function addSatellite() {
        const name = document.getElementById("nameBox").value.trim();
        const website = document.getElementById("websiteBox").value.trim();
        const status = document.getElementById("statusSelect").value.trim();
        const tle = document.getElementById("tleBox").value.trim();
        const sec_name = document.getElementById("sec_nameBox").value.trim();
        const note = document.getElementById("noteBox").value.trim();
        const objnum = document.getElementById("objnumBox").value.trim();
        const token = document.getElementById("token").value.trim();

        if (!name) {
            alert("Name field is required.");
            return;
        }

        fetch("add-sat.php", {
            method: "POST",
            headers: {
                "Content-Type": "application/x-www-form-urlencoded"
            },
            body: `AMSAT_NAME=${encodeURIComponent(name)}&website=${encodeURIComponent(website)}&tle=${encodeURIComponent(tle)}&objnum=${encodeURIComponent(objnum)}&csrf_token=${encodeURIComponent(token)}&note=${encodeURIComponent(note)}&sec_name=${encodeURIComponent(sec_name)}&status=${encodeURIComponent(status)}`
        })
        .then(response => response.text())
        .then(result => {
            if (result.includes("300")) {
                alert("Satellite added successfully!");
                window.location.href = document.referrer;
            } else if (result.includes("400")) {
                alert("Invalid CSRF token.");
            } else if (result.includes("500")) {
                alert("Satellite already exists!");
            } else {
                alert("Something went wrong:\n" + result);
            }
        })
        .catch(error => {
            alert("Network error:\n" + error);
        });
    }

</script>
</body>
</html>